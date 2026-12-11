# Results display implementation plan

Give WordPress readers the search, category tables, and expandable competitor rows used on Radio-Oracle’s published race pages. Give conventional point-to-point events an equally deliberate design, including the ability to compare every runner at the same control. Keep the Media Library, Gutenberg block, and shortcode as the publishing workflow.

## What readers should get

| | Regular point-to-point orienteering | Score-O and radio orienteering |
| --- | --- | --- |
| Standings | Class, course length and control count above a compact table. Emphasize place, competitor, club, time, and time behind. Keep card number available. | Category standings with place, competitor, status, runtime, and punch order. Show bib, points, and transmitter labels when supplied. Respect the exported standings and scoring. |
| Splits | Offer a course-wide comparison with numbered controls, leg and cumulative times, ranks, finish leg, and ideal time. Also let readers expand one runner on a small screen. | Expand a runner to see their own route, punch status, leg time, total time, and place on each comparable leg. A course-wide ideal time only makes sense for a common prescribed route. |
| Presentation | Both use the same event header, readable typography, summary counts, search, keyboard controls, and responsive styling. Use control codes and orienteering terminology. | Use the published Eno 2m race page as the visual reference. Display publication status, awards, diagrams, and downloads when their sources are available. |

**Proposed compatibility policy.** Existing embeds keep their current presentation. Introduce the refreshed display as an editor choice in the same block and shortcode. Treat layout, course order, and scoring as separate decisions. If a file leaves the course order ambiguous, let the editor choose fixed or competitor-selected order, with a class override for mixed events. Keep XML sufficient for both displays. A change to the default for new embeds is a later decision based on the visual review.

## Implementation and checkpoints

### 1. Establish baselines before changing production code

Run `php tests/test-iofxmlresults.php` against the v1.1.0 baseline. Put it on pull requests as well as in the release workflow. Exercise the documented PHP minimum (7.4) and the release workflow’s PHP 8.4 with SimpleXML. Capture standings, splits, and desktop and phone views from a real WordPress page using the existing three-class fixture. Keep useful exact assertions for the current renderer and add semantic assertions that the refreshed view can share.

Add a small anonymized Score-O example with independently calculated scores, penalties and tied results. Make a paired radio example from Eno’s XML and public JSON. Use these examples and the existing fixed-order SI-Droid export for development. List new XML fixtures explicitly in Git so the repository’s `*.xml` ignore rule cannot silently omit them.

**Checkpoint 1.** A fresh checkout runs the existing suite in CI. Record the expected values in the fixture matrix below and review them before implementing the matching behavior. Keep screenshots of the old display and the Radio-Oracle reference.

The [checkpoint 1 review packet](../tests/baseline/README.md) contains the fixtures, hand-calculated expectations, and desktop and phone captures.

### 2. Preserve what the file actually says

Write failing parser tests first. Extend the existing parser to retain each runner’s control codes, original sequence, cumulative times, and missing or additional status alongside the data used by the existing tables. Preserve prescribed visits separately from observed punches. An exporter can place additional punches at the end of the XML even when their timestamps put them mid-race. Missing controls can have no timestamp at all. Test both conventions, plus equal timestamps and a first-listed runner with incomplete splits.

Read published place, status, time, and explicit score fields when available. Keep zero distinct from absent. Document which source supplied points and how it represents penalties. Preserve official places and ties even when a shorter run or a greater number of punches would suggest a different order.

**Checkpoint 2.** Parser tests reproduce each runner’s ordered observations and the exported standings. All baseline fixed-order values still pass. Rendering changes can now be reviewed independently of parsing.

The parser stores these fields for each runner. All split indexes are zero-based and local to that runner.

| Field | Meaning |
| --- | --- |
| `splits` | Every `Result/SplitTime` in XML order, with the control code as text, the IOF status (default `OK`), and cumulative seconds. A time may be fractional, zero, or absent (`null`). |
| `punch_order` | Indexes into `splits` for observed visits, including additional punches. Missing controls are excluded. Timed punches sort by elapsed seconds, with XML order breaking ties. An untimed punch keeps its slot among observed records as a fallback. Its actual time is unknown. |
| `legs[].split_index` | The source record for each regular course slot, including an explicit missing visit. The existing whole-second comparison and ideal-time calculations use these slots. The class headings are a display convention. Each runner’s sequence is available independently. |
| `scores` | One entry per `Result/Score`, in XML order. The optional `type` and trimmed `value` retain the exporter’s labels, signed values and decimal precision. The Score-O fixture uses a positive `Penalty` and supplies a `Net` that already includes it. Zero is stored as `"0"` and no score as an empty list. Eno’s XML has no scores. Its published points come from the separate JSON. |
| `position`, `status`, `time_sec`, `behind_sec` | Exported standings retain runner order and tied places. The published time stays absent when only a derived finish time is available. Elapsed times in the fixed-order split display retain whole-second resolution. |

