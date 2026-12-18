/* New reservation: the summary shows the chosen title and queue number. Without JavaScript the summary keeps its placeholders. */
(function () {
  'use strict';
  var form = document.getElementById('resform');
  if (!form) { return; }
  var title = document.querySelector('[data-sum-title]');
  var queue = document.querySelector('[data-sum-queue]');
  function show(input) {
    if (!title || !queue) { return; }
    title.textContent = input.getAttribute('data-title');
    queue.textContent = 'Number ' + input.getAttribute('data-queue');
  }
  form.addEventListener('change', function (e) {
    if (e.target && e.target.name === 'book_id') { show(e.target); }
  });
  var on = form.querySelector('input[name="book_id"]:checked');
  if (on) { show(on); }
})();
