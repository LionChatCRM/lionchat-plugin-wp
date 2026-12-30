<?php
// Formulários do site: a lista que aparece na tela, quais estão ligados e o gancho de cada construtor.
if ( ! defined( 'ABSPATH' ) ) exit;

const LIONCHAT_MAX_HTML = 50;

// ============================================================
// LIGADOS E DESLIGADOS. Tudo começa desligado, e formulário desligado não envia nada.
// ============================================================
function lionchat_mesmo_nome( $nome ) {
    $nome = trim( (string) $nome );
    return function_exists( 'mb_strtolower' ) ? mb_strtolower( $nome ) : strtolower( $nome );
}

function lionchat_ligados() {
    $l = get_option( 'lionchat_ligados', [] );
    return is_array( $l ) ? $l : [];
}

function lionchat_ligado( $nome ) {
    return in_array( lionchat_mesmo_nome( $nome ), array_map( 'lionchat_mesmo_nome', lionchat_ligados() ), true );
}

/** Formulários de HTML comum: só aparecem depois do primeiro envio de alguém. */
function lionchat_descobertos() {
    $l = get_option( 'lionchat_descobertos', [] );
    return is_array( $l ) ? $l : [];
}

/** Guarda só o nome. Cheio: sai o mais antigo que não está ligado. */
function lionchat_descobre( $nome ) {
    $lista = lionchat_descobertos();
    if ( in_array( lionchat_mesmo_nome( $nome ), array_map( 'lionchat_mesmo_nome', $lista ), true ) ) return false;
    foreach ( $lista as $i => $antigo ) {
        if ( count( $lista ) < LIONCHAT_MAX_HTML ) break;
        if ( ! lionchat_ligado( $antigo ) ) unset( $lista[ $i ] );
    }
    if ( count( $lista ) >= LIONCHAT_MAX_HTML ) return false;
    $lista[] = $nome;
    return update_option( 'lionchat_descobertos', array_values( $lista ), false );
}

// ============================================================
// LISTA DE TODOS OS FORMULÁRIOS DO SITE
// Cada um: nome (o que vai para o LionChat), titulo, construtor, campos [ [rotulo, tipo] ] e seletor (como achar na página)
// ============================================================
function lionchat_formularios() {
    $lista = [];
    foreach ( [ 'elementor', 'cf7', 'wpforms', 'gravity', 'fluent', 'ninja', 'forminator' ] as $qual ) {
        // Um construtor com problema não pode esconder os outros nem derrubar a tela
        try {
            foreach ( call_user_func( "lionchat_lista_$qual" ) as $f ) $lista[ lionchat_mesmo_nome( $f['nome'] ) ] = $f;
        } catch ( \Throwable $e ) {
            continue;
        }
    }
    foreach ( lionchat_descobertos() as $nome ) {
        $lista[ lionchat_mesmo_nome( $nome ) ] = [ 'nome' => $nome, 'titulo' => preg_replace( '/^HTMLCustom: /', '', $nome ), 'construtor' => 'HTML da página', 'campos' => [], 'seletor' => '' ];
    }
    // Vindo da versão 3: o que tinha regra aparece mesmo que o plugin não o ache nas páginas
    if ( lionchat_motor() !== 'novo' ) foreach ( lionchat_nomes_com_regra() as $nome ) {
        if ( ! isset( $lista[ lionchat_mesmo_nome( $nome ) ] ) ) $lista[ lionchat_mesmo_nome( $nome ) ] = [ 'nome' => $nome, 'titulo' => preg_replace( '/^HTMLCustom: /', '', $nome ), 'construtor' => strpos( $nome, 'HTMLCustom: ' ) === 0 ? 'HTML da página' : 'da versão 3', 'campos' => [], 'seletor' => '' ];
    }
    // Ligado que sumiu do construtor continua na lista, para poder ser desligado
    foreach ( lionchat_ligados() as $nome ) {
        if ( ! isset( $lista[ lionchat_mesmo_nome( $nome ) ] ) ) $lista[ lionchat_mesmo_nome( $nome ) ] = [ 'nome' => $nome, 'titulo' => $nome, 'construtor' => 'não encontrado no site', 'campos' => [], 'seletor' => '' ];
    }
    return array_values( $lista );
}

