/* Zivra Booking admin: image picker and free-time loader. */
jQuery(function ($) {
  $(document).on('click', '.zb-pick-img', function (e) {
    e.preventDefault();
    var box = $(this).closest('.zb-img');
    var frame = wp.media({ title: 'Choose image', multiple: false, library: { type: 'image' } });
    frame.on('select', function () {
      var a = frame.state().get('selection').first().toJSON();
      box.find('input').val(a.id);
      box.find('img').attr('src', (a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url)).prop('hidden', false);
    });
    frame.open();
  });
  $(document).on('click', '.zb-clear-img', function (e) {
    e.preventDefault();
    var box = $(this).closest('.zb-img'); box.find('input').val(0); box.find('img').prop('hidden', true);
  });

  function loadTimes(form) {
    var date = form.find('.zb-date').val(), sel = form.find('.zb-timesel');
    var service = form.find('.zb-svcsel').length ? form.find('.zb-svcsel').val() : form.data('service');
    var staff = form.find('.zb-stsel').length ? form.find('.zb-stsel').val() : form.data('staff');
    if (!date || !service) return;
    sel.html('<option value="">Loading…</option>');
    $.getJSON(ZB_ADMIN.rest + 'slots', { service: service, staff: staff || 0, date: date, ref: form.data('ref') || '', key: form.data('key') || '' })
      .done(function (slots) {
        var free = slots.filter(function (s) { return s.free !== false; });
        if (!free.length) { sel.html('<option value="">No free times this day</option>'); return; }
        sel.html(free.map(function (s) { return '<option value="' + s.time + '">' + s.time + '</option>'; }).join(''));
      })
      .fail(function () { sel.html('<option value="">Could not load times</option>'); });
  }
  $('.zb-move').each(function () {
    var f = $(this);
    f.on('change', '.zb-date, .zb-svcsel, .zb-stsel', function () { loadTimes(f); });
    loadTimes(f);
  });

  // Emails tab: only show the rows that belong to the chosen way of sending.
  var method = $('select[name="zb[mail_method]"]');
  if (method.length) {
    var swap = function () {
      var v = method.val();
      $('.zb-m').hide();
      $('.zb-m-' + v).show();
    };
    method.on('change', swap);
    swap();
  }
});