const { before, after, test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');
const { randomBytes } = require('node:crypto');
const { spawn } = require('node:child_process');
const { once } = require('node:events');
const { chromium } = require('playwright-core');

const root = path.resolve(__dirname, '../..');
const port = Number(process.env.IOF_TEST_PORT || 9495);
const base = 'http://127.0.0.1:' + port;
const pages = new Map();
let browser, server, temp;
const password = randomBytes(24).toString('hex');

before(async () => {
  temp = await fs.mkdtemp(path.join(os.tmpdir(), 'iof-browser-'));
  const blueprint = path.join(temp, 'blueprint.json');
  // The default CI theme comes with WordPress. A local parent/child pair can
  // be mounted to run the same reader tasks with a site's own styles.
  const themes = process.env.IOF_TEST_THEMES;
  const theme = process.env.IOF_TEST_THEME;
  const mounts = [];
  if (themes && theme) {
    for (const entry of await fs.readdir(themes, { withFileTypes: true })) {
      if (entry.isDirectory()) mounts.push('--mount=' + path.join(themes, entry.name) + ':/wordpress/wp-content/themes/' + entry.name);
    }
  }
  await fs.writeFile(blueprint, JSON.stringify({ steps: [
    ...(themes && theme ? [{ step: 'activateTheme', themeFolderName: theme }] : []),
    { step: 'activatePlugin', pluginPath: 'iofxmlresults/iofxmlresults.php' },
    { step: 'runPHP', code: "<?php define('IOF_BROWSER_FIXTURES', true); require '/wordpress/wp-content/plugins/iofxmlresults/tests/browser/seed.php'; wp_set_password('" + password + "', 1);" }
  ] }));
  const pkg = require.resolve('@wp-playground/cli/package.json');
  server = spawn(process.execPath, [path.join(path.dirname(pkg), 'wp-playground.js'), 'server',
    '--port=' + port, '--wp=7.1.5', '--php=8.4', '--workers=6',
    ...mounts, '--mount=' + root + ':/wordpress/wp-content/plugins/iofxmlresults', '--blueprint=' + blueprint],
    { stdio: ['ignore', 'inherit', 'inherit'] });
  const ready = Date.now() + 180000;
  // The shared-course page is seeded last, after the publication and CourseData attachments.
  while (!pages.has('shared-course-diagram')) {
    if (server.exitCode !== null || Date.now() > ready) throw new Error('WordPress fixtures did not start');
    try {
      const response = await fetch(base + '/?rest_route=/wp/v2/pages&per_page=50&_fields=id,slug');
      if (response.ok) for (const item of await response.json()) pages.set(item.slug, item.id);
    } catch (error) { if (error.name !== 'TypeError') throw error; }
    if (!pages.has('shared-course-diagram')) await new Promise(resolve => setTimeout(resolve, 500));
  }
  browser = await chromium.launch({ executablePath: process.env.CHROME_BIN });
});

after(async () => {
  if (browser) await browser.close();
  if (server && server.exitCode === null) {
    const stopped = once(server, 'exit');
    server.kill();
    await stopped;
  }
  if (temp) await fs.rm(temp, { recursive: true, force: true });
});

async function visit(t, slug, options = {}) {
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, ...options });
  t.after(() => context.close());
  const page = await context.newPage();
  page.setDefaultTimeout(4500);
  await page.goto(base + '/?page_id=' + pages.get(slug));
  return page;
}
const region = (page, name) => page.getByRole('region', { name, exact: true });
const runner = (scope, name) => scope.getByRole('button', { name, exact: true });
async function detail(scope, name, key = 'Enter') {
  const button = runner(scope, name);
  if (key === 'tap') await button.tap(); else await button.press(key);
  assert.equal(await button.getAttribute('aria-expanded'), 'true');
  return scope.locator('[id="' + await button.getAttribute('aria-controls') + '"]');
}
async function screenshot(page, name, anchor) {
  if (!process.env.IOF_SCREENSHOTS) return;
  await page.evaluate(() => document.fonts.ready);
  await anchor.evaluate(el => el.scrollIntoView({ block: 'start', behavior: 'instant' }));
  await page.waitForTimeout(500); // Allow Chrome to rasterize newly scrolled tables.
  await fs.mkdir(process.env.IOF_SCREENSHOTS, { recursive: true });
  await page.screenshot({ path: path.join(process.env.IOF_SCREENSHOTS, name + '.png') });
}

