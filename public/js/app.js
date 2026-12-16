// Small enhancements used on every page. No inline scripts are allowed by the CSP, so behaviour that
// would otherwise be an onclick attribute lives here.

// Forms with data-confirm ask before submitting (delete, archive, release…).
document.addEventListener('submit', (e) => {
  const form = e.target;
  if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) return;
  if (!window.confirm(form.dataset.confirm)) e.preventDefault();
}, true);

// Move focus to the roster preview when the page opens on it, so screen-reader users land there.
if (location.hash === '#preview') document.getElementById('preview')?.focus();

// Show chosen file names next to file inputs (helps on phones where the native control is terse).
document.querySelectorAll('input[type=file][multiple]').forEach((input) => {
  const out = document.createElement('p');
  out.className = 'hint';
  out.setAttribute('aria-live', 'polite');
  input.after(out);
  input.addEventListener('change', () => {
    const names = [...input.files].map((f) => f.name);
    out.textContent = names.length ? `Selected: ${names.join(', ')}` : '';
  });
});
