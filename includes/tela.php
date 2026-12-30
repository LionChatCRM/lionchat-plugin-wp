<?php
// A tela do plugin no painel do WordPress.
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', function() {
    add_menu_page( 'LionChat', 'LionChat', 'manage_options', 'lion_lead_conf', 'lionchat_tela', lion_get_menu_icon(), 26 );
    add_submenu_page( 'lion_lead_conf', 'LionChat', 'Conexão e formulários', 'manage_options', 'lion_lead_conf', 'lionchat_tela' );
}, 9 );

add_action( 'admin_enqueue_scripts', function( $tela ) {
    if ( $tela === 'toplevel_page_lion_lead_conf' ) wp_enqueue_style( 'lionchat-admin', plugins_url( 'assets/admin.css', LIONCHAT_ARQUIVO ), [], LION_VERSION );
} );

// Abrir a tela também empurra o que está esperando
add_action( 'load-toplevel_page_lion_lead_conf', function() {
    if ( current_user_can( 'manage_options' ) && lionchat_motor() === 'novo' && lionchat_estado() === 'ok' && lionchat_conta_fila() > 0 ) lionchat_roda_fila( 5, 5 );
} );

/** Um botão que é um formulário: funciona sem JavaScript e leva a conferência do WordPress. */
function lionchat_abre_form( $acao, $classe = '' ) {
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $classe ) . '"><input type="hidden" name="action" value="' . esc_attr( $acao ) . '">';
    wp_nonce_field( $acao );
}

function lionchat_botao( $acao, $texto, $classe = 'secundario', $confirma = '', $campos = [] ) {
    lionchat_abre_form( $acao, 'lc-form-botao' );
    foreach ( $campos as $nome => $valor ) echo '<input type="hidden" name="' . esc_attr( $nome ) . '" value="' . esc_attr( $valor ) . '">';
    echo '<button type="submit" class="lc-botao lc-' . esc_attr( $classe ) . '"' . ( $confirma === '' ? '' : ' onclick="return confirm(' . esc_attr( wp_json_encode( $confirma, JSON_UNESCAPED_UNICODE ) ) . ')"' ) . '>' . esc_html( $texto ) . '</button></form>';
}

function lionchat_url_do_painel() {
    $c = lionchat_conexao();
    return $c ? $c['base'] . '/app/accounts/' . (int) $c['conta'] . '/settings/integrations/custom_webhooks' : '';
}

function lionchat_tela() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $motor  = lionchat_motor();
    $estado = lionchat_estado();
    echo '<div class="wrap lc"><h1 class="screen-reader-text">LionChat</h1><hr class="wp-header-end">';
    lionchat_mostra_aviso();
    echo '<div class="lc-topo"><div class="lc-logo">' . lion_get_logo_svg() . '</div><div><h2>LionChat Lead Integrator <span class="lc-versao">v' . esc_html( LION_VERSION ) . '</span></h2>'
        . '<p>Os leads dos formulários do site entram no LionChat, e cada formulário dispara a automação ou o fluxo que você escolher.</p></div>'
        . '<span class="lc-selo ' . ( $estado === 'ok' ? 'lc-selo-ok">Conectado' : 'lc-selo-nao">' . ( $estado === 'sem' ? 'Não conectado' : 'Conecte de novo' ) ) . '</span></div>';
    if ( $motor !== 'novo' ) lionchat_cartao_troca( $motor );
    lionchat_cartao_conexao( $estado );
    if ( $estado !== 'sem' || lionchat_ligados() ) lionchat_cartao_formularios( $motor );
    if ( $motor !== 'novo' && $estado === 'ok' ) lionchat_cartao_concluir();
    if ( $motor === 'novo' && $estado !== 'sem' ) {
        lionchat_cartao_liontrack();
        lionchat_cartao_entrega();
    }
    echo '</div>';
}

function lionchat_cartao( $titulo, $texto = '' ) {
    echo '<div class="lc-cartao"><h3>' . esc_html( $titulo ) . '</h3>' . ( $texto === '' ? '' : '<p class="lc-ajuda">' . esc_html( $texto ) . '</p>' );
}

