/* Shared helpers: validation, alerts, age calculation */
window.App = (function ($) {
  'use strict';
  const TOKEN_KEY = 'auth_token';

  function showAlert($box, type, msg) {
    $box.empty().append($('<div class="alert alert-' + type + '">').text(msg));
    if ($box[0]) $box[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function errMsg(xhr) {
    return (xhr.responseJSON && xhr.responseJSON.message) ||
      'Could not reach the server. Check your connection and try again.';
  }

  function pad(n) { return String(n).padStart(2, '0'); }
  function isoToday() {
    const d = new Date();
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
  }

  function validDate(iso) {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || '');
    if (!m) return false;
    const d = new Date(+m[1], +m[2] - 1, +m[3]);
    return d.getFullYear() === +m[1] && d.getMonth() === +m[2] - 1 && d.getDate() === +m[3];
  }

  function calcAge(iso) {
    if (!validDate(iso)) return null;
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso);
    const t = new Date();
    let age = t.getFullYear() - +m[1];
    const month = t.getMonth() + 1;
    if (month < +m[2] || (month === +m[2] && t.getDate() < +m[3])) age--;
    return age;
  }

  // Each check returns an error message, or '' when the value is fine.
  const check = {
    username: function (v) {
      return /^[A-Za-z0-9_]{3,30}$/.test(v) ? '' : 'Use 3-30 letters, numbers or underscores.';
    },
    email: function (v) {
      return (v.length <= 254 && /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) ? '' : 'Enter a valid email address.';
    },
    password: function (v, username) {
      if (v.length < 8 || v.length > 72) return 'Use 8-72 characters.';
      if (!/[A-Za-z]/.test(v) || !/\d/.test(v)) return 'Include at least one letter and one number.';
      if (username && v.toLowerCase().indexOf(username.toLowerCase()) !== -1) return 'Password must not contain your username.';
      return '';
    },
    confirm: function (v, pw) { return v === pw ? '' : 'Passwords do not match.'; },
    name: function (v) {
      if (!v) return 'Enter your full name.';
      return /^[\p{L}\p{M}][\p{L}\p{M} .'-]{1,79}$/u.test(v) ? '' : 'Use letters, spaces, dots, hyphens or apostrophes (2-80 characters).';
    },
    dob: function (v) {
      if (!v) return 'Enter your date of birth.';
      if (!validDate(v)) return 'Enter a valid date of birth.';
      const a = calcAge(v);
      if (a < 0) return 'Date of birth cannot be in the future.';
      if (a < 13) return 'You must be at least 13 years old.';
      if (a > 120) return 'Enter a valid date of birth.';
      return '';
    },
    contact: function (v) {
      if (!v) return '';
      const digits = v.replace(/\D/g, '');
      return (/^\+?[0-9\s\-()]+$/.test(v) && digits.length >= 7 && digits.length <= 15) ? '' : 'Enter a valid number (7-15 digits).';
    },
    interests: function (v) {
      const items = v.split(',').map(function (s) { return $.trim(s); }).filter(Boolean);
      if (items.some(function (s) { return s.length < 2 || s.length > 30; })) return 'Each interest must be 2-30 characters.';
      const unique = {};
      items.forEach(function (s) { unique[s.toLowerCase()] = 1; });
      return Object.keys(unique).length > 10 ? 'Add up to 10 interests.' : '';
    },
    bio: function (v) { return v.length <= 500 ? '' : 'Bio can be up to 500 characters.'; }
  };

  function setError($input, msg) {
    $input.toggleClass('is-invalid', !!msg);
    let $fb = $input.siblings('.invalid-feedback');
    if (!$fb.length) $fb = $('<div class="invalid-feedback">').insertAfter($input);
    $fb.text(msg || '');
    return !msg;
  }

  // pairs: [[$input, errorMessage], ...]. Marks every bad field and focuses the first one.
  function validateForm(pairs) {
    let ok = true, first = null;
    pairs.forEach(function (p) {
      if (!setError(p[0], p[1])) { ok = false; first = first || p[0]; }
    });
    if (first) first.trigger('focus');
    return ok;
  }

  function limitDob($dob) {
    const y = new Date().getFullYear();
    $dob.attr('max', isoToday()).attr('min', (y - 120) + '-01-01');
  }

  function bindAge($dob, $age) {
    function update() {
      const a = calcAge($dob.val());
      $age.val(a !== null && a >= 0 && a <= 120 ? a : '');
    }
    $dob.on('input change', update);
    update();
  }

  $(document).on('input', '.is-invalid', function () { $(this).removeClass('is-invalid'); });

  return { TOKEN_KEY: TOKEN_KEY, showAlert: showAlert, errMsg: errMsg, check: check,
           validateForm: validateForm, limitDob: limitDob, bindAge: bindAge };
})(jQuery);
