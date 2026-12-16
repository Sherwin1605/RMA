// Chụp màn hình các trang ở 1440×900 và 390×844 để rà soát giao diện.
// Dùng: node tools/screenshots.js <outDir> [--login email:password] [--scale 2] [--base URL] path1 path2 ...
// In "OVERFLOW <path> <viewport> <scrollWidth>" khi trang tràn ngang.
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

(async () => {
  const args = process.argv.slice(2);
  const outDir = args.shift();
  let login = null, scale = 1, base = 'http://127.0.0.1:8000', full = false;
  const paths = [];
  while (args.length) {
    const a = args.shift();
    if (a === '--login') login = args.shift();
    else if (a === '--scale') scale = Number(args.shift());
    else if (a === '--base') base = args.shift();
    else if (a === '--full') full = true;
    else paths.push(a);
  }
  fs.mkdirSync(outDir, { recursive: true });
  const browser = await chromium.launch();
  for (const [vw, vh, tag] of [[1440, 900, 'desktop'], [390, 844, 'mobile']]) {
    const ctx = await browser.newContext({ viewport: { width: vw, height: vh }, deviceScaleFactor: scale });
    const page = await ctx.newPage();
    page.on('pageerror', (e) => console.log('JSERROR', tag, e.message));
    if (login) {
      const [email, password] = login.split(':');
      await page.goto(base + '/login');
      await page.fill('input[name="email"]', email);
      await page.fill('input[name="password"]', password);
      await Promise.all([page.waitForNavigation(), page.click('main form [type="submit"]')]);
    }
    for (const p of paths) {
      await page.goto(base + p, { waitUntil: 'networkidle' }).catch((e) => console.log('NAVERR', p, e.message));
      await page.waitForTimeout(600);
      const sw = await page.evaluate(() => document.documentElement.scrollWidth);
      if (sw > vw) console.log('OVERFLOW', p, tag, sw);
      const name = (p.replace(/[^a-z0-9]+/gi, '_').replace(/^_|_$/g, '') || 'home') + '_' + tag + '.jpg';
      await page.screenshot({ path: path.join(outDir, name), type: 'jpeg', quality: 70, fullPage: full });
    }
    await ctx.close();
  }
  await browser.close();
})();
