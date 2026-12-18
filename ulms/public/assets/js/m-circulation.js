/* Return page: the damage form opens when "This copy came back damaged" is ticked. Without JavaScript the form stays visible. */
(function () {
  'use strict';
  var box = document.querySelector('[data-damage-toggle]');
  var form = document.getElementById('damage-form');
  if (!box || !form) { return; }
  function sync() { form.hidden = !box.checked; }
  box.addEventListener('change', sync);
  sync();
})();
