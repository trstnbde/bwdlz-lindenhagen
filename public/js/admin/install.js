// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Torsten B. (https://github.com/trstnbde)

// Web installer as a step-by-step assistant (progressive enhancement: without JavaScript the
// form shows all sections at once and still works).

const form = document.querySelector('.install-form');

if (form) {
  const steps = [...form.querySelectorAll('.install-step')];
  const progress = document.querySelector('.install-progress');
  const nav = form.querySelector('.install-nav');
  const prev = nav.querySelector('[data-prev]');
  const next = nav.querySelector('[data-next]');
  const probeBox = form.querySelector('.install-probe');
  const dbResult = form.querySelector('[data-probe-db]');
  const dirResult = form.querySelector('[data-probe-dir]');
  const summary = form.querySelector('.install-summary');
  const blocked = !!form.querySelector('.check--fail');
  let current = document.querySelector('.install > .flash--error') ? 2 : 1;

  progress.hidden = false;
  nav.hidden = false;
  probeBox.hidden = false;
  summary.hidden = false;

  const fieldsOf = (n) => [...steps[n - 1].querySelectorAll('input, select')];

  function show(n, focus = true) {
    current = n;
    steps.forEach((s, i) => { s.hidden = i !== n - 1; });
    for (const li of progress.querySelectorAll('li')) {
      const k = Number(li.dataset.step);
      li.classList.toggle('is-done', k < n);
      if (k === n) li.setAttribute('aria-current', 'step');
      else li.removeAttribute('aria-current');
    }
    prev.disabled = n === 1;
    next.hidden = n === steps.length;
    next.disabled = n === 1 && blocked;
    if (n === steps.length) fillSummary();
    if (focus) steps[n - 1].querySelector('h2')?.focus({ preventScroll: false });
  }

  function valid(n) {
    const confirm = form.querySelector('#lead_password_confirm');
    if (n === 5 && confirm) {
      const same = confirm.value === form.querySelector('#lead_password').value;
      confirm.setCustomValidity(same ? '' : 'Die Passwörter stimmen nicht überein.');
    }
    const auth = form.querySelector('#auth_user');
    const authPw = form.querySelector('#auth_password');
    if (n === 5 && auth && authPw) {
      authPw.setCustomValidity(auth.value.trim() !== '' && authPw.value.length < 12 ? 'Mindestens 12 Zeichen für den Verzeichnisschutz.' : '');
    }
    for (const el of fieldsOf(n)) {
      if (!el.checkValidity()) {
        el.reportValidity();
        return false;
      }
    }
    return true;
  }

  async function probe() {
    dbResult.textContent = 'Prüfe …';
    dirResult.textContent = '';
    try {
      const res = await fetch('/install/check', { method: 'POST', body: new URLSearchParams(new FormData(form)), credentials: 'same-origin' });
      const data = await res.json();
      if (!res.ok) {
        dbResult.textContent = data.message || 'Prüfung nicht möglich.';
        dbResult.dataset.state = 'fail';
        return null;
      }
      dbResult.textContent = data.db.message;
      dbResult.dataset.state = data.db.ok ? 'ok' : 'fail';
      dirResult.textContent = data.dir.message;
      dirResult.dataset.state = data.dir.ok ? 'ok' : 'fail';
      return data;
    } catch {
      dbResult.textContent = 'Die Prüfung konnte nicht durchgeführt werden.';
      dbResult.dataset.state = 'fail';
      return null;
    }
  }

  function fillSummary() {
    const dl = summary.querySelector('[data-summary]');
    const rows = [
      ['Datenbank', `${form.db_user.value}@${form.db_host.value}:${form.db_port.value || '3306'}/${form.db_name.value}`],
      ['Privates Verzeichnis', form.private_dir.value],
      ['Zeitzone', form.timezone.value],
      ['IT-Raum-IPs', form.allowed_ips.value || 'keine Einschränkung'],
      ['Verzeichnisschutz', form.auth_user.value ? `Benutzer ${form.auth_user.value}` : 'nein'],
    ];
    dl.replaceChildren(...rows.flatMap(([k, v]) => {
      const dt = document.createElement('dt');
      dt.textContent = k;
      const dd = document.createElement('dd');
      dd.textContent = v;
      return [dt, dd];
    }));
  }

  for (const s of steps) s.querySelector('h2')?.setAttribute('tabindex', '-1');
  prev.addEventListener('click', () => show(current - 1));
  next.addEventListener('click', async () => {
    if (!valid(current)) return;
    if (current === 4) {
      const r = await probe();
      if (r && !r.dir.ok) {
        form.private_dir.focus();
        return;
      }
    }
    show(current + 1);
  });
  probeBox.querySelector('[data-probe]').addEventListener('click', probe);
  form.addEventListener('submit', (e) => {
    for (let n = 2; n <= steps.length; n++) {
      if (!valid(n)) {
        e.preventDefault();
        show(n);
        valid(n);
        return;
      }
    }
  });
  show(current, false);
}
