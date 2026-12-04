# Database management layer: progress

Tracks delivery of the four-week plan for the database management module (Option A of the proposal).
Last updated: 2026-12-05.

## How to keep this file up to date

1. When a task is done, tick its box and add a dated line to the [Changelog](#changelog).
2. When a week is signed off, raise `weeks_done` in `config/database-management.php`. The Overview page (`/overview`) then marks that week's features as Available.
3. When a "Coming soon" section gets its real screen, point its route in `routes/web.php` at the controller and remove its entry from `coming_soon` in `config/database-management.php`.
4. Record every decision in the [Decisions log](#decisions-log), and anything the client must answer under [Open questions](#open-questions-for-the-client).

## Sources

Outside the repo, in `C:\Users\musta\OneDrive\Desktop\iAudit\Revamp\`:

- `iAudit_Database_Management_Estimate.pdf`: the four-week delivery plan (22 November 2026, prepared for Graham Hobson).
- `iAudit Database Management.html`: the clickable prototype. The admin panel's look comes from it.
- `iAudit_Database_Management.docx`: the proposal (Option A integrated module, Option B standalone portal).

## Summary

| Week | Scope | Status | End-of-week check |
|---|---|---|---|
| 1 | Administration module and question management | **Done** (2026-11-28), commit `2bd6a9c` | Questions are created, edited and retired on screen ✔ |
| 2 | Import and export engine | **Done** (2026-11-29), commit `c3c78f6` | A file is uploaded, mapped, validated and exported ✔ |
| 3 | Import preview, version control and rollback | **Done** (2026-12-05), shown as Available on the Overview, not committed | An import is previewed, committed and rolled back ✔ |
| 4 | Audit trail, access control, testing and release | Not started | The complete module is live, tested and handed over |

## Week 1: administration module and question management ✔

From the plan:

- [x] **Database management section in the admin panel, as in the prototype.** The sidebar has a "Database management" group: Overview, Questions, Import & export, and Coming soon pages for Versions, Audit trail and Access.
- [x] **Question list with search, section filter and status filter.** At `/questions`, 15 per page. The filters stay in the URL and in the page links.
- [x] **Add and edit questions: section, wording, answer options, priority.** At `/questions/create` and `/questions/{id}/edit`, sharing one form.
  - Section is department, heading, subheading and category. Category is free text with suggestions; a new name creates a category.
  - New questions get the codes `NEW001`, `NEW002`…
- [x] **Retire, reactivate and permanently delete questions.** Delete is refused for a question that has answers. Otherwise it hides the question (`deleted_at`) instead of removing the row; see the [Decisions log](#decisions-log).
- [x] **End of week check: questions are created, edited and retired on screen.** Verified by an end-to-end run (28 checks) on 2026-11-28.

Scope notes from the plan:

- [x] **Submitted audits are protected.** Answered questions are retired, not deleted. Each answer also stores the wording it was answered against, so rewording a question never blanks a past report.
- [x] **On-screen editing covers audit questions only.** Templates, criteria and report text stay in the workbook import.

Built alongside Week 1:

- [x] The admin panel was rebuilt to the prototype's look: plain Blade HTML and one stylesheet, `public/css/admin.css`. Tailwind, Alpine, jQuery and DataTables were removed.
- [x] Every visible page uses the iAudit look, including login, password pages and error pages (404, 419, 500…). `/` redirects to the panel.
- [x] Overview page (`/overview`): live question-bank numbers and each capability's status.
- [x] Audits list: server-side search, status filter and paging over all audits. It used to show only the newest 15.
- [x] `/api/v2/questions` adds `answer_options` and `priority`, as additions only. `/api/questions` (v1) is unchanged, byte for byte.
- [x] `App\Services\QuestionReferenceData`: one place that looks up or creates departments, headings, subheadings and categories, and assigns new question ids. The workbook import and the question form both use it.
- [x] Database changes (migrations `2026_11_28_000001` and `2026_11_28_000002`, both additive):
  - `questions_iaudit` gains `answer_options`, `priority` and `deleted_at`.
  - `answers_iaudit` gains `question_text`, backfilled for existing answers.

Known limits carried into later weeks:

- ~~**The workbook stays the master copy until Week 3.**~~ Resolved in Week 2: an upload only adds and updates questions, so it no longer brings back, retires or hides anything.
- **The mobile app doesn't use answer options or priority yet.** They are stored and sent by v2; app changes are out of scope.
- **Questions added on screen have no report (non-compliance) text** and don't appear in the hand-built PDF report.

## Week 2: import and export engine ✔

- [x] **Upload of CSV and Excel files, including the current workbook format.**
  - At `/questions/import`: `.csv` (or `.txt`), `.xlsx` and `.xls`, up to 10 MB.
  - Every file goes through one import (`ExcelImportController` → `App\Imports\QuestionFileImport`), in the prototype's steps: Upload file → Map fields → Check rows → Imported.
  - **The current workbook is recognised but can't be imported yet.**
    - It is recognised by its marker row (Criteria = Template, Title = Audit Report), and its Short_Code, Departments and QTN columns are matched automatically. Its template, text and criteria rows are left out.
    - It has no Answer options column, which every import needs (decision below), so it stops at the mapping step with "Still needed: Answer options".
    - With such a column added, it imports (checked with a copy; see Verification). See open question 6.
- [x] **Field mapping: columns matched automatically, adjustable by hand.**
  - The fields are exactly the prototype's: Question ID, Section, Question and Answer options (required) and Priority (critical) (optional). Other columns come later, only if the client asks.
  - Headers are matched by name with the prototype's synonyms, exact matches first.
  - Each column has a "Maps to" choice. The page lists any required field still missing.
  - Rows go into the template chosen on the mapping page. That choice shows only when there is more than one template, as on the Add question form.
- [x] **Row validation with clear error messages; invalid rows are skipped.**
  - The Check rows step shows every row as New, Update or Error, with filter tiles and the reason for each error, in the prototype's wording. Nothing is saved until "Import N rows".
  - The rules:
    - the section must already exist;
    - the wording uses the question form's rule (8 to 2,000 characters);
    - answer options must be Yes/No or Yes/No/N/A;
    - priority must be Y or N (a blank cell is N).
  - Also refused: an ID used twice in one file, the ID of a deleted question, and a `#id` ID (an older question without a code).
  - A skipped row changes nothing. Questions that are not in the file are left as they are.
- [x] **Export of the live question set to CSV and Excel.**
  - At `/questions/export/csv` and `/questions/export/xlsx`: from the Export card on the import page, and "Export CSV" on the Questions page.
  - The columns are exactly the prototype's: Ref, Section, Question wording, Answer options, Critical? (Y/N) and Status.
  - Active and retired questions; hidden (deleted) questions are left out.
  - An exported file imports back with every column matched (Status is ignored). The CSV carries a byte-order mark so Excel shows accents.
- [x] **End of week check: a file is uploaded, mapped, validated and exported.** Verified on 2026-11-29 as a logged-in user (see Verification below).

How an import writes (as of Week 2; Week 3 changed it, see [Week 3](#week-3-import-preview-version-control-and-rollback-)):

- Rows match questions by template and ID (`short_code`).
  - A blank ID creates a question with the next `NEW###` code.
  - An unknown ID creates a question with that ID.
  - A new question goes last in its template's order.
- An existing question gets its section, wording, answer options and priority from the file. Everything else stays as it is.
  - If no column is mapped to Priority, the current priority stays.
- **A new question has no heading, subheading or category** until they are set on its edit page. Until then the app (v2) lists it under "Untitled Heading / General", and the Questions list shows no heading line for it.
- A retired question in a file has its content updated and stays retired. The Status column is not imported.
- `NEW###` codes and ordinals come from `QuestionReferenceData`, shared with the Add question form.

The old full-workbook import is kept, switched off:

- `QuestionDataSheetImport` and `QuestionWorkbookImport` stay in `app/Imports`, unchanged apart from a note. Nothing in the panel reaches them.
- They wrote questions, report text, text blocks, criteria and the other workbook columns, and they retired or hid every question of the template that wasn't in the file.
- **To bring them back**, take `ExcelImportController::import()`, its route and the summary card from commit `2bd6a9c`:
  - add a route such as `POST /questions/import/workbook`;
  - add an action that finds the sheet with `sheetHasMarkerRow()` and runs `Excel::import(new QuestionWorkbookImport(new QuestionDataSheetImport(), $sheetName), $path)` inside `QuestionVersionService::record('import', …)`, so the import is a version (since Week 3);
  - add a card on the import page.
  - Fix trap 2 first: a skipped row counts as "not in the file", so its question gets retired or hidden.

Verification (2026-11-29):

- **Fingerprint:** every question-bank table hashed before any change (`imported_at` ignored), then compared after each run below. Every run: every table identical, nothing new or removed.
  - **Export, then import back:** 6 columns matched automatically, 313 updates, 0 errors.
  - **The newest workbook as it is:** stops at the mapping step with "Still needed: Answer options".
  - **A copy of that workbook with an Answer options column added:** 314 rows, 313 updates, 1 error (`TEXTHDHK`, which has no section or wording), 20 rows left out.
- **API:** `/api/questions` (v1) byte-for-byte identical after every run, even while test questions existed. `/api/v2/questions` identical once they were removed.
- **A test file in the prototype's sample layout** covered:
  - every error message;
  - a blank ID (`NEW001`) and a new ID, created with no heading, which the edit page then asks for;
  - an update to a real question;
  - an ID used twice, a deleted question's ID and a `#id` ID.
- **Error paths:** a damaged file, a file with no data rows, a wrong file type, a field chosen twice, a missing field, a step opened with no upload, and saving with no valid rows. A failed save was rolled back in full.
- **Add question form:** still gives `NEW001` and the next ordinal.
- **Clean-up:** test rows, test uploads and test sessions were removed. The fingerprint matched the baseline afterwards.
- **Not run:** the automated tests (see Known issues).

Known limits carried into later weeks:

- ~~**No undo for an import until Week 3's versions.**~~ Resolved in Week 3: every import is a version that can be restored.
- **The current workbook can't be imported until it has an Answer options column.** See open question 6.
- **An import doesn't write these** (see open question 5):
  - heading, subheading, category or report text;
  - text blocks, criteria or templates;
  - the other workbook columns: Ordinal, Block ref, Text icon, Responsibility, Consultant remark, the VSP fields and Point loss.
  - Questions added from a file need their heading set on screen. They have no point loss, so the PDF's totals don't count them.
- **Older questions without a code** (about 150 in production, none locally) are exported with `#id` IDs but refused on import; edit them on screen. Untested locally.

## Week 3: import preview, version control and rollback ✔

- [x] **Dry run before saving, with each row's status and before and after values.**
  - The import's steps are now the prototype's: Upload file → Map fields → **Dry run** → **Committed**.
  - Each row is New, Changed, Conflict, Error or Unchanged, and each active question of the template that no row names is "Not in file". The tiles are the prototype's: All changes (shown first), New, Changed, Conflicts, Errors, Not in file, Unchanged.
  - A changed row shows each field as before → after (`<del>`/`<ins>`, as in the prototype). Nothing is saved until "Commit N changes as vX".
- [x] **Missing questions kept or retired; conflicts resolved row by row.**
  - "Merge: keep missing" (the default) or "Replace: retire missing". Replace asks for confirmation and retires; it never deletes.
  - A conflict is a field the file edits that was also changed in the panel since the file was exported. Each conflict is "Keep current" (the default) or "Use file", one by one or all at once.
- [x] **Every save and every import stored as a version.**
  - Add, edit, retire, reactivate and delete on the Questions page, each import and each restore. The flash says which version it made ("Saved as v13"). A save that changes nothing makes none.
  - The first change also writes **v1, "Question bank when version history started"** (by "System"), so the first change can be undone too.
- [x] **Version history: compare any version with the live one and restore it.**
  - `/versions`: the versions on the left (who, when, what), the chosen one on the right with what restoring it would do: questions that come back, are removed, are changed (before → after).
  - "Restore this version" asks "Create vN with the content of vX?" and makes a new version, so no history is overwritten.
- [x] **End of week check: an import is previewed, committed and rolled back.** Verified on 2026-12-05 (see Verification).

How it works:

- **Storage.** Two new tables (migrations `2026_12_05_000001` and `2026_12_05_000002`, create only):
  - `question_versions_iaudit`: one row per version: number, action, note, user, file name, counts.
  - `question_version_items_iaudit`: each question a version changed, with its state before and after. v1 holds every question; later versions only what they changed, so history grows with the changes, not with the size of the bank. Week 4's audit trail can read its before and after values from here.
- **What is versioned:** section, heading, subheading, category, wording, answer options, priority, status (active or retired), and whether the question is hidden. Report text, criteria, templates and the workbook's other columns are not; nothing in the panel edits them.
- **One way in.** `App\Services\QuestionVersionService::record()` runs every panel write to the question bank. It locks the latest version first, so writes take turns: version numbers have no gaps, and two saves can't hand out the same id or NEW code.
- **A restore never deletes.** A question that isn't in the restored version is hidden when it has no answers (as Delete does) and retired when it has. A hidden question that is in the version comes back.
- **Nothing is undone unseen.** The dry run and the Versions page each send back the version they were drawn at; if the bank changed in between, the commit or restore is refused and the page asks to check again.

How an import writes now:

- The export is named after the version it holds: `iaudit-questions-v12-2026-12-05.csv`. On upload the version is read from the name and shown on the mapping step as "Exported from version", which can be changed or cleared.
- Each row is compared three ways: the file, the live question, and the question at the file's version.
  - A field the file didn't edit is left alone, even when the live value is newer. The row says "the newer value from the panel is kept".
  - A field the file edited is written, unless it was also changed in the panel since: then the row is a conflict.
  - Without a version (a renamed file, the workbook), every difference from the live question is a change, and nothing can be flagged as a conflict. The page says so.
- Only the fields that change are written, and only on rows that change. Unchanged rows are not touched, and `imported_at` moves only on written rows.
- Codes are matched ignoring case, as the table's unique index does. Until now "new001" in a file was taken for a new question and broke the whole import against the existing NEW001 (Week 2 bug, fixed).
- Replace retires the active questions missing from the file, except those added after the file's version: the file never had them.

Verification (2026-12-05):

- **Fingerprint and APIs:** every question-bank table hashed (`imported_at` ignored) and `/api/questions` and `/api/v2/questions` saved before any change. After the test run and clean-up: every table identical, and both API responses identical byte for byte.
- **End-to-end run** through the real routes as a logged-in user (82 checks, all passed):
  - versions page empty state; an edit makes v1 and v2; compare; restore v1 (v3); identical afterwards; a stale restore and an identical restore are refused;
  - add (NEW001), retire, retire again (no version), reactivate, delete, and "comes back" on compare;
  - export named v7; the unedited file imports back with 0 changes and the commit disabled;
  - an edited file with 4 changes (one a lower-case code, one multi-line wording), 1 conflict, 1 error, 2 rows removed and 2 new rows, against two on-screen edits made after the export: every tile count, the before/after values, the kept newer value, Merge 6 / Replace 8 / Use file 9 changes, a stale dry run refused, committed as v11 with the right counts and data;
  - an Excel export of the result imports back with 0 changes (multi-line wording included);
  - **end of week check:** restoring v10 hides the two imported questions, reactivates the two retired ones, reverts every edit, and v10 then compares as identical;
  - a question with an answer is retired, not hidden, by a restore;
  - the workbook still stops at "Still needed: Answer options"; unknown versions are 404; steps with no import in progress start again.
- **Screens:** the mapping, dry run, conflict, committed and versions pages were rendered and checked as screenshots.
- **Code:** `php -l` on every changed file; `route:list`; `view:cache`; `pint --test` on the new files (only the house `=>` alignment differs, as in existing files).
- **Clean-up:** test versions, questions, answers, uploads and sessions removed; the fingerprint matched the baseline afterwards.
- **Not run:** the automated tests (see Known issues).

Known limits carried into Week 4:

- **History starts at deployment.** v1 is written by the first change after deploying; earlier states can't be restored.
- **A rollback hides the questions an import created,** and their codes are then refused on a new import (Week 2's rule for deleted codes). Blank the ID in the file, or restore a version that has them.
- **Restore and Replace are open to any logged-in user** until Week 4's roles. The prototype limits restore to Administrator and Director.
- **Changes made outside the panel** (seeders, SQL, the switched-off workbook import) don't create versions. They show as differences on the Versions page.
- **The production table engine must be checked** before deploying; see open question 7.
- Unchanged from Week 2: older questions without a code (`#id`, about 150 in production) are still refused on import, so each production round trip lists them as errors; the export is not split by template (there is one template today).

## Week 4: audit trail, access control, testing and release (not started)

- [ ] **Audit trail:** user, time, action, record, and before and after values.
- [ ] **Three roles (Administrator, Director, IPM Consultant), assigned per user.**
  - Use the permission table on the prototype's Access screen.
  - The shared database already has `roles` and `permissions` tables used by the other system. Don't install over them (see `refactor-schema.md` §8).
- [ ] **API updates: the mobile app receives only active questions.**
  - `/api/v2/questions` already returns active questions only.
  - `/api/questions` (v1) doesn't filter and can't see imported questions.
  - Depends on open question 1.
- [ ] **Regression testing, client testing, production release, admin guide.**
  - The automated tests can't run until the `department_id` migration bug is fixed.
- [ ] **End of week check:** the complete module is live, tested and handed over.

## Decisions log

| Date | Decision | Decided by |
|---|---|---|
| 2026-11-28 | **Whole admin panel restyled to the prototype:** teal, left sidebar, cards. | Project owner |
| 2026-11-28 | **Frontend is plain Blade HTML in the prototype's style, with one stylesheet.** No Tailwind, Alpine or Blade components. Repetition is handled by the layouts, `@include` and short loops. | Project owner |
| 2026-11-28 | **New questions get generated codes:** `NEW001`, `NEW002`… | Project owner |
| 2026-11-28 | **"Delete" hides a question (`deleted_at`) instead of removing the row.** Removing it would reject audits from phones that cached it, and could hand its id to a new question. | Developer, approved by project owner |
| 2026-11-28 | **The workbook may overwrite on-screen changes until Week 3.** A warning is shown instead of changing the importer. | Project owner |
| 2026-11-28 | **The question screens are open to any logged-in user until Week 4 brings roles.** | Project owner |
| 2026-11-28 | **Answer options and priority are stored and sent in v2.** The mobile app is unchanged. | Project owner |
| 2026-11-28 | **Each answer stores the wording it was answered against,** so past reports keep their answers. | Project owner |
| 2026-11-28 | **Category is free text with suggestions** and creates a new category if needed. Heading and subheading are picked from existing ones. | Developer |
| 2026-11-28 | **`/` redirects to the admin panel;** the Laravel welcome page was removed. | Developer |
| 2026-11-28 | ~~**The Overview page keeps the prototype's layout with live content,**~~ and is listed first under "Database management". Replaced on 2026-11-29 (below). | Project owner |
| 2026-11-28 | **An earlier, unfinished Week 1 attempt (git stash) was discarded** and its local migrations rolled back. Recoverable from commit `43c118a` while git keeps it. | Project owner |
| 2026-11-29 | **An import saves its valid rows in Week 2,** after a Check rows step. Rows with errors are skipped. Undo comes with Week 3's versions. | Project owner |
| 2026-11-29 | **Questions missing from an imported file are left as they are.** Week 3 adds the choice to retire them. | Project owner |
| 2026-11-29 | ~~**Mapped and exported fields:** Code, Section, Heading, Subheading, Category, Question, Answer options, Priority and Report text (plus Template).~~ Replaced the same day by the prototype's columns (below). | Project owner |
| 2026-11-29 | **The export includes retired questions,** with a Status column. Hidden questions are left out. | Project owner |
| 2026-11-29 | **The workbook is imported like any other file; the full workbook import is switched off** (kept in the code, see Week 2). Text blocks, criteria and templates are frozen until a later week. | Project owner |
| 2026-11-29 | **The workbook's other question columns are frozen too:** Ordinal, Block ref, Text icon, Responsibility, Consultant remark, the VSP fields and Point loss. | Project owner |
| 2026-11-29 | **The prototype's sample-file box became "Start from the current questions"** with CSV and Excel downloads. The steps are Upload file → Map fields → Check rows → Imported. | Project owner |
| 2026-11-29 | **Section, heading and subheading must already exist for an import,** as on the question form. Creating a section would also change the v1 API's list of sections. | Developer |
| 2026-11-29 | **A blank optional cell keeps the current value,** so a file can't clear a field by accident. | Developer |
| 2026-11-29 | **These codes are refused on import:** a deleted question's code (the old workbook import brought those back), and `#id` codes, which are older questions without a code. | Developer |
| 2026-11-29 | **Import and export columns are exactly the prototype's.** Import: Question ID, Section, Question, Answer options, Priority (critical). Export: Ref, Section, Question wording, Answer options, Critical?, Status. Other columns are added later, only if the client asks. | Project owner |
| 2026-11-29 | **A question imported with a new ID is created without heading, subheading or category;** they are set on the Questions page. | Project owner |
| 2026-11-29 | **Answer options is required for every file, as in the prototype.** The current workbook has no such column, so it can't be imported until one is added. | Project owner |
| 2026-11-29 | **The old full-workbook import is kept in the code, switched off,** in case the client wants it back. | Project owner |
| 2026-11-29 | **The Overview is for admin panel users:** live numbers, links, and features marked Available or Coming soon. The Option A/B cards, the comparison table and the "How it fits together" diagram were removed. | Project owner |
| 2026-11-29 | **When no column is mapped to Priority, questions keep their priority.** The prototype would reset them all to Standard. A blank Critical? cell still means N, as in the prototype. | Developer |
| 2026-12-05 | **A restore hides a question that isn't in the restored version, or retires it when it has answers,** as the Delete button does. The prototype says "Removed"; answered questions are never deleted. | Project owner |
| 2026-12-05 | **The import's steps take the prototype's names:** Upload file → Map fields → Dry run → Committed. | Project owner |
| 2026-12-05 | **Week 3 is verified end to end by hand, as Week 2 was.** The test-suite migration bug stays as it is. | Project owner |
| 2026-12-05 | **A version stores only the questions it changed;** v1, written by the first change, holds every question. | Developer |
| 2026-12-05 | **The export is named after its version, and conflicts are found three ways** (file, live, the file's version), so an old file never undoes a newer change unseen. The prototype hard-codes the file's version. | Developer |
| 2026-12-05 | **Unchanged rows are no longer written by an import,** and a changed row writes only its changed fields. | Developer |
| 2026-12-05 | **Codes are matched ignoring case,** as the table's unique index does (fixes a Week 2 bug). | Developer |
| 2026-12-05 | **A commit or restore is refused when the bank changed after the page was drawn.** | Developer |

## Open questions for the client

1. **Which question endpoint does the live mobile app call, v1 or v2?**
   - v1 can't see imported questions and ignores retired ones.
   - Week 4's "the app receives only active questions" depends on the answer.
2. **Is hiding a deleted question acceptable as "permanently delete"?** Removing the row would reject audits from phones that cached it.
3. **Should questions added on screen appear in the PDF report?**
   - The report is hand-built HTML, so new questions don't show in it.
   - Changing that is outside the four-week plan.
4. **When should `APP_NAME=iAudit` be set on the server?**
   - It sets the browser tab title.
   - Changing it signs every user out once.
5. **Which columns should the import and export add beyond the prototype's?**
   - Today a file can't change heading, subheading, category, report text, text blocks, criteria, templates, or the workbook's other columns (ordinal, responsibility, consultant remark, the VSP fields and point loss).
   - Point loss matters most: the PDF adds it up, and a question added from a file has none.
6. **Should the current workbook get an Answer options column?**
   - Every import needs one, as in the prototype, so the workbook can't be imported as it is.
   - The alternative is to bring back the old full-workbook import, which is kept in the code, switched off.
7. **Are the production `*_iaudit` tables InnoDB?**
   - The old dump in `public/sql/iaudit.sql` shows them as MyISAM; locally they are InnoDB.
   - On MyISAM a failed import or restore can't roll back, and could leave half its changes without a version.
   - Check with `SHOW CREATE TABLE questions_iaudit;` before deploying Week 3. Converting to InnoDB is the server owner's call.

## Known issues (not fixed; see CLAUDE.md)

- `GET /audits` works without logging in.
- Registration is open, and there are no roles until Week 4.
- `POST /api/login` has no rate limit, and tokens never expire.
- The Profile "Name" field is empty, because `users` has `first_name` and `last_name` but no `name`.
- The test suite fails at migration time: `2025_09_05_204143` declares a foreign key on a column it never creates.

## Release state

- **Branch:** `refactor-schema`.
- **Committed:**
  - the admin panel redesign (commit `d2a61c9`);
  - Week 1: question management, the plain-HTML cleanup, error pages, the `/` redirect, the Overview page and this file (commit `2bd6a9c`);
  - Week 2: the import and export engine, the Overview for admin users, the switched-off old import (commit `c3c78f6`).
- **Not committed yet:** Week 3 (version history, the dry run, restore) and this file's Week 3 updates.
- **Deploying Week 1:**
  1. Run `php artisan migrate`. There are two additive migrations; the answer-wording backfill is included.
  2. Run `php artisan view:clear` and `php artisan config:clear`.
  3. Set `APP_NAME=iAudit`.
- **Deploying Week 2:**
  1. No migrations.
  2. Run `php artisan route:clear` and `php artisan view:clear`.
  3. Check that `storage/app/private/question-imports` and `storage/framework/cache/laravel-excel` are writable.
- **Deploying Week 3:**
  1. Check the table engine first (open question 7).
  2. Run `php artisan migrate`. There are two new tables and no change to existing ones.
  3. Run `php artisan route:clear`, `php artisan view:clear` and `php artisan config:clear`.
  4. Version history starts with the first change after deploying.

## Changelog

- **2026-11-28** Admin panel rebuilt to the prototype: plain HTML and `admin.css`. Coming soon pages added for later sections (commit `d2a61c9`).
- **2026-11-28** Every page branded, including error pages and login. `/` redirects to the panel. Unused Breeze components removed.
- **2026-11-28** Week 1 done: question list, add, edit, retire, reactivate and hidden delete. Two migrations. v2 gains `answer_options` and `priority`. Answers keep their wording for reports.
- **2026-11-28** Blade components replaced with plain HTML. Repetition moved into the layouts, `@include` files and loops.
- **2026-11-28** Overview page added. `config/coming-soon.php` merged into `config/database-management.php`. This tracker created.
- **2026-11-28** Week 1 committed (`2bd6a9c`).
- **2026-11-29** Week 2 done:
  - one import for CSV and Excel files, the workbook included: field mapping, row checks, and invalid rows skipped;
  - export to CSV and Excel;
  - the old workbook import and its clean-up were removed, so an import only adds and updates;
  - the "Coming in Week 2" card was removed.
- **2026-11-29** Week 2 follow-up:
  - import and export columns are now exactly the prototype's;
  - the old full-workbook import is restored in the code, switched off;
  - the Overview keeps live numbers, links and the feature list (Available or Coming soon), and drops the Option A/B cards, the comparison and the diagram.
- **2026-11-29** `weeks_done` raised to 2 at the project owner's request: the Overview shows CSV and Excel import and export as Available.
- **2026-12-05** Week 3 done:
  - version history: every save, import and restore is a version; `/versions` compares any version with the live questions and restores it as a new version;
  - the import's dry run: before/after values, conflicts with the file's version, Merge or Replace for missing questions, a refused commit when the bank changed;
  - exports named after their version; codes matched ignoring case (Week 2 bug); unchanged rows no longer written;
  - the Overview shows the live version; the Versions "Coming soon" page and its config entry were removed;
  - `weeks_done` raised to 3 after verification: the Overview shows the import preview and version history as Available.