/** Botão, texto, quebra de página e verificação de robô aparecem na lista de campos dos construtores, mas ninguém os preenche. */
function lionchat_nao_e_campo( $tipo ) {
    return (bool) preg_match( '/^(submit|button|step|form_step|html|custom_html|content|note|hr|divider|section|section_break|page|page-?break|captcha|re-?captcha\w*|h-?captcha|turnstile|honeypot|spam|action_hook|custom_submit_button)$/i', (string) $tipo );
}

function lionchat_item( $nome, $titulo, $construtor, $campos, $seletor ) {
    $campos = array_values( array_filter( $campos, function( $c ) { return ! lionchat_nao_e_campo( $c[1] ); } ) );
    return [ 'nome' => $nome, 'titulo' => $titulo, 'construtor' => $construtor, 'campos' => $campos, 'seletor' => $seletor ];
}

function lionchat_lista_elementor() {
    global $wpdb;
    $lista = [];
    $linhas = $wpdb->get_col( "SELECT m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND p.post_status IN ('publish','private') AND m.meta_value LIKE '%\"widgetType\":\"form\"%' LIMIT 200" );
    foreach ( (array) $linhas as $json ) lionchat_acha_no_elementor( json_decode( $json, true ), $lista );
    return $lista;
}

function lionchat_acha_no_elementor( $elementos, &$lista ) {
    foreach ( (array) $elementos as $el ) {
        $nome = $el['settings']['form_name'] ?? '';
        if ( ( $el['widgetType'] ?? '' ) === 'form' && $nome !== '' ) {
            $campos = [];
            foreach ( (array) ( $el['settings']['form_fields'] ?? [] ) as $c ) $campos[] = [ ( $c['field_label'] ?? '' ) ?: ( $c['custom_id'] ?? '' ), $c['field_type'] ?? 'text' ];
            $lista[] = lionchat_item( $nome, $nome, 'Elementor', $campos, 'form.elementor-form[name="' . addcslashes( $nome, '"\\' ) . '"]' );
        }
        if ( ! empty( $el['elements'] ) ) lionchat_acha_no_elementor( $el['elements'], $lista );
    }
}

function lionchat_lista_cf7() {
    if ( ! class_exists( 'WPCF7_ContactForm' ) ) return [];
    return array_map( function( $f ) {
        $campos = [];
        foreach ( $f->scan_form_tags() as $t ) if ( ! empty( $t->name ) ) $campos[] = [ $t->name, $t->basetype ];
        return lionchat_item( 'CF7: ' . $f->title(), $f->title(), 'Contact Form 7', $campos, '[id^="wpcf7-f' . (int) $f->id() . '-"] form' );
    }, WPCF7_ContactForm::find( [ 'posts_per_page' => 200 ] ) );
}

function lionchat_lista_wpforms() {
    if ( ! function_exists( 'wpforms' ) ) return [];
    return array_map( function( $p ) {
        $dados  = json_decode( $p->post_content, true );
        $campos = [];
        foreach ( (array) ( $dados['fields'] ?? [] ) as $c ) $campos[] = [ $c['label'] ?? '', $c['type'] ?? '' ];
        $titulo = $dados['settings']['form_title'] ?? $p->post_title;
        return lionchat_item( 'WPForms: ' . $titulo, $titulo, 'WPForms', $campos, '#wpforms-form-' . (int) $p->ID );
    }, get_posts( [ 'post_type' => 'wpforms', 'posts_per_page' => 200 ] ) );
}

function lionchat_lista_gravity() {
    if ( ! class_exists( 'GFAPI' ) ) return [];
    return array_map( function( $f ) {
        $campos = [];
        foreach ( (array) $f['fields'] as $c ) $campos[] = [ $c->label ?? '', $c->type ?? '' ];
        return lionchat_item( 'GravityForms: ' . $f['title'], $f['title'], 'Gravity Forms', $campos, '#gform_' . (int) $f['id'] );
    }, GFAPI::get_forms() );
}

function lionchat_lista_fluent() {
    if ( ! defined( 'FLUENTFORM' ) ) return [];
    global $wpdb;
    return array_map( function( $f ) {
        $campos = array_values( lionchat_campos_do_fluent( json_decode( $f['form_fields'], true )['fields'] ?? [] ) );
        return lionchat_item( 'FluentForms: ' . $f['title'], $f['title'], 'Fluent Forms', $campos, 'form[data-form_id="' . (int) $f['id'] . '"]' );
    }, (array) $wpdb->get_results( "SELECT id, title, form_fields FROM {$wpdb->prefix}fluentform_forms WHERE status = 'published' LIMIT 200", ARRAY_A ) );
}

