<?php
/**
 * Plugin Name: LionChat Lead Integrator
 * Description: Envia os leads dos formulários do seu site para o LionChat. O site é conectado por um botão, e cada formulário dispara a automação ou o fluxo que você escolher no painel.
 * Version: 4.0
 * Requires at least: 5.2
 * Requires PHP: 7.4
 * Author: LionChat
 * Author URI: https://lionchat.com.br
 * Text Domain: lionchat-lead
 * Update URI: https://github.com/elvislionwhite/lionchat-plugin-wp
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'LION_VERSION', '4.0' );
define( 'LIONCHAT_ARQUIVO', __FILE__ );

// Atualização pelo próprio WordPress: olha as versões publicadas no GitHub
require __DIR__ . '/plugin-update-checker/plugin-update-checker.php';
$lion_update_checker = YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
    'https://github.com/elvislionwhite/lionchat-plugin-wp/',
    __FILE__,
    'lionchat-lead-integrator'
);
$lion_update_checker->setBranch( 'main' );
$lion_update_checker->getVcsApi()->enableReleaseAssets();

require __DIR__ . '/includes/base.php';
require __DIR__ . '/includes/campos.php';
// O motor da versão 3 só entra em site que já a usava e ainda não atualizou a conexão
if ( lionchat_motor() === 'antigo' ) require __DIR__ . '/includes/motor-antigo.php';
if ( lionchat_servidor_antigo() ) {
    require __DIR__ . '/includes/servidor-antigo.php';
    return;
}
require __DIR__ . '/includes/conexao.php';
require __DIR__ . '/includes/entrega.php';
require __DIR__ . '/includes/formularios.php';
require __DIR__ . '/includes/captura.php';
if ( is_admin() ) {
    require __DIR__ . '/includes/migracao.php';
    require __DIR__ . '/includes/tela.php';
}
register_activation_hook( __FILE__, 'lionchat_ao_ativar' );
register_deactivation_hook( __FILE__, 'lionchat_ao_desativar' );
