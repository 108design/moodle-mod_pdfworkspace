<p align="center">
  <img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/branding/logo.svg" alt="PDF Workspace logo" width="125" height="125">
</p>

# PDF Workspace

Read, annotate and discuss PDFs within a Moodle course activity. Teachers can
bring several documents together in one workspace, and participants can add
markings and comments with the audiences allowed by the activity settings.

## Screenshots

<details>
<summary>View screenshots (8)</summary>

Click a preview to open the full-size screenshot.

<table>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-reader-discussion.jpg"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-reader-discussion.jpg" width="300" height="169" alt="Read and discuss a PDF with the complete comment thread"></a><br>
<sub>Read and discuss a PDF with the complete comment thread</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-questions-overview.jpg"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-questions-overview.jpg" width="205" height="180" alt="Find open and answered questions across workspace documents"></a><br>
<sub>Find open and answered questions across workspace documents</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-navigation.jpg"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-navigation.jpg" width="300" height="173" alt="Document tabs with scroll arrows and the current reader"></a><br>
<sub>Document tabs with scroll arrows and the current reader</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-document-list.jpg"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-document-list.jpg" width="300" height="169" alt="Search the complete document list"></a><br>
<sub>Search the complete document list</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-workspace-manage-saved-pdfs.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-workspace-manage-saved-pdfs.png" width="300" height="138" alt="Earlier document-management layout: PDFs and combined-download order"></a><br>
<sub>Earlier document-management layout: PDFs and combined-download order</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-workspace-import-course-pdfs.png"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-workspace-import-course-pdfs.png" width="176" height="180" alt="Earlier import layout: individual PDFs or course sections"></a><br>
<sub>Earlier import layout: individual PDFs or course sections</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-responsibilities.jpg"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-responsibilities.jpg" width="300" height="169" alt="Optional workspace responsibilities and documents-only access"></a><br>
<sub>Optional workspace responsibilities and documents-only access</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-workspace-settings.jpg"><img src="https://raw.githubusercontent.com/108design/moodle-mod_pdfworkspace/main/docs/screenshots/pdf-workspace-settings.jpg" width="300" height="148" alt="Site administration settings and server configuration"></a><br>
<sub>Site administration settings and server configuration</sub>
</td>
</tr>
</table>

</details>

## Features

- Multiple PDFs in one activity, with a tab for each document.
- A separate "Files" tab for uploads, course imports, document order and download selection.
- An "Accessibility" tab with background PDF checks, grouped findings and source-editing guidance.
- Drawing, highlighting, text, pin and area markings, with optional comment threads.
- Configurable visibility for participant and staff annotations.
- An overview of questions, answers, your own posts and reports.
- Downloads of original PDFs, comments, annotated PDFs and selected workspace documents.
- Protected PDF originals require a separate download permission and are not exposed in the reader's page source (see notes below).

Supports Moodle 4.5, 5.0, 5.1, 5.2 and 5.3.

## Installation

1. Install the plugin as `mod/pdfworkspace` below Moodle's plugin directory.
2. Complete installation through **Site administration → Notifications**.
3. Add and save a "PDF Workspace" activity, then open "Files" to upload PDFs or import them from the course.
4. Configure annotation audiences and the downloads available to participants.