A cache row with an older parsed-data format is rebuilt from its XML on the next read. The [parser regression tests](../tests/test-parser-observations.php) exercise both ordering conventions, repeated controls, incomplete results, exported scores, and cache compatibility.

### 3. Prove leg comparisons for both course types

Write the ranking examples by hand before changing the calculation. On a prescribed course, distinguish repeated visits to the same control and repeated instances of the same physical leg. For competitor-selected order, compare valid legs within a class by both endpoints and direction. Include start and finish as distinct endpoints. Preserve missing, additional, and duplicate records for display. Test which legs are rankable when a time, endpoint, or punch status is uncertain. Use the cumulative and ideal-time comparisons only where the prescribed sequence supports them.

**Checkpoint 3.** The same directed leg receives comparable places even when runners reach it at different points in the race. A reversed leg, a different class, or a different prescribed visit cannot affect that rank. Document any difference between XML-only results and Radio-Oracle’s richer split data in the fixture expectations. [Radio-Oracle leg identity and ranking](https://github.com/OpenARDF/Radio-Oracle/blob/6b1f4c97f7c37be17f96b9fb64467587818519bc/shared/src/commonMain/kotlin/org/openardf/radiooracle/shared/files/SplitResultExports.kt#L58)

The parser now supports both course orders. The Score-O fixture gives places **1, 1, 3** for 31 → 42, and all eight published Eno routes have matching leg times. The XML alone leaves the place blank on the three arrivals marked `Additional`. The WordPress course-order choice and display follow in checkpoint 4. [Fixture comparisons](../tests/baseline/README.md#checkpoint-3-ranking-expectations)

### 4. Build and review both displays in WordPress

Start with failing browser tests for searching, clearing a filter, opening splits by keyboard or tap, and showing an empty search result. Check that filtering preserves the original places and that clearing it restores every competitor. Reuse one server-side rendering path for the block and shortcode. Scope styles, IDs, and event handlers to each embed. Preserve meaningful output with JavaScript disabled. Honor all four combinations of the existing results and splits switches, including splits-only pages. Keep the per-course cumulative toggle in the comparison table.

Mihai modeled the original tables on SI-Droid and welcomes a clearer layout. He favors tap-to-expand splits for Score-O. For prescribed courses, judge a redesign by how easily readers can scan down one control column. Try the control 7 comparison with cumulative times visible and hidden before choosing the default.

Place a “Download XML file” link in the event header above the results when the original results XML has a public attachment URL. Test it on an XML-only embed and on a page with two events so each link opens its own source file.

Exercise the class order setting with two embeds of the same XML attachment. Select fixed order in one and competitor-selected order in the other, then reload both with a warm cache. Each should display the leg places for its selected order.

Review a fixed-order page and a radio page side by side on desktop and at phone width. On the fixed-order page, try finding the winner, comparing two runners at control 7, and following one runner through the finish. On the radio page, find a competitor and compare a leg run in different visit positions. Check long names, visible focus, readable headings, contrast, zoom, and horizontal scrolling confined to the wide comparison table. Save reviewed screenshots for both pages. Repeat the visual check on Charles’s WordPress theme to see where the plugin needs its own styles. The BOK development site is available for comparison if access is arranged.

**SI-Droid Score-O verification on Tablet.** The checkpoint 4 comparison used SI-Droid Event on Tablet to export one event with different punch orders and a late penalty. Its XML supplies gross points as `Score` and a positive `Penalty`. Use the saved standings and splits HTML to check each runner’s net points, place, punch order, and times when the display changes. [Tablet comparison and fixtures](https://github.com/OpenARDF/iofxmlresults/blob/0a00adc86eeae4264638ac8ba601e8849691e065/tests/browser/README.md#si-droid-tablet-comparison)

**Checkpoint 4.** Both sets of reader tasks succeed with keyboard and touch. Two embeds on one page behave independently. Existing posts render without resaving, and the WordPress editor preview agrees with the published page. Review the two designs before promoting the refreshed layout.

The [checkpoint 4 review packet](../tests/browser/README.md) contains the fixed-order and radio views on desktop and phone, reader checks, and browser test instructions.

### 5. Add optional Radio-Oracle data and assets

Ship the XML-only path independently. In a separate increment, allow an editor to select a matching Radio-Oracle `public-results.json` attachment. Test it as a complete published results list for its event, including its categories, counts, labels, split places, points, and awards. This avoids a fragile row-by-row merge when entrants have no bib or share a name. For an unrelated, malformed, or incompatible companion, show the editor the problem and retain the usable XML view.

Link printable HTML, PDF, CSV, or course diagrams when matching published artifacts are supplied. Treat generating new reports from XML as a separate feature. Test absent files, a corrected upload, and replacing or removing the companion. Cache the inputs and parser version in a way that prevents an old result set from being served for corrected files. [Radio-Oracle desktop race page and exports](https://github.com/OpenARDF/Radio-Oracle/blob/6b1f4c97f7c37be17f96b9fb64467587818519bc/desktopApp/src/main/kotlin/org/openardf/radiooracle/desktop/DesktopPublicResultSiteExports.kt#L470)

#### Proposed distance metrics from an optional IOF course file

Mihai suggested letting an editor attach a matching IOF `CourseData` XML file from the Media Library alongside the results. The file can supply leg lengths and control coordinates independently of the Radio-Oracle JSON. [IOF 3.0 schema](https://github.com/international-orienteering-federation/datastandard-v3/blob/master/IOF.xsd)

- **Point-to-point leg speed.** Match the runner’s prescribed leg to the same course and visit in the course file. Divide its published `LegLength` by the runner’s valid split duration. For example, 500 m in 3:00 should display as 10 km/h. Omit speed for a leg with an uncertain match, missing length, or missing or nonpositive duration.
- **Score-O straight-line distance.** Sum the distances between geographic coordinates from the start through the runner’s observed punch order to the finish. Label the total “Estimated straight-line distance” so readers can distinguish it from GPS distance traveled. Check two different punch orders by hand and show the total only when the sequence and all its coordinates are known.

#### Investigate a high-scoring Score-O route

Could a single course diagram show which controls to visit, and in what order, to earn the most net points from start to finish? Use the class’s control values, required visits, time limit, and late penalties. Check which inputs the course and results files supply and which the organizer would need to provide. Estimate travel times at a stated pace and test how the suggested route changes when terrain slows a leg.

On small courses, use exhaustive search to establish the best possible score under those assumptions. Compare a heuristic against that score, then measure its runtime on a full-sized course. Include a case where collecting one more control costs more in late penalties than it earns. If the investigation supports a diagram, label it “Suggested high-scoring route” and show its estimated time, net points, and assumed pace.

**Checkpoint 5.** The Eno example reproduces the published category and result counts, punch labels, and split places with the companion. Its XML-only version remains useful on its own. An optional file can be removed without breaking the page, and every visible download opens the intended artifact.

The [paired Eno reader tests](../tests/test-publication.php) and [WordPress browser checks](../tests/browser/results.test.cjs) compare every published standing and split with the source, exercise the XML fallback and editor diagnostic, and open the selected artifacts. The [editor instructions](../README.md#optional-radio-oracle-publication) describe file selection and matching.

### 6. Rehearse upgrade and rollback

On staging, install v1.1.0, create a shortcode page and a block page, and warm the cache. Upgrade using the candidate plugin ZIP. Exercise old pages, new fixed-order and any-order embeds, Media Library selection by ID and uploads URL, and editor previews. Cover the documented WordPress 5.8 minimum and a current WordPress version on compatible PHP versions. Try a classic theme and a block theme, and run the core interactions in Chromium, Firefox, and WebKit. Compare cold and warm results, replace a file at the same path, then restore the previous version and reopen the original pages. Include a larger event to measure page load and search responsiveness against the captured baseline.

The plugin caches parsed results in the WordPress database and renders the HTML when a post is viewed. A plugin version change clears the parsed cache. Renderer changes reach older posts on the next plugin render, even on a cache hit. During the upgrade rehearsal, revisit an existing block and shortcode that omit the layout setting. Confirm that each still uses the classic display, both on the first load after upgrade and after the cache has warmed.

**Release checkpoint.** Require the parser, ranking, WordPress integration, browser, and visual regression checks to pass for both course types. Retain the reviewed screenshots, fixture expectations, and upgrade/rollback results with the release. Review intentional visual differences individually before updating snapshots.

The [checkpoint 6 staging report](../tests/staging/README.md) records the in-place ZIP upgrade and rollback, browser and theme matrix, larger-event measurements and screenshot comparisons.

## Proposed single ZIP upload for results and courses

Coordinate with Radio-Oracle on an **Export results and courses…** action that writes one `.zip` containing the race’s IOF 3.0 `ResultList.xml` and `CourseData.xml`. An organizer can then upload the ZIP once and select it as the results source in WordPress.

Use the existing results and course readers for both the block and the shortcode. Verify that uploading the ZIP produces the same standings, split times, and course diagrams as selecting its two XML files separately. If the files describe different races, show the editor which pair failed to match.

For a series, extend the same format with one folder per race, each containing its own XML pair. Verify with two races that reuse control codes so that each diagram is matched to the correct race.

## Proposed ideal-time methods for prescribed courses

Support two course benchmarks for runners who share a prescribed route. Label each displayed time with the method that produced it.

- **Result-based ideal time.** Add the fastest valid split recorded for each prescribed leg, including the finish leg. A large field gives each leg more chances to have a fast, clean run. In a small field, even the fastest recorded split on a leg can include a mistake, so the sum tends to overstate the time an elite runner could achieve.
- **Estimated elite ideal time.** For each leg, use its length and an estimate of how fast an elite runner could cover it, then add the estimated leg times through the finish. This gives a small field a benchmark independent of who raced. Producing a credible estimate takes work and requires detailed knowledge of the map, likely routes, and elevation changes.

Verify both methods on the same small-field fixture with hand-calculated totals. Include a case where only results are available and one where both benchmarks can be displayed under their own labels.

## Regression fixture matrix

| Fixture | Acceptance examples |
| --- | --- |
| Existing White, Yellow, and Orange courses | White result-based ideal time **38:30**, fastest finish leg **1:24**, and the additional punch at **24:01**. Yellow retains its tied first split and all 11 controls. Orange retains MP and DNF, including an unavailable finish leg. |
| Repeated or incomplete prescribed visits | Two visits to the same code have separate columns. A runner missing a visit cannot shift another runner’s headings. Exercise DNS, DSQ, OT, a missing finish, and a time over 60 minutes. |
| Any-order routes with direction and ties | Within a class, three valid 31 → 42 legs of 60, 60, and 75 seconds rank **1, 1, 3**, including a runner who did it fifth. A 42 → 31 leg ranks separately. A second class has its own ranks. |
| Score-O standings | The supplied winner can have a slower runtime. Preserve penalties already reflected in the official score, genuine zero scores, exported ties, and omitted scores. |
| Eno 2m paired exports | The source XML contains **10 entrants** (8 OK and 2 Active). The public JSON shows **8 results in 3 categories**. Exercise blank bibs, numeric codes in XML, and published labels such as **Fox-1** and **Beacon**. Label entrant and published-result counts accurately for their source. |
| WordPress and interaction cases | Missing attachment, malformed XML, file with no class results, duplicate competitor names, a cached file from the previous version, two embeds, all visibility settings, and both block and shortcode. Check meaningful output, correct files, and independent controls with warm and cold caches. |

For each increment, demonstrate the new test failing for the intended reason, make the smallest change that passes, then refactor with the entire suite green. Derive expected places and times from hand calculations or the reference export. Use DOM assertions for behavior and screenshots for appearance. The first implementation deliverable is a passing baseline and reviewed fixtures.

Repository starting points are the [existing tests](../tests/test-iofxmlresults.php), [fixed-order fixture](../tests/fixture-results.xml), [parser](../includes/class-iofxmlresults-parser.php), [renderer](../includes/class-iofxmlresults-renderer.php), [cache](../includes/class-iofxmlresults-db.php), and [WordPress entry points](../iofxmlresults.php).
