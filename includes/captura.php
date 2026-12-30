<?php
// O que o plugin põe nas páginas do site: origem da visita (UTMs), LionTrack e captura dos formulários de HTML comum.
if ( ! defined( 'ABSPATH' ) ) exit;

const LIONCHAT_CAMPANHA = [
    'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'ttclid',
    'ctwa_clid', 'ctwa_source_id', 'ctwa_source_url', 'ctwa_source_type', 'referrer', 'landing_page', 'device_type',
];

/**
 * O resumo que as páginas precisam, numa opção pequena que o WordPress já carrega sozinho. Refeito a cada mudança na tela:
 * nenhuma página do site espera pelo LionChat.
 */
function lionchat_atualiza_site() {
    $conexao = lionchat_conexao();
    if ( ! $conexao ) {
        delete_option( 'lionchat_site' );
        return;
    }
    $html = $seletores = [];
    foreach ( lionchat_formularios() as $f ) {
        if ( ! lionchat_ligado( $f['nome'] ) ) continue;
        if ( strpos( $f['nome'], 'HTMLCustom: ' ) === 0 ) $html[] = $f['nome'];
        elseif ( $f['seletor'] !== '' ) $seletores[] = $f['seletor'];
    }
    $liontrack = get_option( 'lionchat_liontrack' ) === '1' ? $conexao['liontrack'] : '';
    update_option( 'lionchat_site', [ 'base' => $conexao['base'], 'liontrack' => $liontrack, 'html' => $html, 'seletores' => $seletores ], true );
}

