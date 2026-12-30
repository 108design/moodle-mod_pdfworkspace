<p align="center">
  <img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/branding/logo.svg" alt="PDF Workspace logo" width="125" height="125">
</p>

# PDF Workspace

With PDF Workspace, students can ask a question beside the passage they are reading. Teachers and classmates can reply there, and anyone who can see the discussion can jump back to the marked passage.

## Reading and marking PDFs

Open several PDFs in one Moodle activity and switch between them using tabs or the searchable document list. The viewer fits portrait pages to the available width and shows landscape pages in full. You can also choose a zoom level or rotate a single page. Moodle remembers the rotation for your account across devices. The original PDF stays unchanged. You can also open a PDF that requires a password.

## Notes beside the page

Highlight text, draw, add a text box or place a pin. Select the speech bubble to write a note while the marking is still selected. Notes can be private, shared with the group or addressed to teaching staff or an individual participant, depending on the activity settings. Where markings overlap, click to select the top one. Drag to draw a new marking.

## A sidebar that leaves room for reading

Drag the edge to widen the notes panel or collapse it to a strip of icons. The counters show how many notes you can see on the current page in each channel. You can change the text size in the panel independently of the PDF zoom. On a wide screen you can focus the divider and use the arrow keys to change the width.

## Questions and answers

Mark a shared note as a question when you write it or later. Each discussion keeps replies in a single list. You can reply even when the original note is collapsed. Teachers can mark correct answers, and the person who asked the question can mark it as resolved separately. Where a solution is available, “Resolved” takes readers straight to it. The activity overview lists questions across documents. The overview also links to replies, your own posts and reported comments.

## Document management

The separate Files tab combines uploads, course imports, display names, document order and download selection. Changes are saved independently of activity settings, and pending removals can be restored. Eligible PDFs can be copied from course resources or other workspaces without their discussions.

## Accessibility

Background PDF checks identify missing titles, language or document structure and pages without detected text. Findings include type icons, suggested review priorities and guidance for improving the source. Automated results support manual review and cannot confirm accessibility. Keyboard controls and tagged-PDF reading order and headings support navigation where the source allows it.

## Protected PDFs and text versions

Protected PDFs are displayed as page images; downloading the original requires a separate permission. Optional page-by-page text versions support simple tagged PDFs and require site-wide permission and explicit approval for the upload. These versions are copyable, may expose text that is hard to see on the image and need manual review. Page images can still be captured in screenshots.

## Teaching responsibilities

Assigned teaching staff can maintain ordinary unmarked PDFs without course editing rights. Other staff can have documents-only access. Responsibilities, participant downloads and communication rules remain under course administration; protected or annotated PDFs retain their additional management restrictions.

## Downloads

Original PDFs, comments and annotated documents can be downloaded separately. Selected workspace PDFs can also be combined in a chosen order, with document names as bookmarks. Commented exports include only content visible to the requesting user and respect download permissions. Combined exports exclude protected PDFs.

## Compatibility and requirements

Supports Moodle 4.5–5.3. PDF checks and combined exports require a separately configured Python 3.11+ environment with the supplied requirements. Protected page images require Poppler. The standard reader, original downloads and comments-only downloads work without Python.

## Privacy

PDFs, markings, notes and personal page rotations are stored in Moodle, with Privacy API export and erasure. PDF checks, text preparation and combined exports run locally on the Moodle server.

## Screenshots

<details>
<summary>View screenshots (19)</summary>

Click a preview to open the full-size screenshot.

