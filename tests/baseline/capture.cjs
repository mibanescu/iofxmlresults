// Run against a disposable WordPress site and a local Eno publication archive.
// The archive supplies the released frontend. Only the pseudonymized JSON is served.
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const { chromium } = require('playwright-core');

async function capture() {
  const [wordpressUrl, radioArchive, output] = process.argv.slice(2);
  if (!wordpressUrl || !radioArchive || !output) {
    throw new Error('Usage: node capture.cjs WORDPRESS_URL ENO_ARCHIVE OUTPUT_DIR');
  }
  const browser = await chromium.launch({ executablePath: process.env.CHROME_BIN });
  try {
    await fs.mkdir(output, { recursive: true });
    for (const [device, width, height] of [['desktop', 1440, 900], ['phone', 390, 844]]) {
      const context = await browser.newContext({
        viewport: { width, height }, deviceScaleFactor: 1, isMobile: device === 'phone',
        hasTouch: device === 'phone', locale: 'en-US', timezoneId: 'America/New_York',
      });
      const page = await context.newPage();
      const shot = (name) => page.screenshot({ path: path.join(output, name + '-' + device + '.png') });
      const alignTop = async (locator) => {
        await page.evaluate(() => document.fonts.ready);
        await locator.evaluate(el => el.scrollIntoView({ block: 'start', behavior: 'instant' }));
        // Before rasterization catches up, Chromium can capture a correctly positioned
        // overflow table as a blank tile, especially with the emulated phone viewport.
        await page.waitForTimeout(500);
      };
      await page.goto(wordpressUrl, { waitUntil: 'networkidle' });
      const tables = page.locator('.wp-block-post-content .iofxmlresults-summary-table');
      assert.equal(await tables.count(), 3);
      assert.equal(await tables.locator('tbody tr').count(), 7);
      assert.match(await tables.first().innerText(), /Runner Alpha/);
      assert.equal(await tables.first().evaluate(el => getComputedStyle(el).borderCollapse), 'collapse');
      await alignTop(page.locator('.iofxmlresults-container > header'));
      await shot('wordpress-standings');
      await alignTop(page.locator('.iofxmlresults-splits-section'));
      await shot('wordpress-splits');
      const toggle = page.locator('.iofxmlresults-course-splits').first().getByRole('button');
      await toggle.click();
      assert.equal(await toggle.getAttribute('aria-pressed'), 'true');
      assert.equal(await page.getByRole('button', { name: 'Hide cumulative times' }).count(), 2);

      const resources = new Map([
        ['/', path.join(radioArchive, 'index.html')],
        ['/assets/site.js', path.join(radioArchive, 'assets/site.js')],
        ['/assets/site.css', path.join(radioArchive, 'assets/site.css')],
        ['/data/public-results.json', path.join(__dirname, '../fixtures/radio-eno-public.json')],
      ]);
      await page.route('http://radio-reference.test/**', async route => {
        const pathname = new URL(route.request().url()).pathname;
        const file = resources.get(pathname);
        if (file) return route.fulfill({ path: file });
        // The compared viewports contain the standings and splits, above the course diagrams.
        return route.fulfill({ status: 404, body: '' });
      });
      await page.goto('http://radio-reference.test/', { waitUntil: 'networkidle' });
      const rows = page.locator('.result-row');
      await rows.first().waitFor();
      assert.equal(await rows.count(), 8);
      assert.equal(await page.locator('#category-count').innerText(), '3');
      await shot('radio-overview');
      await rows.first().click();
      assert.equal(await rows.first().getAttribute('aria-expanded'), 'true');
      await alignTop(rows.first());
      await shot('radio-splits');
      await context.close();
    }
    console.log('Captured desktop and phone standings and splits for WordPress and Radio-Oracle.');
  } finally {
    await browser.close();
  }
}

capture().catch(error => { console.error(error); process.exitCode = 1; });
