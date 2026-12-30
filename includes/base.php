<?php
// Peças usadas pelo plugin inteiro: qual motor roda, avisos na tela e registro.
if ( ! defined( 'ABSPATH' ) ) exit;

// ============================================================
// LOGO SVG (inline, usado no menu e header)
// ============================================================
function lion_get_logo_svg( $fill = '#f2a900' ) {
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 600" width="20" height="20"><path d="M350.801,451.955l-76.331,43.726c-1.316,0.754-2.934,0.75-4.246-0.011c-1.312-0.761-2.12-2.162-2.12-3.679l0-18.141c0-10.475-5.776-20.096-15.021-25.02l-115.149-61.337c-11.094-5.909-18.025-17.455-18.025-30.025l0-134.738c0-12.154 6.484-23.384 17.009-29.461l87.432-50.479l0,176.177c0,12.525 10.154,22.679 22.679,22.679l92.432,0c6.263,0 11.339,5.077 11.339,11.339l0,98.97Zm-93.308-328.3l26.572-15.341c9.943-5.74 22.11-6.079 32.357-0.899l144.999,73.299c11.451,5.789 18.671,17.528 18.671,30.36l0,147.1c0,12.195-6.527,23.457-17.109,29.518l-79.038,45.277l0-101.272c0-12.525-10.154-22.679-22.679-22.679l-92.432,0c-6.263,0-11.339-5.077-11.339-11.339l0-174.023Z" style="fill:' . esc_attr( $fill ) . '"/></svg>';
}

function lion_get_menu_icon() {
    return 'data:image/svg+xml;base64,' . base64_encode( lion_get_logo_svg( '#a7aaad' ) );
}

// ============================================================
// QUAL MOTOR RODA: uma marca só decide, para o lead nunca sair em dobro
//   antigo = site que atualizou da versão 3 e ainda não atualizou a conexão (includes/motor-antigo.php)
//   parado = regras da versão 3 guardadas de uma instalação anterior: esperam um clique
//   novo   = todo o resto
// ============================================================
function lionchat_motor() {
    $marca = get_option( 'lionchat_motor' );
    if ( in_array( $marca, [ 'antigo', 'parado', 'novo' ], true ) ) return $marca;
    return get_option( 'lion_token' ) ? 'antigo' : 'novo';
}

function lionchat_servidor_antigo() {
    return version_compare( PHP_VERSION, '7.4', '<' ) || version_compare( get_bloginfo( 'version' ), '5.2', '<' );
}

// Atualizar o plugin não passa por aqui; ativar passa. Regras de uma instalação que tinha sido removida não voltam sozinhas.
function lionchat_ao_ativar( $rede = false ) {
    if ( $rede && is_multisite() ) {
        foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $site ) {
            switch_to_blog( $site );
            lionchat_ao_ativar();
            restore_current_blog();
        }
        return;
    }
    if ( ! get_option( 'lionchat_motor' ) ) update_option( 'lionchat_motor', get_option( 'lion_token' ) ? 'parado' : 'novo' );
    if ( function_exists( 'lionchat_agenda' ) ) lionchat_agenda();
}

function lionchat_ao_desativar() {
    wp_clear_scheduled_hook( 'lionchat_fila' );
}

/** Regras da versão 3 ainda guardadas neste site */
function lionchat_regras_antigas() {
    $regras = get_option( 'lion_custom_rules', [] );
    return array_values( array_filter( is_array( $regras ) ? $regras : [], function( $r ) { return is_array( $r ) && trim( (string) ( $r['name'] ?? '' ) ) !== ''; } ) );
}

function lionchat_nomes_com_regra() {
    return array_map( function( $r ) { return trim( $r['name'] ); }, lionchat_regras_antigas() );
}

// Fixa a marca na primeira página aberta depois da atualização
add_action( 'init', function() {
    if ( ! get_option( 'lionchat_motor' ) ) update_option( 'lionchat_motor', lionchat_motor() );
});

// ============================================================
// AVISO DE UMA VEZ SÓ (depois de um clique, na volta para a tela)
// ============================================================
function lionchat_avisa( $texto, $tipo = 'success' ) {
    set_transient( 'lionchat_aviso_' . get_current_user_id(), [ $tipo, $texto ], 5 * MINUTE_IN_SECONDS );
}

function lionchat_mostra_aviso() {
    $aviso = get_transient( 'lionchat_aviso_' . get_current_user_id() );
    if ( ! is_array( $aviso ) ) return;
    delete_transient( 'lionchat_aviso_' . get_current_user_id() );
    echo '<div class="notice notice-' . esc_attr( $aviso[0] ) . ' is-dismissible"><p>' . esc_html( $aviso[1] ) . '</p></div>';
}

function lionchat_url_da_tela() {
    return admin_url( 'admin.php?page=lion_lead_conf' );
}

function lionchat_volta_para_a_tela() {
    wp_safe_redirect( lionchat_url_da_tela() );
    exit;
}

// Porta de toda ação da tela: administrador do site + formulário aberto por ele
function lionchat_confere_acao( $acao ) {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Você não tem permissão para isso.', '', [ 'response' => 403 ] );
    check_admin_referer( $acao );
}

// ============================================================
// REGISTRO: formulário, hora, resultado e código do evento. Nunca dado de quem preencheu.
// ============================================================
function lionchat_registra( $formulario, $resultado, $evento = 0 ) {
    $linhas = get_option( 'lionchat_registro', [] );
    if ( ! is_array( $linhas ) ) $linhas = [];
    $linhas[] = [ 'q' => time(), 'f' => (string) $formulario, 'r' => (string) $resultado, 'e' => (int) $evento ];
    update_option( 'lionchat_registro', array_slice( $linhas, -100 ), false );
}
