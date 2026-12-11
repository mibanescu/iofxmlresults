// One disposable site keeps its posts, Media Library and database through both ZIP replacements.
const assert = require('node:assert/strict');
const { createHash, randomBytes } = require('node:crypto');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs/promises');
const path = require('node:path');
const os = require('node:os');
const { runCLI } = require('@wp-playground/cli');
const engines = require('playwright-core');

const root = path.resolve(__dirname, '../..');
const [oldZip, candidateZip, output] = process.argv.slice(2);
const wp = process.env.IOF_WP || '7.1.5';
const phpVersion = wp === '5.8' ? '7.4' : '8.4';
const theme = process.env.IOF_TEST_THEME || (wp === '5.8' ? 'twentytwentyone' : 'twentytwentyfive');
const port = Number(process.env.IOF_TEST_PORT || 9540);
const base = 'http://127.0.0.1:' + port;
const password = randomBytes(24).toString('hex');
const digest = bytes => createHash('sha256').update(bytes).digest('hex');
const url = id => base + '/?page_id=' + id;
const upstreamHash = 'fccd6d820ece48d201afbd815df3cccbaf6f39de8e42180052df33e3c55c65dc';

async function classicPages(page, pages) {
  const snapshots = [];
  for (const id of [pages.block, pages.shortcode]) {
    await page.goto(url(id));
    const container = page.locator('.iofxmlresults-container');
    assert.equal(await container.locator('.iofxmlresults-summary-table tbody tr').count(), 7);
    assert.match(await container.innerText(), /38:30/);
    assert.match(await container.innerText(), /24:01/);
    // Ignore indentation between elements while retaining every cell, label and attribute.
    snapshots.push(digest((await container.innerHTML()).replace(/>\s+</g, '><')));
    const toggle = container.locator('.iofxmlresults-toggle-cum').first();
    await toggle.click();
    assert.equal(await toggle.getAttribute('aria-pressed'), 'true');
  }
  return snapshots;
}

async function capture(page, file, anchor) {
  await page.evaluate(() => document.fonts.ready);
  await anchor.evaluate(el => el.scrollIntoView({ block: 'start', behavior: 'instant' }));
  await page.waitForTimeout(500); // Allow compositor tiles to settle after scrolling a wide split table.
  return digest(await page.screenshot({ path: path.join(output, file + '.png') }));
}

async function classicImages(browser, block, stage) {
  const hashes = {};
  for (const [device, width, height] of [['desktop', 1440, 900], ['phone', 390, 844]]) {
    const context = await browser.newContext({ viewport: { width, height }, isMobile: device === 'phone',
      hasTouch: device === 'phone', locale: 'en-US', timezoneId: 'America/New_York', deviceScaleFactor: 1 });
    try {
      const page = await context.newPage();
      await page.goto(url(block), { waitUntil: 'networkidle' });
      for (const [name, selector] of [['standings', '.iofxmlresults-container > header'], ['splits', '.iofxmlresults-splits-section']]) {
        const key = 'wordpress-' + name + '-' + device;
        hashes[key] = await capture(page, stage + '-' + key, page.locator(selector));
        if (process.env.IOF_FROZEN_IMAGES === '1') {
          const reference = await fs.readFile(path.join(root, 'tests/baseline/screenshots', key + '.png'));
          assert.equal(hashes[key], digest(reference), key + ' differs from checkpoint 1');
        }
      }
    } finally { await context.close(); }
  }
  return hashes;
}

