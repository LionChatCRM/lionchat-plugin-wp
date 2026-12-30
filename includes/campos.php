<?php
// Leitura dos campos de um formulário. A mesma regra está em assets/capture.js.
if ( ! defined( 'ABSPATH' ) ) exit;

// ============================================================
// CAMPOS QUE NUNCA SAEM DO SITE: senha, número do cartão, CVV e validade do cartão
// "cartão" e "validade" sozinhos continuam saindo: são respostas legítimas.
// ============================================================
function lion_is_forbidden_field( $name, $type = '', $autocomplete = '' ) {
    $type = strtolower( (string) $type );
    if ( in_array( $type, [ 'password', 'passwordconfirm', 'input_password', 'file', 'upload', 'fileupload', 'file-upload', 'file_upload', 'input_file', 'input_image', 'square', 'authorize_net' ], true ) ) return true;
    if ( preg_match( '/credit[-_ ]?card/', $type ) ) return true;
    if ( preg_match( '/^(cc-|current-password|new-password|one-time-code)/i', (string) $autocomplete ) ) return true;
    $n = strtolower( remove_accents( (string) $name ) );
    $n = trim( preg_replace( '/[^a-z0-9]+/', ' ', $n ) );
    if ( preg_match( '/\b(nova|minha|sua|confirma|confirmar|confirme|repita|repetir)?senha\w*|password|passwd|passwort|contrasena|\b(pwd|pass)\b/', $n ) ) return true;
    if ( preg_match( '/\b(cvv2?|cvc2?|cvn|csc)\b|codigo de seguranca|security code/', $n ) ) return true;
    if ( preg_match( '/\b(numero|num|number)( (do|de|da|of|the|your|seu|meu|date|data))* (cartao|card)\b(?!( (do|de|da))* (sus|convenio|plano|fidelidade|cnpj|cidadao|visita|vacina|vacinacao|beneficio))|\bn( (do|de))+( seu)? (cartao|card)\b(?!( (do|de|da))* (sus|convenio|plano|fidelidade|cnpj|cidadao|visita|vacina|vacinacao|beneficio))|\b(cartao|card) (numero|num|number)\b|\bcard no\b|card ?number|\bcc ?(num|number|no)\b|numero(do)?cartao|numcartao/', $n ) ) return true;
    if ( preg_match( '/\b(validade|vencimento|expira\w*|expiry|exp)( (do|de|da|of|the|your|seu|meu|date|data))* (cartao|card)\b(?!( (do|de|da))* (sus|convenio|plano|fidelidade|cnpj|cidadao|visita|vacina|vacinacao|beneficio))|\b(cartao|card) (validade|vencimento|expiry|expiration|exp)\b|\bcc ?exp\w*|cardexp\w*/', $n ) ) return true;
    return false;
}

// ============================================================
// QUEM É O NOME, O E-MAIL E O TELEFONE, sem depender da ordem dos campos
// ============================================================
function lionchat_palavras( $texto ) {
    $texto = preg_replace( '/([a-z])([A-Z])/', '$1 $2', remove_accents( (string) $texto ) );
    return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( $texto ) ) );
}

// Cada campo tem dois textos: o rótulo que a pessoa vê e o nome interno. O rótulo é julgado sozinho; o nome interno, junto
// com o rótulo ("CPF" com nome interno "tel" não é telefone). $tudo = os dois textos.

/** 0 = não é telefone; 1 = o texto diz que é; 2 = só o tipo do campo diz. */
function lionchat_e_telefone( $rotulo, $tipo, $valor, $tudo = null, $e_o_interno = false ) {
    // Documento, CEP e data nunca são telefone, mesmo num campo do tipo telefone
    $nunca = '/\b(cpf|cnpj|rg|cep|nascimento|nasc|data|date|birth|birthday|documento|passaporte|cnh|pis|sus|matricula|protocolo|pedido)\b/';
    $tudo  = $tudo === null ? $rotulo : $tudo;
    if ( preg_match( $nunca, $e_o_interno ? $tudo : $rotulo ) ) return 0;
    if ( ! in_array( strlen( preg_replace( '/\D/', '', $valor ) ), range( 10, 15 ), true ) ) return 0;
    if ( preg_match( '/\b(telefones?|tel|celular|cel|whatsapp|whats|wpp|zap|fone|phone|mobile)\b/', $rotulo ) ) return 1;
    return in_array( $tipo, [ 'tel', 'phone' ], true ) && ! preg_match( $nunca, $tudo ) ? 2 : 0;
}

