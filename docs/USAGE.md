# PDF Workspace usage guide

## Installation

1. Install the plugin as `mod/pdfworkspace` below Moodle's plugin directory.
2. Complete installation through **Site administration → Notifications**.
3. Add and save a "PDF Workspace" activity, then open "Files" to upload PDFs or import them from the course.
4. Configure annotation audiences and the downloads available to participants.

For Moodle installations using the split web directory, the plugin belongs in
`public/mod/pdfworkspace`. See Moodle's
[plugin installation guide](https://docs.moodle.org/en/Installing_contributed_modules_or_plugins).

## Working with documents and notes

Choose a document tab, select an annotation tool and mark the PDF. A marking can
stand on its own or start a comment thread. The activity settings control which
audiences participants and staff may select. Replies keep the thread's audience.

Use Tab to reach viewer controls and the page-number field, then press Enter to
open the chosen page. Focus the document area to scroll with the keyboard. For
tagged PDFs, the viewer uses the reading order and headings defined in the file
where possible. Fullscreen returns to the previous focus when closed with Escape.

People with document-management permission can change the displayed document names.

### Adjust the page and the sidebar

With **Automatic** zoom, portrait pages fit the available width and landscape
pages fit the view. Choose a fixed zoom for a closer look. Rotate a sideways page
in 90° steps. Moodle remembers the rotation for your account, page and PDF version
across devices. The original PDF stays unchanged.

Collapse the sidebar to read with just the channel icons in view. Their counts
include only notes you can see on the current page. On a wide screen, drag the
divider or focus it and use the arrow keys. Double-click or press Home to restore
the initial width. Adjust the note text with **A−** and **A+**. This browser
remembers your width and text size for your account.

### Add a note or ask a question

Select the speech bubble beside a new marking, or choose **Add note** and place a
pin. Check the audience before saving. Where markings overlap, click once to select
the top one. Drag to draw with the active drawing tool.

Choose **Mark as a question** on a shared note or use its three-dot menu later.
Private notes stay out of the questions overview. Select the reply count to read
the discussion. **Expand all** opens every reply. Replies refer to the original
note, and you can still answer when its text is collapsed.

Teachers can mark answers as correct. The author can also use **Mark as resolved**
without selecting a correct answer. If a correct answer is available, choose
**Resolved** to jump to the first one.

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

### Manage files independently of activity settings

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
status. Open **Accessibility** to review each PDF, filter statuses or check existing
documents without saving activity settings. The tab badge draws attention to
findings and pending checks; unchecked and incomplete documents remain identifiable.

Checks look for missing title or language, document structure, the tagged flag and
pages without detected text. Findings use type icons, colour and suggested review
priorities, with guidance for correcting the source. Priorities suggest where to
start; they do not measure the effect of a barrier or assess the whole document.
Automated results cannot confirm accessibility. Review the source and reading order
manually, even without findings. Intentional blank pages may produce a text warning.

Automatic checks are enabled by default and use Moodle cron and the configured
Python export interpreter. They cover up to 500 pages and 64 MiB per PDF. A queued
or partly checked PDF is not a completed result. Checks leave the source unchanged;
site and course upload limits apply separately. See the [server setup](../export/README.md).

### Read an approved text version of a protected PDF

Reading versions start disabled. Site administration must first enable **Allow
reading versions of protected PDFs**. A person with protection-management permission
can then choose **Protected with reading version** under **Protection for new PDFs**
in **Files**, explicitly approving the text version for that upload batch.

Open **Reading version** above the viewer to read or copy text for the current page.
The text follows page changes. Preparation supports simple tagged text; some PDFs
cannot provide a reading version. If it is unavailable after processing, ask the
course team for an accessible copy. Check wording and order against the page image.

Anyone with document access can copy this text, including text that may be hard to
see on the image. Review the source before approving a reading version. Downloading
the original PDF still requires its separate permission. Turning off the site-wide
reading-version setting hides all reading versions.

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
[protected PDF setup](../export/README.md#protected-pdf-setup) for permissions,
server configuration and backup guidance.

### Import PDFs from the course

In "Files", choose individual course PDFs or course sections to import their eligible
PDFs. The picker finds locally stored PDF files in visible File and Folder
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

Use **Files** to select documents for combined downloads and set their order
in both the workspace and downloads. Choose **Save files** to apply the visible
order, selection and pending removals. PDFs uploaded later start excluded from
combined downloads and can be selected after saving. Document names become bookmarks in the combined PDF.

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
[English](../export/README.md#protected-pdf-setup) or
[German](../export/README.de.md#geschützte-pdfs-einrichten).

### Server requirements for PDF checks and combined downloads

PDF checks and combined PDF or workspace downloads require **Python 3.11+ on the
Moodle server**, with **pypdf, ReportLab and cryptography for AES-encrypted PDFs**.
Install the pinned packages from [export/requirements.txt](../export/requirements.txt)
in a separate virtual environment outside the public web directory, and configure
its interpreter in the PDF Workspace site-administration settings.

PHP must allow `proc_open` and access to the interpreter path. The Moodle service
account needs permission to run it. Python and these libraries are installed
separately and are not included in the plugin ZIP. The normal viewer, original-PDF
and comments-only downloads work without Python.

See [server setup in English](../export/README.md) or
[Servereinrichtung auf Deutsch](../export/README.de.md) for the complete instructions.

## Privacy

PDFs, markings, comment content and attachments are stored within Moodle,
with author and selected-recipient references, subscriptions, votes and reports.
The plugin supports Moodle Privacy API export and erasure. PDF checks and reading-version preparation run locally on the Moodle server.
Combined downloads are generated there too and apply the requesting user's
visibility permissions.

