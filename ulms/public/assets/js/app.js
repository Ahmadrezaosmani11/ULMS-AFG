// Shared behaviour for every page. No inline handlers (CSP), every feature works without JS except these conveniences.
(function () {
  'use strict';

  // Show / hide password (UI-10)
  document.addEventListener('click', function (ev) {
    var eye = ev.target.closest('[data-eye]');
    if (eye) {
      var input = document.getElementById(eye.getAttribute('data-eye'));
      if (input) {
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        eye.setAttribute('aria-pressed', show ? 'true' : 'false');
      }
      return;
    }

    // Print button (UI-14)
    if (ev.target.closest('[data-print]')) {
      ev.preventDefault();
      window.print();
      return;
    }

    // Copy to clipboard (temporary password)
    var cp = ev.target.closest('[data-copy]');
    if (cp) {
      var src = document.querySelector(cp.getAttribute('data-copy'));
      if (src) {
        var text = src.textContent.trim();
        var done = function () {
          var note = document.querySelector('[data-copy-note]');
          if (note) { note.textContent = cp.getAttribute('data-copied') || 'Copied'; }
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(done, function () {});
        } else {
          var r = document.createRange();
          r.selectNodeContents(src);
          var sel = window.getSelection();
          sel.removeAllRanges();
          sel.addRange(r);
          try { document.execCommand('copy'); done(); } catch (e) { /* the text stays selected */ }
        }
      }
    }
  });

  // Phone menu: Esc closes it and returns focus to the button (JS-08)
  var mt = document.getElementById('mt');
  if (mt) {
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && mt.checked) {
        mt.checked = false;
        mt.focus();
      }
    });
  }
})();
