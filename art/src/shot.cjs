// node shot.cjs <url-or-file#variant> out.png width height [transparent]
const { chromium } = require(process.env.PLAYWRIGHT_CORE);
const [, , inp, out, w, h, tr] = process.argv;
(async () => {
  const b = await chromium.launch({ channel: 'chrome', headless: true });
  const p = await b.newPage({ viewport: { width: +w, height: +h }, deviceScaleFactor: 1 });
  const [file, hash] = inp.split('#');
  await p.goto('file://' + require('path').resolve(file) + (hash ? '#' + hash : ''));
  await p.evaluate(() => document.fonts.ready);
  await p.waitForTimeout(300);
  await p.screenshot({ path: out, omitBackground: !!tr, type: out.endsWith('.jpg') ? 'jpeg' : 'png', ...(out.endsWith('.jpg') ? { quality: 90 } : {}) });
  await b.close();
})();