async function reader(browser, engine, pages) {
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, hasTouch: true });
  try {
    await page.goto(url(pages.fixed));
    const view = page.locator('.iofxmlresults-modern');
    const search = view.getByRole('searchbox');
    await search.fill('Beta');
    const match = view.locator('.iof-result:visible');
    assert.equal(await match.count(), 1);
    assert.equal(await match.locator('[data-label="Place"]').textContent(), '2');
    await search.fill('no such competitor');
    assert.ok(await view.getByText('No matching results.').isVisible());
    await view.getByRole('button', { name: 'Clear filter' }).click();
    assert.equal(await match.count(), 7);
    const alpha = view.getByRole('button', { name: 'Runner Alpha', exact: true });
    await alpha.press('Enter');
    const split = view.locator('[id="' + await alpha.getAttribute('aria-controls') + '"]');
    assert.match(await split.innerText(), /7 \(36\)[\s\S]*5:07/);
    assert.match(await split.innerText(), /Finish[\s\S]*4:04/);
    assert.match(await view.locator('.iof-comparison').first().innerText(), /38:30/);
    await view.getByRole('button', { name: 'Hide cumulative times' }).first().click();
    assert.equal(await view.getByRole('button', { name: 'Show cumulative times' }).count(), 1);
    await capture(page, engine + '-fixed', view.locator('.iof-event-header'));

    await page.goto(url(pages.score));
    assert.equal(await view.locator('.iof-result').count(), 6);
    await view.getByRole('searchbox').fill('Drift');
    assert.ok((await view.locator('.iof-result:visible .iof-score').allTextContents()).includes('Net 50'));
    await page.goto(url(pages.radio));
    await page.setViewportSize({ width: 390, height: 844 });
    assert.equal(await view.locator('.iof-result').count(), 8);
    const radio = view.getByRole('button', { name: 'Long Runner 1', exact: true });
    await radio.tap();
    const legs = view.locator('[id="' + await radio.getAttribute('aria-controls') + '"]');
    assert.ok(await legs.isVisible());
    const rows = await legs.locator('.iof-leg-table tbody tr').evaluateAll(trs => trs.map(tr => Array.from(tr.cells, td => td.textContent)));
    assert.ok(rows.some(row => row.join('|') === 'Fox-1|Fox-2|OK|00:07:51|00:19:35|1'));
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
    await capture(page, engine + '-radio-phone', radio);
  } finally { await page.close(); }
}

async function editor(browser, id) {
  const page = await browser.newPage();
  try {
    const editUrl = base + '/wp-admin/post.php?post=' + id + '&action=edit';
    const loginUrl = base + '/wp-login.php';
    // Use WordPress's real login and share its cookies with the browser before opening the editor.
    await page.request.get(loginUrl);
    const login = await page.request.post(loginUrl, {
      form: { log: 'admin', pwd: password, testcookie: '1', redirect_to: editUrl },
      maxRedirects: 0,
    });
    assert.equal(login.status(), 302, 'WordPress should accept the staging credentials');
    await page.goto(editUrl, { waitUntil: 'domcontentloaded' });
    assert.equal(new URL(page.url()).pathname, '/wp-admin/post.php');
    // The 5.8 editor mounts blocks directly; current core puts them in a canvas iframe.
    const canvas = wp === '5.8' ? page : page.frameLocator('iframe[name="editor-canvas"]');
    const view = canvas.locator('.iofxmlresults-modern');
    await view.waitFor({ timeout: 40000 });
    assert.match(await view.innerText(), /Fox-1/);
    await page.keyboard.press('Escape');
    await view.locator('h2').click();
    await page.getByRole('button', { name: 'Remove public results JSON' }).click();
    await canvas.getByText('Entrants', { exact: true }).waitFor();
    assert.equal(await view.locator('.iof-result').count(), 10);
  } finally { await page.close(); }
}

async function benchmark(page, id, modern, clearCache) {
  await clearCache();
  const loads = [];
  for (let i = 0; i < 4; i++) {
    const start = performance.now();
    await page.goto(url(id));
    const rows = page.locator(modern ? '.iof-result' : '.iofxmlresults-summary-table tbody tr');
    assert.equal(await rows.count(), 210);
    if (modern) await page.getByRole('searchbox').waitFor();
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    loads.push(Math.round(performance.now() - start));
  }
  const search = await page.evaluate(async modern => {
    const samples = [];
    for (const term of ['Alpha-30', 'Beta-21', 'Alpha-05', 'Beta-03', 'Alpha-15']) {
      const start = performance.now();
      if (modern) {
        const input = document.querySelector('.iof-filter input');
        input.value = term;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        if (document.querySelectorAll('.iof-result:not([hidden])').length !== 1) throw new Error('Search must return one entrant');
      } else if (!window.find(term, false, false, true)) {
        throw new Error('Browser Find must locate the legacy entrant');
      }
      await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
      samples.push(Math.round(performance.now() - start));
    }
    return samples;
  }, modern);
  return { coldMs: loads[0], warmMs: loads.slice(1), searchMs: search };
}

