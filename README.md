# LionChat Lead Integrator

Plugin de WordPress que envia os leads dos formulários do site para o LionChat.

## O que faz

- Conecta o site à sua conta do LionChat por um botão. Nenhuma chave da conta fica guardada no site.
- Envia os leads só dos formulários que você ligar.
- Cada formulário dispara a automação ou o fluxo que você escolher no painel do LionChat.
- Guarda o lead e tenta de novo sozinho quando o LionChat não responde na hora.
- Leva junto a origem da visita (UTMs e códigos de clique dos anúncios).
- Liga o LionTrack no site, se a sua conta tiver o recurso.

## Instalar

1. Baixe o [arquivo do plugin](https://github.com/elvislionwhite/lionchat-plugin-wp/releases/latest/download/lionchat-lead-integrator.zip).
2. No WordPress, vá em **Plugins > Adicionar novo > Enviar plugin**, escolha o arquivo, instale e ative.
3. No menu **LionChat**, clique em **Conectar com o LionChat** e confirme na tela que abrir. Se o seu painel abre em outro endereço, use **Usar outro endereço**.
4. Ligue os formulários que devem enviar leads e salve.
5. Clique em **Escolher o que cada formulário dispara** e escolha, no painel do LionChat, a automação ou o fluxo de cada um. Enquanto não escolher, o lead vira contato no LionChat, mas nada é disparado.

Quem conecta precisa ser administrador da conta no LionChat ou ter a permissão de gerenciar automações ou fluxos.

## Formulários

Elementor Pro, Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Ninja Forms, Forminator e formulário de HTML comum. O de HTML aparece na lista depois que alguém o envia pela primeira vez.

O lead precisa de um telefone. O plugin reconhece nome, e-mail e telefone pelo nome do campo, e manda os outros campos junto.

Campos de senha e de cartão nunca são lidos. Formulários de login, busca, comentário e compra ficam de fora.

## Origem da visita

O plugin guarda por 30 dias, no navegador do visitante, de onde ele veio: `utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content`, `gclid`, `gbraid`, `wbraid`, `fbclid`, `msclkid`, `ttclid`, `ctwa_*`, página de entrada, site de origem e tipo de aparelho. Esses dados vão com o lead para a conversa.

## Entrega

- Lead não entregue fica guardado no site, fora do acesso público, e sai sozinho quando o LionChat volta. As tentativas começam depois de 1 minuto e seguem por cerca de um dia.
- Depois disso o plugin avisa no painel do WordPress, com o botão **Reenviar**. O lead fica guardado por 30 dias.
- O registro da tela mostra só o formulário, a hora e o resultado.

## Quem já usava a versão 3

Atualizar não muda nada: as regras da versão 3 continuam funcionando. Quando quiser trocar, abra o menu **LionChat**, conecte, confira a lista do que escolher no painel e clique em **Concluir a troca**. Aí a chave antiga é apagada do site; troque-a no LionChat também.

## Desconectar

No WordPress, **Desconectar** (leads que ainda não saíram são apagados; a pergunta diz quantos); e no LionChat, em **Configurações > Integrações > Webhook Universal**, exclua a linha do site. Desinstalar o plugin apaga tudo o que ele guardou.

## Requisitos

WordPress 5.2 e PHP 7.4 ou mais novos. Em servidor mais antigo, quem já usava a versão 3 continua com ela.

## Publicar uma versão

1. Acerte `Version:` e `LION_VERSION` em `lionchat-lead-integrator.php` e escreva o `RELEASE_NOTES.md` (primeira linha com a versão).
2. `./build-zip.sh teste.zip` e instale num WordPress de teste.
3. Crie a tag `vX.Y`. O zip publicado sai do mesmo roteiro.
