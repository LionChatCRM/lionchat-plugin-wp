<?php
// Site que vem da versão 3: conectar, conferir os formulários, ver o que muda e só então trocar de motor.
if ( ! defined( 'ABSPATH' ) ) exit;

/** O que escolher no painel do LionChat para a regra continuar fazendo a mesma coisa */
function lionchat_traduz_regra( $regra ) {
    $id = function( $chave ) use ( $regra ) { return (int) ( $regra[ $chave ] ?? 0 ); };
    switch ( $regra['action_type'] ?? 'canned' ) {
        case 'flow':       $texto = 'Escolha o fluxo nº ' . $id( 'flow_id' ) . '.'; break;
        case 'automation': $texto = 'Escolha a automação nº ' . $id( 'automation_id' ) . '.'; break;
        case 'template':   $texto = 'Escolha uma automação com a ação de enviar o modelo do WhatsApp "' . sanitize_text_field( $regra['template_name'] ?? '' ) . '", ou um fluxo.'; break;
        default:           $texto = $id( 'canned_id' ) ? 'Escolha uma automação que envia a mensagem da resposta pronta nº ' . $id( 'canned_id' ) . ', ou um fluxo.' : 'Esta regra não enviava mensagem. Escolha uma automação ou um fluxo só se quiser disparar algo.';
    }
    $etiquetas = trim( sanitize_text_field( $regra['tag'] ?? '' ) );
    return $texto . ( $etiquetas === '' ? '' : ' Coloque nela a ação de adicionar a etiqueta: ' . $etiquetas . '.' );
}

/**
 * Respostas prontas usadas nas regras com {{nome}} e parecidos: no painel esses nomes saem em branco.
 * Só leitura, com a chave que a versão 3 ainda guarda. null = não deu para conferir.
 */
function lionchat_respostas_com_nome_antigo() {
    $usadas = array_filter( array_map( function( $r ) { return ( $r['action_type'] ?? 'canned' ) === 'canned' ? (int) ( $r['canned_id'] ?? 0 ) : 0; }, lionchat_regras_antigas() ) );
    if ( ! $usadas ) return [];
    $guardado = get_transient( 'lionchat_respostas_antigas' );
    if ( is_array( $guardado ) ) return $guardado;
    $base = lionchat_limpa_endereco( get_option( 'lion_url' ) );
    if ( $base === '' || ! get_option( 'lion_token' ) ) return null;
    $resposta = wp_safe_remote_get( $base . '/api/v1/accounts/' . (int) get_option( 'lion_acc' ) . '/canned_responses', [ 'timeout' => 6, 'redirection' => 0, 'headers' => [ 'api_access_token' => (string) get_option( 'lion_token' ) ] ] );
    $lista = is_wp_error( $resposta ) || (int) wp_remote_retrieve_response_code( $resposta ) !== 200 ? null : json_decode( wp_remote_retrieve_body( $resposta ), true );
    if ( ! is_array( $lista ) ) return null;
    $achadas = [];
    foreach ( $lista as $r ) {
        if ( ! in_array( (int) ( $r['id'] ?? 0 ), $usadas, true ) ) continue;
        if ( preg_match( '/\{\{?\s*(nome|name|e-?mail|telefone|phone|whatsapp|formulario|form)\s*\}?\}/i', wp_json_encode( [ $r['content'] ?? '', $r['blocks'] ?? '' ], JSON_UNESCAPED_UNICODE ) ) ) $achadas[] = sanitize_text_field( $r['short_code'] ?? '' );
    }
    set_transient( 'lionchat_respostas_antigas', $achadas, 10 * MINUTE_IN_SECONDS );
    return $achadas;
}

add_action( 'admin_post_lionchat_concluir_troca', function() {
    lionchat_confere_acao( 'lionchat_concluir_troca' );
    if ( lionchat_motor() === 'novo' || lionchat_estado() !== 'ok' ) {
        lionchat_avisa( 'Conecte o site ao LionChat antes de concluir.', 'error' );
        lionchat_volta_para_a_tela();
    }
    // Sem nenhum formulário ligado, concluir pararia todos os leads do site
    if ( ! lionchat_ligados() ) {
        lionchat_avisa( 'Ligue pelo menos um formulário antes de concluir.', 'error' );
        lionchat_volta_para_a_tela();
    }
    // O que continua valendo passa para o lugar novo: LionTrack ligado e os formulários de HTML já conhecidos
    if ( get_option( 'lion_liontrack_enabled' ) === '1' ) update_option( 'lionchat_liontrack', '1' );
    foreach ( array_merge( (array) get_option( 'lion_detected_forms', [] ), lionchat_ligados() ) as $nome ) {
        if ( is_string( $nome ) && strpos( $nome, 'HTMLCustom: ' ) === 0 ) lionchat_descobre( $nome );
    }
    update_option( 'lionchat_motor', 'novo' );
    foreach ( [ 'lion_token', 'lion_acc', 'lion_custom_rules', 'lion_inbox', 'lion_outbox', 'lion_webhook_integration_id', 'lion_webhook_token', 'lion_webhook_url', 'lion_liontrack_enabled', 'lion_detected_forms', 'lion_debug_logs', 'lion_log_limpo', 'lion_tls_ok', 'lion_tls_error', 'lion_url' ] as $opcao ) delete_option( $opcao );
    foreach ( [ 'lion_liontrack_token', 'lion_liontrack_available', 'lion_tls_wait', 'lion_webhook_creating', 'lionchat_respostas_antigas' ] as $t ) delete_transient( $t );
    lionchat_atualiza_site();
    lionchat_avisa( 'Pronto: os formulários ligados já enviam pela conexão nova e a chave antiga foi apagada deste site. Se o site usa cache de páginas, limpe o cache agora. Troque no LionChat a chave de API que era usada aqui; se outro sistema usa a mesma chave, troque lá também. Exclua no painel, em Webhook Universal, a linha antiga deste site.' );
    lionchat_volta_para_a_tela();
});

add_action( 'admin_post_lionchat_retomar_antigo', function() {
    lionchat_confere_acao( 'lionchat_retomar_antigo' );
    if ( lionchat_motor() === 'parado' && get_option( 'lion_token' ) ) {
        update_option( 'lionchat_motor', 'antigo' );
        lionchat_avisa( 'As regras da versão 3 voltaram a funcionar. Atualize a conexão quando puder.' );
    }
    lionchat_volta_para_a_tela();
});

add_action( 'admin_post_lionchat_descartar_antigo', function() {
    lionchat_confere_acao( 'lionchat_descartar_antigo' );
    if ( lionchat_motor() === 'parado' ) {
        update_option( 'lionchat_motor', 'novo' );
        foreach ( [ 'lion_token', 'lion_acc', 'lion_custom_rules', 'lion_inbox', 'lion_outbox', 'lion_webhook_integration_id', 'lion_webhook_token', 'lion_webhook_url', 'lion_debug_logs' ] as $opcao ) delete_option( $opcao );
        lionchat_atualiza_site();
        lionchat_avisa( 'A configuração antiga foi apagada deste site.' );
    }
    lionchat_volta_para_a_tela();
});

add_action( 'admin_notices', function() {
    if ( ! current_user_can( 'manage_options' ) || lionchat_motor() !== 'parado' ) return;
    echo '<div class="notice notice-warning"><p><strong>LionChat:</strong> este site tem regras da versão 3 guardadas, e elas estão paradas: nenhum lead está sendo enviado. <a href="' . esc_url( lionchat_url_da_tela() ) . '">Escolher o que fazer</a></p></div>';
});
