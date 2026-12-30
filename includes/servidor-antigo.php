<?php
// WordPress abaixo de 5.2 ou PHP abaixo de 7.4: a conexão por botão não funciona. Quem já usava a versão 3 continua com ela.
if ( ! defined( 'ABSPATH' ) ) exit;

function lionchat_tela_servidor_antigo() {
    echo '<div class="wrap"><h1>LionChat</h1><p>Esta versão do plugin precisa do WordPress 5.2 e do PHP 7.4 ou mais novos. '
        . 'Peça à sua hospedagem para atualizar o PHP e atualize o WordPress. Enquanto isso, o que já estava configurado continua funcionando.</p></div>';
}

add_action( 'admin_menu', function() {
    add_menu_page( 'LionChat', 'LionChat', 'manage_options', 'lion_lead_conf', 'lionchat_tela_servidor_antigo', lion_get_menu_icon(), 26 );
});
