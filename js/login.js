$(function () {
  const TOKEN_KEY = 'auth_token';
  if (localStorage.getItem(TOKEN_KEY)) { window.location.replace('profile.html'); return; }

  const $alert = $('#alertBox');
  function showAlert(type, msg) {
    $alert.empty().append($('<div class="alert alert-' + type + '">').text(msg));
  }

  $('#loginForm').on('submit', function (e) {
    e.preventDefault();
    const data = { identifier: $.trim($('#identifier').val()), password: $('#password').val() };
    if (!data.identifier || !data.password) return showAlert('danger', 'Enter your username or email and your password.');

    const $btn = $('#submitBtn').prop('disabled', true).text('Logging in…');
    $.ajax({ url: 'php/login.php', method: 'POST', data: data, dataType: 'json' })
      .done(function (res) {
        localStorage.setItem(TOKEN_KEY, res.token);
        window.location.href = 'profile.html';
      })
      .fail(function (xhr) {
        const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not reach the server. Check your connection and try again.';
        showAlert('danger', msg);
        $btn.prop('disabled', false).text('Log in');
      });
  });
});