/** nome interno => [ rótulo, tipo ], entrando também nas colunas */
function lionchat_campos_do_fluent( $lista, $achados = [] ) {
    foreach ( (array) $lista as $c ) {
        $nome = $c['attributes']['name'] ?? '';
        if ( $nome !== '' ) $achados[ $nome ] = [ ( $c['settings']['label'] ?? '' ) ?: ( ( $c['settings']['admin_field_label'] ?? '' ) ?: $nome ), $c['element'] ?? '' ];
        foreach ( (array) ( $c['columns'] ?? [] ) as $coluna ) $achados = lionchat_campos_do_fluent( $coluna['fields'] ?? [], $achados );
    }
    return $achados;
}

function lionchat_lista_ninja() {
    if ( ! function_exists( 'Ninja_Forms' ) ) return [];
    return array_map( function( $f ) {
        $campos = [];
        foreach ( Ninja_Forms()->form( $f->get_id() )->get_fields() as $c ) $campos[] = [ $c->get_setting( 'label' ), $c->get_setting( 'type' ) ];
        $titulo = $f->get_setting( 'title' );
        return lionchat_item( 'NinjaForms: ' . $titulo, $titulo, 'Ninja Forms', $campos, '#nf-form-' . (int) $f->get_id() . '-cont form' );
    }, array_values( Ninja_Forms()->form()->get_forms() ) );
}

function lionchat_lista_forminator() {
    if ( ! class_exists( 'Forminator_API' ) ) return [];
    return array_map( function( $f ) {
        $titulo = ( $f->settings['formName'] ?? '' ) ?: $f->name;
        return lionchat_item( 'Forminator: ' . $f->name, $titulo, 'Forminator', array_values( lionchat_campos_do_forminator( $f ) ), 'form#forminator-module-' . (int) $f->id );
    }, (array) Forminator_API::get_forms( null, 1, 200 ) );
}

function lionchat_campos_do_forminator( $form ) {
    $achados = [];
    foreach ( (array) ( is_object( $form ) ? $form->get_fields() : [] ) as $c ) {
        $bruto = $c->raw ?? [];
        $achados[ $c->slug ] = [ ( $bruto['field_label'] ?? '' ) ?: $c->slug, $bruto['type'] ?? preg_replace( '/-\d+$/', '', $c->slug ) ];
    }
    return $achados;
}

// ============================================================
// GANCHOS: cada construtor entrega os campos do seu jeito e todos caem em lionchat_lead()
// ============================================================
function lionchat_campo( $rotulo, $tipo, $valor, $nome = '' ) {
    return [ 'rotulo' => (string) $rotulo, 'tipo' => (string) $tipo, 'valor' => $valor, 'nome' => (string) $nome ];
}

/** Um erro nosso nunca pode impedir o formulário do cliente de ser enviado. */
function lionchat_com_cuidado( $funcao ) {
    return function( ...$args ) use ( $funcao ) {
        try {
            $funcao( ...$args );
        } catch ( \Throwable $e ) {
            lionchat_registra( 'plugin', 'erro interno: ' . basename( $e->getFile() ) . ':' . $e->getLine() );
        }
    };
}

