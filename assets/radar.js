/* Radar da Nota de Corte: controles deslizantes, máscara do WhatsApp e filtros. */
(function () {
  'use strict';

  document.querySelectorAll('[data-slider]').forEach(function (box) {
    var range = box.querySelector('input[type=range]');
    var campo = box.querySelector('[data-campo]');
    var valor = box.querySelector('[data-valor]');
    var min = +box.dataset.min, max = +box.dataset.max;
    function marcar() {
      var n = Math.max(0, Math.min(max, parseInt(range.value, 10) || 0));
      campo.value = String(n);
      valor.textContent = n;
      range.style.setProperty('--p', (n / max * 100) + '%');
      box.classList.remove('vazio', 'ok', 'baixo');
      box.classList.add(n >= min ? 'ok' : 'baixo');
      range.setAttribute('aria-valuetext', n + ' de ' + max + ' acertos' + (n >= min ? '' : ', abaixo do mínimo'));
    }
    range.addEventListener('input', marcar);
    range.addEventListener('change', marcar);
    // um toque/clique sem arrastar também conta como resposta
    range.addEventListener('pointerup', marcar);
    range.addEventListener('keyup', marcar);
  });

  var form = document.querySelector('[data-radar-form]');
  if (form) {
    form.addEventListener('submit', function (ev) {
      var vazio = form.querySelector('[data-slider].vazio');
      var aviso = form.querySelector('[data-falta]');
      if (vazio) {
        ev.preventDefault();
        aviso.hidden = false;
        vazio.scrollIntoView({ behavior: 'smooth', block: 'center' });
        vazio.querySelector('input[type=range]').focus({ preventScroll: true });
      } else if (aviso) {
        aviso.hidden = true;
      }
    });
  }

  document.querySelectorAll('[data-mascara-zap]').forEach(function (inp) {
    inp.addEventListener('input', function () {
      var d = inp.value.replace(/\D/g, '');
      if (d.length > 11 && d.indexOf('55') === 0) d = d.slice(2);
      d = d.slice(0, 11);
      var f = d;
      if (d.length > 2) f = '(' + d.slice(0, 2) + ') ' + d.slice(2);
      if (d.length > 7) f = '(' + d.slice(0, 2) + ') ' + d.slice(2, d.length === 11 ? 7 : 6) + '-' + d.slice(d.length === 11 ? 7 : 6);
      inp.value = f;
    });
  });

  document.querySelectorAll('[data-auto-envio] select').forEach(function (s) {
    s.addEventListener('change', function () { s.form.submit(); });
  });
})();
