<?php
// Entrega dos leads: cada um é guardado no site ANTES de sair e só é apagado quando o LionChat confirma que recebeu.
if ( ! defined( 'ABSPATH' ) ) exit;

const LIONCHAT_FILA_MAX = 500;
const LIONCHAT_FILA_MAX_PUBLICA = 100;
const LIONCHAT_TENTATIVAS = 12;
const LIONCHAT_GUARDA = 30 * 86400; // 30 dias, contados da chegada do lead

// ============================================================
// GUARDAR: um registro por lead, fora do que o WordPress carrega em toda página
// ============================================================
function lionchat_conta_fila( $prefixo = 'lionchat_lead_' ) {
    global $wpdb;
    return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefixo ) . '%' ) );
}

function lionchat_conta_nao_entregues() {
    global $wpdb;
    return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value LIKE %s", $wpdb->esc_like( 'lionchat_lead_' ) . '%', '%"estado":"falhou"%' ) );
}

/** Todos os leads guardados, do mais antigo para o mais novo. */
function lionchat_leads() {
    global $wpdb;
    $leads = [];
    $linhas = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'lionchat_lead_' ) . '%' ), ARRAY_A );
    foreach ( (array) $linhas as $linha ) {
        $lead = json_decode( $linha['option_value'], true );
        if ( is_array( $lead ) ) $leads[ $linha['option_name'] ] = $lead;
    }
    uasort( $leads, function( $a, $b ) { return $a['criado'] <=> $b['criado']; } );
    return $leads;
}

function lionchat_grava_lead( $nome, $lead ) {
    return update_option( $nome, wp_json_encode( $lead ), false );
}

/** Fila cheia: sai o não entregue mais antigo, para o lead novo caber. O que vem da página pública só tira outro da página pública. */
function lionchat_abre_espaco( $publico ) {
    global $wpdb;
    $nome = $wpdb->get_var( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value LIKE %s ORDER BY option_id LIMIT 1", $wpdb->esc_like( $publico ? 'lionchat_lead_p_' : 'lionchat_lead_' ) . '%', '%"estado":"falhou"%' ) );
    if ( ! $nome ) return false;
    delete_option( $nome );
    return true;
}

/** Devolve o nome do registro, ou '' quando a fila está cheia. */
function lionchat_guarda_lead( $corpo, $publico = false ) {
    if ( lionchat_conta_fila() >= LIONCHAT_FILA_MAX || ( $publico && lionchat_conta_fila( 'lionchat_lead_p_' ) >= LIONCHAT_FILA_MAX_PUBLICA ) ) {
        update_option( 'lionchat_fila_cheia', time(), false );
        if ( ! lionchat_abre_espaco( $publico ) ) {
            lionchat_registra( $corpo['form_name'], 'não guardado: a fila de espera está cheia' );
            return '';
        }
        lionchat_registra( $corpo['form_name'], 'fila cheia: o não entregue mais antigo foi apagado' );
    }
    $nome = 'lionchat_lead_' . ( $publico ? 'p_' : 's_' ) . $corpo['lionchat_submission_id'];
    // A primeira tentativa é feita agora mesmo; se este processo morrer, a rodada de segurança pega
    $lead = [ 'corpo' => $corpo, 'criado' => time(), 'tentativas' => 0, 'proxima' => time() + MINUTE_IN_SECONDS, 'estado' => 'fila', 'motivo' => '' ];
    if ( ! lionchat_grava_lead( $nome, $lead ) ) return '';
    lionchat_rodada_de_seguranca();
    return $nome;
}

/** Deixa uma rodada marcada ANTES de falar com o LionChat: processo encerrado no meio não pode deixar a fila sem próxima vez. */
function lionchat_rodada_de_seguranca() {
    if ( ! wp_next_scheduled( 'lionchat_fila' ) ) wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, 'lionchat_fila' );
}

