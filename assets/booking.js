/* Zivra Booking: booking form and manage page. No build step, no libraries. */
(function () {
  'use strict';
  var API = (window.ZB_CFG && window.ZB_CFG.rest) || '/wp-json/zivra/v1/';

  /* ---------- helpers ---------- */
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function qs(o) { return Object.keys(o).filter(function (k) { return o[k] !== '' && o[k] != null; }).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(o[k]); }).join('&'); }
  function get(path, params) {
    return fetch(API + path + (params ? (API.indexOf('?') > -1 ? '&' : '?') + qs(params) : ''), { credentials: 'same-origin' }).then(parse);
  }
  function post(path, body) {
    return fetch(API + path, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }).then(parse);
  }
  function parse(r) {
    return r.json().catch(function () { return {}; }).then(function (j) {
      if (!r.ok) { var e = new Error((j && j.message) || 'Something went wrong. Please try again.'); e.status = r.status; throw e; }
      return j;
    });
  }
  var DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  function d(str) { var p = str.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }
  function longDate(str) { var x = d(str); return ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][x.getDay()] + ' ' + x.getDate() + ' ' + ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'][x.getMonth()]; }
  function tick() { return '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>'; }

  /* ---------- date + time picker (shared by booking and reschedule) ---------- */
  function Picker(host, opts) {
    this.host = host; this.o = opts; this.date = ''; this.time = ''; this.staffFor = {};
  }
  Picker.prototype.load = function () {
    var self = this;
    self.host.innerHTML = '<p class="zb-muted" aria-live="polite">Finding free days…</p>';
    return get('days', { service: self.o.service, staff: self.o.staff || 0, count: 28 }).then(function (days) {
      self.days = days;
      var free = days.filter(function (x) { return x.free; });
      var want = free.filter(function (x) { return x.date === self.o.date; })[0];
      var first = want || free[0];
      self.pre = want ? self.o.time : '';
      self.render();
      if (first) self.pick(first.date); else self.host.querySelector('.zb-times').innerHTML = '<p class="zb-muted">No free times in the next few weeks. Please call us.</p>';
    }).catch(function (e) { self.host.innerHTML = '<p class="zb-err">' + esc(e.message) + '</p>'; });
  };
  Picker.prototype.render = function () {
    var chips = this.days.map(function (x) {
      var t = d(x.date);
      return '<button type="button" class="zb-day" data-date="' + x.date + '"' + (x.free ? '' : ' disabled aria-disabled="true"') + ' aria-pressed="false"><small>' + DAYS[t.getDay()] + '</small><b>' + t.getDate() + '</b><small>' + MONTHS[t.getMonth()] + '</small></button>';
    }).join('');
    this.host.innerHTML = '<div class="zb-days-wrap"><button type="button" class="zb-scroll zb-scroll-l" aria-label="Earlier dates">‹</button><div class="zb-days" role="group" aria-label="Choose a day">' + chips + '</div><button type="button" class="zb-scroll zb-scroll-r" aria-label="Later dates">›</button></div><div class="zb-times" aria-live="polite"></div>';
    var self = this, row = this.host.querySelector('.zb-days');
    this.host.querySelectorAll('.zb-day').forEach(function (b) { b.addEventListener('click', function () { self.pick(b.dataset.date); }); });
    this.host.querySelector('.zb-scroll-l').addEventListener('click', function () { row.scrollBy({ left: -row.clientWidth * 0.8, behavior: 'smooth' }); });
    this.host.querySelector('.zb-scroll-r').addEventListener('click', function () { row.scrollBy({ left: row.clientWidth * 0.8, behavior: 'smooth' }); });
  };
  Picker.prototype.pick = function (date) {
    var self = this; self.date = date; self.time = '';
    self.host.querySelectorAll('.zb-day').forEach(function (b) { var on = b.dataset.date === date; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on); });
    var box = self.host.querySelector('.zb-times');
    box.innerHTML = '<p class="zb-muted">Loading times…</p>';
    if (self.o.onChange) self.o.onChange();
    get('slots', { service: self.o.service, staff: self.o.staff || 0, date: date, ref: self.o.ref || '', key: self.o.key || '' }).then(function (slots) {
      if (self.date !== date) return;
      if (!slots.length) { box.innerHTML = '<p class="zb-muted">We are closed on this day. Please choose another day.</p>'; return; }
      var groups = { Morning: [], Afternoon: [], Evening: [] }, free = 0;
      slots.forEach(function (s) {
        var h = +s.time.slice(0, 2);
        if (s.free !== false) { free++; self.staffFor[s.time] = s.staff; }
        (h < 12 ? groups.Morning : h < 17 ? groups.Afternoon : groups.Evening).push(s);
      });
      var legend = '<ul class="zb-key"><li><i class="zb-k-open"></i>Free</li><li><i class="zb-k-on"></i>Your choice</li><li><i class="zb-k-taken"></i>Already booked</li></ul>';
      box.innerHTML = '<div class="zb-thead"><p class="zb-label">Times on ' + esc(longDate(date)) + '</p>' + legend + '</div>' +
        (free ? '' : '<p class="zb-note">Every time on this day is taken. Please pick another day.</p>') +
        Object.keys(groups).filter(function (g) { return groups[g].length; }).map(function (g) {
          return '<div class="zb-tgroup"><small>' + g + '</small><div class="zb-tgrid">' + groups[g].map(function (s) {
            return s.free === false
              ? '<button type="button" class="zb-time zb-taken" disabled aria-disabled="true" title="Already booked">' + s.time + '<small>Booked</small></button>'
              : '<button type="button" class="zb-time" data-time="' + s.time + '" aria-pressed="false">' + s.time + '</button>';
          }).join('') + '</div></div>';
        }).join('');
      box.querySelectorAll('.zb-time:not(.zb-taken)').forEach(function (b) {
        b.addEventListener('click', function () {
          self.time = b.dataset.time;
          box.querySelectorAll('.zb-time').forEach(function (x) { var on = x === b; x.classList.toggle('on', on); x.setAttribute('aria-pressed', on); });
          if (self.o.onChange) self.o.onChange();
        });
      });
      if (self.pre) { // coming back to this step: keep the time they already chose
        var again = box.querySelector('.zb-time[data-time="' + self.pre + '"]');
        self.pre = '';
        if (again) again.click();
      }
    }).catch(function (e) { box.innerHTML = '<p class="zb-err">' + esc(e.message) + '</p>'; });
  };

  /* ---------- booking form ---------- */
  function Booking(root) {
    this.root = root; this.st = { service: null, staff: 0 }; this.cfg = null;
  }
  Booking.prototype.start = function () {
    var self = this;
    get('config').then(function (cfg) {
      self.cfg = cfg;
      if (!cfg.services.length) { self.root.innerHTML = '<p class="zb-muted">Online booking is not open yet. Please call us.</p>'; return; }
      var pre = self.root.dataset.service, preStaff = +self.root.dataset.staff || 0;
      var match = cfg.services.filter(function (s) { return s.slug === pre || String(s.id) === pre; })[0];
      if (preStaff) self.st.staff = preStaff;
      self.shell();
      if (match) self.chooseService(match.id, true); else self.go(1);
    }).catch(function (e) { self.root.innerHTML = '<p class="zb-err">' + esc(e.message) + '</p>'; });
  };
  Booking.prototype.steps = function () {
    var s = [{ k: 1, t: 'Treatment' }];
    if (this.cfg.staffStep) s.push({ k: 2, t: 'Who' });
    s.push({ k: 3, t: 'Day and time' }, { k: 4, t: 'Your details' });
    return s;
  };
  Booking.prototype.shell = function () {
    var self = this;
    this.root.innerHTML = '<ol class="zb-steps" aria-label="Booking steps">' + this.steps().map(function (s, i) {
      return '<li data-k="' + s.k + '"><button type="button" disabled><span>' + (i + 1) + '</span>' + s.t + '</button></li>';
    }).join('') + '</ol><div class="zb-body"></div><div class="zb-sum" hidden></div>';
    this.body = this.root.querySelector('.zb-body');
    this.root.querySelectorAll('.zb-steps button').forEach(function (b) {
      b.addEventListener('click', function () { self.go(+b.parentNode.dataset.k); });
    });
  };
  /* Steps already passed stay clickable, so the patient can go back and change an answer. */
  Booking.prototype.mark = function (k) {
    this.root.querySelectorAll('.zb-steps li').forEach(function (li) {
      var n = +li.dataset.k, btn = li.querySelector('button');
      li.classList.toggle('on', n === k);
      li.classList.toggle('done', n < k);
      btn.disabled = n >= k;
      if (n === k) { li.setAttribute('aria-current', 'step'); } else { li.removeAttribute('aria-current'); }
      btn.title = n < k ? 'Go back and change this' : '';
    });
  };
  Booking.prototype.service = function () { var id = this.st.service; return this.cfg.services.filter(function (s) { return s.id === id; })[0]; };
  Booking.prototype.staffObj = function (id) { return this.cfg.staff.filter(function (s) { return s.id === id; })[0]; };
  Booking.prototype.summary = function () {
    var sv = this.service(), el = this.root.querySelector('.zb-sum');
    if (!sv) { el.hidden = true; return; }
    var parts = ['<b>' + esc(sv.name) + '</b>' + (sv.price ? ' · ' + esc(sv.price) : '') + ' · ' + sv.duration + ' min'];
    if (this.cfg.staffStep) { var stf = this.st.staff ? this.staffObj(this.st.staff) : null; parts.push(stf ? esc(stf.name) : 'Anyone available'); }
    if (this.picker && this.picker.date && this.picker.time) parts.push(esc(longDate(this.picker.date)) + ', ' + this.picker.time);
    el.innerHTML = parts.join('<i>·</i>'); el.hidden = false;
  };
  Booking.prototype.focusTop = function () {
    var h = this.body.querySelector('h3'); if (h) { h.setAttribute('tabindex', '-1'); h.focus({ preventScroll: true }); }
    var r = this.root.getBoundingClientRect(); if (r.top < 0) this.root.scrollIntoView({ behavior: 'smooth', block: 'start' });
  };
  Booking.prototype.go = function (k) {
    var self = this; this.mark(k); this.summary();
    if (k === 1) {
      this.body.innerHTML = '<h3>Choose a treatment</h3><div class="zb-svcs">' + this.cfg.services.map(function (s) {
        return '<button type="button" class="zb-svc' + (self.st.service === s.id ? ' on' : '') + '" data-id="' + s.id + '">' + (s.image ? '<img src="' + esc(s.image) + '" alt="" loading="lazy">' : '') + '<span class="zb-svc-t"><b>' + esc(s.name) + '</b>' + (s.description ? '<small>' + esc(s.description) + '</small>' : '') + '</span><span class="zb-svc-m">' + (s.price ? '<b>' + esc(s.price) + '</b>' : '') + '<small>' + s.duration + ' min</small></span></button>';
      }).join('') + '</div>';
      this.body.querySelectorAll('.zb-svc').forEach(function (b) { b.addEventListener('click', function () { self.chooseService(+b.dataset.id); }); });
    }
    if (k === 2) {
      var sv = this.service(), list = this.cfg.staff.filter(function (s) { return sv.staff.indexOf(s.id) > -1; });
      var cards = (this.cfg.anyStaff ? [{ id: 0, name: 'Anyone available', role: 'Shows the most free times' }] : []).concat(list);
      this.body.innerHTML = '<h3>Who would you like to see?</h3><div class="zb-staff">' + cards.map(function (s) {
        return '<button type="button" class="zb-person' + (self.st.staff === s.id ? ' on' : '') + '" data-id="' + s.id + '">' + (s.image ? '<img src="' + esc(s.image) + '" alt="">' : '<span class="zb-av">' + (s.id ? esc(s.name.replace(/^Dr\.?\s+/i, '').charAt(0)) : '★') + '</span>') + '<span><b>' + esc(s.name) + '</b><small>' + esc(s.role || '') + '</small></span></button>';
      }).join('') + '</div><div class="zb-nav"><button type="button" class="zb-back">Back</button></div>';
      this.body.querySelectorAll('.zb-person').forEach(function (b) { b.addEventListener('click', function () { self.st.staff = +b.dataset.id; self.go(3); }); });
      this.body.querySelector('.zb-back').addEventListener('click', function () { self.go(1); });
    }
    if (k === 3) {
      this.body.innerHTML = '<h3>Pick a day and time</h3><div class="zb-pick"></div><div class="zb-nav"><button type="button" class="zb-back">Back</button><button type="button" class="zb-next zb-btn" disabled>Continue</button></div>';
      var next = this.body.querySelector('.zb-next'), had = this.picker || {};
      this.picker = new Picker(this.body.querySelector('.zb-pick'), { service: this.st.service, staff: this.st.staff, date: had.date || '', time: had.time || '', onChange: function () { next.disabled = !self.picker.time; self.summary(); } });
      this.picker.load();
      this.body.querySelector('.zb-back').addEventListener('click', function () { self.go(self.cfg.staffStep ? 2 : 1); });
      next.addEventListener('click', function () { if (self.picker.time) self.go(4); });
    }
    if (k === 4) this.form();
    this.focusTop();
  };
  Booking.prototype.chooseService = function (id, silent) {
    this.st.service = id;
    var sv = this.service();
    if (this.st.staff && sv.staff.indexOf(this.st.staff) === -1) this.st.staff = 0;
    if (!this.cfg.anyStaff && !this.st.staff && sv.staff.length === 1) this.st.staff = sv.staff[0];
    this.go(this.cfg.staffStep ? 2 : 3);
  };
  Booking.prototype.form = function () {
    var self = this, f = this.cfg.fields, c = this.cfg;
    this.body.innerHTML = '<h3>Your details</h3><form class="zb-form" novalidate>' +
      '<div class="zb-row"><label>Full name<input name="name" autocomplete="name" required></label></div>' +
      '<div class="zb-row zb-2"><label>Email<input name="email" type="email" autocomplete="email" required></label><label>Phone' + (f.phoneRequired ? '' : ' <small>(optional)</small>') + '<input name="phone" type="tel" autocomplete="tel"' + (f.phoneRequired ? ' required' : '') + '></label></div>' +
      (f.newPatient ? '<fieldset class="zb-row zb-radio"><legend>Have you been to us before?</legend><label><input type="radio" name="new_patient" value="0" checked> Yes, I have</label><label><input type="radio" name="new_patient" value="1"> No, I am new</label></fieldset>' : '') +
      (f.patientType ? '<div class="zb-row"><label>Appointment type<select name="patient_type">' + f.patientTypes.map(function (t) { return '<option>' + esc(t) + '</option>'; }).join('') + '</select></label></div>' : '') +
      (f.notes ? '<div class="zb-row"><label>Anything we should know? <small>(optional)</small><textarea name="notes" rows="3" placeholder="For example: I am a nervous patient"></textarea></label></div>' : '') +
      '<div class="zb-hp" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>' +
      (c.consent ? '<div class="zb-row"><label class="zb-check"><input type="checkbox" name="consent" required> <span>' + esc(c.consent) + (c.privacy ? ' <a href="' + esc(c.privacy) + '" target="_blank" rel="noopener">Privacy notice</a>' : '') + '</span></label></div>' : '') +
      '<p class="zb-err" role="alert" hidden></p>' +
      '<div class="zb-nav"><button type="button" class="zb-back">Back</button><button type="submit" class="zb-btn">' + (c.confirm === 'manual' ? 'Send booking request' : 'Confirm booking') + '</button></div></form>';
    var form = this.body.querySelector('form'), err = form.querySelector('.zb-err');
    this.body.querySelector('.zb-back').addEventListener('click', function () { self.go(3); });
    form.addEventListener('input', function () { err.hidden = true; });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(form), bad = '';
      if ((fd.get('name') || '').trim().length < 2) bad = 'Please enter your full name.';
      else if (!/^\S+@\S+\.\S+$/.test(fd.get('email') || '')) bad = 'Please enter a valid email address.';
      else if (f.phoneRequired && (fd.get('phone') || '').replace(/\D/g, '').length < 7) bad = 'Please enter a phone number we can call.';
      else if (c.consent && !fd.get('consent')) bad = 'Please tick the box to agree.';
      if (bad) { err.textContent = bad; err.hidden = false; return; }
      err.hidden = true;
      var btn = form.querySelector('[type=submit]'); btn.disabled = true; btn.textContent = 'Booking…';
      var staff = self.st.staff || 0;
      post('book', {
        service: self.st.service, staff: staff, date: self.picker.date, time: self.picker.time,
        name: fd.get('name'), email: fd.get('email'), phone: fd.get('phone') || '', new_patient: fd.get('new_patient') === '1',
        patient_type: fd.get('patient_type') || '', notes: fd.get('notes') || '', consent: !!fd.get('consent'), website: fd.get('website') || ''
      }).then(function (b) { self.done(b); }).catch(function (e2) {
        err.textContent = e2.message; err.hidden = false; btn.disabled = false; btn.textContent = 'Try again';
        if (e2.status === 409) { var back = document.createElement('button'); back.type = 'button'; back.className = 'zb-link'; back.textContent = 'Choose another time'; back.onclick = function () { self.go(3); }; err.appendChild(document.createTextNode(' ')); err.appendChild(back); }
      });
    });
  };
  Booking.prototype.done = function (b) {
    var self = this, pending = b.status === 'pending';
    this.root.querySelector('.zb-steps').hidden = true; this.root.querySelector('.zb-sum').hidden = true;
    this.body.innerHTML = '<div class="zb-done"><span class="zb-done-i">' + tick() + '</span><h3>' + (pending ? 'Request sent' : 'You are booked in') + '</h3>' +
      '<p>' + (pending ? 'We will confirm by email shortly.' : 'We have emailed your confirmation to you.') + '</p>' +
      '<dl class="zb-card"><div><dt>Treatment</dt><dd>' + esc(b.service) + '</dd></div><div><dt>When</dt><dd>' + esc(b.date_label) + ', ' + esc(b.time) + '</dd></div>' + (this.cfg.staffStep && b.staff ? '<div><dt>With</dt><dd>' + esc(b.staff) + '</dd></div>' : '') + '<div><dt>Booking ref</dt><dd>' + esc(b.ref) + '</dd></div></dl>' +
      '<div class="zb-acts"><a class="zb-btn" href="' + esc(b.gcal) + '" target="_blank" rel="noopener">Add to Google Calendar</a><a class="zb-btn zb-ghost" href="' + esc(b.ics) + '">Apple / Outlook calendar</a></div>' +
      '<p class="zb-muted">Need to change it? Use the link in your email, or <a href="' + esc(b.manageUrl) + '">manage your booking here</a>.</p>' +
      '<button type="button" class="zb-link zb-again">Book another appointment</button></div>';
    this.body.querySelector('.zb-again').addEventListener('click', function () { self.st = { service: null, staff: 0 }; self.picker = null; self.shell(); self.go(1); });
    this.focusTop();
  };

  /* ---------- manage page ---------- */
  function Manage(root) { this.root = root; }
  Manage.prototype.start = function () {
    var p = new URLSearchParams(location.search);
    this.ref = p.get('zb_ref') || ''; this.key = p.get('zb_key') || '';
    if (!this.ref || !this.key) return this.findForm();
    this.call('get');
  };
  Manage.prototype.call = function (action, extra) {
    var self = this, body = { action: action, ref: this.ref, key: this.key };
    Object.keys(extra || {}).forEach(function (k) { body[k] = extra[k]; });
    return post('manage', body).then(function (b) { self.b = b; self.show(action); }).catch(function (e) {
      if (action === 'get') { self.root.innerHTML = '<p class="zb-err">' + esc(e.message) + '</p>'; self.findForm(true); }
      else { var er = self.root.querySelector('.zb-err'); if (er) { er.textContent = e.message; er.hidden = false; } }
    });
  };
  Manage.prototype.show = function (action) {
    var self = this, b = this.b, cancelled = b.status === 'cancelled';
    var badge = { confirmed: 'Confirmed', pending: 'Waiting for confirmation', cancelled: 'Cancelled', completed: 'Completed', no_show: 'Missed' }[b.status] || b.status;
    var note = action === 'cancel' ? '<p class="zb-ok" role="status">Your appointment has been cancelled. We have emailed you to confirm.</p>' : action === 'reschedule' ? '<p class="zb-ok" role="status">Done. Your appointment has been moved and we have emailed you the new time.</p>' : '';
    this.root.innerHTML = '<div class="zb-mg">' + note + '<h3>Your appointment</h3><span class="zb-badge zb-' + esc(b.status) + '">' + esc(badge) + '</span>' +
      '<dl class="zb-card"><div><dt>Name</dt><dd>' + esc(b.name) + '</dd></div><div><dt>Treatment</dt><dd>' + esc(b.service) + '</dd></div><div><dt>When</dt><dd>' + esc(b.date_label) + ', ' + esc(b.time) + '</dd></div>' + (b.staff ? '<div><dt>With</dt><dd>' + esc(b.staff) + '</dd></div>' : '') + '<div><dt>Booking ref</dt><dd>' + esc(b.ref) + '</dd></div></dl>' +
      (cancelled ? '' : b.can_change ? '<div class="zb-acts"><button type="button" class="zb-btn zb-move">Change date or time</button><button type="button" class="zb-btn zb-ghost zb-cancel">Cancel appointment</button></div>' : '<p class="zb-muted">This appointment can no longer be changed online. Please call the practice.</p>') +
      (cancelled ? '' : '<p class="zb-muted"><a href="' + esc(b.gcal) + '" target="_blank" rel="noopener">Add to Google Calendar</a> · <a href="' + esc(b.ics) + '">Apple / Outlook</a></p>') +
      '<div class="zb-mg-x"></div><p class="zb-err" role="alert" hidden></p></div>';
    var x = this.root.querySelector('.zb-mg-x');
    var mv = this.root.querySelector('.zb-move'), cn = this.root.querySelector('.zb-cancel');
    if (cn) cn.addEventListener('click', function () {
      x.innerHTML = '<div class="zb-confirm" role="alertdialog" aria-label="Cancel appointment"><p>Are you sure you want to cancel this appointment?</p><div class="zb-acts"><button type="button" class="zb-btn zb-danger zb-yes">Yes, cancel it</button><button type="button" class="zb-btn zb-ghost zb-no">Keep it</button></div></div>';
      x.querySelector('.zb-no').onclick = function () { x.innerHTML = ''; };
      x.querySelector('.zb-yes').onclick = function () { this.disabled = true; this.textContent = 'Cancelling…'; self.call('cancel'); };
      x.querySelector('.zb-yes').focus();
    });
    if (mv) mv.addEventListener('click', function () {
      x.innerHTML = '<h3>Choose a new day and time</h3><div class="zb-pick"></div><div class="zb-nav"><button type="button" class="zb-back">Close</button><button type="button" class="zb-btn zb-save" disabled>Move my appointment</button></div>';
      var save = x.querySelector('.zb-save');
      var pk = new Picker(x.querySelector('.zb-pick'), { service: b.service_id, staff: b.staff_id || 0, ref: self.ref, key: self.key, onChange: function () { save.disabled = !pk.time; } });
      pk.load();
      x.querySelector('.zb-back').onclick = function () { x.innerHTML = ''; };
      save.onclick = function () { save.disabled = true; save.textContent = 'Saving…'; self.call('reschedule', { date: pk.date, time: pk.time }); };
    });
  };
  Manage.prototype.findForm = function (append) {
    var html = '<form class="zb-form zb-find" novalidate><h3>Find your booking</h3><p class="zb-muted">Enter your booking reference and email. We will email you a link to manage it.</p>' +
      '<div class="zb-row zb-2"><label>Booking reference<input name="ref" required placeholder="ZB-123456"></label><label>Email<input name="email" type="email" required autocomplete="email"></label></div>' +
      '<p class="zb-ok" role="status" hidden></p><div class="zb-nav"><span></span><button class="zb-btn" type="submit">Email me the link</button></div></form>';
    if (append) this.root.insertAdjacentHTML('beforeend', html); else this.root.innerHTML = html;
    var f = this.root.querySelector('.zb-find');
    f.addEventListener('submit', function (e) {
      e.preventDefault(); var fd = new FormData(f), ok = f.querySelector('.zb-ok'), btn = f.querySelector('button');
      btn.disabled = true;
      post('find', { ref: fd.get('ref'), email: fd.get('email') }).then(function (r) { ok.textContent = r.message; ok.hidden = false; }).catch(function (er) { ok.textContent = er.message; ok.hidden = false; }).then(function () { btn.disabled = false; });
    });
  };

  function boot() {
    document.querySelectorAll('.zb-book:not([data-zb-ready])').forEach(function (el) { el.setAttribute('data-zb-ready', '1'); new Booking(el).start(); });
    document.querySelectorAll('.zb-manage:not([data-zb-ready])').forEach(function (el) { el.setAttribute('data-zb-ready', '1'); new Manage(el).start(); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
  /* Elementor editor preview re-renders widgets. */
  if (window.jQuery) window.jQuery(window).on('elementor/frontend/init', function () { if (window.elementorFrontend && window.elementorFrontend.hooks) window.elementorFrontend.hooks.addAction('frontend/element_ready/zivra_booking.default', boot); });
})();
