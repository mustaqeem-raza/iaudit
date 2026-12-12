# Database management layer: progress

Tracks delivery of the four-week plan for the database management module (Option A of the proposal).
Last updated: 2026-12-10.

## How to keep this file up to date

1. When a task is done, tick its box and add a dated line to the [Changelog](#changelog).
2. ~~When a week is signed off, raise `weeks_done` in `config/database-management.php`. The Overview page (`/overview`) then marks that week's features as Available.~~ Removed on 2026-12-11 with the Overview's feature list: there is no `weeks_done` any more.
3. When a "Coming soon" section gets its real screen, point its route in `routes/web.php` at the controller and remove its entry from `coming_soon` in `config/database-management.php`.
4. Record every decision in the [Decisions log](#decisions-log), and anything the client must answer under [Open questions](#open-questions-for-the-client).

## Sources

Outside the repo, in `C:\Users\musta\OneDrive\Desktop\iAudit\Revamp\`:

- `iAudit_Database_Management_Estimate.pdf`: the four-week delivery plan (22 November 2026, prepared for Graham Hobson).
- `iAudit_Revamp.html`: the clickable prototype (page title "iAudit Database Management"; called `iAudit Database Management.html` before 2026-12-11). The admin panel's look comes from it.
- `iAudit_Database_Management.docx`: the proposal (Option A integrated module, Option B standalone portal).

## Summary

| Week | Scope | Status | End-of-week check |
|---|---|---|---|
| 1 | Administration module and question management | **Done** (2026-11-28), commit `2bd6a9c` | Questions are created, edited and retired on screen ✔ |
| 2 | Import and export engine | **Done** (2026-11-29), commit `c3c78f6` | A file is uploaded, mapped, validated and exported ✔ |
| 3 | Import preview, version control and rollback | **Done** (2026-12-05), commit `ee58691` | An import is previewed, committed and rolled back ✔ |
| 4 | Audit trail, access control, testing and release | **Built and verified locally** (2026-12-10), commit `606e3af` (2026-12-11); client testing and the production release open. Plan: [week-4-plan.md](week-4-plan.md) | The complete module is live, tested and handed over (open) |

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
- ~~**Restore and Replace are open to any logged-in user** until Week 4's roles.~~ Resolved in Week 4: restore needs `restore-versions` and import needs `import-export` (Administrator and Director).
- **Changes made outside the panel** (seeders, SQL, the switched-off workbook import) don't create versions. They show as differences on the Versions page.
- **The production table engine must be checked** before deploying; see open question 7.
- Unchanged from Week 2: older questions without a code (`#id`, about 150 in production) are still refused on import, so each production round trip lists them as errors; the export is not split by template (there is one template today).

## Week 4: audit trail, access control, testing and release (built; client testing and release open)

Planned and approved on 2026-12-05; the roles design was revised on 2026-12-10, and Week 4 was built and verified locally the same day. Committed on 2026-12-11 (`606e3af`). The plan and the findings behind it are in [week-4-plan.md](week-4-plan.md); the guide for the client's Administrators and Directors is [admin-guide.md](admin-guide.md).

- [x] **Audit trail:** user, time, action, record, and before and after values.
  - Its own table, `audit_trail_iaudit`. `QuestionVersionService::storeVersion()` writes it in the same transaction as each version, from the before and after states it already computes (`storeTrail()`).
  - Role changes are recorded there too (`AccessController`).
  - The trail starts at deployment, with no backfill, so Weeks 3 and 4 deploy together.
  - `/audit-trail`: When, User, Action, Record, Change, Version, filtered by the mockup's action chips.
- [x] **Three roles (Administrator, Director, IPM Consultant), assigned per user.**
  - The permission matrix is fixed, as on the prototype's Access screen, and kept in `config/database-management.php`. Each permission is a Gate (`AppServiceProvider`) and a `can:` on its routes.
  - Roles live in iAudit's own table, `user_roles_iaudit`.
    - The shared `roles`, `permissions` and `model_has_roles` tables belong to the other system (administrator, ipm consultant, ship account, head office; no director).
    - iAudit reads them and never writes them.
  - The first Administrators are the holders of the other system's `administrator` role (revised 2026-12-10; replaces `IAUDIT_ADMINS`). They give everyone else a role on `/access`. Nobody can change their own role.
  - Only Nutrastat staff (the shared `administrator` and `ipm consultant` roles, 17 people today) can be given a role, picked from a list. A role stops counting when the person loses their shared role. The three configured test accounts are an exception on local development and the named staging host only.
  - A user with no iAudit role gets no database management. Since 2026-12-11 the Audits list and the reports are for Administrators only (`view-audits`), until the client answers open question 9.
- [x] **API updates: the mobile app receives only active questions.**
  - `/api/v2/questions` already returned active questions only.
  - `/api/questions` (v1) now filters retired questions too, with the same keys and nesting. It still can't see imported questions.
  - Answers to retired questions stay accepted.
- [ ] **Regression testing, client testing, production release, admin guide.**
  - [x] Regression testing: done by hand, end to end, as in Weeks 2–3 (see Verification). The automated tests stay broken (the `department_id` migration bug).
  - [x] Admin guide: [admin-guide.md](admin-guide.md).
  - [ ] Client testing: depends on the client.
  - [ ] Production release: depends on the client and on open questions 7 and 8; see "Deploying Weeks 3 and 4 together" under [Release state](#release-state).
- [ ] **End of week check:** the complete module is live, tested and handed over. Open until client testing and the release.

How it works:

- **Who has which role.** `User::databaseRole()`:
  - a holder of the shared `administrator` role (web guard) is an Administrator;
  - otherwise the role in `user_roles_iaudit`, if the user is still staff and the role is configured; the fixed test accounts count as staff only on local development and the named staging host;
  - otherwise none.
  The shared roles are read through `User::sharedRoles()` and the read-only `SharedRole` model; the names it looks for are `shared_roles` in the config.
- **Checks.** One Gate per permission. A refused route shows the 403 page with a sentence built from the config ("You need the Administrator or Director role to create and edit questions."); the pages print the same sentence where they hide a button. Each request loads the role row and the shared roles once (two small queries).
- **What each role sees.** The sidebar, the Overview links and every button follow the role. Without `edit-questions`, Edit reads View and the question opens read only (`<fieldset disabled>`, no Save). Without `restore-versions`, the Versions page explains why there is no restore button.
- **The trail.** Per changed question: Created / Restored (it appears), Deleted / Removed (it goes), Retired / Reactivated (only its status changed), otherwise Updated with every changed field. An import adds a summary row ("N new, N changed, N retired", record = file name); a restore adds "Version vN". v1 gets one "Start of history" row. A change of only code or template gets no row.
- **Access page.** Administrators only (since 2026-12-11; `/access` needs `manage-roles`, and the sidebar hides it from everyone else). It shows the matrix, the Nutrastat administrators (not changeable), the role rows, and a "Give access" form whose list holds Nutrastat staff and the configured local/staging test accounts with no role. Every give, change and remove writes its role row and a trail row in one transaction.

Verification (2026-12-10):

- **Static:** `php -l` on every changed PHP file; `migrate --pretend`, then `migrate` (the two new tables only); `route:list -v` (every database-management route has its `can:`, the Audits and report routes none); `view:cache`; `config:cache` then `config:clear`.
- **End to end, 63 checks, all passed.** A throwaway script drove the real HTTP kernel with real sessions (array driver, so nothing reached the shared `sessions` or `cache` tables) and CSRF tokens, inside one transaction that was rolled back. Users: A the shared administrator, B and C two shared ipm consultants given Director and IPM Consultant through `POST /access`, D a consultant with no role, E a ship account.
  - **Permission matrix:** A to E against 25 database-management routes: allowed is the expected status, refused is 403 with the deny sentence. A form without a CSRF token is 419.
  - **Screens per role:** the sidebar, Overview, Questions (View / Edit, Retire, Delete, Add, Export), the read-only question form, the Versions note and the Access page each follow the role.
  - **Access:** give, change and remove each write a "Role changed" row; self-change, a Nutrastat administrator (simulated through config), a ship account, an unknown user and an unknown role are refused, and refusals write nothing. Losing staff status (simulated through config) turns B and C away and drops D from the list.
  - **Trail:** with a fresh history, one System "Start of history" row; edit, add, retire, reactivate and delete each one row with before → after; a Replace import with its summary ("1 new, 1 changed, 1 retired") above its items in code order; a restore that rewords and retires one question gives one Updated row with Question and Status lines under "Version vN". Chips, `?action=` filtering, paging with the filter kept and the Version links work; the trail is refused to C.
  - **API:** with two temporary legacy rows, v1 sends the active one and not the retired one; with both retired the department gives `details: []` with the same keys; `POST /api/answers` with the retired question returns 201.
  - **Reports:** `/audit/{id}/report` renders for a user with no role; separately, `/audit/{id}/report` (HTML) and `/audit/{id}/pdf` (Browsershot, 200 `application/pdf`) render for user 1760, who has no role.
- **After the rollback:** every question-bank, history and shared table (`users`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `personal_access_tokens`) hashed identical to the baseline; the two new tables empty; `/api/questions` and `/api/v2/questions` byte-identical to the baseline; the two test uploads deleted.
- **Screens:** screenshots of the audit trail, Access (as Administrator and as IPM Consultant), the read-only question and a 403, checked against the page checklists.
- **Reviews by separate agents:**
  - **Code review** of the whole change: no critical issue. One important finding: a role row whose holder later became a Nutrastat administrator could not be removed, and would count again if they lost that role. Fixed so removal always works; a check that failed before the fix passes now, and the 63-check run passed again afterwards, with the fingerprint and both API bodies unchanged. Four minor findings are deferred (below).
  - **UI check** against the page checklists, in two rounds after a calibration with one planted difference, which it found. Fixed: disabled fields that still looked editable, the Access count that disagreed with the pager, and a Save button taller than Remove. The last fix (disabled lists dimmed by the browser) was checked by screenshot only, not by the checker.
- **Deferred minor findings:**
  - "Since" on the Access page shows when the role was first given, not when it last changed.
  - Two Administrators giving the same person a first role at the same instant: one gets a generic error. The unique index holds, so nothing is corrupted.
  - The `TEXT_LIMIT` comment in `QuestionVersionService` still names only notes and file names.
  - The role key `administrator` is written out in `User::databaseRole()` and `access.blade.php`.
- **Not run:** the automated tests (see Known issues). Not checked in a real browser session: the pages were rendered through the kernel and screenshotted with Browsershot. Not checked: the dark scheme and widths under 900px.

Found while building:

- **Local test logins (local database only, 2026-12-10).** One per role, each set up in the Nutrastat tables exactly like a real user of that kind (same shared roles on both guards, same direct permissions), and given its iAudit role on `/access` by the Test Administrator:

  | Login | Nutrastat role | iAudit role |
  |---|---|---|
  | `iaudit.administrator@example.com` (user 1760) | administrator (as user 1) | Administrator (automatic) |
  | `iaudit.director@example.com` | ipm consultant (as user 2) | Director |
  | `iaudit.consultant@example.com` | ipm consultant (as user 2) | IPM Consultant |

  `iaudit.director@example.com` was the ship test account (`iaudit.ship@example.com`), converted, because a ship account can't hold an iAudit role. `iaudit.administrator@example.com` is the former `test@example.com` (1760, renamed; its password, API tokens and 7 local audits kept); the separate Test Administrator (1761) was removed, so its two "Role changed" trail rows show "User #1761". 1760 is named "Test Administrator" since 2026-12-11. Never set these up on production.
- `TestUsersSeeder` is not called by `DatabaseSeeder`. It permits a loopback local setup or the exact HTTPS staging host `audit.mustaqeemraza.com`; on staging, it displays the database name and host and requires confirmation before writing. Run `php artisan db:seed --class=Database\\Seeders\\TestUsersSeeder` and enter `test12345` at the password prompt. The seeder renames `test@example.com` in place when the administrator email is absent, preserving its id and related records, and refuses if both accounts exist. New rows get a UUID; existing UUIDs are left unchanged. It assigns Administrator, Director and IPM Consultant in `user_roles_iaudit` and records a System audit-trail entry only when a role changes. All three named test accounts count as staff on local development and this staging host only. It never writes Nutrastat's shared role tables. Permissions come from the iAudit role matrix. Do not run this on production.
- On 2026-12-12, the local clone database `iaudit_bkp` was bootstrapped: the seeder created the Administrator role and `/access` assigned Director and IPM Consultant. The three iAudit role rows and their trail entries were verified. The seeder now synchronizes all three test roles in one run. No Nutrastat shared-role tables were changed.
- **Locally there are no legacy questions** (313 templated), so v1 returns empty departments here; its filter was tested with temporary legacy rows inside the rolled-back transaction.
- ~~**Registration is open but fails today.**~~ Removed on 2026-12-10: every user already has a Nutrastat account.
- **In the other system, roles barely control anything** (checked 2026-12-10). Apart from administrator, each role grants only "view backend". Access is given per user, often per record (166,514 rows such as "read ship Amadea"). That is why iAudit keeps its own roles and only reads theirs.
- **If the other system renames its user class,** `model_type` in `model_has_roles` stops matching `shared_roles.model_type`, and nobody, Administrators included, gets database management until the config is updated.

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
| 2026-11-29 | **The Overview is for admin panel users:** live numbers, links, ~~and features marked Available or Coming soon~~ (the feature list was removed on 2026-12-11, below). The Option A/B cards, the comparison table and the "How it fits together" diagram were removed. | Project owner |
| 2026-11-29 | **When no column is mapped to Priority, questions keep their priority.** The prototype would reset them all to Standard. A blank Critical? cell still means N, as in the prototype. | Developer |
| 2026-12-05 | **A restore hides a question that isn't in the restored version, or retires it when it has answers,** as the Delete button does. The prototype says "Removed"; answered questions are never deleted. | Project owner |
| 2026-12-05 | **The import's steps take the prototype's names:** Upload file → Map fields → Dry run → Committed. | Project owner |
| 2026-12-05 | **Week 3 is verified end to end by hand, as Week 2 was.** The test-suite migration bug stays as it is. | Project owner |
| 2026-12-05 | **A version stores only the questions it changed;** v1, written by the first change, holds every question. | Developer |
| 2026-12-05 | **The export is named after its version, and conflicts are found three ways** (file, live, the file's version), so an old file never undoes a newer change unseen. The prototype hard-codes the file's version. | Developer |
| 2026-12-05 | **Unchanged rows are no longer written by an import,** and a changed row writes only its changed fields. | Developer |
| 2026-12-05 | **Codes are matched ignoring case,** as the table's unique index does (fixes a Week 2 bug). | Developer |
| 2026-12-05 | **A commit or restore is refused when the bank changed after the page was drawn.** | Developer |
| 2026-12-05 | **Week 4 roles live in iAudit's own table (`user_roles_iaudit`).** The shared spatie tables belong to the other system, which has no Director, and are not touched. | Project owner |
| 2026-12-05 | ~~**The first Administrators are named by email in `IAUDIT_ADMINS` (`.env`).** They can't be changed on screen or locked out, and they give everyone else a role on the Access page.~~ Replaced on 2026-12-10 (below). | Project owner |
| 2026-12-05 | **A user with no iAudit role gets no database management.** ~~The Audits list and PDF reports stay open to any logged-in user.~~ Replaced on 2026-12-11: Administrators only (below). | Project owner |
| 2026-12-05 | **`/api/questions` (v1) stops sending retired questions too,** with the same keys and nesting. Answers to retired questions stay accepted. | Project owner |
| 2026-12-05 | **Week 4's regression testing is a manual end-to-end run, as in Weeks 2–3.** The automated tests stay broken. | Project owner |
| 2026-12-05 | **The admin guide is `docs/admin-guide.md`.** | Project owner |
| 2026-12-05 | **The audit trail is filtered with the mockup's action chips (a new `.chip` class).** The permission table stays a plain table, and the user-name logic is not moved into `User`. | Project owner |
| 2026-12-05 | **The audit trail has its own table, written with each version; role changes are recorded there too.** The trail is not backfilled, so Weeks 3 and 4 deploy together. | Developer |
| 2026-12-05 | **Nobody can change or remove their own role.** With ~~`IAUDIT_ADMINS`~~ the shared administrators (since 2026-12-10) as the fallback, this replaces a "last Administrator" guard. | Developer |
| 2026-12-10 | **The first Administrators are the holders of the other system's `administrator` role** (web guard), read only. There is no `.env` entry; the client manages the role in the main system, where a lock-out is also fixed. | Project owner |
| 2026-12-10 | **Only Nutrastat staff can be given an iAudit role:** holders of the shared `administrator` or `ipm consultant` role. The Access page picks from that list instead of an email box. | Project owner |
| 2026-12-10 | **A role counts only while the person is still staff,** so removing their shared role in the other system also removes iAudit access. | Developer |
| 2026-12-10 | **The shared ipm consultants get no automatic access;** each person is given a role on the Access page. | Developer, approved by project owner |
| 2026-12-10 | **The shared role tables are read, never written.** Another system owns them and may reset a user's roles when it saves one; spatie caches permissions for 24 hours; the role names don't match (no Director, and their ipm consultants can manage permissions); assignments are stored against `App\Models\Auth\User`. | Developer, approved by project owner |
| 2026-12-10 | **The permission matrix stays fixed in code,** as the delivery plan says. If the client later needs editable permissions, only the gate definitions change; gate names, routes and views stay. | Project owner |
| 2026-12-10 | **The "Give access" form preselects no role** ("Choose a role"), so Administrator is never given by accident. It is laid out like the question form (fields, then the button) rather than in one row. | Developer |
| 2026-12-10 | **A role row that has no effect says so** on the Access page: its holder is no longer staff, or is a Nutrastat administrator. It can only be removed, not changed. | Developer |
| 2026-12-10 | **Removing a role row always works,** even when its holder has since become a Nutrastat administrator; only giving or changing a role is refused for them. Otherwise the row couldn't be removed and would count again if they lost the Nutrastat role (found in the final code review). | Developer |
| 2026-12-10 | **A read-only question shows the same "You need the … role" sentence** as the Questions and Versions pages. | Developer |
| 2026-12-10 | ~~**The local developer account (1760) was not given a role.**~~ Replaced the same day: it now holds the Nutrastat administrator role locally, and three test logins were set up (below). | Developer |
| 2026-12-10 | **No registration in iAudit.** Every user already has a Nutrastat account and gets access from their role, so the register routes, controller, page and test were removed. | Project owner |
| 2026-12-11 | **The Access page is for Administrators only.** Directors and IPM Consultants could only read the permission table there, so it is gone from their sidebar and `/access` needs `manage-roles`. Every sidebar shows only the pages the role can open. | Project owner |
| 2026-12-10 | **Local test logins, one per iAudit role,** set up like real users in the local copy of the Nutrastat tables. The ship test account was converted into the Test Director, since a ship account can't hold a role. | Project owner |
| 2026-12-11 | **The Overview's feature list (Available / Coming soon) is removed,** with `weeks_done` and `capabilities` in config and its CSS. The Overview keeps the live numbers and its links. | Project owner |
| 2026-12-11 | **Submitted audits and their reports are for Administrators only, for now:** a new `view-audits` permission (not in the prototype) on the Audits list, the HTML and PDF reports, the download and the static report. The list moved inside the login group, so guests can no longer open it. To be confirmed with the client (open question 9). | Project owner |
| 2026-12-11 | **`/dashboard` sends each user to the first page they may open:** Audits for Administrators, the Overview for Directors and IPM Consultants, otherwise a "No access yet" page in the app layout, so Log out stays reachable (the 403 page has no Log out). | Developer |
| 2026-12-11 | **Long dropdowns are searchable: you type inside the dropdown.** Any `<select>` with 6 or more choices becomes a text box that lists the matching choices: Person, Section, Heading, Subheading, the section filter and the import's column mapping today. Short lists (Yes/No, Priority, Status, Role, Template) stay native. Plain script in the layout, no library; the real select stays in the form, so nothing sent or validated changes. | Project owner |
| 2026-12-11 | **The Person list keeps only Nutrastat staff without a role** (16 of 1,741 accounts locally), as decided on 2026-12-10. Ship (1,513) and head-office (208) logins can't hold a role. | Project owner |
| 2026-12-12 | **Test access bootstrap for local/staging:** `TestUsersSeeder` assigns the iAudit Administrator role to the configured test admin and records it as a System change. Only the three fixed test emails count as staff on local development and `audit.mustaqeemraza.com`; the exception is inactive elsewhere, and Nutrastat shared tables remain read-only. | Project owner |
| 2026-12-11 | **The panel follows the prototype's remaining details:**<br>• the Questions list's Changed column (the last version that changed each question);<br>• the template and live version at the start of each database-management header and in a sidebar block between the menu and the account;<br>• a read-only ID field first on the question form (the next `NEW###` code when adding);<br>• the dry run's conflict naming the version that changed it;<br>• the prototype's wording: "Database management" under the logo and as the Overview title, the "ID" column, "Save as new version", "Delete question X permanently?" and "vN still holds it".<br>The template's readable name is `template_labels` in `config/database-management.php` ("IPM Audit Template" for `ARTEMPLATE`), because the database holds only the code. The Overview's Templates stat uses it too, and its NEW stat says "ID". Row buttons now wrap as in the prototype: the new column had pushed Reactivate and Delete out of the table. ~~On the question form, Category spans the row when no Template field shows, so the ID field leaves no hole in the grid.~~ Replaced on 2026-12-12 (below). The deliberate differences stay: pages not pop-ups, hidden not disabled buttons, messages at the top not a toast, the Filter button~~, and the Access matrix's "Allowed" and "(you)"~~ (the matrix was replaced on 2026-12-12, below). | Project owner |
| 2026-12-12 | **The rest of the prototype's screens are aligned too:**<br>• the Access matrix shows ✓ and – (each with a spoken name) and highlights your role's column, instead of "Allowed" and "(you)";<br>• the question form's first row is ID and Template, both read only (Template is a dropdown only when adding with several templates), so every field keeps its half-width pair;<br>• the Template dropdowns (question form, import mapping) show readable names;<br>• the Audit trail's Version cell is a number cell;<br>• the prototype's wording: "New question", "Edit X", "Import and export" and "Dry run before committing".<br>Checked and left as they are: the prototype-only parts ("Viewing as", "Reset demo", the sample-data banner, the Option A/B overview, the Phase 2 note on Access, the sample import file, the export preview) and the panel's own ways (a 403 instead of a "not available" card, paging, the confirm box). | Project owner |

## Open questions for the client

1. **Which question endpoint does the live mobile app call, v1 or v2?**
   - v1 can't see imported questions, and still sends retired ones.
   - Since Week 4 both endpoints leave out retired questions, so "the app receives only active questions" no longer depends on the answer. The answer still decides whether the app sees imported questions.
   - **It decides whether the module reaches the phones at all** (found on 2026-12-11, comparing with the delivery plan). A question added on screen or from a file has a template and no `reference_id`, so v1 never sends it, and the plan excludes mobile app changes.
   - It can be checked before asking: look for `/api/v2/questions` in the production access log.
2. **Is hiding a deleted question acceptable as "permanently delete"?** Removing the row would reject audits from phones that cached it.
   - The delivery plan and the prototype point to yes (2026-12-11). The plan says answered questions are retired, not deleted. The prototype's Delete keeps the question in earlier versions ("v(n-1) still holds it"), where a restore brings it back; hiding does the same. To be closed once confirmed.
3. **Should questions added on screen appear in the PDF report?**
   - The report is hand-built HTML, so new questions don't show in it.
   - Changing that is outside the four-week plan.
   - Neither the plan nor the prototype mentions the report. Say so before client testing: a question added on screen and answered in an audit is missing from that audit's PDF.
4. **When should `APP_NAME=iAudit` be set on the server?**
   - It sets the browser tab title.
   - Changing it signs every user out once.
5. **Which columns should the import and export add beyond the prototype's?**
   - Today a file can't change heading, subheading, category, report text, text blocks, criteria, templates, or the workbook's other columns (ordinal, responsibility, consultant remark, the VSP fields and point loss).
   - Point loss matters most: the PDF adds it up, and a question added from a file has none.
   - The delivery plan's scope note says "Templates, criteria and report text stay in the import" (checked 2026-12-11). No import writes them today: the panel import takes only the prototype's columns, and the full-workbook import is switched off. So nothing in the panel can change them. Either reconnect the full-workbook import (see Week 2) or have the client agree in writing that they stay frozen.
6. **Should the current workbook get an Answer options column?**
   - Every import needs one, as in the prototype, so the workbook can't be imported as it is.
   - The alternative is to bring back the old full-workbook import, which is kept in the code, switched off.
   - The delivery plan's Week 2 promises upload of "the current workbook format", while the prototype makes Answer options required. The two conflict, and client testing will likely meet it first.
7. **Are the production `*_iaudit` tables InnoDB?**
   - The old dump in `public/sql/iaudit.sql` shows them as MyISAM; locally they are InnoDB.
   - On MyISAM a failed import or restore can't roll back, and could leave half its changes without a version.
   - Check with `SHOW CREATE TABLE questions_iaudit;` before deploying Week 3. Converting to InnoDB is the server owner's call.
8. **Who should hold the `administrator` role in the main Nutrastat system on production?**
   - Since 2026-12-10, iAudit's Administrators are the holders of that role, so it decides who runs database management.
   - In the local copy one account holds it (user 1), last logged in on 2025-06-19. If that account is unused on production, the client must give the role to a real person first.
   - Those Administrators then give the Director and IPM Consultant roles on the Access page.
   - A hint only: the prototype's sample data shows Graham Hobson as Director, so someone else may need the `administrator` role. The query under Release state decides.
9. **Who should see submitted audits and their reports?**
   - Since 2026-12-11 only Administrators can (the `view-audits` permission). Before, every logged-in user could open every audit and report, ship and head-office accounts included, other companies' audits too.
   - Options for the client: Directors and IPM Consultants as well (a role change in `config/database-management.php`), or ship and head-office users seeing only their own ship's or company's audits (new work: a filter by ship, fleet or company).
10. **Can two departures from the prototype's roles stay?** The delivery plan says "Roles and permissions are fixed as in the prototype".
    - The `view-audits` permission (Administrators only) is not in the prototype; see question 9.
    - The prototype shows the Access page's permission table to every role. Since 2026-12-11 only Administrators can open it.

## Known issues (not fixed; see CLAUDE.md)

- ~~`GET /audits` works without logging in.~~ Fixed on 2026-12-11: the list is inside the login group and needs `view-audits`.
- ~~**Every logged-in user can open every audit and report,** ship and head-office accounts included, other companies' audits too. Raised with the client (2026-12-10); not fixed.~~ Since 2026-12-11 only Administrators can, until the client answers open question 9.
- `POST /api/login` has no rate limit, and tokens never expire.
- The Profile "Name" field is empty, because `users` has `first_name` and `last_name` but no `name`.
- The test suite fails at migration time: `2025_09_05_204143` declares a foreign key on a column it never creates.

## Release state

- **Branch:** `refactor-schema`.
- **Committed:**
  - the admin panel redesign (commit `d2a61c9`);
  - Week 1: question management, the plain-HTML cleanup, error pages, the `/` redirect, the Overview page and this file (commit `2bd6a9c`);
  - Week 2: the import and export engine, the Overview for admin users, the switched-off old import (commit `c3c78f6`);
  - Week 3: version history, the dry run, restore, and this file's Week 3 updates (commit `ee58691`);
  - Week 4: the audit trail, roles and access, the v1 filter, `/dashboard`, `view-audits`, `docs/week-4-plan.md` and `docs/admin-guide.md` (commit `606e3af`);
  - the searchable dropdowns and the prototype comparison's doc updates of 2026-12-11 (commit `89c8eb2`).
- **Not committed yet:** the remaining mockup details of 2026-12-11 (see the Decisions log): the Changed column, the live template and version in the header and sidebar, the read-only ID field, the conflict's version, the wording, the wrapping row buttons, and their doc lines.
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
- **Deploying Weeks 3 and 4 together** (the audit trail is written with each version and is not backfilled, so they go live at once):
  1. Pre-checks on production:
     - the table engine (open question 7): `SHOW CREATE TABLE questions_iaudit;`
     - who will be an Administrator (open question 8): at least one person who still uses the panel holds the shared `administrator` role:
       `SELECT u.id, u.last_login_at FROM model_has_roles m JOIN roles r ON r.id = m.role_id JOIN users u ON u.id = m.model_id WHERE r.name = 'administrator' AND r.guard_name = 'web' AND m.model_type = 'App\\Models\\Auth\\User' AND u.deleted_at IS NULL;`
     - how many questions v1 stops sending: `SELECT COUNT(*) FROM questions_iaudit WHERE reference_id IS NOT NULL AND is_active = 0;`
  2. Run `php artisan migrate`: four new tables (Week 3's two version tables, Week 4's `user_roles_iaudit` and `audit_trail_iaudit`), no change to existing ones.
  3. Run `php artisan route:clear`, `php artisan view:clear` and `php artisan config:clear` (or `config:cache` if production caches config).
  4. No `.env` change.
  5. Sign in as a Nutrastat administrator and give the Director and IPM Consultant roles on `/access`.
  6. Version history and the audit trail start with the first change after deploying.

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
- **2026-12-05** Week 4 planned and approved:
  - the full plan is in [week-4-plan.md](week-4-plan.md): roles in iAudit's own table, ~~first Administrators from `IAUDIT_ADMINS`~~ (revised on 2026-12-10), an audit trail written with each version, v1 filtering retired questions, a manual end-to-end check, and `docs/admin-guide.md`;
  - the build was stopped at the baseline step, so nothing is built yet;
  - the Release state now records Week 3 as committed (`ee58691`).
- **2026-12-10** Week 4 roles revised (plan only, nothing built):
  - the first Administrators are the holders of the other system's `administrator` role; `IAUDIT_ADMINS` is dropped;
  - Nutrastat staff (the shared `administrator` and `ipm consultant` roles), plus the configured local/staging test accounts, can be given a role from the Access page;
  - the shared role tables are read, never written; the findings behind this are in [week-4-plan.md](week-4-plan.md#findings).
- **2026-12-10** Week 4 built and verified locally (not committed):
  - `audit_trail_iaudit`, written with each version and each role change; `/audit-trail` with action chips;
  - `user_roles_iaudit`, eight gates from the fixed matrix in config, `can:` on every database-management route; `/access` with the matrix and, for Administrators, give / change / remove;
  - the sidebar, Overview, Questions, the question form (read only without `edit-questions`), Versions and the import's Committed step follow the role;
  - `/api/questions` (v1) leaves out retired questions; same keys and nesting;
  - `docs/admin-guide.md` written; the two "Coming soon" entries removed from config (the mechanism is kept);
  - verified end to end (63 checks) and by fingerprint; `weeks_done` raised to 4.
- **2026-12-10** Registration removed (routes, controller, page, test). Local test logins set up, one per iAudit role: `iaudit.administrator@`, `iaudit.director@` and `iaudit.consultant@example.com`.
- **2026-12-11** Access page limited to Administrators (route, sidebar and the Overview link). The three local test logins all use the password `password`.
- **2026-12-11** Overview's feature list removed (with `weeks_done`, `capabilities` and the `.features` CSS). Audits and reports limited to Administrators (`view-audits`; `/audits` moved inside the login group). `/dashboard` now leads each user to Audits, the Overview or a new "No access yet" page (`DashboardController`, `no-access.blade.php`). Checked: a role-by-role run (17 checks) and the Week 4 end-to-end run updated to the current rules (64 checks), tables and both API responses unchanged.
- **2026-12-11** Long dropdowns made searchable (any `<select>` with 6+ choices; script in `layouts/app.blade.php`, CSS section 16 "Searchable dropdown"). Checked in headless Chromium on the real pages (24 checks: typing, every-word matching, arrow keys, Enter, Escape, "No matches", grouped Subheading, required Person, the read-only form, the import mapping inside its table), with screenshots in light and dark; the server-side Week 4 run still passes (64 checks), tables unchanged.
- **2026-12-11** Prototype (`iAudit_Revamp.html`) and delivery plan compared with the build: the screens match. Open questions 1, 2, 3, 5, 6 and 8 updated with what the plan and the prototype say, and question 10 added. Week 4 recorded as committed (`606e3af`). The prototype's file name corrected here, in `.claude/rules/frontend.md` and in `admin.css`.
- **2026-12-11** Local clean-up (local database only) of the reverted shared-roles approach: the six `iaudit …` rows in the shared `roles` table, their two `model_has_roles` rows (on the Test IPM Consultant) and the orphan `migrations` record for `2026_12_10_000001` were removed; `roles` now matches the pre-Week-4 snapshot exactly. The Administrator test login (1760) is named "Test Administrator". The three test logins keep their roles.
- **2026-12-11** Prototype's remaining details aligned (Decisions log, same day). The work:
  - `template_labels` added to config;
  - `QuestionIaudit::versions()`, `templatesLabel()` and `templateLabel()`;
  - `AppLayout` passes `$bank` for the header and the sidebar's `.live` block;
  - the Changed column and ID field, the conflict's version, and the wording;
  - the Overview's Templates and "With a NEW ID" stats;
  - Category spans the form row when the grid would leave a hole;
  - `.acts` now wraps.

  Checks:
  - an end-to-end run as each test login, 105 checks: headers, sidebar, Overview stats, the Changed values against the database, the ID field, the form grid, the Consultant's read-only form, and the add, delete, export, edit and re-import dry run inside a rolled-back transaction;
  - a separate checker against the UI checklist, calibrated first on a copy with one planted difference, which it found. Its three findings were fixed: the Overview's template name, the NEW stat's wording and the form grid's hole;
  - tables and both API responses unchanged;
  - screenshots in light, dark and 800px;
  - the table overflow measured in Chromium (95–107px before wrapping, 0 after).

  The first check run's logout gave the local test login 1760 a new `remember_token` (local database only, no other column). The scripts now leave it alone.
- **2026-12-12** The prototype's other screens compared with the panel (Audit trail, Access, Questions, Import, Versions, the page frame). The gaps were fixed (Decisions log, same day):
  - the Access matrix's ✓ and – marks and the highlighted role column (`table.data.matrix`, `.me`, `.yes`, `.no` in `admin.css` section 9);
  - the form's ID | Template row (`QuestionController::form()` passes `templateLabel`);
  - readable names in the Template dropdowns;
  - the Audit trail's `td.num` Version cell;
  - the Import and form wording.

  Checks:
  - the end-to-end run as each test login, now 123 checks: the Access marks and highlighted column, the form's first row and titles, the Import wording, the Version cell, and both Template dropdowns with a second template inside the rolled-back transaction;
  - tables, `users` and both API responses unchanged;
  - screenshots in light, dark and 800px;
  - a separate checker, calibrated on a copy with one planted difference.

  The local bank moved from v2 to v4 between sessions: a retire and an edit by the Test Director login.
