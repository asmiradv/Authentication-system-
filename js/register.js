$(function () {
  if (localStorage.getItem(App.TOKEN_KEY)) { window.location.replace('profile.html'); return; }

  const $alert = $('#alertBox');
  App.limitDob($('#dob'));
  App.bindAge($('#dob'), $('#age'));

  $('#registerForm').on('submit', function (e) {
    e.preventDefault(); // no traditional submission; data is sent with AJAX
    const d = {
      username: $.trim($('#username').val()),
      email: $.trim($('#email').val()),
      password: $('#password').val(),
      confirm_password: $('#confirm_password').val(),
      name: $.trim($('#name').val()),
      dob: $('#dob').val(),
      contact: $.trim($('#contact').val()),
      interests: $.trim($('#interests').val()),
      bio: $.trim($('#bio').val())
    };

    const ok = App.validateForm([
      [$('#username'), App.check.username(d.username)],
      [$('#email'), App.check.email(d.email)],
      [$('#password'), App.check.password(d.password, d.username)],
      [$('#confirm_password'), App.check.confirm(d.confirm_password, d.password)],
      [$('#name'), App.check.name(d.name)],
      [$('#dob'), App.check.dob(d.dob)],
      [$('#contact'), App.check.contact(d.contact)],
      [$('#interests'), App.check.interests(d.interests)],
      [$('#bio'), App.check.bio(d.bio)]
    ]);
    if (!ok) { App.showAlert($alert, 'danger', 'Please fix the highlighted fields.'); return; }

    const $btn = $('#submitBtn').prop('disabled', true).text('Creating account…');
    $.ajax({ url: 'php/register.php', method: 'POST', data: d, dataType: 'json' })
      .done(function (res) {
        App.showAlert($alert, 'success', res.message + ' Redirecting to login…');
        setTimeout(function () { window.location.href = 'login.html'; }, 1200);
      })
      .fail(function (xhr) {
        App.showAlert($alert, 'danger', App.errMsg(xhr));
        $btn.prop('disabled', false).text('Create account');
      });
  });
});
