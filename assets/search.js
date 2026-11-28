(() => {
  /* confirm before deleting a job (G7) */
  document.querySelectorAll('form[data-confirm]').forEach(f =>
    f.addEventListener('submit', e => { if (!window.confirm(f.dataset.confirm)) e.preventDefault(); }));

  /* "Invite for job" list: reload the people list with the chosen job so each row shows Invite / Invited correctly */
  const sel = document.querySelector('#jobsel');
  if (sel) sel.addEventListener('change', () => sel.form.submit());

  /* search box waits briefly after the person stops typing, then searches */
  const q = document.querySelector('input[data-debounce]');
  if (q) {
    let t;
    q.addEventListener('input', () => { clearTimeout(t); t = setTimeout(() => q.form.submit(), 450); });
    if (q.value) { q.focus(); q.setSelectionRange(q.value.length, q.value.length); }   // keep typing after the reload
  }
})();