$(function () {
  const token = new URLSearchParams(window.location.search).get('token') || '';
  const $alert = $('#alertBox');
  const $form = $('#resetForm');

  function badLink(msg) {
    $form.hide();
    $('#newLink').removeClass('d-none');
    App.showAlert($alert, 'danger', msg);
  }

  if (!/^[a-f0-9]{64}$/.test(token)) { badLink('This reset link is invalid or has expired.'); return; }

  // Check the link before showing the form
  $.ajax({ url: 'php/reset.php', method: 'GET', data: { token: token }, dataType: 'json' })
    .fail(function (xhr) { badLink(App.errMsg(xhr)); });

  $form.on('submit', function (e) {
    e.preventDefault();
    const pw = $('#password').val();
    const cf = $('#confirm_password').val();
    const ok = App.validateForm([
      [$('#password'), App.check.password(pw)],
      [$('#confirm_password'), App.check.confirm(cf, pw)]
    ]);
    if (!ok) return;

    const $btn = $('#submitBtn').prop('disabled', true).text('Saving…');
    $.ajax({ url: 'php/reset.php', method: 'POST', dataType: 'json',
             data: { token: token, password: pw, confirm_password: cf } })
      .done(function (res) {
        $form.hide();
        App.showAlert($alert, 'success', res.message + ' Redirecting to login…');
        setTimeout(function () { window.location.href = 'login.html'; }, 1500);
      })
      .fail(function (xhr) {
        App.showAlert($alert, 'danger', App.errMsg(xhr));
        $btn.prop('disabled', false).text('Save new password');
      });
  });
});
