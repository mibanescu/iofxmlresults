# Publishing orienteering results on WordPress

You can publish a results page with one file from the event organizer. Ask for the **IOF XML 3.0 ResultList** export. Upload it to WordPress, add the **IOF XML Results** block to a page and select the file. WordPress builds the standings and split times for you. If you'd like a course diagram above the results, ask the organizer for a second export called **CourseData**.

This guide covers the OpenARDF build with CourseData support (version **1.1.0d**). You can check your installed version under **Plugins → Installed Plugins**.

| What would you like to do? | Where to start |
| --- | --- |
| Publish a first event | [Install the plugin](#install-the-plugin) · [Create a results page](#create-a-results-page) |
| Choose settings for your event | [Choose a results layout](#choose-a-results-layout) · [Add a course diagram](#add-a-course-diagram) |
| Try it with sample data | [Practice with a radio event](#practice-with-a-radio-event) · [Try a fixed course or Score-O](#try-a-fixed-course-or-score-o) |
| Show official radio results or offer downloads | [Add Radio-Oracle results and event files](#add-radio-oracle-results-and-event-files) |
| Update a page or fix a problem | [Correct, move or remove files](#correct-move-or-remove-files) · [Troubleshooting](#troubleshooting) |
| Use a page builder or customize a site | [Shortcode reference](#shortcode-reference) · [Theme and terrain integrations](#theme-and-terrain-integrations) |

## Install the plugin

1. Use a WordPress site that allows you to install plugins. The plugin requires **WordPress 5.8 or later** and **PHP 7.4 or later** with **SimpleXML** and **libxml**. Your hosting provider can check the PHP settings. Installation requires an administrator. The person publishing each event needs permission to edit the page and upload media.
2. Get the installable `iofxmlresults.zip` for the version you intend to use from your site maintainer or the project's release assets. If working from a source checkout instead, copy the plugin folder to `wp-content/plugins/iofxmlresults/`. The file `iofxmlresults.php` should sit directly inside that folder. [OpenARDF project](https://github.com/OpenARDF/iofxmlresults)
3. In the WordPress dashboard, choose **Plugins → Add New → Upload Plugin**, select the ZIP and click **Install Now**, then **Activate Plugin**. WordPress sets up the results cache automatically. [WordPress plugin installation guide](https://wordpress.org/documentation/article/manage-plugins/#upload-via-wordpress-admin)

The controls for an event live **on its results block in the page editor**. Each block has its own files and settings, so you can publish several events on one site or even on one page.

## Create a results page

1. In **Media → Add New**, upload the organizer's results XML. If you also received course data or reports, upload those as separate files. If the organizer sent a ZIP of event files, unzip it on your computer first.
2. Go to **Pages → Add New**, give the page a title, click the **+** block inserter and search for **IOF XML Results**. You can also add the block to an existing post or page.
3. Click **Select XML File** inside the block and choose the **ResultList** file from the Media Library. A preview should show the event name and its classes. A *class* is a group of competitors ranked together. Several classes can run the same physical course.
4. Select the results block, open the editor's **Settings** sidebar at the top right and choose the **Block** tab. If clicking inside a results table makes selection awkward, open **List View** in the top toolbar and select **IOF XML Results** there. Expand **XML Source & Display**, choose **Results layout** and turn on the tables you want.
5. Click **Preview** and check the event name, date and one known result against the organizer's report. Click **Publish** for a new page or **Save** / **Update** for an existing one. Open the published page in a signed-out browser window and try it at phone width.

**Check what you are making public.** The tables can include names, clubs, bibs and timing-card numbers. Searchable results can also offer the original ResultList as a download. If the organizer wants a field withheld, ask for a public export with that field removed. Changing a display switch affects the page presentation. Anyone with a public file URL can still read the file.

## Choose a results layout

| Setting in **XML Source & Display** | When to use it | What visitors get |
| --- | --- | --- |
| **Classic tables** (default) | A traditional results sheet, especially for a prescribed course | Standings and a wide split-times table for each class. **Hide cumulative times** makes it easier to compare individual legs. Each class has its own switch. |
| **Searchable results → Fixed order** | Competitors visit controls in a prescribed order | Visitors can filter the standings, open runners' names to see their splits and compare runners side by side in **Course comparison**. |
| **Searchable results → Competitor-selected order** | Radio orienteering or Score-O where runners choose their route | Each runner has a punch sequence and leg-by-leg splits. Within the class, 31 → 42 is compared with other trips from 31 to 42, even if the runners got there at different stages. |

**Show Results Tables** and **Show Split Times Tables** both start on. You can publish standings alone or splits alone. Leave at least one on to display course diagrams. In the searchable layout, **Clear filter** brings everyone back with their original places. Visitors can use the runner-name buttons with a keyboard. With JavaScript disabled, the selected tables and split details are already present on the page.

For a mixed event, choose the most common **Course order**, then enter the exceptions in **Class order overrides**. For example, with **Fixed order** selected, `2=any, 3=any` gives the second and third classes competitor-selected order. Count the `<ClassResult>` entries from **1** in the original results XML. Use that numbering for every “by class” field, even if a separate publication displays categories in a different order.

### Reading the numbers

- A **punch** records a visit to a control. A **leg time** covers the trip from one control to the next. A **cumulative time** is the elapsed time from the start. A blank or dash can mean the export lacks the information needed to time or rank that leg.
- On a fixed course, **Ideal time** adds the fastest comparable leg for each visit and the finish. A complete set of leg times is needed for the total. Different runners may contribute the times. The **ideal route** on a radio diagram is a sequence of transmitters measured by distance.
- The XML supplies the official places, statuses and any points. Common status labels are **MP** (missing punch), **DNF** (did not finish), **DNS** (did not start), **DSQ** (disqualified) and **OT** (over time). An **Additional** punch is an extra visit recorded by the timing system.
- For SI-Droid Event's standard Score-O export, the plugin shows **Net**, **Score** and **Penalty** when it can verify the deduction. For example, 60 points with a 10-point penalty gives 50 net. Other scoring formats keep the values and labels supplied by their exporter.

## Add a course diagram

1. Upload the **IOF XML 3.0 CourseData** file for the same race. Select the results block, expand **Course diagrams**, click **Select CourseData XML** and choose that file.
2. Leave **Diagram course type** at **Detect from course data**, or choose a discipline from the table below. This setting controls the drawing. **Course order** under **XML Source & Display** controls how runners' splits are compared.
3. Check the preview. One diagram appears just above the first results table for each matched course, in either layout. Classes sharing the same course and route share the drawing. A triangle marks the start, circles mark controls and a double circle marks the finish. Lines represent straight legs between GPS locations. The diagram is generated on the page, so you do not need to upload an SVG.

| Diagram course type | What the drawing and caption show |
| --- | --- |
| **Regular orienteering** | Lines join prescribed visits in order. Free-order visits are left unconnected. The caption uses the exported length and climb when supplied. For a determined route without an exported length, it can calculate a **Straight-line length**. |
| **Radio orienteering** | Lines show the ideal transmitter order through the assigned controls. Fixed checkpoints, such as a spectator control or Finish Beacon, stay in their prescribed positions. The caption lists the route and its horizontal length in meters, plus climb and effective length when available. |
| **Score-O** | The start, finish and controls appear with their exported point values where available. Controls stand alone. Each competitor chooses a route, so the diagram has no connecting lines or course-wide distance. |

**What the course setter needs to export.** The event names must match. Where both exports provide them, event IDs and scheduled starts must agree. Each results class needs one identifiable course, through a course name, ID or class assignment. A multi-race file needs an unambiguous race number. The course needs a start, finish and latitude and longitude for every assigned visit. A missing beacon position, duplicate control ID or choice of alternative controls can prevent that course from being drawn. Other complete courses can still appear.

**Mixed events and supplied artwork.** Under **Class diagram type overrides**, `1=radio, 3=score` changes the first and third classes. If the organizer provides a preferred image, select CourseData and enter, for example, `2=789` under **Supplied diagram image IDs by class** to put image 789 above the second class. With CourseData selected, a gallery image can also take the place of a generated diagram when its Media Library title matches the course name, or when there is one image and one class. A PNG or JPEG works well. Sites that already allow SVG uploads can use an organizer's SVG.

### How the radio route and climb are chosen

An entry under **Organizer’s ideal radio orders** takes priority. Otherwise, a matching Radio-Oracle Classic publication can supply a recognizable ideal order. With neither, the plugin chooses the shortest route through each free-order section between its fixed checkpoints. It searches all possibilities exactly for up to 12 free visits per section. Larger sections use a route labeled **Estimated**.

Enter each intermediate **control ID** from CourseData in order, including repeat visits and the beacon if assigned. The plugin adds the start and finish. In `1=41 42 B`, the first `1` means “first results class,” and `41`, `42` and `B` are control IDs. A second class can follow after a comma. Clear an entry to restore automatic or published route selection for that class. Editing an ideal order changes the diagram and its figures. Competitors' recorded punches and places come from the results file.

For an edited route, the plugin adds the horizontal GPS distance of each leg from start through finish. **Climb** is the sum of uphill gains along those legs. **Effective length** is horizontal length plus ten times the climb. A 2,000 m route with 30 m of climb therefore has an effective length of 2,300 m. To recalculate climb after an edit, the plugin needs terrain elevations along **every leg in the direction traveled**. Control altitudes alone can miss an entire hill between two controls. With incomplete data it displays horizontal length alone. A measured zero climb displays as 0 m.

A fixed or publication-supplied radio order can use the organizer's published course length and climb. When the plugin calculates a route of its own, the caption can list **Organizer’s course figures** separately so readers can tell which figures describe that route. Sites with terrain profiles can also compare alternative routes by effective length.

## Practice with a radio event

Download and unzip the practice files on your computer. The same folder contains everything for the radio, fixed-course and Score-O exercises. If GitHub opens a file details page, use its download button to save the ZIP. [Download practice files](examples/practice-files.zip)

1. In **Media → Add New**, upload `radio-eno.xml` (the Eno 2m practice results) and `course-diagrams.xml` (the East course).
2. Add the results block to a draft. Select `radio-eno.xml` as the results file. Choose **Searchable results → Competitor-selected order**. You should see **10 entrants**.
3. Under **Course diagrams**, select `course-diagrams.xml` and choose **Radio orienteering**. Leave the ideal order empty. The **Long** class gets a diagram labeled **East**, the course assigned to that class. Its automatic order is **S → Fox B → Fox A → Finish Beacon → F**, with a horizontal length of **445 m**. The example defines a course for Long only.
4. Enter `1=41 42 B` under **Organizer’s ideal radio orders**. The caption changes to **S → Fox A → Fox B → Finish Beacon → F**, **667 m**. All five points in this sample lie on one straight line, so read the caption to see the backtracking. The file supplies one overall climb and no terrain profiles for this edited route. Clearing the field restores the 445 m route.

   ![WordPress block editor showing the East course caption at 667 m and the Organizer’s ideal radio orders field set to 1=41 42 B.](images/radio-order-panel.png)

5. To try the publication view, upload `radio-eno-public.json`, then choose **Select public results JSON** in **Radio-Oracle publication and event files**. The header changes to **8 published results** in **3 categories**. Click **Remove public results JSON** to see the 10 XML entrants again.

### Try a fixed course or Score-O

Create a new draft for each exercise. Both XML files are in the [practice files](examples/practice-files.zip).

| Practice page | File and settings | Something to check |
| --- | --- | --- |
| Test Forest | Upload and select `fixture-results.xml`. Choose **Searchable results → Fixed order**. | Expand Runner Alpha and Runner Beta in White. At control 7 (36), Alpha's leg is **5:07** and Beta's is **4:42**. The class ideal is **38:30**. |
| SI-Droid Score-O | Upload and select `results.xml`. Choose **Searchable results → Competitor-selected order**. | ReviewB has **60** points, a **10**-point penalty and **50** net. Open the name to follow the recorded route. |

## Add Radio-Oracle results and event files

Choose **Searchable results** to open **Radio-Oracle publication and event files**. In Radio-Oracle's published event-page folder, look for **`data/public-results.json`**. Upload it and choose **Select public results JSON**. Another Radio-Oracle export can have the same filename. The event-page file contains the event name, local scheduled start and complete published categories. Its event name and local scheduled date and time must match the ResultList.

The page now shows the publication's own categories, places, points, punch labels, split places and awards when supplied. The published list can have fewer people than the XML. **Download XML file** still offers the original ResultList when it has a public Media Library address.

You can also select **printable HTML**, a **split results PDF**, a **split results CSV** and **course diagram images**. Ask the organizer for the finished files and select each in its own picker. They work with XML-only searchable results as well. WordPress upload permissions apply to each format. If a selected JSON is missing, incompatible or belongs to another race, visitors see XML results, its supplemental links are hidden, and a page editor sees a message explaining why.

## Correct, move or remove files

WordPress gives each uploaded file a number called an **attachment ID**. A results block remembers that number. The same attachment can serve several pages. To find the ID for a shortcode or image mapping, go to **Media → Library**, switch to **List view** and click the file's title to edit it. In an address ending with `post.php?post=123&action=edit`, the attachment ID is **123**. The number on a results *page's* edit screen belongs to the page.

| What you do | What happens on the next plugin render |
| --- | --- |
| Correct a file in place, keeping its attachment ID | The plugin checks the file contents and uses the correction on every page referencing it. Preview the changed name, time or route. A page cache at the host or CDN may also need refreshing. |
| Upload a corrected ResultList as a new Media Library item | It gets a new ID. On each affected block, choose **Change XML File** and select the new upload. Selecting a different main file clears the companion files, diagram type, class diagram settings and ideal orders. Reselect the companions and reapply those settings before saving. For a shortcode, edit the IDs yourself. |
| Change the Media Library title | The results block still finds the file by ID. The event title shown to visitors comes from the export. A gallery image matched by its title may need to be reassigned if you rename it. |
| Rename or move the actual XML file | An ID-based block follows the change if WordPress knows the new file location. A rename on the server alone leaves WordPress looking at the old path. Repair the media reference or reselect the file. Update any shortcode that uses an old URL or literal path. |
| Choose **Remove CourseData XML** or **Remove public results JSON** | Removing CourseData removes the generated course diagrams. Removing the JSON restores the XML standings. The files stay in the Media Library and the change applies to this block once saved. |
| Choose **Remove file** on the main XML, or remove the entire block | **Remove file** clears the main file and companion settings. The empty block prompts you to select XML in the editor and displays “No XML file specified.” if published. Remove the block itself if you want the results section gone. Other pages can still use those files. |
| Use **Attach** or **Detach** in the Media Library, or remove the results page | Attach and Detach change which post WordPress lists as the upload's parent. Select or clear the file **in the block** to change which results it shows. Removing the page leaves the uploads in the library. A companion attached to a private, draft or password-protected parent can become unavailable to visitors. [WordPress Media Library guide](https://wordpress.org/documentation/article/media-library-screen/) |
| Move a ResultList to Media Trash on a site that offers it | The block can still read the XML while its attachment resolves to a readable file. To take results off a public page immediately, unpublish the page or remove the block and save. |
| Permanently delete the upload, or lose the file on disk | Every block using that ResultList loses its source and shows an error. A newly uploaded file with the same name gets a new ID. If only CourseData disappears, standings still work. If only the publication disappears, the XML standings return. A missing optional report drops out of the downloads. |

### What WordPress keeps in the database

The page stores the block settings or shortcode. The Media Library stores each attachment's record and file location. The plugin creates one extra SQL table for a **cache**, a reusable copy of the results it has already read. It uses your site's table prefix followed by `-iofxmlresults` (usually `wp_-iofxmlresults`). Each row holds parsed event and competitor data, identified by plugin version, file location and applicable course-order settings. Pages can share a row. No SQL work is needed to publish or correct results.

On each render, the plugin reads the source XML and checks a fingerprint of its contents before reusing a row. A missing or unreadable file produces an error even if its old row still exists. Validated publications and course diagrams can also use WordPress temporary caches for up to one day. Changes to the input files are checked before those entries are reused.

Parsed competitor data can **remain in the database** after a page or attachment is deleted, or after the plugin is deactivated or uninstalled. Rows have no per-event expiry. For a permanent data removal, have the site administrator account for the original uploads, cached data and backups.

When updating the plugin, back up the WordPress database **and** uploads. To install a newer ZIP over the existing plugin, use **Plugins → Add New → Upload Plugin** and review WordPress's replacement prompt. The upgrade clears the parsed cache and the next view rebuilds it from the source XML. After an update or site migration, open a known results page and check the standings, a diagram and a download. If a migration assigned new attachment IDs, reselect those files or update the shortcode.

## Troubleshooting

| What you see | What to check |
| --- | --- |
| The results block or one of its panels is missing | Check **Plugins → Installed Plugins**, select the results block and open **Settings → Block**. The publication panel needs **Searchable results**. Diagram options appear after selecting CourseData. If your editor only accepts shortcodes, use the reference below. |
| “Expected IOF XML 3.0 ResultList” or “No class results found” | Check the export type with the organizer. Select the results export in **XML Source & Display** and the course export in **Course diagrams**. A start list, entry list or empty export cannot supply individual results. |
| “Media Library attachment not found on disk” or a URL cannot be resolved | Check the upload exists on this WordPress server and the web server can read it. A cloud-storage setup that removes the local copy can cause this. Restore the file or select the correct local Media Library item. |
| Tables appear but a diagram is missing | Confirm the event identity, class-to-course assignment and GPS coordinates, including start and finish. If only one course is missing, check its assigned visits and any competing course definitions. Review the page while signed in as an editor for a file-level message. |
| The radio diagram shows markers and an ideal-order warning | Count the visits in this course. Enter each intermediate ID exactly, including repeated visits, and preserve fixed checkpoints. Clear the order to try the automatic route. |
| A changed radio route shows length alone | Ask whether terrain profiles exist for every directed leg of the new route. A single published climb or an altitude at each transmitter cannot give the climb on that route. |
| The published page differs from the editor preview | Save the page, open it signed out and refresh any full-page cache. Check whether the companion files are publicly accessible. An editor can preview certain files attached to the draft being edited. |
| A file is refused or a download is missing | Confirm the file type and upload permission with the administrator. Use a valid JSON export, a PDF in the PDF picker and an image type the site accepts. If a selected JSON fails validation, correct it or remove its selection to show the other event files. |

## Shortcode reference

A **shortcode** is a line of text in square brackets that WordPress replaces with the results. Paste it into a **Shortcode** block, the Classic Editor or a page builder's shortcode field. Replace the sample attachment numbers with IDs from your Media Library.

```text
[iofxmlresults id="123"]
```

This displays classic standings and splits. The next example creates a searchable radio page with CourseData and an organizer's route for the first class.

```text
[iofxmlresults id="123" layout="modern" course_order="any" course_data_id="456" course_type="radio" ideal_orders="1=41 42 B"]
```

| Attribute | Default | What to enter |
| --- | --- | --- |
| `id` | `0` | ResultList attachment ID. A positive ID takes priority over `file`, including when that ID is stale. |
| `file` | empty | Alternative to an ID. Use a local Media Library URL or a path relative to uploads, such as `2026/11/results.xml`. A readable absolute server path also works. An external event website URL cannot supply the XML. |
| `show_results`, `show_splits` | both `true` | Set either to `false` to hide that part of the display. |
| `layout` | `classic` | `classic` or `modern` (searchable). |
| `course_order` | `fixed` | `fixed` or `any` for XML splits in the searchable layout. |
| `class_orders` | empty | Per-class split-order exceptions, e.g. `2=any, 3=fixed`. |
| `course_data_id` | `0` | CourseData XML attachment ID. Works in either layout. |
| `course_type` | `auto` | Diagram type. Choose `auto`, `regular`, `radio` or `score`. |
| `class_types` | empty | Per-class diagram types, e.g. `1=score, 2=radio`. |
| `ideal_orders` | empty | Intermediate radio control IDs by class, e.g. `1=41 42 B`. |
| `class_diagrams` | empty | Supplied image IDs by class, e.g. `2=789`, used with CourseData. |
| `publication_id` | `0` | Matching Radio-Oracle event-page JSON attachment for the searchable layout. |
| `printable_id`, `pdf_id`, `csv_id` | each `0` | Attachment IDs for printable HTML, split results PDF and split results CSV, respectively. |
| `diagram_ids` | empty | Comma-separated gallery image IDs, e.g. `789,790`. See the image matching rules under **Add a course diagram**. |

## Theme and terrain integrations

**Theme styling.** For visual changes, add rules to your theme's custom CSS or child theme so a plugin update preserves them. Scope rules to `.iofxmlresults-modern` for searchable results, `.iofxmlresults-container` for classic tables and fixed-course comparison tables, and `.iof-course-diagram` for course figures. For example, this changes the accent used for clickable competitor names in the searchable layout.

```css
.iofxmlresults-modern {
    --iof-accent: #215e40;
}
```

**Terrain data.** If your site has elevation samples, a developer can supply them through the WordPress filter `iofxmlresults_leg_profiles`. In a site-specific plugin, use `add_filter( 'iofxmlresults_leg_profiles', 'my_course_profiles', 10, 5 )` and define `my_course_profiles( $profiles, $event_name, $race_number, $course_name, $visits )`. Each visit includes its IOF control ID and coordinates. Return the profiles indexed by origin ID and destination ID, with at least two successive numeric elevations in meters for each directed leg.

For example, assigning `$profiles['41']['42'] = array(100, 112, 105);` supplies 12 m of climb from 41 to 42. If the return leg follows the same terrain in reverse, its samples would be `array(105, 112, 100)`, giving 7 m of climb. Supply real samples for the appropriate event, race and course, and return existing profiles for other courses. Complete coverage along the selected route enables climb and effective length. Complete coverage for all candidate legs lets automatic routing optimize effective length. While this filter is registered, the plugin rebuilds the diagram on each render to pick up terrain changes.
