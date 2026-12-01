$(function () {
  const $alert = $('#alertBox');

  $('#forgotForm').on('submit', function (e) {
    e.preventDefault();
    const email = $.trim($('#email').val());
    if (!App.validateForm([[$('#email'), App.check.email(email)]])) return;

    const $btn = $('#submitBtn').prop('disabled', true).text('Sending…');
    $.ajax({ url: 'php/forgot.php', method: 'POST', data: { email: email }, dataType: 'json' })
      .done(function (res) {
        App.showAlert($alert, 'success', res.message);
        
      })
      .fail(function (xhr) { App.showAlert($alert, 'danger', App.errMsg(xhr)); })
      .always(function () { $btn.prop('disabled', false).text('Send reset link'); });
  });
});