// ============================================================
// ENTRADA ÚNICA de lead, para todos os formulários
// ============================================================
function lionchat_lead( $formulario, $construtor, $campos, $publico = false, $extra = [] ) {
    if ( ! lionchat_ligado( $formulario ) || ! lionchat_conexao() ) return '';
    $lido = lionchat_le_campos( $campos );
    // Pela página pública, só entra quem deixou contato. Dos outros formulários vai tudo: o painel mostra o que faltou.
    $sem_contato = $lido['phone'] === '' && $lido['email'] === '';
    if ( $sem_contato && ( $publico || ! $lido['fields'] ) ) return '';
    // Clique repetido, ou o visitante que tenta de novo porque o e-mail do site falhou: envio igual em tudo conta uma vez a cada 10 minutos
    $marca = 'lionchat_visto_' . substr( hash_hmac( 'sha256', wp_json_encode( [ $formulario, $lido ] ), lionchat_chave() ), 0, 32 );
    if ( get_transient( $marca ) ) return '';
    $corpo = array_merge( $extra['campanha'] ?? lionchat_campanha(), [
        'form_name' => $formulario, 'form_plugin' => $construtor,
        'name' => $lido['name'], 'email' => $lido['email'], 'phone' => $lido['phone'], 'fields' => (object) $lido['fields'],
        'page_url' => $extra['pagina'] ?? lionchat_pagina(), 'plugin_version' => LION_VERSION, 'lionchat_submission_id' => wp_generate_uuid4(),
    ] );
    $nome = lionchat_guarda_lead( $corpo, $publico );
    if ( $nome === '' ) return '';
    set_transient( $marca, 1, 10 * MINUTE_IN_SECONDS );
    // LionChat falhou agora há pouco, ou envios demais neste minuto: não faz o visitante esperar, a fila entrega em seguida
    if ( ! empty( $extra['so_guarda'] ) || get_transient( 'lionchat_fora' ) || get_option( 'lionchat_pausa' ) || lionchat_estado() !== 'ok' ) {
        lionchat_agenda();
        return $nome;
    }
    if ( lionchat_tenta( $nome ) === 'entregue' && lionchat_conta_fila() > 0 ) lionchat_roda_fila( 5, 3 );
    lionchat_agenda();
    return $nome;
}

// ============================================================
// ENVIO de um lead
// ============================================================
/** @return array [ resultado, evento, espera em segundos, motivo ] */
function lionchat_envia( $corpo ) {
    $conexao   = lionchat_conexao();
    $permissao = lionchat_permissao();
    if ( ! $conexao || $permissao === '' ) return [ 'fechada', 0, 0, 'conexão precisa ser refeita' ];
    $resposta = wp_safe_remote_post( $conexao['base'] . '/webhooks/custom/wordpress', [
        // Sem campo extra, "fields" vai como objeto vazio, e não como lista
        'timeout' => 5, 'redirection' => 0, 'body' => wp_json_encode( array_merge( $corpo, [ 'fields' => (object) ( $corpo['fields'] ?? [] ) ] ) ),
        'headers' => [ 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $permissao ],
    ] );
    if ( is_wp_error( $resposta ) ) return [ 'fora', 0, 0, 'sem resposta do LionChat' ];
    $codigo = (int) wp_remote_retrieve_response_code( $resposta );
    $dados  = json_decode( wp_remote_retrieve_body( $resposta ), true );
    $dados  = is_array( $dados ) ? $dados : [];
    if ( $codigo === 200 && ! empty( $dados['event_id'] ) && in_array( $dados['status'] ?? '', [ 'received', 'duplicate' ], true ) ) return [ 'entregue', (int) $dados['event_id'], 0, '' ];
    if ( $codigo === 404 && ( $dados['error'] ?? '' ) === 'invalid_token' ) return [ 'desconectado', 0, 0, 'site desconectado no LionChat' ];
    if ( $codigo === 400 || $codigo === 413 ) return [ 'recusado', 0, 0, "o LionChat recusou o pacote ($codigo)" ];
    $espera = in_array( $codigo, [ 409, 429, 503 ], true ) ? min( DAY_IN_SECONDS, max( 0, (int) wp_remote_retrieve_header( $resposta, 'retry-after' ) ) ) : 0;
    return [ $codigo >= 500 ? 'fora' : 'depois', 0, $espera, "o LionChat respondeu $codigo" ];
}

