/* Accounts module: live previews on the policy and system-settings pages. Optional; the pages work without it. */
(function () {
  'use strict';

  var policy = document.querySelector('[data-policy-form]');
  if (policy) {
    var val = function (key) {
      var el = policy.querySelector('[data-policy="' + key + '"]');
      var n = el ? parseInt(el.value, 10) : NaN;
      return isNaN(n) ? null : n;
    };
    var set = function (id, text) {
      var li = document.querySelector('[data-pv="' + id + '"]');
      if (li && text) { li.textContent = text; }
    };
    var update = function () {
      var d = val('loan_period_days'), m = val('max_active_loans'), r = val('max_renewals'), h = val('hold_shelf_days');
      if (d !== null && m !== null) { set(1, 'You can borrow up to ' + m + ' books for ' + d + ' days.'); }
      if (r !== null) { set(2, r === 0 ? 'Renewals are turned off.' : 'Each loan can be renewed up to ' + r + ' times when nobody is waiting for the book.'); }
      if (h !== null) { set(3, 'A reserved book waits for you on the hold shelf for ' + h + ' days.'); }
    };
    policy.addEventListener('input', update);
  }

  var sys = document.querySelector('[data-system-form]');
  if (sys) {
    var footer = sys.querySelector('[data-footer]');
    var name = sys.querySelector('#ln');
    var len = document.querySelector('[data-footer-len]');
    var pvF = document.querySelector('[data-pv-footer]');
    var pvN = document.querySelector('[data-pv-name]');
    var sync = function () {
      if (footer && len) { len.textContent = String(footer.value.length); }
      if (footer && pvF) { pvF.textContent = footer.value; }
      if (name && pvN) { pvN.textContent = name.value; }
    };
    sys.addEventListener('input', sync);
  }
}());