function lionchat_e_email( $rotulo, $tipo, $valor ) {
    if ( ! preg_match( '/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $valor ) ) return 0;
    if ( preg_match( '/\b(e mail|email|mail)\b/', $rotulo ) ) return 1;
    return in_array( $tipo, [ 'email', 'input_email' ], true ) ? 2 : 0;
}

/** 0 = não é o nome da pessoa; 1 = é o campo de nome; 2 = o tipo diz; 3 = tem "nome" no meio do rótulo. */
function lionchat_e_nome( $rotulo, $tipo, $tudo = null, $e_o_interno = false ) {
    if ( preg_match( '/\b(empresa|company|mae|mother|pai|father|pet|animal|filh[oa]|crianca|alun[oa]|conjuge|esposa|marido|usuario|user|username|login|fantasia|produto|product|projeto|evento|event|arquivo|file|cidade|city|rua|bairro|escola|school|indicacao|indicou|dominio|site|razao|negocio|business|loja|marca|brand|cartao|card)\b/', $e_o_interno && $tudo !== null ? $tudo : $rotulo ) ) return 0;
    if ( lionchat_e_sobrenome( $rotulo ) ) return 0;
    if ( preg_match( '/^(o )?(seu |meu |your )?(nome|name|nome completo|full name|fullname|primeiro nome|first name|firstname|nome e sobrenome)( \d+)?$/', $rotulo ) ) return 1;
    if ( in_array( $tipo, [ 'name', 'input_name', 'firstname' ], true ) ) return 2;
    return preg_match( '/\b(nome|name|names|fullname|firstname)\b/', $rotulo ) ? 3 : 0;
}

function lionchat_e_sobrenome( $rotulo ) {
    return (bool) preg_match( '/^(o )?(seu |meu |your )?(sobrenome|ultimo nome|last name|lastname|surname)( \d+)?$/', $rotulo );
}

/**
 * @param array $campos lista de [ 'rotulo' => , 'tipo' => , 'valor' => , 'nome' => (opcional) ]
 * @return array [ 'name', 'email', 'phone', 'fields' => [ chave => valor ] ]
 */
function lionchat_le_campos( $campos ) {
    $melhor = [ 'name' => [ 9, null ], 'email' => [ 9, null ], 'phone' => [ 9, null ] ];
    $sobrenome = null;
    $lidos = [];
    foreach ( array_slice( array_values( (array) $campos ), 0, 100 ) as $i => $c ) {
        $rotulo = (string) ( $c['rotulo'] ?? '' );
        $nome   = (string) ( $c['nome'] ?? '' );
        $tipo   = strtolower( (string) ( $c['tipo'] ?? '' ) );
        if ( lion_is_forbidden_field( $rotulo, $tipo ) || ( $nome !== '' && lion_is_forbidden_field( $nome, $tipo ) ) ) continue;
        $valor = $c['valor'] ?? '';
        if ( is_array( $valor ) ) $valor = implode( ', ', array_filter( array_map( 'strval', array_filter( $valor, 'is_scalar' ) ), 'strlen' ) );
        $valor = lionchat_corta( sanitize_textarea_field( (string) $valor ), 2000 );
        if ( $valor === '' || ( $rotulo === '' && $nome === '' ) ) continue;
        $lidos[ $i ] = [ $rotulo !== '' ? $rotulo : $nome, $valor ];
        // O rótulo que a pessoa vê manda; o nome interno só decide quando o rótulo não diz nada
        $textos = array_values( array_unique( array_filter( [ lionchat_palavras( $rotulo ), lionchat_palavras( $nome ) ], 'strlen' ) ) );
        $tudo   = implode( ' ', $textos );
        foreach ( $textos as $ordem => $palavras ) {
            $notas = [ 'phone' => lionchat_e_telefone( $palavras, $tipo, $valor, $tudo, $ordem === 1 ), 'email' => lionchat_e_email( $palavras, $tipo, $valor ), 'name' => lionchat_e_nome( $palavras, $tipo, $tudo, $ordem === 1 ) ];
            foreach ( $notas as $qual => $nota ) {
                if ( $nota && $nota + $ordem * 0.5 < $melhor[ $qual ][0] ) $melhor[ $qual ] = [ $nota + $ordem * 0.5, $i ];
            }
            if ( $sobrenome === null && lionchat_e_sobrenome( $palavras ) ) $sobrenome = $i;
        }
    }
    $saida = [ 'name' => '', 'email' => '', 'phone' => '', 'fields' => [] ];
    foreach ( [ 'phone', 'email', 'name' ] as $qual ) {
        $i = $melhor[ $qual ][1];
        if ( $i === null || ! isset( $lidos[ $i ] ) ) continue;
        $saida[ $qual ] = $lidos[ $i ][1];
        unset( $lidos[ $i ] );
    }
    if ( $sobrenome !== null && isset( $lidos[ $sobrenome ] ) && $saida['name'] !== '' ) {
        $saida['name'] .= ' ' . $lidos[ $sobrenome ][1];
        unset( $lidos[ $sobrenome ] );
    }
    $saida['name'] = lionchat_corta( $saida['name'], 150 );
    foreach ( $lidos as $l ) $saida['fields'][ lionchat_chave_do_campo( $l[0], $saida['fields'] ) ] = $l[1];
    return $saida;
}

/** "Qual a sua cidade?" vira qual_a_sua_cidade: é o nome que aparece no painel e nas variáveis do fluxo. */
function lionchat_chave_do_campo( $rotulo, $usadas = [] ) {
    $chave = substr( str_replace( ' ', '_', lionchat_palavras( $rotulo ) ), 0, 60 );
    if ( $chave === '' ) $chave = 'campo';
    $final = $chave;
    for ( $n = 2; isset( $usadas[ $final ] ); $n++ ) $final = $chave . '_' . $n;
    return $final;
}

function lionchat_corta( $texto, $tamanho ) {
    return function_exists( 'mb_substr' ) ? mb_substr( $texto, 0, $tamanho ) : substr( $texto, 0, $tamanho );
}