if ( lionchat_motor() === 'novo' ) {
    add_action( 'elementor_pro/forms/new_record', lionchat_com_cuidado( function( $record ) {
        $campos = [];
        foreach ( (array) $record->get( 'fields' ) as $id => $c ) $campos[] = lionchat_campo( ( $c['title'] ?? '' ) ?: $id, $c['type'] ?? '', $c['value'] ?? '', $id );
        lionchat_lead( $record->get_form_settings( 'form_name' ), 'elementor', $campos );
    } ), 10, 1 );

    // O lead entra mesmo quando o e-mail do site falha; spam e envio recusado, não
    add_action( 'wpcf7_submit', lionchat_com_cuidado( function( $form, $resultado ) {
        if ( ! in_array( $resultado['status'] ?? '', [ 'mail_sent', 'mail_failed' ], true ) ) return;
        $envio = WPCF7_Submission::get_instance();
        if ( ! $envio ) return;
        $tipos = [];
        foreach ( $form->scan_form_tags() as $t ) $tipos[ $t->name ] = $t->basetype;
        $campos = [];
        foreach ( (array) $envio->get_posted_data() as $nome => $valor ) {
            if ( strpos( $nome, '_wpcf7' ) !== 0 ) $campos[] = lionchat_campo( $nome, $tipos[ $nome ] ?? '', $valor );
        }
        lionchat_lead( 'CF7: ' . $form->title(), 'cf7', $campos );
    } ), 10, 2 );

    add_action( 'wpforms_process_complete', lionchat_com_cuidado( function( $enviados, $entrada, $form ) {
        $campos = [];
        foreach ( (array) $enviados as $c ) $campos[] = lionchat_campo( $c['name'] ?? '', $c['type'] ?? '', $c['value'] ?? '' );
        lionchat_lead( 'WPForms: ' . ( $form['settings']['form_title'] ?? '' ), 'wpforms', $campos );
    } ), 10, 3 );

    add_action( 'gform_after_submission', lionchat_com_cuidado( function( $entrada, $form ) {
        if ( ( $entrada['status'] ?? 'active' ) === 'spam' ) return;
        $campos = [];
        foreach ( (array) ( $form['fields'] ?? [] ) as $c ) {
            $valor = $entrada[ (string) $c->id ] ?? '';
            // Nome, endereço e caixas de marcar vêm partidos em subcampos
            if ( $valor === '' && ! empty( $c->inputs ) ) {
                $partes = [];
                foreach ( (array) $c->inputs as $parte ) $partes[] = $entrada[ (string) $parte['id'] ] ?? '';
                $valor = implode( $c->type === 'name' ? ' ' : ', ', array_filter( $partes, 'strlen' ) );
            }
            $campos[] = lionchat_campo( $c->label ?? '', $c->type ?? '', $valor, $c->inputName ?? '' );
        }
        lionchat_lead( 'GravityForms: ' . ( $form['title'] ?? '' ), 'gravity', $campos );
    } ), 10, 2 );

    add_action( 'fluentform/submission_inserted', lionchat_com_cuidado( function( $id, $dados, $form ) {
        $conhecidos = lionchat_campos_do_fluent( json_decode( $form->form_fields ?? '', true )['fields'] ?? [] );
        $campos = [];
        foreach ( (array) $dados as $nome => $valor ) {
            if ( ! isset( $conhecidos[ $nome ] ) ) continue; // campos internos do Fluent
            list( $rotulo, $tipo ) = $conhecidos[ $nome ];
            if ( is_array( $valor ) ) $valor = implode( $tipo === 'input_name' ? ' ' : ', ', array_filter( array_filter( $valor, 'is_scalar' ), 'strlen' ) );
            $campos[] = lionchat_campo( $rotulo, $tipo, $valor, $nome );
        }
        lionchat_lead( 'FluentForms: ' . ( $form->title ?? '' ), 'fluent', $campos );
    } ), 10, 3 );

    add_action( 'ninja_forms_after_submission', lionchat_com_cuidado( function( $dados ) {
        $campos = [];
        foreach ( (array) ( $dados['fields'] ?? [] ) as $c ) {
            $tipo = $c['type'] ?? ( $c['settings']['type'] ?? '' );
            if ( lionchat_nao_e_campo( $tipo ) ) continue;
            $campos[] = lionchat_campo( $c['label'] ?? ( $c['settings']['label'] ?? '' ), $tipo, $c['value'] ?? '', $c['key'] ?? '' );
        }
        lionchat_lead( 'NinjaForms: ' . ( $dados['settings']['title'] ?? '' ), 'ninja', $campos );
    } ) );

    // Spam, rascunho e abandonado não são lead. Pagamento pendente entra: o aviso não se repete quando ele confirma.
    add_action( 'forminator_custom_form_submit_before_set_fields', lionchat_com_cuidado( function( $entrada, $id, $enviados ) {
        if ( in_array( strtolower( (string) ( $entrada->status ?? '' ) ), [ 'spam', 'draft', 'abandoned' ], true ) || ! empty( $entrada->is_spam ) ) return;
        $form = class_exists( 'Forminator_API' ) ? Forminator_API::get_form( $id ) : null;
        if ( ! is_object( $form ) ) return;
        $conhecidos = lionchat_campos_do_forminator( $form );
        $campos = [];
        foreach ( (array) $enviados as $c ) {
            $nome = (string) ( $c['name'] ?? '' );
            if ( strpos( $nome, 'confirm_password' ) === 0 || strpos( $nome, '_' ) === 0 ) continue;
            list( $rotulo, $tipo ) = $conhecidos[ $nome ] ?? [ $nome, preg_replace( '/-\d+$/', '', $nome ) ];
            $valor = $c['value'] ?? '';
            if ( is_array( $valor ) ) $valor = implode( $tipo === 'name' ? ' ' : ', ', array_filter( array_filter( $valor, 'is_scalar' ), 'strlen' ) );
            $campos[] = lionchat_campo( $rotulo, $tipo, $valor, $nome );
        }
        lionchat_lead( 'Forminator: ' . $form->name, 'forminator', $campos );
    } ), 10, 3 );
}