if ( lionchat_motor() === 'novo' ) {
    add_action( 'wp_enqueue_scripts', function() {
        $site = get_option( 'lionchat_site' );
        if ( ! is_array( $site ) ) return;
        wp_enqueue_script( 'lionchat-captura', plugins_url( 'assets/capture.js', LIONCHAT_ARQUIVO ), [], LION_VERSION, false );
        wp_add_inline_script( 'lionchat-captura', 'window.lionchatCaptura=' . wp_json_encode( [
            'url' => admin_url( 'admin-ajax.php' ), 'html' => $site['html'], 'seletores' => $site['seletores'], 'campanha' => LIONCHAT_CAMPANHA,
        ], JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
    } );

    add_action( 'wp_head', function() {
        $site = get_option( 'lionchat_site' );
        if ( empty( $site['liontrack'] ) ) return;
        echo '<script async src="' . esc_url( $site['base'] . '/liontrack.js?token=' . $site['liontrack'] ) . '"></script>' . "\n";
    } );

    foreach ( [ 'wp_ajax_', 'wp_ajax_nopriv_' ] as $quem ) {
        add_action( $quem . 'lionchat_captura', 'lionchat_captura_publica' );
        add_action( $quem . 'lionchat_descoberta', 'lionchat_descoberta_publica' );
        // Página que ficou no cache do site com o código da versão 3 continua enviando por este nome
        add_action( $quem . 'lion_universal_form', 'lionchat_captura_da_versao_3' );
    }
}

add_action( 'admin_post_lionchat_liontrack', function() {
    lionchat_confere_acao( 'lionchat_liontrack' );
    $ligar = ( $_POST['ligar'] ?? '' ) === '1';
    update_option( 'lionchat_liontrack', $ligar ? '1' : '0' );
    lionchat_atualiza_site();
    lionchat_avisa( $ligar ? 'LionTrack ligado. Se o site usa cache de páginas, limpe o cache.' : 'LionTrack desligado.' );
    lionchat_volta_para_a_tela();
});

// ============================================================
// ORIGEM DA VISITA (cookie de 30 dias escrito pelo assets/capture.js)
// ============================================================
function lionchat_limpa_campanha( $dados ) {
    $limpo = [];
    foreach ( LIONCHAT_CAMPANHA as $chave ) {
        $valor = is_array( $dados ) ? ( $dados[ $chave ] ?? '' ) : '';
        if ( is_scalar( $valor ) && (string) $valor !== '' ) $limpo[ $chave ] = lionchat_corta( sanitize_text_field( (string) $valor ), 500 );
    }
    return $limpo;
}

function lionchat_campanha() {
    return lionchat_limpa_campanha( json_decode( wp_unslash( (string) ( $_COOKIE['lion_utm'] ?? '' ) ), true ) );
}

/** Página onde o formulário foi enviado, sem o que vem depois do "?" */
function lionchat_pagina( $url = null ) {
    $url = $url === null ? ( $_SERVER['HTTP_REFERER'] ?? '' ) : $url;
    if ( ! is_string( $url ) || ! preg_match( '#^https?://#i', $url ) ) return '';
    return lionchat_corta( esc_url_raw( strtok( $url, '?#' ) ), 500 );
}

// ============================================================
// PORTAS PÚBLICAS: qualquer um na internet consegue chamar. Por isso o limite, e só formulário ligado entra.
// ============================================================
const LIONCHAT_POR_MINUTO = 30; // metade do que o LionChat aceita
const LIONCHAT_POR_ENDERECO = 20;

function lionchat_passou_do_limite( $contador, $teto ) {
    $chave  = "lionchat_ritmo_{$contador}_" . (int) floor( time() / 60 );
    $feitos = (int) get_transient( $chave );
    if ( $feitos >= $teto ) return true;
    set_transient( $chave, $feitos + 1, 2 * MINUTE_IN_SECONDS );
    return false;
}

function lionchat_quem_chama() {
    return substr( md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ), 0, 12 );
}

function lionchat_nome_html() {
    $nome = $_POST['formulario'] ?? '';
    $nome = is_string( $nome ) ? lionchat_corta( sanitize_text_field( wp_unslash( $nome ) ), 80 ) : '';
    return $nome === '' ? '' : 'HTMLCustom: ' . $nome;
}

/** O que as duas portas de lead têm em comum. O endereço é conferido primeiro: um só não pode gastar o limite do site inteiro. */
function lionchat_abre_porta( $nome ) {
    if ( $nome === '' || ! lionchat_ligado( $nome ) ) wp_send_json_error( 'formulario_desligado', 403 );
    if ( lionchat_passou_do_limite( 'ip' . lionchat_quem_chama(), LIONCHAT_POR_ENDERECO ) ) wp_send_json_error( 'muitos_envios', 429 );
}

/** Site com muitos envios no minuto: o lead é guardado e sai pela fila. */
function lionchat_muito_movimento() {
    return lionchat_passou_do_limite( 'site', LIONCHAT_POR_MINUTO );
}

function lionchat_captura_publica() {
    $nome = lionchat_nome_html();
    lionchat_abre_porta( $nome );
    $texto = is_string( $_POST['dados'] ?? null ) ? wp_unslash( $_POST['dados'] ) : '';
    if ( strlen( $texto ) > 64 * 1024 ) wp_send_json_error( 'pacote_grande', 413 );
    $dados = json_decode( $texto, true );
    if ( ! is_array( $dados ) || ! is_array( $dados['campos'] ?? null ) ) wp_send_json_error( 'pacote_invalido', 400 );
    $campos = [];
    foreach ( array_slice( $dados['campos'], 0, 100 ) as $c ) {
        if ( ! is_array( $c ) || ! is_scalar( $c['v'] ?? null ) ) continue;
        $campos[] = lionchat_campo( lionchat_corta( sanitize_text_field( is_scalar( $c['r'] ?? null ) ? $c['r'] : '' ), 150 ), sanitize_key( is_scalar( $c['t'] ?? null ) ? $c['t'] : '' ), (string) $c['v'], lionchat_corta( sanitize_text_field( is_scalar( $c['n'] ?? null ) ? $c['n'] : '' ), 150 ) );
    }
    // O navegador manda a origem da visita junto: a chamada vai sem cookies
    lionchat_lead( $nome, 'html', $campos, true, [ 'campanha' => lionchat_limpa_campanha( $dados['campanha'] ?? [] ), 'pagina' => lionchat_pagina( $dados['pagina'] ?? '' ), 'so_guarda' => lionchat_muito_movimento() ] );
    wp_send_json_success();
}

function lionchat_captura_da_versao_3() {
    $_POST['formulario'] = $_POST['form_name'] ?? '';
    $nome = lionchat_nome_html();
    lionchat_abre_porta( $nome );
    $quantos = $tamanho = 0;
    $campos  = [];
    foreach ( is_array( $_POST['fields'] ?? null ) ? wp_unslash( $_POST['fields'] ) : [] as $rotulo => $valor ) {
        if ( is_array( $valor ) ) $valor = implode( ', ', array_filter( $valor, 'is_scalar' ) );
        $tamanho += strlen( (string) $valor );
        if ( ++$quantos > 50 || $tamanho > 64 * 1024 ) break;
        $campos[] = lionchat_campo( lionchat_corta( sanitize_text_field( (string) $rotulo ), 150 ), '', $valor );
    }
    lionchat_lead( $nome, 'html', $campos, true, [ 'so_guarda' => lionchat_muito_movimento() ] );
    wp_send_json_success();
}

/** Formulário novo no site: chega só o nome, sem nenhum campo preenchido. */
function lionchat_descoberta_publica() {
    $nome = lionchat_nome_html();
    if ( $nome === '' ) wp_send_json_error( 'sem_nome', 400 );
    // Contagem separada da dos leads
    if ( lionchat_passou_do_limite( 'dip' . lionchat_quem_chama(), LIONCHAT_POR_ENDERECO ) || lionchat_passou_do_limite( 'dsite', LIONCHAT_POR_MINUTO ) ) wp_send_json_error( 'muitos_envios', 429 );
    lionchat_descobre( $nome );
    wp_send_json_success();
}
