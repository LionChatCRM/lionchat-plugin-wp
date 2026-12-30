<?php
// Conexão do site com o LionChat, por botão. Nenhuma chave da conta fica no site: só a permissão de enviar leads, criptografada.
if ( ! defined( 'ABSPATH' ) ) exit;

const LIONCHAT_ENDERECO_PADRAO = 'https://app.lionchat.com.br';

// ============================================================
// ENDEREÇOS
// ============================================================
/** Aproveita só o domínio do que foi colado (pode ser um link inteiro do painel). Vazio = não serve. */
function lionchat_limpa_endereco( $texto ) {
    $texto = trim( (string) $texto );
    if ( $texto === '' ) return '';
    if ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $texto ) ) $texto = 'https://' . $texto;
    $partes = wp_parse_url( $texto );
    $host   = strtolower( $partes['host'] ?? '' );
    if ( isset( $partes['user'] ) || ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $host ) ) return '';
    return 'https://' . $host . ( empty( $partes['port'] ) || (int) $partes['port'] === 443 ? '' : ':' . (int) $partes['port'] );
}

function lionchat_endereco_sugerido() {
    $conexao = lionchat_conexao();
    return $conexao['base'] ?? ( lionchat_limpa_endereco( get_option( 'lion_url' ) ) ?: LIONCHAT_ENDERECO_PADRAO );
}

/** Para onde o LionChat devolve a pessoa. Vazio = este site não consegue receber a volta. */
function lionchat_endereco_de_volta() {
    $url = admin_url( 'admin.php?page=lion_lead_conf', 'https' );
    if ( ! preg_match( '#^https?://([^/?\#]+)(/[^?\#]*)\?page=lion_lead_conf$#i', $url, $m ) ) return '';
    $host = strtolower( $m[1] );
    if ( preg_match( '/^localhost(:\d+)?$/', $host ) ) return "http://$host{$m[2]}?page=lion_lead_conf";
    $url = "https://$host{$m[2]}?page=lion_lead_conf";
    return preg_match( '#^https://(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})(?::[1-9]\d{1,4})?(?:/[A-Za-z0-9_~-][A-Za-z0-9._~-]*){0,5}/wp-admin/admin\.php\?page=lion_lead_conf$#D', $url ) ? $url : '';
}

// ============================================================
// GUARDAR: criptografado com uma chave que sai das frases do wp-config.php e não fica no banco
// ============================================================
function lionchat_chave() {
    return hash( 'sha256', 'lionchat-conexao-1|' . wp_salt( 'auth' ), true );
}

function lionchat_fecha( $texto ) {
    $nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    return base64_encode( $nonce . sodium_crypto_secretbox( $texto, $nonce, lionchat_chave() ) );
}