For Moodle installations using the split web directory, the plugin belongs in
`public/mod/pdfworkspace`. See Moodle's
[plugin installation guide](https://docs.moodle.org/en/Installing_contributed_modules_or_plugins).

## Working with documents and comments

Choose a document tab, select an annotation tool and mark the PDF. A marking can
stand on its own or start a comment thread. The activity settings control which
audiences participants and staff may select. Replies keep the thread's audience.

People with document-management permission can change the displayed document names.

### Find documents in large workspaces

Scroll arrows reveal additional document tabs. **All documents** opens a searchable
list with full document names. Search by display name or filename and select a
result to open that PDF. The active document stays highlighted and its tab is
brought into view when you open it or resize the reader. These controls are also
available in the documents-only reader.

### Workspace responsibilities

Optionally assign one or more responsible teaching staff in the activity settings.
They can maintain PDFs and join permitted discussions without course editing
rights. Choose **No access** or **Documents only** for other staff with the relevant
course roles. Documents-only access excludes markings, discussions and conversation
attachments. Participant access remains unchanged, and personal private notes stay
private. Course administrators configure responsibilities and keep their management
access. The labels follow the course's role names.

Open "Files" to upload PDFs, import eligible course documents and manage display
names, document order and combined-download selection. Changes to order, selection
and removals take effect with "Save files", independently of activity settings.
The bin removes a PDF from the draft list; the restore icon puts it back before
saving. Rename document tabs directly using their edit icon.

Assigned teaching staff can maintain ordinary unmarked PDFs. Protected PDFs and
PDFs with markings or discussions require course administration and the relevant
additional permission. Responsibilities and download and communication rules
remain in the activity settings.

### Review PDF findings

After saving an upload or import, a dismissible dialog shows its background-check
status. Open "Accessibility" to review findings or check an existing PDF without
saving activity settings. The tab badge draws attention to findings, queued checks
and unchecked PDFs. Each finding includes a type, suggested review priority and
guidance for correcting the source. Automated findings cannot confirm accessibility;
review the source and reading order even when no findings are reported.

Background checks use Moodle cron and the configured Python export interpreter.
They cover up to 500 pages and 64 MiB per PDF. See the [server setup](export/README.md).
Protected text reading versions require both the site-wide permission and explicit
approval by someone allowed to manage protection for that upload. They start disabled.
Original-file download permissions remain separate.

### Open a password-protected PDF

If a PDF requires an opening password, both readers ask for it in the browser.
Enter the password to open that document, retry if it is incorrect, or cancel
to return to the workspace. The password stays in the current browser session;
the plugin does not save it or send it to Moodle.

This does not grant additional access to documents or original downloads.
Server-side combined exports and protected-page conversion do not receive the
browser password and still require documents they can process independently.

### Restrict access to PDF originals

In "Files", add PDFs and choose "Protected" under "Protection for new PDFs"
before saving. The choice applies to all new files in that upload. Save regular
and protected uploads separately. Protection controls require their existing
administrative permission.

Protected documents appear with a lock in the usual document tabs. Users can
annotate rendered pages and discuss those annotations in the same viewer.
Access to the original PDF requires a separate permission, independent of the
activity's regular download options. See the
[protected PDF setup](export/README.md#protected-pdf-setup) for permissions,
server configuration and backup guidance.

### Import PDFs from the course

In "Files", choose individual course PDFs or course sections to import their eligible PDFs. The picker finds locally stored PDF files in visible File and Folder
resources and in other PDF Workspace activities in the same course. Sources and
their sections must be unrestricted and shown on the course page. For another
workspace, you also need permission to view it and manage its files. The import
copies the PDF. Its markings and discussions stay in the source workspace.

### Remove PDFs with markings or comments

Course administrators with the "Remove PDFs with markings and discussions"
permission (`mod/pdfworkspace:deleteannotateddocument`) can remove annotated PDFs
in "Files". Use the bin, confirm "Remove anyway", then choose "Save files" to
remove the PDF and its markings and discussions. The restore icon cancels a
pending removal before saving. Assigned teaching staff cannot remove these PDFs,
even if they hold the additional deletion permission.

## Finding questions and replies

The overview brings together questions, answers, your own posts and reported
comments across the workspace. Compact tables show the document first, followed
by a two-line comment preview and author details. Hover over a preview or focus
it with the keyboard to read the full text. Open a document, question or reply
link to jump directly to the corresponding PDF, marking and comment.

## Downloads and activity settings

The viewer's download menu separates the current PDF from the entire workspace.
Original PDFs and comments-only downloads are available separately from combined
PDFs containing visible markings and comments.

Use the PDF list in the activity settings or **Manage documents** to select
documents for combined downloads and set their order in both the workspace and
downloads. PDFs uploaded later start excluded from combined downloads and can be
selected after saving. Document names become bookmarks in the combined PDF.

The capabilities `mod/pdfworkspace:downloadworkspace` and
`mod/pdfworkspace:downloadworkspacecomments` control the two workspace download
variants independently. Participants also need the corresponding download option
enabled in the activity. Teachers with the corresponding permission can download
without that participant option; an explicit permission prohibition still applies.
Commented exports contain only markings and comments visible to the requesting user.

## Optional server components

### Poppler for protected PDFs

To add protected PDFs, install Poppler's `pdftoppm` on the Moodle server. Enter
its absolute path in **Site administration → Plugins → Activity modules →
PDF Workspace → PDF Renderer for Restricted Documents**. Moodle uses it to render
page images when a protected PDF is saved. See the setup steps in
[English](export/README.md#protected-pdf-setup) or
[German](export/README.de.md#geschützte-pdfs-einrichten).

### Server requirements for combined downloads

Combined PDF and workspace downloads additionally require **Python 3.11+ on the
Moodle server**, with **pypdf, ReportLab and cryptography for AES-encrypted PDFs**.
Install the pinned packages from [export/requirements.txt](export/requirements.txt)
in a separate virtual environment outside the public web directory, and configure
its interpreter in the PDF Workspace site-administration settings.

PHP must allow `proc_open` and access to the interpreter path. The Moodle service
account needs permission to run it. Python and these libraries are installed
separately and are not included in the plugin ZIP. The normal viewer, original-PDF
and comments-only downloads work without Python.

See [server setup in English](export/README.md) or
[Servereinrichtung auf Deutsch](export/README.de.md) for the complete instructions.

## Privacy

PDFs, markings, comment content and attachments are stored within Moodle,
with author and selected-recipient references, subscriptions, votes and reports.
The plugin supports Moodle Privacy API export and erasure. Combined downloads
are generated locally on the Moodle server and apply the requesting user's
visibility permissions.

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
