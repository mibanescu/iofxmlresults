# IOF XML Results

A WordPress plugin that parses **IOF XML 3.0 `ResultList`** files stored in the WordPress Media Library and renders orienteering **Results** and **Split times** tables.

New to the plugin? The [website developer’s guide](docs/website-developer-guide.md) walks you through your first results page, with practice files, an illustrated course-diagram example, and help with updates and troubleshooting.

## Features

- **IOF XML 3.0 `ResultList` support**: Parses classes/courses, runner placements, statuses (`OK`, `MP`, `DNF`, `DNS`, `DSQ`, `OT`), finish times, time behind leader, SI card numbers, cumulative/leg splits, split rankings, additional punches (`status="Additional"`), and course Ideal Times.
- **Gutenberg block & Shortcode**: Embed via the **IOF XML Results** block or `[iofxmlresults]`.
- **Per-course cumulative time toggle**: Each course's split-times table includes a **Hide cumulative times** / **Show cumulative times** button.
- **Optional Radio-Oracle publication**: Select a matching event-page JSON to show published categories, points, punch labels, split places and championship awards. The Media Library accepts XML and JSON.
- **Database caching & upgrade reset**: Caches parsed results in `<wp-prefix>-iofxmlresults` keyed by `(plugin_version, file_key)` (the file location and its course-order settings), and clears all rows when the plugin is upgraded.

## Requirements

- WordPress 5.8+
- PHP 7.4+ (tested with PHP 8.4) with `SimpleXML` and `libxml`

## Installation

1. Copy the `iofxmlresults` folder into `wp-content/plugins/` (or zip it and upload via **Plugins → Add New → Upload Plugin**).
2. Activate **IOF XML Results** in WordPress Admin (or via `wp plugin activate iofxmlresults`).
3. On activation, `<wp-prefix>-iofxmlresults` is created automatically.

## Usage

### 1. Upload an XML file
1. Export an IOF XML 3.0 `ResultList` file (such as `results-IOFv3.xml`).
2. In WordPress Admin, upload it under **Media → Add New**.

### 2. Gutenberg Block
1. Add the **IOF XML Results** block (under **Widgets**).
2. Click **Select XML File** to pick the uploaded `.xml` file from the Media Library.
3. Leave **Results layout** on **Classic tables** to keep the original presentation, or choose **Searchable results** for class standings with expandable splits. Existing posts keep their saved display.
4. For a prescribed course, choose **Fixed order**. Readers can compare two runners at the same numbered control and see the course ideal. For Score-O or radio, choose **Competitor-selected order**. Each runner’s route shows the direction, time and class place of each comparable leg. Published places and points come from the XML. For SI-Droid’s verified Score/Penalty pair, the points column also shows the net used in its native standings. A radio export without points shows the route and time.
5. Use **Show Results Tables** and **Show Split Times Tables** independently. For a mixed event, specify the exceptions in **Class order overrides**, counting classes from 1 in XML order.

### Course diagrams from IOF XML

Open **Course diagrams** in the block inspector and select the matching IOF 3.0 **CourseData XML** attachment. Either results layout displays one diagram above the first results for each matched course. Removing the attachment removes the generated diagrams. The event name must match, as must IDs and scheduled starts when both files supply them. The plug-in uses race numbers, course references and class assignments to identify courses. A generated diagram needs a single identifiable course and coordinates for its start, finish and every assigned visit. An incomplete course can be skipped independently.

For new selections, the block uses the ResultList and CourseData XML in either order. CourseData can supply prescribed control order and leg distances. For Score-O, the results show standings and per-runner splits, with an SVG route when the selected course supplies control coordinates. In the editor, **Show Additional Punches** controls whether the XML results include extra punches in the split display. Previously saved CourseData selections keep their diagram behavior.

- **Regular orienteering** shows the prescribed visits, published course length and climb in meters. A calculated length is labeled **Straight-line length**. Any-order sections have unconnected controls.
- **Radio orienteering** keeps fixed checkpoints in sequence, including the spectator control and Finish Beacon when the course defines them there. Within each consecutive IOF free-order section it calculates the shortest route between the fixed endpoints. Sections of up to 12 free visits use an exact search. Larger sections show a labeled route estimate. A matching Radio-Oracle publication can supply its Classic ideal fox order. An editor can also enter the organizer’s order directly. Supply all intermediate IOF control IDs in visit order, including any repeated visits and the beacon.
- **Score-O** shows the start, finish and available controls with their exported point values. The diagram has no connecting lines or course-wide route total.

Changing **Organizer’s ideal radio orders** recalculates horizontal length from the GPS coordinates along the selected route, including the start, beacon when assigned, and finish. If every leg has a terrain profile in the direction traveled, the diagram also shows cumulative uphill climb and effective length (horizontal length plus ten times the climb). A measured climb of zero is valid. With incomplete profiles, the edited route shows horizontal length alone. Control altitudes alone cannot capture hills between controls.

For a fixed radio course or an ideal order supplied by a matching Radio-Oracle publication, the diagram can use the published course figures. When the plug-in chooses among alternative orders, it labels the organizer’s aggregate figures separately.