test('fixed course, keyboard expansion, control 7, finish and course ideal', async t => {
  const page = await visit(t, 'fixed');
  const view = region(page, 'Test Forest (Nov 2026)');
  const splits = await detail(view, 'Runner Alpha');
  const toSeven = scope => scope.getByRole('row').filter({ has: page.getByRole('cell', { name: '7 (36)', exact: true }) }).first();
  assert.deepEqual((await toSeven(splits).getByRole('cell').allTextContents()).slice(3), ['5:07', '23:59', '2']);
  const beta = await detail(view, 'Runner Beta');
  assert.deepEqual((await toSeven(beta).getByRole('cell').allTextContents()).slice(3), ['4:42', '45:23', '1']);
  assert.ok(await runner(view, 'Runner Beta').evaluate(el => el.matches(':focus-visible') && getComputedStyle(el).outlineStyle !== 'none'));
  await runner(view, 'Runner Beta').press('Space');
  assert.match(await splits.innerText(), /Finish[\s\S]*4:04/);
  const comparison = view.locator('.iofxmlresults-course-splits').first();
  assert.match(await comparison.innerText(), /Runner Beta/);
  assert.match(await comparison.innerText(), /38:30/);
  await comparison.getByRole('button', { name: 'Hide cumulative times' }).click();
  assert.equal(await view.getByRole('button', { name: 'Hide cumulative times' }).count(), 2);
  await runner(view, 'Runner Alpha').press('Space');
  assert.equal(await runner(view, 'Runner Alpha').getAttribute('aria-expanded'), 'false');
  await screenshot(page, 'fixed-desktop', view.locator('.iof-event-header'));
});

test('search, clear, original places, independent embeds and XML downloads', async t => {
  const page = await visit(t, 'both');
  const [fixed, radio] = await page.getByRole('searchbox', { name: 'Filter results' }).all();
  assert.ok(fixed && radio, 'each embed exposes its own results filter');
  const forest = region(page, 'Test Forest (Nov 2026)');
  await fixed.fill('bEtA');
  assert.equal(await runner(forest, 'Runner Alpha').count(), 0);
  assert.match(await runner(forest, 'Runner Beta').locator('xpath=ancestor::tr').innerText(), /\b2\b/);
  assert.equal(await radio.inputValue(), '');
  assert.equal(await runner(page, 'Long Runner 1').count(), 1);
  await fixed.fill('no such runner');
  assert.equal(await forest.getByText('No matching results.').isVisible(), true);
  await forest.getByRole('button', { name: 'Clear filter' }).click();
  assert.equal(await forest.locator('[aria-expanded=false]').count(), 7);
  const links = await page.getByRole('link', { name: 'Download XML file' }).all();
  assert.equal(links.length, 2);
  for (const [i, link] of links.entries()) {
    const xml = await page.request.get(await link.getAttribute('href'));
    assert.equal(xml.status(), 200);
    assert.match(await xml.text(), i ? /Eno 2m practice/ : /Test Forest/);
  }
});