// ============================================================
// CONEXÃO
// ============================================================
function lionchat_cartao_conexao( $estado ) {
    $c = lionchat_conexao();
    if ( $estado === 'ok' ) {
        lionchat_cartao( 'Conexão' );
        echo '<p class="lc-ligado">Ligado à conta <strong>' . esc_html( $c['conta_nome'] ) . '</strong> (nº ' . (int) $c['conta'] . ')' . ( $c['por'] === '' ? '' : ', por ' . esc_html( $c['por'] ) ) . ', em ' . esc_html( preg_replace( '#^https://#', '', $c['base'] ) ) . '.</p>';
    } else {
        lionchat_cartao( 'Conexão', $estado === 'sem'
            ? 'Clique no botão, entre no LionChat e confirme. Nenhuma chave da sua conta fica guardada neste site.'
            : 'As frases secretas do wp-config.php mudaram e a conexão guardada não abre mais. Conecte de novo: os leads guardados saem em seguida.' );
    }
    lionchat_abre_form( 'lionchat_conectar' );
    echo '<button type="submit" class="lc-botao ' . ( $estado === 'ok' ? 'lc-secundario">Conectar de novo' : 'lc-principal">Conectar com o LionChat' ) . '</button>'
        . '<details class="lc-endereco"' . '><summary>Usar outro endereço</summary><label for="lc-endereco">Endereço do seu painel do LionChat</label>'
        . '<input type="text" id="lc-endereco" name="endereco" value="' . esc_attr( lionchat_endereco_sugerido() ) . '" autocomplete="off" spellcheck="false">'
        . '<p class="lc-ajuda">Se o seu painel abre em outro endereço, cole aqui. Pode colar o link inteiro.</p></details></form>';
    if ( $estado !== 'sem' ) {
        $guardados = lionchat_conta_fila();
        lionchat_botao( 'lionchat_desconectar', 'Desconectar', 'perigo', 'Desconectar este site? Ele para de enviar leads.'
            . ( $guardados ? " $guardados lead(s) que ainda não saíram serão apagados. Para só refazer a conexão, cancele e use o botão de conectar." : '' ) );
    }
    if ( ! lionchat_frases_no_arquivo() ) {
        echo '<p class="lc-atencao">As frases secretas (AUTH_KEY e AUTH_SALT) não estão no wp-config.php deste site. A conexão funciona, mas fica menos protegida: peça à hospedagem para preenchê-las e conecte de novo depois.</p>';
    }
    echo '</div>';
}

// ============================================================
// FORMULÁRIOS
// ============================================================
function lionchat_cartao_formularios( $motor ) {
    lionchat_cartao( 'Formulários', 'Ligue os que devem enviar leads para o LionChat. Formulário desligado não envia nada.' );
    $lista   = lionchat_formularios();
    $marcado = $motor === 'novo' || lionchat_ligados() ? 'lionchat_ligado' : function( $nome ) { return in_array( lionchat_mesmo_nome( $nome ), array_map( 'lionchat_mesmo_nome', lionchat_nomes_com_regra() ), true ); };
    lionchat_abre_form( 'lionchat_formularios' );
    if ( ! $lista ) echo '<p class="lc-vazio">Nenhum formulário encontrado neste site ainda.</p>';
    else {
        echo '<ul class="lc-lista">';
        foreach ( $lista as $i => $f ) {
            echo '<li><label class="lc-chave"><input type="checkbox" name="ligados[]" value="' . esc_attr( lionchat_codigo_do_formulario( $f['nome'] ) ) . '"' . ( call_user_func( $marcado, $f['nome'] ) ? ' checked' : '' ) . '><span aria-hidden="true"></span>'
                . '<b>' . esc_html( $f['titulo'] ) . '</b></label><small>' . esc_html( $f['construtor'] ) . '</small></li>';
        }
        echo '</ul>';
    }
    echo '<p class="lc-ajuda">Formulário feito direto em HTML aparece aqui depois que alguém o envia pela primeira vez.</p>';
    if ( $lista ) echo '<button type="submit" class="lc-botao lc-principal">Salvar formulários</button> ';
    if ( lionchat_ligados() && lionchat_conexao() ) echo '<button type="submit" name="apresentar" value="1" class="lc-botao lc-secundario">Mostrar os formulários no painel</button> ';
    echo '</form>';
    if ( lionchat_ligados() && lionchat_conexao() ) {
        echo '<div class="lc-passo"><p><strong>Próximo passo:</strong> no painel do LionChat, escolha a automação ou o fluxo que cada formulário dispara. Enquanto não escolher, o lead vira contato no LionChat, mas nada é disparado. Antes do primeiro lead, o histórico de lá mostra um registro por formulário recusado por falta de telefone: é a apresentação dos formulários, e é o esperado.</p>'
            . '<a class="lc-botao lc-principal" target="_blank" rel="noopener noreferrer" href="' . esc_url( lionchat_url_do_painel() ) . '">Escolher o que cada formulário dispara</a></div>';
    }
    echo '</div>';
}

// ============================================================
// LIONTRACK
// ============================================================
function lionchat_cartao_liontrack() {
    $c = lionchat_conexao();
    if ( empty( $c['liontrack'] ) ) return;
    $ligado = get_option( 'lionchat_liontrack' ) === '1';
    lionchat_cartao( 'LionTrack', 'Mostra no LionChat as páginas que o visitante viu, de onde ele veio e se está no site agora. ' . ( $ligado ? 'Está ligado.' : 'Está desligado.' ) );
    lionchat_botao( 'lionchat_liontrack', $ligado ? 'Desligar' : 'Ligar', $ligado ? 'secundario' : 'principal', '', [ 'ligar' => $ligado ? '0' : '1' ] );
    echo '</div>';
}

