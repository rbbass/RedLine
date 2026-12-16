// Development-only accessibility check (SPEC §8). Add ?a11y=1 to any page URL while RedLine runs in
// dev mode; axe-core (stored locally in /vendor/axe) checks the page against WCAG 2.1 AA and the
// results appear in a panel at the bottom of the page and in the browser console.
window.addEventListener('load', () => {
  setTimeout(async () => {
    const results = await window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] } });
    window.__axeResults = results;
    console.log('axe-core results', results);
    const box = document.createElement('section');
    box.className = 'a11y-report';
    box.setAttribute('aria-label', 'Accessibility check results');
    const v = results.violations;
    box.innerHTML = `<h2>Accessibility check: ${v.length ? v.length + ' problem type' + (v.length > 1 ? 's' : '') : 'no problems found'}</h2>` +
      (v.length ? '<ul>' + v.map((x) => `<li><strong>${x.impact}</strong>: ${x.help} (${x.nodes.length} element${x.nodes.length > 1 ? 's' : ''}) <code>${x.id}</code></li>`).join('') + '</ul>' : '') +
      `<p>${results.passes.length} checks passed. Automated checks don't replace testing with a keyboard and a screen reader.</p>`;
    document.body.append(box);
  }, 1500);
});
