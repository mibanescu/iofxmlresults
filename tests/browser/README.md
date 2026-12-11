# Checkpoint 4 display review

These captures show a disposable WordPress 7.1.5 installation running PHP 8.4 with the official Twenty Sixteen 3.9 parent theme and openardf.org’s public child-theme stylesheet, font rules and Additional CSS. The sidebar and site content are Playground fixtures. The same ten tests also run on Twenty Twenty-Five. Phone captures use a 390 × 844 touch viewport, and desktop captures use 1440 × 900. The tests also check a 320-pixel viewport.

| Event | Desktop | Phone |
| --- | --- | --- |
| Fixed-order Test Forest | [Standings and comparison](screenshots/fixed-desktop.png) | [Standings](screenshots/fixed-phone.png) |
| Eno 2m radio | [Category standings](screenshots/radio-desktop.png) | [Expanded Long runner](screenshots/radio-phone.png) |

## Reader checks

- Find Alpha and Beta on White. At control 7 (36), Alpha took 5:07 and placed second, and Beta took 4:42 and placed first. Alpha’s finish leg is 4:04 and the White ideal is 38:30. Toggle cumulative times in White and verify Yellow stays independent.
- Filter for Beta, clear the filter, then search for a nonexistent competitor. Beta keeps second place and clearing restores all seven entrants. The second embed has its own filter. The download in each header opens its original XML.
- Expand the Long winner by keyboard or tap. Follow both additional punches and the 67 → 224 leg in 2:01, place 1. In Score-O, Ash and Birch’s 31 → 42 takes 1:00 and ties for first. Drift takes 1:15 and places third despite reaching the leg at a different visit.
- The same attachment can use different course orders on one page, including warm-cache reads and per-class overrides. Zero points, an omitted score, repeated names, leading-zero bibs and long names remain distinguishable.
- The editor can switch layouts and course order and see the server-rendered result. With JavaScript disabled, all selected standings and splits are readable. Existing embeds retain the [checkpoint 1 display](../baseline/README.md).

## SI-Droid tablet comparison

SI-Droid Event 1.17.1 on a Samsung SM-T220 produced these three reports from one synthetic event in a temporary Android profile. The course awards 10, 20 and 30 points for controls 31, 42 and 53. The time limit is ten minutes, with five points deducted per started minute late. [IOF XML](../fixtures/si-droid-score/results.xml) · [Native standings](../fixtures/si-droid-score/standings.html) · [Native splits](../fixtures/si-droid-score/splits.html)

| Runner | Observed route | Runtime | XML Score | XML Penalty | Native and WordPress points | Place |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| ReviewA | 31 → 42 → 53 | 9:00 | 60 | 0 | 60 | 1 |
| ReviewB | 53 → 31 → 42 | 11:01 | 60 | 10 | 50 | 2 |

The XML supplies gross points as `Score` and a positive deduction as `Penalty`. The two native HTML reports display points after that deduction. WordPress displays the matching net alongside both source values when SI-Droid supplies this pair of nonnegative integers and the deduction is within the score. Other score conventions retain their exported fields. The browser test compares each official place, runtime and net with the standings HTML and every control, leg time and cumulative time through the finish with the splits HTML. It also checks that another exporter's identically named fields retain their original meaning. The saved reports use normalized line endings and trailing whitespace.

## Run the browser suite

Use a Git checkout that includes tests and fixtures. With Node 24 or later, run these commands from the repository root.

```sh
scratch=$(mktemp -d)
cp tests/browser/package.json "$scratch/"
npm install --prefix "$scratch"
"$scratch/node_modules/.bin/playwright-core" install chromium
NODE_PATH="$scratch/node_modules" IOF_SCREENSHOTS="$scratch/screenshots" node --test tests/browser/results.test.cjs
```

On Linux, use `install --with-deps chromium` when the browser system libraries are missing. Alternatively, set `CHROME_BIN` to an installed Chrome executable. The tests start and stop a local WordPress instance. Set `IOF_TEST_PORT` to use a port other than 9495. To repeat the test with a local theme, set `IOF_TEST_THEMES` to a directory with the unpacked theme and its parent, and `IOF_TEST_THEME` to the active theme’s directory name.

Playground 3.1.68 pins an older Octokit dependency through its storage package. npm reports a deprecation for `@octokit/webhooks-types@7.6.1` during test setup. The browser suite uses local files and never calls the Octokit integration. This upstream install warning can be revisited when upgrading Playground.

The test manifest selects patched versions of Playground’s transitive `ws` and `qs` dependencies. Its installer permission is limited to the pinned native file-lock helper. These packages are excluded from the plugin ZIP.
