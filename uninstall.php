<?php
// Desinstalar apaga tudo que o plugin guardou no site, inclusive a chave que a versão 3 usava.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

function lionchat_apaga_tudo() {
    global $wpdb;
    foreach ( [ 'lionchat_', 'lion_', '_transient_lionchat_', '_transient_timeout_lionchat_', '_transient_lion_', '_transient_timeout_lion_' ] as $prefixo ) {
        foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefixo ) . '%' ) ) as $nome ) {
            // "lion_" é curto: só as opções deste plugin
            if ( strpos( $nome, 'lion_' ) === 0 && ! in_array( $nome, [ 'lion_url', 'lion_acc', 'lion_token', 'lion_inbox', 'lion_outbox', 'lion_custom_rules', 'lion_detected_forms', 'lion_debug_logs', 'lion_log_limpo', 'lion_tls_ok', 'lion_tls_error', 'lion_liontrack_enabled', 'lion_webhook_integration_id', 'lion_webhook_token', 'lion_webhook_url' ], true ) ) continue;
            delete_option( $nome );
        }
    }
    wp_clear_scheduled_hook( 'lionchat_fila' );
}

// Anotação do atualizador
delete_site_option( 'external_updates-lionchat-lead-integrator' );

if ( is_multisite() ) {
    foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $site ) {
        switch_to_blog( $site );
        lionchat_apaga_tudo();
        restore_current_blog();
    }
} else {
    lionchat_apaga_tudo();
}
