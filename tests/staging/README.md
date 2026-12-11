# Checkpoint 6 staging rehearsal

Each site began with the upstream v1.1.0 ZIP and finished with the same ZIP on its original database. The candidate was **1.1.0a**. The installations used WordPress’s plugin ZIP upgrader. Throughout each run, both original published pages kept their post IDs, saved content and XML attachment. [Upstream v1.1.0 release](https://github.com/mibanescu/iofxmlresults/releases/tag/v1.1.0)

| WordPress | PHP | Theme | Reader and editor |
| --- | --- | --- | --- |
| 5.8 | 7.4.33 | Twenty Twenty-One, classic | Chromium 158, Firefox 159, WebKit 27.2 |
| 7.1.5 | 8.4.28 | Twenty Twenty-Five, block | Chromium 158, Firefox 159, WebKit 27.2 |
| 7.1.5 | 8.4.28 | OpenARDF’s Twenty Sixteen child theme, local copy | Chromium 158, Firefox 159, WebKit 27.2 |

## What the rehearsal verified

1. Installed and activated the released ZIP. Created one block using a Media Library ID and one shortcode using the uploads URL. Read both pages twice and verified v1.1.0 had populated its cache.
2. Installed the candidate over the active plugin. Both old pages rendered the same standings and splits, without resaving. The candidate rebuilt the cache from the XML. A correction at the same path, with the same modification time and byte count, appeared in both embeds.
3. On new pages, searched and cleared fixed-order standings, followed control 7 and the finish, and toggled cumulative times on White. Checked Score-O points and the published Eno Fox-1 → Fox-2 leg by touch. In the block editor, removing the JSON from the preview restored all 10 XML entrants.
4. Restored the original XML and installed the upstream ZIP over the candidate. WordPress kept the plugin active. The two old pages and the attachment matched their originals, and the database again contained a v1.1.0 cache row in its original format.
5. Compared the four classic standings and splits images at 1440 × 900 and 390 × 844 before upgrade, after upgrade and after rollback on every site. All images were byte-identical within their site. On the reference WordPress 7.1.5 theme and Mac Chrome build, all four also matched the frozen checkpoint 1 screenshots. [Classic references](../baseline/README.md#visual-review)

The fixed-order and radio views were reviewed in each engine. The full staging evidence includes six reader screenshots per site and the twelve classic comparison images. Two representative captures use the OpenARDF child theme. [Fixed-order desktop](screenshots/fixed-desktop.png) · [Published Eno splits on a phone](screenshots/eno-phone.png)

The searchable fixed-order desktop and phone screenshots also matched the checkpoint 4 references. The XML-only radio desktop reference differed at one antialiased pixel on the search-box border. Fresh captures of PR #6 and the candidate matched each other byte for byte. The original reference remains in the repository.

## Larger event

The timing run used 210 synthetic entrants across White, Yellow and Orange, preserving their splits and non-finisher statuses. It ran on an otherwise idle local WordPress 7.1.5 site with Twenty Twenty-Five, PHP 8.4.28 and Chrome 158. All views included the complete results and splits.

| View | Cold page load | Median warm page load | Median search to paint |
| --- | ---: | ---: | ---: |
| v1.1.0 classic | 889 ms | 633 ms | 33 ms, browser Find |
| Candidate classic | 620 ms | 633 ms | 33 ms, browser Find |
| Candidate searchable | 1,195 ms | 967 ms | 33 ms, results filter |

Each cold sample followed eviction of that attachment’s parsed cache. Warm values use three subsequent navigations. Search used five distinct names and measured through two animation frames. The classic pages used Chromium’s Find command and the searchable page filtered its standings to one visible runner. These are local end-to-end observations. The searchable view took 334 ms longer to load warm than the candidate’s classic view in this run.

## Cache correction found during rehearsal

With v1.1.0 already installed, the first candidate attempted to create the existing cache table again. WordPress’s schema helper issued an unquoted table inspection for the historical hyphen in the table name. The candidate now creates the unchanged schema idempotently. During a ZIP rollback, the outgoing plugin clears derived rows and leaves the schema marker expected by v1.1.0. The incoming plugin can immediately use the existing table. [Database implementation](../../includes/class-iofxmlresults-db.php)

## Reproduce the rehearsal

From a clean checkout of the candidate commit, use Node 24 or later, Git, unzip and the two test dependencies pinned below. The harness verifies the upstream ZIP’s SHA-256 before installing anything. It creates an isolated local WordPress instance, checks the actual WordPress and PHP versions, and saves images and a JSON report in the specified output directory.

```sh
scratch=$(mktemp -d)
cp tests/browser/package.json "$scratch/"
npm install --prefix "$scratch"
"$scratch/node_modules/.bin/playwright-core" install chromium firefox webkit
curl -fLsS -o "$scratch/v1.1.0.zip" https://github.com/mibanescu/iofxmlresults/releases/download/v1.1.0/iofxmlresults.zip
curl -fLsS -o "$scratch/wordpress-5.8.zip" https://wordpress.org/wordpress-5.8.zip
git archive --format=zip --prefix=iofxmlresults/ -o "$scratch/candidate.zip" HEAD
export NODE_PATH="$scratch/node_modules"
IOF_WP=5.8 IOF_WP_ZIP="$scratch/wordpress-5.8.zip" node tests/staging/rehearse.cjs "$scratch/v1.1.0.zip" "$scratch/candidate.zip" "$scratch/minimum"
IOF_BENCHMARK=1 node tests/staging/rehearse.cjs "$scratch/v1.1.0.zip" "$scratch/candidate.zip" "$scratch/current"
```

On Node 24, pass `--experimental-wasm-jspi` to Node as in CI. On Linux the browser installer accepts `--with-deps`. To repeat the OpenARDF theme check, set `IOF_TEST_THEMES` and `IOF_TEST_THEME` as described in the [browser suite instructions](../browser/README.md#run-the-browser-suite). Set `IOF_FROZEN_IMAGES=1` on the original Mac Chrome and reference theme to enforce the checkpoint 1 image hashes. Each staging run compares its own three sets of images on every machine.

A native WordPress 7.1.5 and MySQL 8.4 run also verified the original active plugin, warmed rows, saved content and XML hashes after each ZIP replacement.

The hosted regression workflow checks the minimum and current WordPress versions in all three engines, exercises ZIP replacements on native MySQL, and retains the tested candidate ZIP and per-version staging artifacts. [Regression workflow](../../.github/workflows/regression.yml)