// ============================================================
// ENTREGA
// ============================================================
function lionchat_cartao_entrega() {
    lionchat_cartao( 'Entrega dos leads', 'O site guarda cada lead até o LionChat confirmar que recebeu. Aqui aparecem só o formulário, a hora e o resultado.' );
    $leads    = lionchat_leads();
    $falhados = array_filter( $leads, function( $l ) { return $l['estado'] === 'falhou'; } );
    $espera   = count( $leads ) - count( $falhados );
    if ( $espera ) echo '<p class="lc-atencao">' . (int) $espera . ' lead(s) esperando para sair. O site tenta sozinho.</p>';
    if ( $falhados ) {
        echo '<p class="lc-atencao">' . count( $falhados ) . ' lead(s) não foram entregues. Último motivo: ' . esc_html( end( $falhados )['motivo'] ) . '. Eles ficam guardados por 30 dias.</p>';
        lionchat_botao( 'lionchat_reenviar', 'Reenviar', 'principal' );
    }
    $linhas = array_slice( array_reverse( (array) get_option( 'lionchat_registro', [] ) ), 0, 30 );
    if ( ! $linhas ) echo '<p class="lc-vazio">Nenhum lead ainda.</p>';
    else {
        echo '<table class="widefat striped lc-registro"><thead><tr><th>Quando</th><th>Formulário</th><th>Resultado</th><th>Código no LionChat</th></tr></thead><tbody>';
        foreach ( $linhas as $l ) echo '<tr><td>' . esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', (int) $l['q'] ), 'd/m/Y H:i' ) ) . '</td><td>' . esc_html( $l['f'] ) . '</td><td>' . esc_html( $l['r'] ) . '</td><td>' . ( $l['e'] ? (int) $l['e'] : '—' ) . '</td></tr>';
        echo '</tbody></table>';
    }
    echo '</div>';
}

// ============================================================
// VINDO DA VERSÃO 3
// ============================================================
function lionchat_cartao_troca( $motor ) {
    if ( $motor === 'parado' ) {
        lionchat_cartao( 'Regras da versão 3 guardadas', 'Este site já usou a versão 3 do plugin. As regras dela estão paradas e nenhum lead está sendo enviado. Atualize a conexão abaixo, volte a usar as regras antigas por enquanto, ou apague tudo e comece do zero.' );
        lionchat_botao( 'lionchat_retomar_antigo', 'Voltar a usar as regras antigas por enquanto' );
        lionchat_botao( 'lionchat_descartar_antigo', 'Apagar a configuração antiga', 'perigo', 'Apagar as regras e a chave da versão 3 deste site?' );
    } else {
        lionchat_cartao( 'Atualizar conexão', 'As regras da versão 3 continuam funcionando como estão. A conexão nova não guarda a chave da sua conta no site, entrega o lead mesmo se o LionChat estiver fora do ar na hora, e o que cada formulário dispara passa a ser escolhido no painel. Faça os passos abaixo quando quiser: nada muda até você concluir.' );
    }
    echo '</div>';
}

function lionchat_cartao_concluir() {
    lionchat_cartao( 'Conferir e concluir', 'Salve os formulários acima, escolha no painel o que cada um dispara e só depois conclua.' );
    $regras = lionchat_regras_antigas();
    if ( $regras ) {
        echo '<table class="widefat striped"><thead><tr><th>Formulário</th><th>O que escolher no painel</th></tr></thead><tbody>';
        foreach ( $regras as $r ) echo '<tr><td>' . esc_html( $r['name'] ) . '</td><td>' . esc_html( lionchat_traduz_regra( $r ) ) . '</td></tr>';
        echo '</tbody></table>';
    }
    $respostas = lionchat_respostas_com_nome_antigo();
    $troca = 'Troque por {{contact.first_name}}, {{contact.email}}, {{contact.phone_number}} e {{conversation.custom_attribute.form_name}}.';
    if ( $respostas ) echo '<p class="lc-atencao">Estas respostas prontas usam {{nome}}, {{email}}, {{telefone}} ou {{formulario}}, que saem em branco no painel: ' . esc_html( implode( ', ', $respostas ) ) . '. ' . esc_html( $troca ) . '</p>';
    if ( $respostas === null ) echo '<p class="lc-atencao">Não foi possível ler as respostas prontas agora. Se alguma usa {{nome}}, {{email}}, {{telefone}} ou {{formulario}}, ela sai em branco no painel. ' . esc_html( $troca ) . '</p>';
    echo '<h4>O que muda</h4><ul class="lc-muda">'
        . '<li>Etiqueta: antes no contato e na conversa. Agora a automação coloca na conversa; no contato, use um fluxo.</li>'
        . '<li>Campos extras: antes viravam atributos do contato sozinhos. Agora entram os que você mapear no painel; todos ficam no histórico da integração e podem ser usados nos fluxos.</li>'
        . '<li>Relatório do lead numa segunda caixa: deixa de existir. O histórico da integração guarda cada lead.</li>'
        . '<li>Etiqueta nova: passa a ser criada no painel.</li></ul>';
    lionchat_botao( 'lionchat_concluir_troca', 'Concluir a troca', 'principal', 'Concluir? As regras da versão 3 param, a chave antiga é apagada deste site e os formulários ligados passam a enviar pela conexão nova.' );
    echo '</div>';
}