// ============================================================
// SALVAR QUAIS ESTÃO LIGADOS, e apresentá-los ao painel antes do primeiro lead
// ============================================================
/** A caixinha leva um código, e não o nome: nome com "&" ou aspas pode voltar diferente do navegador. */
function lionchat_codigo_do_formulario( $nome ) {
    return md5( lionchat_mesmo_nome( $nome ) );
}

add_action( 'admin_post_lionchat_formularios', function() {
    lionchat_confere_acao( 'lionchat_formularios' );
    $pedidos  = array_filter( (array) ( $_POST['ligados'] ?? [] ), 'is_string' );
    $antes    = lionchat_ligados();
    $ligados  = [];
    foreach ( lionchat_formularios() as $f ) if ( in_array( lionchat_codigo_do_formulario( $f['nome'] ), $pedidos, true ) ) $ligados[] = $f['nome'];
    update_option( 'lionchat_ligados', $ligados, false );
    lionchat_atualiza_site();
    $novos = array_diff( $ligados, $antes );
    if ( ! lionchat_conexao() ) {
        lionchat_avisa( 'Formulários salvos. Conecte o site para eles começarem a enviar.', 'warning' );
    } elseif ( $novos || isset( $_POST['apresentar'] ) ) {
        $falhou = lionchat_apresenta( isset( $_POST['apresentar'] ) ? $ligados : $novos );
        lionchat_avisa( $falhou ? 'Formulários salvos, mas o painel do LionChat não respondeu. Clique em "Mostrar os formulários no painel" daqui a pouco.' : 'Formulários salvos. Eles já aparecem no painel do LionChat: escolha o que cada um dispara.' . ( preg_grep( '/^HTMLCustom: /', $novos ) ? ' Se o site usa cache de páginas, limpe o cache.' : '' ), $falhou ? 'warning' : 'success' );
    } else {
        lionchat_avisa( 'Formulários salvos.' );
    }
    lionchat_volta_para_a_tela();
});

/**
 * Um pacote por formulário, com o nome dele e os campos de TODOS os ligados em branco: o painel passa a conhecê-los antes do
 * primeiro lead e nada dispara, porque não há telefone.
 * @return bool alguma apresentação falhou
 */
function lionchat_apresenta( $nomes ) {
    $chaves = [];
    foreach ( lionchat_formularios() as $f ) {
        if ( ! lionchat_ligado( $f['nome'] ) ) continue;
        foreach ( $f['campos'] as $c ) {
            $palavras = lionchat_palavras( $c[0] );
            if ( $palavras === '' || lion_is_forbidden_field( $c[0], $c[1] ) || isset( $chaves[ lionchat_chave_do_campo( $c[0] ) ] ) ) continue;
            // O que vai em nome, e-mail e telefone não se repete em "fields"
            if ( lionchat_e_nome( $palavras, $c[1] ) === 1 || lionchat_e_sobrenome( $palavras ) || lionchat_e_telefone( $palavras, $c[1], '11999990000' ) || lionchat_e_email( $palavras, $c[1], 'a@b.co' ) ) continue;
            $chaves[ lionchat_chave_do_campo( $c[0] ) ] = '';
        }
    }
    $falhou = false;
    foreach ( array_slice( array_values( $nomes ), 0, 30 ) as $nome ) {
        $corpo = array_fill_keys( [ 'name', 'email', 'phone' ], '' ) + [
            'form_name' => $nome, 'fields' => (object) array_slice( $chaves, 0, 150, true ), 'page_url' => '',
            'plugin_version' => LION_VERSION, 'lionchat_submission_id' => wp_generate_uuid4(),
        ] + array_fill_keys( [ 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'landing_page', 'referrer', 'device_type' ], '' );
        list( $resultado ) = lionchat_envia( $corpo );
        if ( $resultado === 'entregue' ) continue;
        $falhou = true;
        if ( $resultado !== 'depois' ) break;
    }
    return $falhou;
}