function lionchat_abre( $guardado ) {
    $bruto = base64_decode( (string) $guardado, true );
    if ( $bruto === false || strlen( $bruto ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) return '';
    $aberto = sodium_crypto_secretbox_open( substr( $bruto, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $bruto, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), lionchat_chave() );
    return $aberto === false ? '' : $aberto;
}

/** As frases secretas estão no wp-config.php? Sem elas, o WordPress as guarda no próprio banco. */
function lionchat_frases_no_arquivo() {
    foreach ( [ 'AUTH_KEY', 'AUTH_SALT' ] as $nome ) {
        if ( ! defined( $nome ) || ! constant( $nome ) || constant( $nome ) === 'put your unique phrase here' ) return false;
    }
    return true;
}

function lionchat_conexao() {
    $c = get_option( 'lionchat_conexao' );
    return is_array( $c ) && ! empty( $c['permissao'] ) && ! empty( $c['base'] ) ? $c : null;
}

function lionchat_permissao() {
    $c = lionchat_conexao();
    return $c ? lionchat_abre( $c['permissao'] ) : '';
}

/** sem = nunca conectou; fechada = as frases do wp-config.php mudaram; ok = pronta para enviar. */
function lionchat_estado() {
    if ( ! lionchat_conexao() ) return 'sem';
    return lionchat_permissao() === '' ? 'fechada' : 'ok';
}

// ============================================================
// IDA: abre a tela de permissão do LionChat
// ============================================================
add_action( 'admin_post_lionchat_conectar', function() {
    lionchat_confere_acao( 'lionchat_conectar' );
    $base  = lionchat_limpa_endereco( wp_unslash( $_POST['endereco'] ?? '' ) );
    $volta = lionchat_endereco_de_volta();
    if ( $base === '' ) {
        lionchat_avisa( 'Esse endereço do LionChat não é válido. Copie o endereço que aparece no navegador quando você abre o painel.', 'error' );
        lionchat_volta_para_a_tela();
    }
    if ( $volta === '' ) {
        lionchat_avisa( 'Este site usa um endereço de administração diferente do padrão do WordPress (/wp-admin), e a conexão não consegue voltar para ele. Desligue o plugin que muda esse endereço, conecte e ligue de novo.', 'error' );
        lionchat_volta_para_a_tela();
    }
    // Site atrás de um intermediário (Cloudflare, por exemplo) pode não saber que o endereço é https
    $seguro = is_ssl() || stripos( (string) ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' ), 'https' ) === 0 || strpos( (string) site_url(), 'https://' ) === 0;
    if ( strpos( $volta, 'https://' ) === 0 && ! $seguro ) {
        lionchat_avisa( 'Para conectar, abra o painel do WordPress com https:// no começo do endereço. Se o seu site ainda não tem o cadeado, peça à hospedagem.', 'error' );
        lionchat_volta_para_a_tela();
    }
    $pedido = [ 'estado' => bin2hex( random_bytes( 32 ) ), 'verificador' => bin2hex( random_bytes( 32 ) ), 'base' => $base, 'volta' => $volta ];
    set_transient( 'lionchat_pedido_' . get_current_user_id(), $pedido, 10 * MINUTE_IN_SECONDS );
    $desafio = rtrim( strtr( base64_encode( hash( 'sha256', $pedido['verificador'], true ) ), '+/', '-_' ), '=' );
    wp_redirect( $base . '/oauth/authorize-wordpress?' . http_build_query( [ 'return_to' => $volta, 'state' => $pedido['estado'], 'code_challenge' => $desafio ], '', '&' ) );
    exit;
});

// ============================================================
// VOLTA: só vale para quem começou o pedido neste navegador, uma vez
// ============================================================
add_action( 'admin_init', function() {
    if ( ( $_GET['page'] ?? '' ) !== 'lion_lead_conf' || ! isset( $_GET['lion_state'] ) ) return;
    if ( ! current_user_can( 'manage_options' ) ) return;
    $pedido = get_transient( 'lionchat_pedido_' . get_current_user_id() );
    delete_transient( 'lionchat_pedido_' . get_current_user_id() );
    $estado = is_string( $_GET['lion_state'] ) ? $_GET['lion_state'] : '';
    if ( ! is_array( $pedido ) || ! hash_equals( $pedido['estado'], $estado ) ) {
        lionchat_avisa( 'Este pedido de conexão não foi começado aqui ou já venceu. Clique em "Conectar com o LionChat" e confirme em até 10 minutos.', 'error' );
    } elseif ( ! is_string( $_GET['lion_code'] ?? null ) ) {
        lionchat_avisa( 'A conexão foi cancelada. Nada mudou no site.', 'warning' );
    } else {
        lionchat_conclui_conexao( $pedido, wp_unslash( $_GET['lion_code'] ) );
    }
    lionchat_volta_para_a_tela();
});

function lionchat_conclui_conexao( $pedido, $codigo ) {
    $resposta = wp_safe_remote_post( $pedido['base'] . '/oauth/wordpress/token', [
        'timeout' => 15, 'redirection' => 0, 'headers' => [ 'Content-Type' => 'application/json' ],
        'body' => wp_json_encode( [ 'code' => $codigo, 'code_verifier' => $pedido['verificador'], 'return_to' => $pedido['volta'] ] ),
    ] );
    $dados = is_wp_error( $resposta ) ? null : json_decode( wp_remote_retrieve_body( $resposta ), true );
    if ( (int) wp_remote_retrieve_response_code( $resposta ) !== 200 || ! is_array( $dados ) || ! preg_match( '/^[0-9a-f]{64}$/D', (string) ( $dados['token'] ?? '' ) ) ) {
        lionchat_avisa( 'O LionChat não confirmou a conexão. Tente de novo; se continuar, peça à hospedagem para liberar a saída do site para ' . $pedido['base'] . '.', 'error' );
        return false;
    }
    update_option( 'lionchat_conexao', [
        'base' => $pedido['base'], 'permissao' => lionchat_fecha( $dados['token'] ), 'conta' => (int) ( $dados['account_id'] ?? 0 ),
        'conta_nome' => sanitize_text_field( $dados['account_name'] ?? '' ), 'por' => sanitize_text_field( $dados['connected_by'] ?? '' ), 'quando' => time(),
        'liontrack' => preg_match( '/^[A-Za-z0-9_-]{8,128}$/D', (string) ( $dados['liontrack_token'] ?? '' ) ) ? $dados['liontrack_token'] : '',
    ], false );
    delete_option( 'lionchat_pausa' );
    lionchat_atualiza_site();
    lionchat_adianta_fila();
    // Conexão nova com formulários já ligados: o painel ainda não os conhece
    $ligados = lionchat_ligados();
    if ( ! $ligados ) $texto = 'Site conectado ao LionChat. Agora ligue os formulários que devem enviar leads.';
    elseif ( empty( $dados['new_connection'] ) ) $texto = 'Site conectado ao LionChat. O que cada formulário dispara continua como estava no painel.';
    elseif ( lionchat_apresenta( $ligados ) ) $texto = 'Site conectado ao LionChat. Clique em "Mostrar os formulários no painel" daqui a pouco e escolha lá o que cada um dispara.';
    else $texto = 'Site conectado ao LionChat. Os formulários ligados já aparecem no painel: escolha o que cada um dispara.';
    lionchat_avisa( $texto );
    return true;
}

add_action( 'admin_post_lionchat_desconectar', function() {
    lionchat_confere_acao( 'lionchat_desconectar' );
    delete_option( 'lionchat_conexao' );
    delete_option( 'lionchat_pausa' );
    // A pergunta do botão avisa quantos são. Guardados, sairiam depois para outra conta, se alguém conectasse outra
    foreach ( array_keys( lionchat_leads() ) as $guardado ) delete_option( $guardado );
    lionchat_agenda();
    lionchat_atualiza_site();
    lionchat_avisa( 'Site desconectado. Para apagar também do outro lado, exclua a linha deste site no painel do LionChat, em Webhook Universal.' );
    lionchat_volta_para_a_tela();
});