test('phone radio routes, class-local places and viewport containment', async t => {
  const page = await visit(t, 'radio', { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
  const view = page.locator('.iofxmlresults-modern');
  const first = await detail(view, 'Long Runner 1', 'tap');
  assert.match(await first.innerText(), /Additional/);
  const leg = first.getByRole('row').filter({ hasText: '224' }).filter({ hasText: '67' });
  assert.match(await leg.innerText(), /2:01[\s\S]*\b1\b/);
  const second = await detail(view, 'Long Runner 2', 'tap');
  assert.match(await second.innerText(), /Finish[\s\S]*0:15/);
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
  await screenshot(page, 'radio-phone', runner(view, 'Long Runner 1'));
});

test('Sprint block and legacy shortcode show both wrong-loop punches and one scored fox', async t => {
  for (const slug of ['sprint-route', 'sprint-route-shortcode']) {
    const page = await visit(t, slug, { viewport: { width: 390, height: 844 } });
    const view = page.locator('.iofxmlresults-modern');
    const standing = runner(view, 'Crossed loops').locator('xpath=ancestor::tr');
    assert.equal(await standing.locator('[data-label="Route order"]').textContent(), 'Fox-2F, Sp, Fox-1, Fox-2F, B');
    assert.equal(await standing.locator('[data-label="Foxes scored"]').textContent(), '1');
    const splits = await detail(view, 'Crossed loops');
    const route = splits.getByRole('img', { name: 'Course route map for Crossed loops' });
    assert.ok(await route.isVisible());
    assert.equal(await route.locator('polyline.slow').count(), 1);
    assert.equal(await route.locator('polyline.fast').count(), 1);
    assert.equal(await route.locator('polyline.finish').count(), 1);
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
  }
});

test('Score-O scores, absent scores, ties and different leg positions', async t => {
  const page = await visit(t, 'score');
  for (const [name, time, place] of [['Runner Ash', '1:00', '1'], ['Runner Birch', '1:00', '1'], ['Runner Drift', '1:15', '3']]) {
    const row = (await detail(page, name)).getByRole('row').filter({ hasText: '31' }).filter({ hasText: '42' });
    assert.match(await row.first().innerText(), new RegExp(time + '[\\s\\S]*\\b' + place + '\\b'));
  }
  const standing = name => runner(page, name).locator('xpath=ancestor::tr');
  assert.deepEqual(await standing('Runner Elm').locator('.iof-score').allTextContents(), ['Gross 10', 'Penalty 10', 'Net 0']);
  assert.equal(await standing('Runner Fern').locator('td[data-label="Points"]').textContent(), '–');
  assert.match(await runner(page, 'Runner Fern').locator('xpath=ancestor::tr').innerText(), /DNS/);
  assert.equal(await page.getByText('Ideal time:').count(), 0);
});

test('warm-cache order selection and a per-class override', async t => {
  const page = await visit(t, 'orders');
  for (let read = 0; read < 2; read++) {
    const embeds = page.locator('.iofxmlresults-modern');
    assert.equal(await embeds.count(), 2);
    assert.equal(await embeds.first().locator('.iofxmlresults-course-splits').count(), 1);
    assert.equal(await embeds.last().locator('.iofxmlresults-course-splits').count(), 0);
    assert.match(await (await detail(embeds.last(), 'Runner Drift')).innerText(), /31[\s\S]*42[\s\S]*1:15/);
    await page.reload();
  }
  await page.goto(base + '/?page_id=' + pages.get('mixed'));
  const tables = page.locator('.iofxmlresults-course-splits');
  assert.equal(await tables.count(), 1);
  assert.match(await tables.innerText(), /02_Yellow/);
});

test('all visibility settings and usable server HTML without JavaScript', async t => {
  const page = await visit(t, 'summary', { javaScriptEnabled: false });
  assert.equal(await page.locator('.iofxmlresults-modern').getByRole('searchbox').count(), 0);
  assert.match(await page.locator('.iofxmlresults-modern').innerText(), /Long Runner 1/);
  assert.equal(await page.getByRole('columnheader', { name: 'Leg time', exact: true }).count(), 0);
  await page.goto(base + '/?page_id=' + pages.get('splits'));
  assert.match(await page.locator('.iofxmlresults-modern').innerText(), /Long Runner 1[\s\S]*7:51/);
  assert.equal(await page.getByRole('columnheader', { name: 'Runtime', exact: true }).count(), 0);
  await page.goto(base + '/?page_id=' + pages.get('neither'));
  assert.equal(await page.locator('.iofxmlresults-modern table').count(), 0);
  await page.goto(base);
  assert.equal(await page.locator('.iofxmlresults-summary-table').count(), 3);
  assert.equal(await page.locator('.iofxmlresults-modern').count(), 0);
});

test('block editor server preview agrees with the published page', async t => {
  const page = await visit(t, 'fixed');
  await page.goto(base + '/wp-login.php');
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill(password);
  await page.locator('#wp-submit').click();
  await page.goto(base + '/wp-admin/post.php?post=' + pages.get('fixed') + '&action=edit');
  const preview = page.frameLocator('iframe[name="editor-canvas"]').locator('.iofxmlresults-modern');
  await preview.waitFor({ timeout: 25000 });
  assert.match(await preview.innerText(), /Runner Alpha/);
  assert.match(await preview.innerText(), /38:30/);
  // Open the block inspector just as an editor would, then exercise a server re-render.
  await page.keyboard.press('Escape');
  await preview.getByRole('heading').first().click();
  const layout = page.getByLabel('Results layout');
  await layout.selectOption('classic');
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  await canvas.locator('.iofxmlresults-summary-table').first().waitFor();
  await layout.selectOption('modern');
  await preview.waitFor();
  await page.getByLabel('Course order', { exact: true }).selectOption('any');
  await preview.getByRole('columnheader', { name: 'Punch order' }).first().waitFor();
  assert.equal(await preview.locator('.iof-comparison').count(), 0);
});

test('fixed on a phone and radio on desktop remain readable at narrow widths', async t => {
  for (const [slug, width, height] of [['fixed', 390, 844], ['radio', 1440, 900]]) {
    const page = await visit(t, slug, { viewport: { width, height }, isMobile: width === 390, hasTouch: width === 390 });
    const view = page.locator('.iofxmlresults-modern');
    await view.getByRole('heading').first().evaluate(el => el.scrollIntoView({ block: 'start' }));
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
    await screenshot(page, slug + (width === 390 ? '-phone' : '-desktop'), view.locator('.iof-event-header'));
    if (slug === 'fixed') {
      const comparison = view.locator('.iofxmlresults-splits-wrap').first();
      assert.ok(await comparison.evaluate(el => el.scrollWidth > el.clientWidth));
      await detail(view, 'Runner Alpha', 'tap');
    }
    await page.setViewportSize({ width: 320, height: 680 });
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
  }
});

test('long competitor names, duplicate names and bibs survive a narrow embed', async t => {
  const page = await visit(t, 'names', { viewport: { width: 320, height: 680 } });
  const matches = runner(page, 'Alexandria Montgomery-Winterbottom del Campo Sørensen');
  await matches.first().waitFor();
  assert.equal(await matches.count(), 2, await page.locator('main').innerText());
  for (const [index, bib] of ['0042', '0043'].entries()) {
    const button = matches.nth(index);
    assert.match(await button.locator('xpath=ancestor::tr').innerText(), new RegExp('Bib ' + bib));
    await button.press('Enter');
    assert.match(await page.locator('[id="' + await button.getAttribute('aria-controls') + '"]').innerText(), /Finish/);
  }
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
});

test('SI-Droid tablet standings and every split agree with its two native HTML reports', async t => {
  const page = await visit(t, 'tablet-score');
  const folder = path.join(root, 'tests/fixtures/si-droid-score');
  const reports = await Promise.all(['standings.html', 'splits.html'].map(file => fs.readFile(path.join(folder, file), 'utf8')));
  const results = await page.evaluate(([standings, splits]) => {
    const parse = html => new DOMParser().parseFromString(html, 'text/html');
    const summary = parse(standings);
    return Array.from(parse(splits).querySelectorAll('tr.rr1a'), row => {
      const name = row.querySelector('.name').textContent;
      const official = Array.from(summary.querySelectorAll('td.name')).find(td => td.textContent === name).parentElement;
      const times = row.nextElementSibling;
      const texts = (scope, selector) => Array.from(scope.querySelectorAll(selector), el => el.textContent.trim());
      return {
        name, place: official.querySelector('.pos').textContent, points: parseInt(official.querySelector('.time').textContent, 10),
        runtime: official.querySelector('.loss').textContent.replace(/[()]/g, '').replace(/^0(?=\d:)/, ''),
        controls: texts(row, 'td.c_tt'), totals: texts(times, 'td.c_ct'), legs: texts(times, 'td.c_cs')
      };
    });
  }, reports);
  assert.deepEqual(results.map(r => [r.name, r.place, r.points]), [['ReviewA', '1', 60], ['ReviewB', '2', 50]]);
  for (const expected of results) {
    const row = runner(page, expected.name).locator('xpath=ancestor::tr');
    assert.equal(await row.locator('[data-label="Place"]').textContent(), expected.place);
    assert.equal(await row.locator('[data-label="Runtime"]').textContent(), expected.runtime);
    assert.ok((await row.locator('.iof-score').allTextContents()).includes('Net ' + expected.points), expected.name + ' points after the penalty');
    const legs = (await detail(page, expected.name)).locator('.iof-leg-table tbody');
    assert.deepEqual(await legs.locator('[data-label="Control"]').allTextContents(), expected.controls);
    assert.deepEqual(await legs.locator('[data-label="Total"]').allTextContents(), expected.totals);
    assert.deepEqual(await legs.locator('[data-label="Leg time"]').allTextContents(), expected.legs);
  }
  await page.goto(base + '/?page_id=' + pages.get('other-score'));
  const other = runner(page, 'ReviewB').locator('xpath=ancestor::tr');
  assert.deepEqual(await other.locator('.iof-score').allTextContents(), ['Score 60', 'Penalty 10']);
});

test('paired Eno publication supplies every result and every split, independently of XML entrants', async t => {
  const page = await visit(t, 'published-eno');
  const view = page.locator('.iofxmlresults-modern');
  const data = JSON.parse(await fs.readFile(path.join(root, 'tests/fixtures/radio-eno-public.json'), 'utf8'));
  assert.match(await view.locator('dl').innerText(), /Published results\s+8\s+Categories\s+3/i);
  assert.equal(await view.locator('.iof-publication-notice').textContent(), data.publicationNotice);
  assert.equal(await view.locator('.iof-result').count(), 8);
  await screenshot(page, 'published-eno-desktop', view);
  for (const category of data.categories) {
    const group = view.locator('.iof-category').filter({ has: page.getByRole('heading', { name: category.name + ' (' + category.results.length + ')', exact: true }) });
    for (const result of category.results) {
      const row = runner(group, result.competitor).locator('xpath=ancestor::tr');
      for (const [label, value] of Object.entries({ Place: result.place, Status: result.status, Points: result.points, Runtime: result.runtime, 'Punch order': result.punches })) {
        assert.equal((await row.locator('td[data-label="' + label + '"]').textContent()).trim(), value);
      }
      const splits = (await detail(group, result.competitor)).locator('.iof-leg-table tbody tr');
      assert.deepEqual(await splits.evaluateAll(rows => rows.map(tr => Array.from(tr.cells, td => td.textContent))), result.splits.map(s =>
        [s.from, s.control, s.status, s.legTime, s.cumulativeTime, s.legPlace || '–']));
    }
  }
  const xml = await page.request.get(await view.getByRole('link', { name: 'Download XML file' }).getAttribute('href'));
  assert.match(await xml.text(), /<ControlCode>221<\/ControlCode>/);
  assert.equal(await view.locator('.iof-awards').count(), 0);
});

test('absent, mismatched and malformed JSON keep the full XML display; editors see the reason', async t => {
  const page = await visit(t, 'eno-xml-shortcode');
  const view = page.locator('.iofxmlresults-modern');
  const original = await view.innerText();
  assert.match(original, /Entrants\s+10/);
  for (const slug of ['wrong-publication', 'malformed-publication']) {
    await page.goto(base + '/?page_id=' + pages.get(slug));
    assert.equal(await view.innerText(), original);
    assert.equal(await view.locator('.iof-result').count(), 10);
    assert.equal(await page.locator('.iofxmlresults-publication-warning').count(), 0);
  }
  await page.goto(base + '/wp-login.php');
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill(password);
  await page.locator('#wp-submit').click();
  for (const [slug, reason] of [['wrong-publication', /event name or start/i], ['malformed-publication', /invalid JSON/i]]) {
    await page.goto(base + '/?page_id=' + pages.get(slug));
    assert.match(await page.locator('.iofxmlresults-publication-warning').innerText(), reason);
    assert.match(await view.innerText(), /Entrants\s+10/);
  }
  await page.goto(base + '/wp-admin/post.php?post=' + pages.get('wrong-publication') + '&action=edit');
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  await canvas.locator('.iofxmlresults-publication-warning').waitFor({ timeout: 25000 });
  await page.keyboard.press('Escape');
  await canvas.locator('.iof-event-header h2').click();
  await page.getByRole('button', { name: 'Remove public results JSON' }).click();
  await canvas.locator('.iofxmlresults-publication-warning').waitFor({ state: 'detached' });
  const source = await fs.readFile(path.join(root, 'tests/fixtures/radio-eno-public.json'), 'utf8');
  const upload = await page.evaluate(async bytes => {
    const form = new FormData();
    form.append('file', new File([bytes], 'review-event-page.json', { type: 'application/json' }));
    return await window.wp.apiFetch({ path: '/wp/v2/media', method: 'POST', body: form });
  }, source);
  assert.equal(upload.mime_type, 'application/json');
  await page.getByRole('button', { name: 'Select public results JSON' }).click();
  await page.getByRole('tab', { name: 'Media Library' }).click();
  await page.getByRole('checkbox', { name: /review-event-page/ }).click();
  await page.locator('.media-button-select').click();
  await canvas.getByText('Published results', { exact: true }).waitFor();
});

test('an editor can preview JSON uploaded to its draft page before publishing it', async t => {
  const page = await visit(t, 'published-eno');
  await page.goto(base + '/wp-login.php');
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill(password);
  await page.locator('#wp-submit').click();
  await page.goto(base + '/wp-admin/post.php?post=' + pages.get('published-eno') + '&action=edit');
  const source = await fs.readFile(path.join(root, 'tests/fixtures/radio-eno-public.json'), 'utf8');
  const rendered = await page.evaluate(async ({ data, post }) => {
    const api = window.wp.apiFetch;
    const saved = await api({ path: '/wp/v2/pages/' + post + '?context=edit' });
    const attrs = window.wp.blocks.parse(saved.content.raw)[0].attributes;
    const draft = await api({ path: '/wp/v2/pages', method: 'POST', data: { status: 'draft', title: 'Draft upload' } });
    const form = new FormData();
    form.append('file', new File([data], 'draft-publication.json', { type: 'application/json' }));
    form.append('post', String(draft.id));
    const media = await api({ path: '/wp/v2/media', method: 'POST', body: form });
    const preview = post_id => api({ path: '/wp/v2/block-renderer/iofxmlresults/results', method: 'POST',
      data: { context: 'edit', post_id, attributes: { ...attrs, publicationId: media.id } } });
    return [(await preview(draft.id)).rendered, (await preview(post)).rendered];
  }, { data: source, post: pages.get('published-eno') });
  assert.match(rendered[0], /Published results/);
  assert.match(rendered[0], /Fox-1/);
  assert.doesNotMatch(rendered[1], /Fox-1/);
  assert.match(rendered[1], /attachment is unavailable/);
});

test('awards, duplicate names and explicit artifact attachments survive the shortcode', async t => {
  const page = await visit(t, 'eno-assets');
  const view = page.locator('.iofxmlresults-modern');
  assert.equal(await runner(view, 'Long Runner 1').count(), 2);
  assert.match(await view.innerText(), /Bib 009/);
  assert.equal(await view.getByRole('heading', { name: 'Long category final (2)' }).count(), 1);
  assert.equal(await view.getByRole('heading', { name: 'Region 2 awards' }).count(), 1);
  assert.match(await view.innerText(), /National awards[\s\S]*Gold[\s\S]*Review Club[\s\S]*P02/i);
  for (const [label, expected] of [['Printable HTML', 'Eno printable review'], ['Split results PDF', '%PDF-'], ['Split results CSV', 'Competitor,Place']]) {
    const response = await page.request.get(await view.getByRole('link', { name: label, exact: true }).getAttribute('href'));
    assert.equal(response.status(), 200);
    assert.ok((await response.text()).includes(expected));
    if (label === 'Split results PDF') {
      assert.deepEqual(await response.body(), await fs.readFile(path.join(root, 'tests/fixtures/radio-example-splits.pdf')));
    }
  }
  const diagram = view.getByRole('link', { name: /course diagram/i });
  const response = await page.request.get(await diagram.getAttribute('href'));
  assert.equal((await response.body()).subarray(1, 4).toString(), 'PNG');
  await page.goto(base + '/?page_id=' + pages.get('eno-absent-assets'));
  assert.equal(await view.getByRole('link').count(), 1);
  assert.equal(await view.getByRole('link', { name: 'Download XML file' }).count(), 1);
});

test('warm results follow same-path file corrections, replacement and removal', async t => {
  const page = await visit(t, 'publication-cache');
  const [cold, warm, corrected, wrong, replacement, removed, deleted] = JSON.parse(await page.locator('pre').innerText());
  assert.match(cold, /Fox-1/);
  assert.equal(warm, cold);
  assert.match(corrected, /Long Winner 1/);
  assert.match(wrong, /Ono 2m/);
  assert.doesNotMatch(wrong, /Fox-1/);
  assert.match(replacement, /Review Club/);
  assert.match(removed, /Long Runner 3/);
  assert.doesNotMatch(removed, /Fox-1/);
  assert.equal(deleted, removed);
});

test('per-course diagrams in the published block and classic splits-only shortcode', async t => {
  const page = await visit(t, 'course-diagrams', { viewport: { width: 375, height: 812 }, javaScriptEnabled: false });
  const radio = page.locator('.iof-category').first();
  assert.match(await radio.locator('h4').innerText(), /Long category final/);
  const diagram = radio.locator('figure');
  assert.equal(await page.locator('.iofxmlresults-modern figure.iof-course-diagram').count(), 1);
  assert.equal(await diagram.locator('svg line').count(), 4);
  assert.match(await diagram.innerText(), /Fox B → Fox A → Finish Beacon/);
  assert.match(await diagram.innerText(), /445 m/);
  assert.equal(await radio.locator('figure ~ table.iof-standings').count(), 1);
  const score = page.locator('.iofxmlresults-course-splits figure');
  assert.equal(await score.count(), 1);
  assert.equal(await score.locator('svg line').count(), 0);
  assert.equal(await score.getByRole('img', { name: 'Course diagram — East' }).count(), 1);
  assert.ok((await diagram.boundingBox()).width <= 375);
  // In these courses every label fits centered. Measure the rendered text relative to its marker.
  const labels = await page.locator('figure.iof-course-diagram svg g text').evaluateAll(nodes => nodes.map(node => {
    const box = node.getBBox();
    return { name: node.textContent, center: box.x + box.width / 2 };
  }));
  assert.ok(labels.length > 0);
  for (const label of labels) assert.ok(Math.abs(label.center) <= 1, label.name + ' should be centered on its marker');
  assert.match(await diagram.innerText(), /Organizer’s course figures · Length 500 m · Climb 12 m · Effective length 620 m/);
  await screenshot(page, 'course-diagram-phone', diagram);
  const supplied = await visit(t, 'supplied-course-diagram');
  assert.equal(await supplied.locator('figure.iof-course-diagram img').count(), 1);
  assert.match(await supplied.locator('figure.iof-course-diagram img').getAttribute('src'), /East.*\.svg$/);
  assert.equal(await supplied.locator('figure.iof-course-diagram svg').count(), 0);
  const assigned = await visit(t, 'assigned-course-image');
  assert.match(await assigned.locator('figure.iof-course-diagram img').getAttribute('src'), /course.*\.png$/);
  const shared = await visit(t, 'shared-course-diagram');
  const figure = shared.locator('.iof-course-diagram');
  assert.equal(await figure.count(), 1);
  for (const name of ['Western assembly area', 'Eastern finish and timing tent']) {
    const withinDiagram = await figure.getByText(name, { exact: true }).evaluate(label => {
      const text = label.getBoundingClientRect();
      const svg = label.ownerSVGElement.getBoundingClientRect();
      return text.left >= svg.left && text.right <= svg.right;
    });
    assert.ok(withinDiagram, name + ' should fit inside the diagram');
  }
  const search = shared.getByRole('searchbox', { name: 'Filter results' });
  await search.fill('Short Runner');
  assert.equal(await figure.locator('..').getAttribute('data-class-name'), 'Short');
  await search.fill('');
  assert.equal(await figure.locator('..').getAttribute('data-class-name'), 'Long');
  const cache = await visit(t, 'course-cache');
  assert.deepEqual(JSON.parse(await cache.locator('pre').innerText()), [true, true, true, true]);
});

test('the editor can remove and reselect the CourseData attachment and change diagram type', async t => {
  const page = await visit(t, 'course-diagrams');
  await page.goto(base + '/wp-login.php');
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill(password);
  await page.locator('#wp-submit').click();
  await page.goto(base + '/wp-admin/post.php?post=' + pages.get('course-diagrams') + '&action=edit');
  const view = page.frameLocator('iframe[name="editor-canvas"]').locator('.iofxmlresults-modern');
  await view.locator('figure svg').waitFor({ timeout: 25000 });
  await page.keyboard.press('Escape');
  await view.getByRole('heading').first().click();
  await page.getByRole('button', { name: 'Course diagrams', exact: true }).click();
  const order = page.getByLabel('Organizer’s ideal radio orders');
  const caption = view.locator('figure figcaption');
  // The XML also declares 500 m and 12 m climb, but there are no terrain profiles for these edits.
  for (const [ids, length] of [['41 42 B', 667], ['42 41 B', 445]]) {
    await order.fill('1=' + ids);
    await caption.getByText('Horizontal length ' + length + ' m', { exact: true }).waitFor();
    assert.doesNotMatch(await caption.innerText(), /Climb|Effective length/);
  }
  await page.getByRole('button', { name: 'Remove CourseData XML' }).click();
  await view.locator('figure').waitFor({ state: 'detached' });
  await page.getByRole('button', { name: 'Select CourseData XML' }).click();
  const dialog = page.getByRole('dialog').last();
  await dialog.getByRole('tab', { name: 'Media Library' }).click();
  await dialog.getByRole('searchbox').fill('course-diagrams');
  await dialog.locator('.attachment').filter({ hasText: 'course-diagrams.xml' }).first().click();
  await dialog.locator('.media-button-select').click();
  const courseFigure = view.locator('figure.iof-course-diagram');
  await courseFigure.locator('svg line').first().waitFor({ state: 'attached' });
  await page.getByLabel('Diagram course type').selectOption('score');
  await courseFigure.locator('svg line').first().waitFor({ state: 'detached' });
  await courseFigure.locator('svg polygon').waitFor();
  assert.equal(await view.locator('.iof-runner-route').count(), 0);
});

test('paired Score-O XML works through a block and a reversed shortcode', async t => {
  const classic = await visit(t, 'upstream-classic');
  const runnerRow = classic.locator('.iofxmlresults-score-row').filter({ hasText: 'Runner Tango' });
  assert.equal(await runnerRow.locator('.points').textContent(), '22');
  const toggle = runnerRow.getByRole('button', { name: 'Tap here' });
  // The accessible name changes once the disclosure opens.
  const paneId = await toggle.getAttribute('aria-controls');
  await toggle.press('Enter');
  const pane = classic.locator('[id="' + paneId + '"]');
  assert.ok(await pane.getByRole('img', { name: 'Course route map for Runner Tango' }).isVisible());
  assert.match(await pane.innerText(), /Additional punches: \*39/);

  const reversed = await visit(t, 'upstream-reversed');
  const view = region(reversed, 'Test Score-O (Dec 2026)');
  assert.match(await view.getByRole('link', { name: 'Download XML file' }).getAttribute('href'), /upstream-score-results\.xml/);
  const detailPane = await detail(view, 'Runner Tango');
  assert.ok(await detailPane.getByRole('img', { name: 'Course route map for Runner Tango' }).isVisible());
  assert.doesNotMatch(await detailPane.innerText(), /Additional/);
});