Sites with terrain data can use the WordPress filter `iofxmlresults_leg_profiles`. It receives the profiles array, event name, race number, course name and visits. Return an array indexed by origin and destination control ID containing successive terrain elevations in meters along each directed leg. Complete coverage of the candidate legs enables effective-length optimization. Otherwise the search uses horizontal distance. Complete profiles on the chosen route can still supply its climb. Standard IOF CourseData supplies coordinates and optional course climb. No terrain service is required.

For mixed events or ambiguous any-order exports, use **Diagram course type** and **Class diagram type overrides**. Classes are numbered from 1 in results XML order. To use a supplied image in place of a generated SVG, enter its Media Library ID under **Supplied diagram image IDs by class**. An image selected in the existing course-diagram gallery also takes precedence when its title matches the course name, or when there is only one image and one class. Organizers can select a Radio-Oracle SVG already admitted by their site’s Media Library.

### Optional Radio-Oracle publication

With **Searchable results** selected, open **Radio-Oracle publication and event files**. Choose the event page’s `data/public-results.json` from the Media Library. The XML and JSON must agree on the event name and the local scheduled date and time. A matching publication supplies the complete standings in its own order, including its category headings, point totals, punch labels, leg places and any awards. For Eno 2m, the XML lists 10 entrants and the publication lists 8 results across 3 categories.

Removing the JSON restores the XML standings. If the file is missing, malformed, from another race, or lacks the event identity and published-category format, visitors see the XML results and editors see the reason. Radio-Oracle’s final-results export can also be named `public-results.json`. Use the event-page format described above.

Choose any existing printable HTML, splits PDF, splits CSV and course-diagram images for the same event. The display links to the selected public Media Library files. WordPress site upload permissions apply to each file type. When a selected publication fails validation, its supplemental links are hidden.

### Radio-O competitor routes

Set **Results presentation** to **Radio-O — detect discipline**, **Radio-O Classic**, **Radio-O Foxoring**, or **Radio-O Sprint**. A matching public results JSON supplies the published standings. Select the matching **CourseData XML** to draw individual routes in the expandable split details.

**Route order** includes recorded spectator (**Sp**) and beacon (**B**) punches. In Sprint it also shows timed visits to foxes on the other loop. Those visits stay marked as additional in the splits and score only when the fox is punched during its assigned loop. Route lines use the phase of the actual visit. Unrelated controls stay in the splits, while unmapped course controls leave gaps in the route diagram.

### 3. Shortcode
Use `[iofxmlresults id="123"]` or `[iofxmlresults file="https://example.com/wp-content/uploads/2026/11/results-IOFv3.xml"]`.

| Attribute | Default | Description |
| :--- | :--- | :--- |
| `id` | `0` | Media Library attachment ID of the `.xml` file. |
| `file` | `""` | Media Library URL or path relative to `wp-content/uploads`. |
| `show_results` | `true` | Set to `false` to hide the summary Results tables. |
| `show_splits` | `true` | Set to `false` to hide the Split times tables. |
| `show_additional` | `true` | Set to `false` to hide additional punches in XML splits. |
| `layout` | `classic` | Use `modern` for searchable results. |
| `presentation` | `auto` | Use `radio`, `classic`, `foxoring`, or `sprint` for radio-O routes. Use `score` for any-order Score-O or `fixed` to use fixed-order XML results. |
| `course_order` | `auto` | In the searchable layout, detect course order or choose `fixed` or `any` explicitly. |
| `class_orders` | empty | Per-class exceptions such as `2=fixed, 3=any`. |
| `course_id`, `course_file` | `0`, empty | Optional second IOF XML input. The CourseData and ResultList may be passed in either order. |
| `course_data_id` | `0` | IOF 3.0 CourseData XML attachment ID for either layout. |
| `course_type` | `auto` | Diagram discipline. Accepts `regular`, `radio`, or `score`. |
| `class_types` | empty | Diagram type overrides, such as `1=score, 2=radio`. |
| `ideal_orders` | empty | Organizer-supplied radio orders by results class, such as `1=42 41 B, 2=41 B`. Use actual control IDs. |
| `class_diagrams` | empty | Supplied image attachment IDs by results class, such as `1=789`. |
| `publication_id` | `0` | Matching Radio-Oracle event-page JSON attachment for the searchable layout. |
| `printable_id`, `pdf_id`, `csv_id` | `0` | Optional attachment IDs for the event’s printable HTML and split reports. |
| `diagram_ids` | empty | Comma-separated course-diagram image attachment IDs. |

For example, `[iofxmlresults id="123" layout="modern" course_order="any" class_orders="2=fixed"]` uses competitor-selected order for every class except the second. When WordPress resolves the XML to a Media Library attachment, the results header includes the original file.

For radio diagrams directly from XML, use `[iofxmlresults id="123" course_data_id="456" course_type="radio"]`.

For a paired radio event, use `[iofxmlresults id="123" layout="modern" course_order="any" publication_id="456"]`. The course-order setting applies to the XML view.

## Database Caching & Upgrades

- Parsed data is cached in `<wp-prefix>-iofxmlresults` keyed by `plugin_version` and `file_key`.
- The XML content hash is checked on every render. A validated JSON publication is cached for up to one day using both files’ content hashes and the parser format version. A corrected or removed attachment takes effect on the next plugin render, including replacements at the same path.
- Upgrading the plugin (`upgrader_process_complete` or a new `IOFXMLRESULTS_VERSION` on `plugins_loaded`) truncates `<wp-prefix>-iofxmlresults` so cached runs are reset.