function lionchat_espera( $tentativas ) {
    $passos = [ 1 => MINUTE_IN_SECONDS, 2 => 5 * MINUTE_IN_SECONDS, 3 => 15 * MINUTE_IN_SECONDS, 4 => HOUR_IN_SECONDS ];
    return $passos[ $tentativas ] ?? 3 * HOUR_IN_SECONDS;
}

/** Tenta um lead guardado e anota o que aconteceu. Devolve o resultado. */
function lionchat_tenta( $nome ) {
    $lead = json_decode( (string) get_option( $nome ), true );
    if ( ! is_array( $lead ) || $lead['estado'] !== 'fila' ) return 'nada';
    list( $resultado, $evento, $espera, $motivo ) = lionchat_envia( $lead['corpo'] );
    $formulario = $lead['corpo']['form_name'];
    if ( $resultado === 'entregue' ) {
        delete_option( $nome );
        delete_transient( 'lionchat_fora' );
        delete_option( 'lionchat_pausa' );
        lionchat_registra( $formulario, 'entregue', $evento );
        return $resultado;
    }
    // Site desconectado e permissão que não abre não gastam as tentativas do lead
    if ( $resultado === 'desconectado' || $resultado === 'fechada' ) {
        if ( $resultado === 'desconectado' ) update_option( 'lionchat_pausa', time() + HOUR_IN_SECONDS );
        return $resultado;
    }
    // Pacote que o LionChat recusa não melhora com o tempo. O da página pública sai logo: não pode ocupar o lugar de um lead
    if ( $resultado === 'recusado' && strpos( $nome, 'lionchat_lead_p_' ) === 0 ) {
        delete_option( $nome );
        lionchat_registra( $formulario, 'não entregue: ' . $motivo );
        return $resultado;
    }
    $lead['tentativas']++;
    $lead['motivo'] = $motivo;
    if ( $resultado === 'fora' ) set_transient( 'lionchat_fora', 1, MINUTE_IN_SECONDS );
    if ( $resultado === 'recusado' || $lead['tentativas'] >= LIONCHAT_TENTATIVAS ) {
        $lead['estado']  = 'falhou';
        $lead['proxima'] = $lead['criado'] + LIONCHAT_GUARDA;
        lionchat_registra( $formulario, 'não entregue: ' . $motivo );
    } else {
        $lead['proxima'] = time() + max( $espera, lionchat_espera( $lead['tentativas'] ) );
        if ( $lead['tentativas'] === 1 ) lionchat_registra( $formulario, 'guardado para enviar de novo: ' . $motivo );
    }
    lionchat_grava_lead( $nome, $lead );
    return $resultado;
}

// ============================================================
// FILA
// ============================================================
add_action( 'lionchat_fila', 'lionchat_roda_fila' );

/** Um processo por vez. A trava vence sozinha; se duas rodadas se cruzarem, o LionChat reconhece o lead repetido. */
function lionchat_pega_trava() {
    global $wpdb;
    $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = 'lionchat_trava_fila' AND CAST(option_value AS UNSIGNED) < %d", time() ) );
    return (bool) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES ('lionchat_trava_fila', %s, 'no')", (string) ( time() + MINUTE_IN_SECONDS ) ) );
}

