// Quét accessibility bằng axe-core (WCAG 2 A/AA) qua Playwright.
// Dùng: AXE_PATH=/path/axe.min.js node tools/axe.js <url> [outJson] [--login email:password] [--only color-contrast]
const { chromium } = require('playwright');
const fs = require('fs');
(async () => {
  const args = process.argv.slice(2);
  const url = args.shift();
  let out = null, login = null, only = null;
  while (args.length) {
    const a = args.shift();
    if (a === '--login') login = args.shift();
    else if (a === '--only') only = args.shift();
    else out = a;
  }
  const axeSrc = fs.readFileSync(process.env.AXE_PATH || require.resolve('axe-core/axe.min.js'), 'utf8');
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
  if (login) {
    const [email, password] = login.split(':');
    const base = new URL(url).origin;
    await page.goto(base + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', password);
    await Promise.all([page.waitForNavigation(), page.click('main form [type="submit"]')]);
  }
  await page.goto(url, { waitUntil: 'networkidle' });
  await page.addScriptTag({ content: axeSrc });
  const res = await page.evaluate(async (only) => {
    const opts = { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } };
    if (only) opts.runOnly = { type: 'rule', values: [only] };
    return await window.axe.run(document, opts);
  }, only);
  const v = res.violations.map((x) => ({ id: x.id, impact: x.impact, nodes: x.nodes.length, sample: x.nodes.slice(0, 3).map((n) => n.target.join(' ')) }));
  if (out) fs.writeFileSync(out, JSON.stringify({ url, violations: v }, null, 2));
  console.log('VIOLATIONS', v.length, JSON.stringify(v));
  await browser.close();
})();
