// Live checklist on the change-password page (UI-10). The server checks everything again.
(function () {
  'use strict';
  var form = document.querySelector('[data-pw-form]');
  if (!form) { return; }
  var cur = document.getElementById('cp');
  var nw = document.getElementById('np');
  var cf = document.getElementById('cf');
  var rules = {};
  form.querySelectorAll('[data-rule]').forEach(function (li) { rules[li.getAttribute('data-rule')] = li; });

  function set(name, ok) {
    if (rules[name]) { rules[name].className = ok ? 'rule ok' : 'rule'; }
  }
  function update() {
    set('len', nw.value.length >= 8);
    set('diff', nw.value !== '' && nw.value !== cur.value);
    set('match', nw.value !== '' && nw.value === cf.value);
  }
  [cur, nw, cf].forEach(function (el) { if (el) { el.addEventListener('input', update); } });
  update();
})();
