// Sensitive actions (FR-A15): forms marked data-sensitive post step 1 in the background and show the
// server's confirm panel inside a <dialog>. Any problem falls back to a normal form submit, which shows
// the same panel as a full page, so nothing depends on this file.
(function () {
  'use strict';
  if (typeof HTMLDialogElement === 'undefined' || !window.fetch || !window.FormData) { return; }

  var busy = false;

  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (!form.matches || !form.matches('form[data-sensitive]') || form.dataset.skipDialog === '1') { return; }
    ev.preventDefault();
    if (busy) { return; }
    busy = true;
    var opener = document.activeElement;
    fetch(form.action, {
      method: 'POST',
      body: new FormData(form),
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'fetch' }
    }).then(function (r) {
      return r.text().then(function (html) { return { ok: r.ok, html: html }; });
    }).then(function (res) {
      var doc = new DOMParser().parseFromString(res.html, 'text/html');
      var panel = res.ok ? doc.querySelector('[data-confirm-panel]') : null;
      if (!panel) { throw new Error('no panel'); }
      openDialog(panel, opener);
    }).catch(function () {
      form.dataset.skipDialog = '1';
      form.submit();
    }).then(function () { busy = false; });
  });

  function openDialog(panel, opener) {
    var dlg = document.createElement('dialog');
    dlg.className = 'dlg';
    dlg.setAttribute('aria-labelledby', 'cdt');
    dlg.appendChild(document.importNode(panel, true));
    document.body.appendChild(dlg);
    var cancel = dlg.querySelector('[data-confirm-cancel]');
    if (cancel) {
      cancel.addEventListener('click', function (e) { e.preventDefault(); dlg.close(); });
    }
    dlg.addEventListener('close', function () {
      dlg.remove();
      if (opener && opener.focus) { opener.focus(); }
    });
    dlg.showModal();
    var ta = dlg.querySelector('textarea');
    if (ta) { ta.focus(); }
  }
})();
