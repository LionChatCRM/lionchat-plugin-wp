// O que o plugin do LionChat faz nas páginas do site:
//   1. guarda por 30 dias a origem da visita (UTMs e códigos de clique) no cookie lion_utm;
//   2. nos formulários LIGADOS, avisa o LionTrack quem é a pessoa;
//   3. nos formulários de HTML comum LIGADOS, manda o lead para o próprio site, que entrega ao LionChat.
// Formulário desligado não envia nada; formulário novo manda só o nome dele, para aparecer na lista do plugin.
// A leitura dos campos é a mesma de includes/campos.php.
(function () {
  'use strict';
  var cfg = window.lionchatCaptura || {};

  // ---------- origem da visita ----------
  function cookieDaCampanha() {
    try {
      var achado = document.cookie.match(/(?:^|;\s*)lion_utm=([^;]*)/);
      return achado ? JSON.parse(decodeURIComponent(achado[1])) || {} : {};
    } catch (e) { return {}; }
  }

  function guardaCampanha() {
    var novos = {};
    try {
      var params = new URLSearchParams(window.location.search);
      (cfg.campanha || []).forEach(function (k) { var v = params.get(k); if (v) novos[k] = v; });
      if (document.referrer) {
        var de = '';
        try { de = new URL(document.referrer).hostname; } catch (e) { de = ''; }
        if (de && de !== location.hostname) novos.referrer = document.referrer;
      }
      if (!sessionStorage.getItem('lion_landing')) sessionStorage.setItem('lion_landing', location.href);
      novos.landing_page = sessionStorage.getItem('lion_landing');
      var ua = navigator.userAgent || '';
      var w = window.innerWidth || document.documentElement.clientWidth || 0;
      novos.device_type = 'desktop';
      if (/Mobi|Android|iPhone|iPod/i.test(ua) && w < 768) novos.device_type = 'mobile';
      else if (/iPad|Tablet|Android(?!.*Mobile)/i.test(ua) || (w >= 768 && w < 1024)) novos.device_type = 'tablet';
    } catch (e) { /* navegador sem suporte: segue sem a origem */ }
    var tudo = Object.assign(cookieDaCampanha(), novos);
    if (!Object.keys(tudo).length) return;
    document.cookie = 'lion_utm=' + encodeURIComponent(JSON.stringify(tudo)) + ';expires=' + new Date(Date.now() + 2592e6).toUTCString() +
      ';path=/;SameSite=Lax' + (location.protocol === 'https:' ? ';Secure' : '');
  }

  // ---------- o que nunca é lido ----------
  // Login, busca, comentário, compra e qualquer formulário com senha ou cartão
  function formularioProibido(form) {
    var acao = (form.getAttribute('action') || '').toLowerCase();
    if (form.getAttribute('role') === 'search' || form.querySelector('input[type="password"], input[name="s"], input[name="log"], input[name="comment_post_ID"], [autocomplete^="cc-"], [name="billing_email"], [name="woocommerce-login-nonce"]')) return true;
    if (form.matches('form.checkout, form.cart, .woocommerce-checkout form, #commentform, .comment-form, .woocommerce-form-login, .search-form')) return true;
    return /wp-login\.php|wp-comments-post\.php|[?&]s=|\/checkout|finalizar-compra/.test(acao);
  }

  function semAcento(texto) {
    texto = String(texto || '');
    return texto.normalize ? texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '') : texto;
  }

  function nomeProibido(nome) {
    var n = semAcento(nome).toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
    return /\b(nova|minha|sua|confirma|confirmar|confirme|repita|repetir)?senha\w*|password|passwd|passwort|contrasena|\b(pwd|pass)\b/.test(n) ||
      /\b(cvv2?|cvc2?|cvn|csc)\b|codigo de seguranca|security code/.test(n) ||
      /\b(numero|num|number)( (do|de|da|of|the|your|seu|meu|date|data))* (cartao|card)\b(?!( (do|de|da))* (sus|convenio|plano|fidelidade|cnpj|cidadao|visita|vacina|vacinacao|beneficio))|\bn( (do|de))+( seu)? (cartao|card)\b(?!( (do|de|da))* (sus|convenio|plano|fidelidade|cnpj|cidadao|visita|vacina|vacinacao|beneficio))|\b(cartao|card) (numero|num|number)\b|\bcard no\b|card ?number|\bcc ?(num|number|no)\b|numero(do)?cartao|numcartao/.test(n) ||
      /\b(validade|vencimento|expira\w*|expiry|exp)( (do|de|da|of|the|your|seu|meu|date|data))* (cartao|card)\b(?!( (do|de|da))* (sus|convenio|plano|fidelidade|cnpj|cidadao|visita|vacina|vacinacao|beneficio))|\b(cartao|card) (validade|vencimento|expiry|expiration|exp)\b|\bcc ?exp\w*|cardexp\w*/.test(n);
  }

  function campoProibido(el) {
    if (/^(password|file|hidden|submit|button|image|reset)$/.test(el.type || '')) return true;
    if (/^(cc-|current-password|new-password|one-time-code)/i.test(el.getAttribute('autocomplete') || '')) return true;
    return nomeProibido(el.name || el.id) || nomeProibido(rotulo(el));
  }

  // ---------- leitura dos campos ----------
  function rotulo(el) {
    var l = el.labels && el.labels.length ? el.labels[0] : null;
    // Opção de rádio ou caixa: o rótulo da pergunta fica no grupo, não na opção
    if (/^(radio|checkbox)$/.test(el.type || '')) {
      var grupo = el.closest ? el.closest('fieldset') : null;
      l = grupo ? grupo.querySelector('legend') : null;
    }
    var texto = l ? l.textContent : (el.getAttribute('aria-label') || el.placeholder || '');
    return texto.replace(/[\s*:]+/g, ' ').trim().slice(0, 150);
  }

  function leCampos(form) {
    var lista = [], porNome = {};
    Array.prototype.forEach.call(form.querySelectorAll('input, select, textarea'), function (el) {
      if (el.disabled || campoProibido(el) || lista.length >= 100) return;
      var marcavel = /^(radio|checkbox)$/.test(el.type || '');
      if (marcavel && !el.checked) return;
      var valor = el.multiple && el.selectedOptions ? Array.prototype.map.call(el.selectedOptions, function (o) { return o.value; }).join(', ') : (el.value || '');
      valor = valor.trim().slice(0, 2000);
      if (marcavel && valor === 'on') valor = 'sim';
      var nome = el.name || el.id || '';
      if (!valor || (!nome && !rotulo(el))) return;
      if (marcavel && porNome[nome]) { porNome[nome].v += ', ' + valor; return; }
      var campo = { n: nome.slice(0, 150), r: rotulo(el), t: el.type || '', v: valor };
      lista.push(campo);
      if (marcavel) porNome[nome] = campo;
    });
    return lista;
  }

  function palavras(texto) {
    return semAcento(texto).replace(/([a-z])([A-Z])/g, '$1 $2').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
  }

  // r = o texto julgado (rótulo ou nome interno); tudo = os dois juntos; interno = r é o nome interno
  function eTelefone(r, tipo, valor, tudo, interno) {
    var nunca = /\b(cpf|cnpj|rg|cep|nascimento|nasc|data|date|birth|birthday|documento|passaporte|cnh|pis|sus|matricula|protocolo|pedido)\b/;
    if (nunca.test(interno ? tudo : r)) return 0;
    var digitos = valor.replace(/\D/g, '').length;
    if (digitos < 10 || digitos > 15) return 0;
    if (/\b(telefones?|tel|celular|cel|whatsapp|whats|wpp|zap|fone|phone|mobile)\b/.test(r)) return 1;
    return (tipo === 'tel' || tipo === 'phone') && !nunca.test(tudo) ? 2 : 0;
  }

  function eEmail(r, tipo, valor) {
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(valor)) return 0;
    if (/\b(e mail|email|mail)\b/.test(r)) return 1;
    return tipo === 'email' ? 2 : 0;
  }

  function eSobrenome(r) {
    return /^(o )?(seu |meu |your )?(sobrenome|ultimo nome|last name|lastname|surname)( \d+)?$/.test(r);
  }

  function eNome(r, tipo, tudo, interno) {
    if (/\b(empresa|company|mae|mother|pai|father|pet|animal|filh[oa]|crianca|alun[oa]|conjuge|esposa|marido|usuario|user|username|login|fantasia|produto|product|projeto|evento|event|arquivo|file|cidade|city|rua|bairro|escola|school|indicacao|indicou|dominio|site|razao|negocio|business|loja|marca|brand|cartao|card)\b/.test(interno ? tudo : r)) return 0;
    if (eSobrenome(r)) return 0;
    if (/^(o )?(seu |meu |your )?(nome|name|nome completo|full name|fullname|primeiro nome|first name|firstname|nome e sobrenome)( \d+)?$/.test(r)) return 1;
    if (tipo === 'name') return 2;
    return /\b(nome|name|names|fullname|firstname)\b/.test(r) ? 3 : 0;
  }

  function quemE(lista) {
    var melhor = { name: [9, null], email: [9, null], phone: [9, null] }, sobrenome = null;
    lista.forEach(function (c, i) {
      var textos = [palavras(c.r), palavras(c.n)].filter(function (x, k, l) { return x && l.indexOf(x) === k; });
      var tudo = textos.join(' ');
      textos.forEach(function (r, ordem) {
        var notas = { phone: eTelefone(r, c.t, c.v, tudo, ordem === 1), email: eEmail(r, c.t, c.v), name: eNome(r, c.t, tudo, ordem === 1) };
        Object.keys(notas).forEach(function (k) {
          var nota = notas[k] + ordem * 0.5;
          if (notas[k] && nota < melhor[k][0]) melhor[k] = [nota, i];
        });
        if (sobrenome === null && eSobrenome(r)) sobrenome = i;
      });
    });
    var usados = {}, quem = {};
    ['phone', 'email', 'name'].forEach(function (k) {
      var i = melhor[k][1];
      if (i === null || usados[i]) return;
      usados[i] = true;
      quem[k] = lista[i].v;
    });
    if (quem.name && sobrenome !== null && !usados[sobrenome]) quem.name += ' ' + lista[sobrenome].v;
    return quem;
  }

  // ---------- envio ----------
  // Estes têm gancho próprio no servidor: aqui só o aviso ao LionTrack
  var CONSTRUTORES = '.wpcf7-form, .gform_wrapper form, .wpforms-form, .elementor-form, .frm-fluent-form, .fluentform, .nf-form-cont, .forminator-custom-form';

  function deConstrutor(form) {
    return form.matches(CONSTRUTORES) || !!form.closest(CONSTRUTORES);
  }

  function estaLigado(form) {
    return (cfg.seletores || []).some(function (s) {
      try { return form.matches(s) || !!form.closest(s); } catch (e) { return false; }
    });
  }

  function nomeDo(form) {
    return String(form.getAttribute('data-form-name') || form.getAttribute('name') || form.id || (form.getAttribute('class') || '').split(' ')[0] || 'unnamed').trim().slice(0, 80);
  }

  function avisaLionTrack(quem) {
    if ((quem.email || quem.phone) && window.LionTrack && window.LionTrack.identify) window.LionTrack.identify(quem);
  }

  function manda(acao, nome, dados) {
    var corpo = new URLSearchParams();
    corpo.append('action', acao);
    corpo.append('formulario', nome);
    if (dados) {
      corpo.append('dados', JSON.stringify(dados));
      // O navegador descarta envio grande feito na saída da página: encurta as respostas longas, nunca o contato
      [500, 100].forEach(function (maximo) {
        if (corpo.toString().length < 60000) return;
        dados.campos.forEach(function (c) { c.v = c.v.slice(0, maximo); });
        corpo.set('dados', JSON.stringify(dados));
      });
    }
    try {
      window.fetch(cfg.url, { method: 'POST', body: corpo, credentials: 'omit', keepalive: true }).catch(function () {});
    } catch (e) { /* sem rede: o formulário do site segue normalmente */ }
  }

  var ultimo = {};

  function apresenta(nome) {
    try {
      if (sessionStorage.getItem('lion_form_' + nome)) return;
      sessionStorage.setItem('lion_form_' + nome, '1');
    } catch (e) { return; }
    manda('lionchat_descoberta', nome);
  }

  document.addEventListener('submit', function (evento) {
    var form = evento.target;
    if (!cfg.url || !form || form.tagName !== 'FORM' || formularioProibido(form)) return;
    if (deConstrutor(form)) {
      if (estaLigado(form)) avisaLionTrack(quemE(leCampos(form)));
      return;
    }
    var nome = nomeDo(form);
    var ligado = (cfg.html || []).some(function (n) { return n.toLowerCase() === ('HTMLCustom: ' + nome).toLowerCase(); });
    if (!ligado) {
      // Só formulário que pede contato entra na lista; o que a pessoa digitou não sai daqui
      if (form.querySelector('input[type="email"], input[type="tel"], input[name*="mail" i], input[name*="fone" i], input[name*="phone" i], input[name*="whats" i], input[name*="cel" i]')) apresenta(nome);
      return;
    }
    var campos = leCampos(form), quem = quemE(campos);
    if (!quem.email && !quem.phone) return;
    // Clique duplo. A repetição depois disso é reconhecida no servidor
    var marca = nome + JSON.stringify(campos);
    if (ultimo.marca === marca && Date.now() - ultimo.hora < 3000) return;
    ultimo = { marca: marca, hora: Date.now() };
    avisaLionTrack(quem);
    manda('lionchat_captura', nome, { campos: campos, campanha: cookieDaCampanha(), pagina: location.origin + location.pathname });
  }, true);

  guardaCampanha();
  // Para os testes do plugin
  cfg.leitura = { nomeProibido: nomeProibido, quemE: quemE };
})();
