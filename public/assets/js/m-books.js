/* Book form: "Add another author" reveals the next hidden author select (up to ten). Works without it: the page shows all slots. */
(function () {
  'use strict';
  var box = document.querySelector('[data-slots]');
  var btn = document.querySelector('[data-add-slot]');
  if (!box || !btn) { return; }
  function hidden() { return box.querySelectorAll('.slot-extra:not(.shown)'); }
  function update() { btn.disabled = hidden().length === 0; }
  btn.addEventListener('click', function () {
    var next = hidden()[0];
    if (next) { next.classList.add('shown'); var s = next.querySelector('select'); if (s) { s.focus(); } }
    update();
  });
  update();
})();