function lionchat_roda_fila( $limite = 50, $segundos = 20 ) {
    $limite = (int) $limite ?: 50;
    if ( lionchat_motor() !== 'novo' ) return 0;
    lionchat_rodada_de_seguranca();
    if ( ! lionchat_pega_trava() ) return 0;
    $inicio = microtime( true );
    $feitos = 0;
    try {
        $pausa = (int) get_option( 'lionchat_pausa' );
        foreach ( lionchat_leads() as $nome => $lead ) {
            if ( $lead['criado'] + LIONCHAT_GUARDA <= time() ) {
                delete_option( $nome );
                lionchat_registra( $lead['corpo']['form_name'], 'apagado: 30 dias sem conseguir entregar' );
                continue;
            }
            if ( $lead['estado'] !== 'fila' || ( $lead['proxima'] > time() && ! $pausa ) ) continue;
            if ( $pausa > time() ) continue;
            if ( $feitos >= $limite || microtime( true ) - $inicio > $segundos ) break;
            $resultado = lionchat_tenta( $nome );
            $feitos++;
            // Desconectado, permissão fechada ou LionChat fora: insistir com os outros só gastaria as tentativas deles
            if ( in_array( $resultado, [ 'desconectado', 'fechada', 'fora' ], true ) ) break;
            $pausa = 0;
        }
    } finally {
        delete_option( 'lionchat_trava_fila' );
        lionchat_agenda();
    }
    return $feitos;
}

/** Marca a próxima rodada para quando o primeiro lead vencer. */
function lionchat_agenda() {
    wp_clear_scheduled_hook( 'lionchat_fila' );
    if ( lionchat_motor() !== 'novo' ) return;
    $quando = null;
    foreach ( lionchat_leads() as $lead ) if ( $quando === null || $lead['proxima'] < $quando ) $quando = $lead['proxima'];
    if ( $quando === null ) return;
    // Sem conexão pronta não há o que tentar: olha de hora em hora (conectar de novo adianta a fila)
    $minimo = time() + ( lionchat_estado() === 'ok' ? 30 : HOUR_IN_SECONDS );
    wp_schedule_single_event( max( $minimo, $quando, (int) get_option( 'lionchat_pausa' ) ), 'lionchat_fila' );
}

/** Conectou de novo: tudo que estava esperando sai já, com as tentativas zeradas. */
function lionchat_adianta_fila( $so_falhados = false ) {
    foreach ( lionchat_leads() as $nome => $lead ) {
        if ( $so_falhados && $lead['estado'] !== 'falhou' ) continue;
        lionchat_grava_lead( $nome, array_merge( $lead, [ 'estado' => 'fila', 'tentativas' => 0, 'proxima' => time() ] ) );
    }
    delete_transient( 'lionchat_fora' );
    lionchat_agenda();
}

add_action( 'admin_post_lionchat_reenviar', function() {
    lionchat_confere_acao( 'lionchat_reenviar' );
    lionchat_adianta_fila( true );
    lionchat_roda_fila( 20, 10 );
    $faltam = lionchat_conta_fila();
    lionchat_avisa( $faltam ? "Ainda há $faltam lead(s) esperando. O site continua tentando sozinho." : 'Todos os leads foram entregues.', $faltam ? 'warning' : 'success' );
    lionchat_volta_para_a_tela();
});

// ============================================================
// AVISOS em todas as telas do WordPress, só para o administrador
// ============================================================
add_action( 'admin_notices', function() {
    if ( ! current_user_can( 'manage_options' ) || lionchat_motor() !== 'novo' ) return;
    $avisos = [];
    if ( lionchat_estado() === 'fechada' ) $avisos[] = 'as frases secretas do wp-config.php mudaram e a conexão não abre mais. Conecte de novo. Os leads estão sendo guardados e saem assim que você conectar.';
    elseif ( get_option( 'lionchat_pausa' ) ) $avisos[] = 'este site foi desconectado no painel do LionChat. Os leads estão sendo guardados. Conecte de novo para enviá-los.';
    $falhados = lionchat_conta_nao_entregues();
    if ( $falhados ) $avisos[] = "$falhados lead(s) não foram entregues. Abra a tela do LionChat e clique em Reenviar.";
    if ( (int) get_option( 'lionchat_fila_cheia' ) > time() - DAY_IN_SECONDS ) $avisos[] = 'a fila de espera encheu nas últimas 24 horas e algum lead antigo foi apagado, ou um novo não foi guardado. Confira a conexão.';
    foreach ( $avisos as $texto ) echo '<div class="notice notice-error"><p><strong>LionChat:</strong> ' . esc_html( $texto ) . ' <a href="' . esc_url( lionchat_url_da_tela() ) . '">Abrir o LionChat</a></p></div>';
});