<table>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-reader-discussion.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-reader-discussion.png" width="300" height="137" alt="Follow a question from the marked passage to the correct answer"></a><br>
<sub>Follow a question from the marked passage to the correct answer</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-mark-note.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-mark-note.png" width="300" height="136" alt="Collapse the sidebar and start a note from a highlighted passage"></a><br>
<sub>Collapse the sidebar and start a note from a highlighted passage</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-question.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-question.png" width="300" height="136" alt="Choose who can read a new note and mark it as a question"></a><br>
<sub>Choose who can read a new note and mark it as a question</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-questions-overview.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-questions-overview.png" width="300" height="127" alt="Find questions that are still waiting for a reply"></a><br>
<sub>Find questions that are still waiting for a reply</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-navigation.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-navigation.png" width="300" height="38" alt="Scroll through document tabs without losing the current page"></a><br>
<sub>Scroll through document tabs without losing the current page</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-document-list.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-document-list.png" width="300" height="78" alt="Find a PDF by its filename or display name"></a><br>
<sub>Find a PDF by its filename or display name</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-files.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-files.png" width="300" height="121" alt="Manage PDFs, download selection and document order in Files"></a><br>
<sub>Manage PDFs, download selection and document order in Files</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-files-draft.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-files-draft.png" width="300" height="131" alt="Restore a pending removal before saving files"></a><br>
<sub>Restore a pending removal before saving files</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-course-import.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-course-import.png" width="300" height="78" alt="Import individual course PDFs or complete sections"></a><br>
<sub>Import individual course PDFs or complete sections</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-upload-options.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-upload-options.png" width="300" height="26" alt="Choose standard, protected or protected with reading version for new PDFs"></a><br>
<sub>Choose standard, protected or protected with reading version for new PDFs</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-upload-check-status.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-upload-check-status.png" width="300" height="165" alt="See background-check status immediately after saving PDFs"></a><br>
<sub>See background-check status immediately after saving PDFs</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-accessibility-overview.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-accessibility-overview.png" width="300" height="127" alt="Review check status and filter PDFs in Accessibility"></a><br>
<sub>Review check status and filter PDFs in Accessibility</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-accessibility-findings.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-accessibility-findings.png" width="300" height="149" alt="Review findings by type and suggested priority, with source-editing guidance"></a><br>
<sub>Review findings by type and suggested priority, with source-editing guidance</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-reading-version.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-reading-version.png" width="300" height="148" alt="Read an approved text version of a protected PDF"></a><br>
<sub>Read an approved text version of a protected PDF</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-activity-responsibilities.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-activity-responsibilities.png" width="300" height="154" alt="Assign responsible teaching staff in activity settings"></a><br>
<sub>Assign responsible teaching staff in activity settings</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-activity-downloads.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-activity-downloads.png" width="259" height="180" alt="Configure annotation tools and participant downloads in activity settings"></a><br>
<sub>Configure annotation tools and participant downloads in activity settings</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-activity-communication.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-activity-communication.png" width="279" height="180" alt="Configure annotation audiences and defaults in activity settings"></a><br>
<sub>Configure annotation audiences and defaults in activity settings</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-admin-accessibility.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-admin-accessibility.png" width="300" height="45" alt="Configure automatic PDF checks and permission for protected reading versions"></a><br>
<sub>Configure automatic PDF checks and permission for protected reading versions</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-context-help.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-context-help.png" width="300" height="151" alt="Open contextual guidance alongside the Files tab"></a><br>
<sub>Open contextual guidance alongside the Files tab</sub>
</td>
</tr>
</table>

</details>

## Documentation

- [Usage guide](docs/USAGE.md)
- Server setup: [English](export/README.md) · [Deutsch](export/README.de.md)

## Maintainer and origin

PDF Workspace is an independently maintained derivative of RWTH Aachen's PDF
Annotator. Original authorship and copyright notices are retained.
Workspace changes are copyright 2026 Andreas Giesen <andreas@108design.com> (108design).
Maintained by Andreas Giesen.

## License

**Available free of charge under the terms of the applicable license.**

GNU General Public License version 3 or later. See [LICENSE.md](https://github.com/108design/moodle-mod_pdfworkspace/blob/main/LICENSE.md) for the full terms.
Bundled third-party code retains its original licences: MIT for pdf-annotate.js,
text-clipper and jsPDF; Apache 2.0 for PDF.js and its supporting assets.
See [thirdpartylibs.xml](thirdpartylibs.xml) and the bundled licence files for details.

The 108design name and logo are subject to the [name and logo notice](TRADEMARKS.md).