async function main() {
  if (!output || !candidateZip || !oldZip) throw new Error('Usage: node rehearse.cjs V1_1_0_ZIP CANDIDATE_ZIP OUTPUT_DIR');
  const [old, candidate] = await Promise.all([fs.readFile(oldZip), fs.readFile(candidateZip)]);
  assert.equal(digest(old), upstreamHash, 'Use the published v1.1.0 package');
  const entries = execFileSync('unzip', ['-Z1', candidateZip], { encoding: 'utf8' }).trim().split('\n');
  assert.ok(entries.every(file => file.startsWith('iofxmlresults/') && !/^iofxmlresults\/(tests|\.git[^/]*)(\/|$)/.test(file)), 'Install ZIP must contain a single plugin directory and exclude test fixtures');
  const manifest = execFileSync('unzip', ['-p', candidateZip, 'iofxmlresults/iofxmlresults.php'], { encoding: 'utf8' });
  const version = manifest.match(/^ \* Version: (\S+)/m)[1];
  assert.notEqual(version, '1.1.0', 'Candidate must have its own plugin and cache version');
  await fs.mkdir(output, { recursive: true });
  const temp = await fs.mkdtemp(path.join(os.tmpdir(), 'iof-staging-'));
  const mount = [{ hostPath: path.join(root, 'tests'), vfsPath: '/iof-tests' }];
  if (process.env.IOF_TEST_THEMES) {
    for (const item of await fs.readdir(process.env.IOF_TEST_THEMES, { withFileTypes: true })) {
      if (item.isDirectory()) mount.push({ hostPath: path.join(process.env.IOF_TEST_THEMES, item.name), vfsPath: '/wordpress/wp-content/themes/' + item.name });
    }
  }
  // Editor requests can wait on each other's file locks, including on smaller hosted runners.
  const options = { command: 'server', workers: 6, wp, php: phpVersion, port, mount, blueprint: { steps: [
    { step: 'runPHP', code: "<?php require '/wordpress/wp-load.php'; wp_set_password('" + password + "', 1);" }
  ] } };
  // The Playground selector "5.8" installs the newest patch in the line. Mount the actual 5.8 release instead.
  if (wp === '5.8') {
    if (!process.env.IOF_WP_ZIP) throw new Error('Set IOF_WP_ZIP to the official wordpress-5.8.zip');
    execFileSync('unzip', ['-q', process.env.IOF_WP_ZIP, '-d', temp]);
    options.wordpressInstallMode = 'install-from-existing-files';
    options['mount-before-install'] = [{ hostPath: path.join(temp, 'wordpress'), vfsPath: '/wordpress' }];
  }
  let site;
  const browsers = {};
  try {
    site = await runCLI(options);
    await new Promise(resolve => site.server.close(resolve));
    await new Promise(resolve => site.server.listen(port, '127.0.0.1', resolve));
    const php = async code => {
      const r = await site.playground.run({ code: "<?php require '/wordpress/wp-load.php'; require_once ABSPATH . 'wp-admin/includes/admin.php'; require_once '/iof-tests/staging/fixtures.php'; " + code });
      assert.equal(r.exitCode, 0, r.errors || r.text);
      assert.equal(r.errors, '', r.errors);
      return JSON.parse(r.text);
    };
    const install = async (bytes, name, overwrite) => {
      await site.playground.writeFile('/tmp/plugin.zip', bytes);
      // Use the same WordPress upgrader and package-overwrite operation as the dashboard ZIP upload.
      await php("wp_set_current_user(1); require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php'; " +
        "$up = new Plugin_Upgrader(new Automatic_Upgrader_Skin()); $ok = $up->install('/tmp/plugin.zip', array('overwrite_package' => " + (overwrite ? 'true' : 'false') + ")); " +
        "if (true !== $ok) { throw new RuntimeException(is_wp_error($ok) ? $ok->get_error_message() : 'ZIP installation failed'); } echo json_encode(true);");
      // Activation is expected only for the initial install; replacements must preserve it by themselves.
      if (!overwrite) await php("$e=activate_plugin('iofxmlresults/iofxmlresults.php'); if(is_wp_error($e)) throw new RuntimeException($e->get_error_message()); echo json_encode(true);");
      assert.deepEqual(await php("echo json_encode(array(is_plugin_active('iofxmlresults/iofxmlresults.php'), IOFXMLRESULTS_VERSION));"), [true, name]);
    };
    const report = { wp, php: phpVersion, theme, candidate: version, candidateSha256: digest(candidate), baselineSha256: digest(old), browsers: {}, performance: {} };
    for (const name of ['chromium', 'firefox', 'webkit']) {
      browsers[name] = await engines[name].launch(name === 'chromium' && process.env.CHROME_BIN ? { executablePath: process.env.CHROME_BIN } : {});
      report.browsers[name] = browsers[name].version();
    }
    await install(old, '1.1.0', false);
    await php("switch_theme('" + theme.replace(/[^a-zA-Z0-9_-]/g, '') + "'); echo json_encode(true);");
    const pages = await php('echo json_encode(staging_legacy_pages());');
    const status = () => php('echo json_encode(staging_status(' + [pages.block, pages.shortcode, pages.fixedId].join(',') + '));');
    const clearLarge = () => php('global $wpdb; $wpdb->delete(IOFXMLResults_DB::get_table_name(),array("file_location"=>wp_normalize_path(get_attached_file(' + pages.largeId + ')))); echo json_encode(true);');
    const page = await browsers.chromium.newPage();
    const before = await classicPages(page, pages);
    assert.deepEqual(await classicPages(page, pages), before);
    const oldState = await status();
    assert.equal(oldState.wp, wp);
    assert.ok(oldState.php.startsWith(phpVersion + '.'));
    assert.equal(oldState.theme, theme);
    assert.deepEqual(oldState.cache, [['1.1.0', null, null]]);
    assert.equal(oldState.option, oldState.header);
    report.php = oldState.php;
    const images = await classicImages(browsers.chromium, pages.block, 'before');
    if (process.env.IOF_BENCHMARK === '1') report.performance.v110 = await benchmark(page, pages.large, false, clearLarge);

    await install(candidate, version, true);
    Object.assign(pages, await php('echo json_encode(staging_candidate_pages(' + pages.fixedId + ',' + pages.largeId + '));'));
    assert.deepEqual(await classicPages(page, pages), before);
    assert.deepEqual(await classicPages(page, pages), before);
    const upgraded = await status();
    assert.deepEqual(upgraded.posts, oldState.posts);
    assert.equal(upgraded.xml, oldState.xml);
    // The installed parser defines the cache format, which can change independently of the plugin version.
    const cacheFormat = await php('echo json_encode(IOFXMLResults_Parser::DATA_FORMAT);');
    assert.ok(Number.isInteger(cacheFormat) && cacheFormat > 0);
    assert.deepEqual(upgraded.cache, [[version, cacheFormat, upgraded.xml]]);
    assert.equal(upgraded.option, upgraded.header);
    assert.deepEqual(await classicImages(browsers.chromium, pages.block, 'upgraded'), images);
    for (const [name, browser] of Object.entries(browsers)) {
      await reader(browser, name, pages);
      await editor(browser, pages.radio);
      console.log('Passed', wp, theme, name, 'reader and editor');
    }
    if (process.env.IOF_BENCHMARK === '1') {
      report.performance.candidateClassic = await benchmark(page, pages.large, false, clearLarge);
      report.performance.candidateSearch = await benchmark(page, pages.largeModern, true, clearLarge);
    }
    await php('$file=get_attached_file(' + pages.fixedId + '); $time=filemtime($file); file_put_contents($file,str_replace("Alpha","Omega",file_get_contents($file))); touch($file,$time); echo json_encode(true);');
    for (const id of [pages.block, pages.shortcode]) {
      await page.goto(url(id));
      assert.match(await page.locator('.iofxmlresults-container').innerText(), /Runner Omega/);
    }
    const corrected = await status();
    assert.notEqual(corrected.xml, oldState.xml);
    assert.equal(corrected.cache[0][2], corrected.xml);
    await php('copy("/iof-tests/fixture-results.xml",get_attached_file(' + pages.fixedId + ')); echo json_encode(true);');

    await install(old, '1.1.0', true);
    assert.deepEqual(await classicPages(page, pages), before);
    assert.deepEqual(await classicPages(page, pages), before);
    assert.deepEqual(await status(), oldState);
    assert.deepEqual(await classicImages(browsers.chromium, pages.block, 'rollback'), images);
    report.classicImageHashes = images;
    report.oldPageHashes = before;
    await fs.writeFile(path.join(output, 'report.json'), JSON.stringify(report, null, 2) + '\n');
    console.log('Passed upgrade, warm cache, same-path repair and rollback', wp, theme);
  } finally {
    for (const browser of Object.values(browsers)) await browser.close();
    if (site) await site[Symbol.asyncDispose]();
    await fs.rm(temp, { recursive: true, force: true });
  }
}
main().catch(error => { console.error(error.stack || error); process.exitCode = 1; });
