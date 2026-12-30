## 1.49.2 - 2026-12-30

- Fit portrait pages to the available width and landscape pages to the full view. Rotate a page and keep that orientation across devices for the same account and PDF.
- Resize the notes panel or collapse it to channel icons. See visible note counts for the current page and adjust the note text size independently.
- Add a note from a new marking. Select overlapping markings in turn without changing tools.
- Read replies in a single list and reply from a collapsed note. Mark shared notes as questions, distinguish correct answers from resolved questions and jump to a solution.
- Existing shared discussions with a recorded resolution or a correct answer retain their question status. Other notes remain available and can be marked as questions individually.

## 1.43.1 - 2026-12-19

- Complete the copyright and licence metadata in the two accessibility result templates. Functionality and language strings are unchanged.

## 1.43.0 - 2026-12-19

- Manage uploads, course imports, document order and download selection in the separate "Files" tab. Remove and restore PDFs in the draft list before saving.
- Review background PDF checks in "Accessibility", with grouped findings, suggested priorities, source guidance and a tab badge.
- Add accessible reader controls and page-based text reading for explicitly approved protected uploads. Existing protection and instructor responsibilities remain in effect.
- Include searchable selection controls and the read-only integration API for the optional Automation: PDF Workspace adapter.

## 1.37.1 - 2026-12-17

- Clarify the export maintenance instructions in the informal German help.

## 1.37.0 - 2026-12-17

- Search longer recipient lists when sharing personal markings.
- Update the Python dependencies for combined PDF downloads. Administrators using this feature should install the new versions from `export/requirements.txt` and test the export before switching environments. Updating the Moodle plugin alone leaves the Python environment unchanged.

## 1.36.2 - 2026-12-05

- Clarify the incorrect-password message in formal German.

## 1.36.1 - 2026-12-05

- Clarify the incorrect-password message in German (personal).

## 1.33.1 - 2026-12-03

## 1.33.2 (2026120304) - 2026-12-03

- Update download guidance to match the shared order of document tabs and combined downloads.

- Use separate language identifiers for the updated document-management wording, retaining
  the previous texts for older plugin versions.

## 1.33.0 - 2026-12-03

- Let assigned teaching staff rename PDFs on their tabs and use the standard document table
  to manage uploads, permitted course imports, download selection and document order.
- Use the document order for workspace tabs and combined downloads, preserving it when adding PDFs.
- Prevent assigned teaching staff from removing or replacing protected PDFs or PDFs with annotations.
  Keep protection, download, communication and responsibility settings separately controlled.

## 1.32.0 - 2026-12-02

- Show scroll arrows when the document tabs do not fit in one row.
- Add a searchable list of all documents with full names and protected-document indicators.
- Keep the active tab visible after opening a document or resizing the workspace, and retain
  the editing position when renaming another document.
- Provide the same document navigation in the documents-only reader, with keyboard controls
  and contextual help.

## 1.22.2 - 2026-11-19

- Protect new PDFs in the usual activity upload. A lock marks protected document tabs.
  Users can draw and discuss annotations in the viewer. Adding protected PDFs and
  downloading their originals use separate Moodle permissions.
- Improve the contrast of the protected-document badge in the activity settings.
- Document Poppler for protected uploads and the Python environment for combined
  PDF exports. See [English setup](export/README.md) or
  [German setup](export/README.de.md).

## 1.11.0 - 2026-10-25

- Remove obsolete language strings for the retired external formula service. Formula export continues to use the local Moodle TeX renderer.
- Add GitHub Actions checks for Moodle metadata, PHP syntax, plugin PHPUnit tests and viewer JavaScript tests.

## 1.10.0 - 2026-10-25

- Sanitize comment output while retaining Moodle filters, and keep textbox annotations as plain text.
- Limit print images to owned Moodle files with verified image types; use the local Moodle TeX renderer for formulas.
- Load the viewer, overview, tooltips and document settings through Moodle AMD modules.
- Add contextual help for activity tools, audiences, filters and downloads in English and German.
- Keep mobile help usable alongside the native course index without saving drawer preferences.
- Correct course-index loading, supported course-format layout, missing strings and PHP documentation.

## 2026100601 v1.6.0

## 1.6.1 - 2026-10-08

- Extend declared compatibility to Moodle 5.3 after native plugin checks.


* Make overview tables compact, with documents first and two-line comment previews.
* Show full preview text on hover or keyboard focus.
* Open the correct PDF, page, marking and comment from overview links.
* Improve scrolling to markings and refresh the screenshot gallery.

## 2026100500 v1.5.10

* Correct activity-scoped privacy deletion of subscriptions, votes and comment attachments across supported databases.
* Add native Moodle compatibility regression tests.
* Document Moodle 4.5â€“5.2 compatibility and server prerequisites for combined downloads.
* Add the product logo, screenshot gallery and concise licence notice.

## 2025070803 v1.5.9
* fix images not being displayed in comments
* remove explicit mathjax calls for rendering
* download comment as CSV feature
* mathjax3 and php84 changes
* Incorrect display of checkbox under editor for Moodle 5
* Annotation separation: Public Private and All comments

## 2025032500 v1.5.8
* Hotfix: correct further trailing junk after parameter 
* Versioning error fix


## 2025031700 v1.5.8
* Correct Privacy API tests
* Iss129: remove print_error deprecated function
* Iss132: remove get_all_user_name_fields deprecated function
* Iss128: correct table name while foreign key definition
* Iss134: Change file EOL from CRLF to LF
* Iss131: Remove addinstance capability from non-editing roles
* Loading cursor icon resized
* Iss127: Invalid scale configuration fixed
* Iss138+126: fix format_text() implementation
* codecleanup+remove editing rights from teachers
* Oneline description for files given
* Iss109: fix Postgres trailing junk after parameter error
* update Github workflow file
* remove extra whitespaces and variables with underscores
* remove redundant array with filter values in format_text()
* Iss136: replace deprecated error() function
* Iss137: use fullpaths while import



## 2025010300 v1.5.7
* Github templates for bug report and feature request
* improve monologo

## 2024121200 v1.5.7
* jQuery improvement for Moodle 4.5

## 2024112600 v1.5.7
* Remove deprecations for Moodle 4.5
* Adjust icon for Moodle 4.5
