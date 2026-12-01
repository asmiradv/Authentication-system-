$(function () {
  const token = localStorage.getItem(App.TOKEN_KEY);
  if (!token) { window.location.replace('login.html'); return; }

  const $alert = $('#alertBox');
  const confirmModal = new bootstrap.Modal(document.getElementById('confirmModal'));
  let pending = null; // the validated data waiting for the user's "Yes"

  App.limitDob($('#dob'));
  App.bindAge($('#dob'), $('#age'));

  function endSession() {
    localStorage.removeItem(App.TOKEN_KEY);
    window.location.replace('login.html');
  }
  function api(method, data) {
    return $.ajax({ url: 'php/profile.php', method: method, data: data, dataType: 'json', headers: { 'X-Auth-Token': token } })
      .fail(function (xhr) { if (xhr.status === 401) endSession(); });
  }

  function render(user, p) {
    const shown = p.name || user.username;
    $('#displayName').text(shown);
    $('#displayUser').text('@' + user.username);
    $('#avatar').text(shown.charAt(0).toUpperCase());
    $('#viewEmail').text(user.email);
    $('#viewAge').text(p.age !== null && p.age !== '' ? p.age : 'Not set');
    $('#viewSince').text(new Date(user.created_at.replace(' ', 'T') + 'Z').toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' }));
    const $i = $('#viewInterests').empty();
    if (p.interests && p.interests.length) p.interests.forEach(function (t) { $i.append($('<span class="chip">').text(t)); });
    else $i.text('None added yet');
  }
  function fillForm(p) {
    $('#name').val(p.name); $('#dob').val(p.dob).trigger('change');
    $('#contact').val(p.contact); $('#bio').val(p.bio); $('#interests').val((p.interests || []).join(', '));
  }

  let currentUser = null;
  api('GET').done(function (res) { currentUser = res.user; render(res.user, res.profile); fillForm(res.profile); })
            .fail(function (xhr) { if (xhr.status !== 401) App.showAlert($alert, 'danger', App.errMsg(xhr)); });

  // Step 1: validate, then ask "are you sure?"
  $('#profileForm').on('submit', function (e) {
    e.preventDefault();
    if (!currentUser) return;
    const d = {
      action: 'update',
      name: $.trim($('#name').val()),
      dob: $('#dob').val(),
      contact: $.trim($('#contact').val()),
      interests: $.trim($('#interests').val()),
      bio: $.trim($('#bio').val())
    };
    const ok = App.validateForm([
      [$('#name'), App.check.name(d.name)],
      [$('#dob'), App.check.dob(d.dob)],
      [$('#contact'), App.check.contact(d.contact)],
      [$('#interests'), App.check.interests(d.interests)],
      [$('#bio'), App.check.bio(d.bio)]
    ]);
    if (!ok) { App.showAlert($alert, 'danger', 'Please fix the highlighted fields.'); return; }

    $alert.empty();
    pending = d;
    confirmModal.show();
  });

  // Step 2: the user clicked "Yes, save"
  $('#confirmSave').on('click', function () {
    if (!pending) return;
    const d = pending;
    pending = null;
    confirmModal.hide();

    const $btn = $('#saveBtn').prop('disabled', true).text('Saving…');
    api('POST', d)
      .done(function (res) { App.showAlert($alert, 'success', res.message); render(currentUser, res.profile); fillForm(res.profile); })
      .fail(function (xhr) { if (xhr.status !== 401) App.showAlert($alert, 'danger', App.errMsg(xhr)); })
      .always(function () { $btn.prop('disabled', false).text('Save changes'); });
  });

  $('#logoutBtn').on('click', function () {
    api('POST', { action: 'logout' }).always(endSession);
  });
});