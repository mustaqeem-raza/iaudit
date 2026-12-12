---
paths:
  - "app/**/*.php"
  - "routes/**/*.php"
  - "database/**/*.php"
  - "config/**/*.php"
  - "bootstrap/**/*.php"
  - "tests/**/*.php"
---

# Backend rules

These add backend specifics to the principles in `CLAUDE.md`. They describe what the code does today. Follow them over general Laravel habits.

## Structure

- Laravel 12 skeleton: `bootstrap/app.php` registers routing, middleware and exception handling, and both of those closures are empty. There is no Kernel and no custom middleware.
- `app/` contains `Http/Controllers`, `Http/Requests` (Breeze only), `Imports`, `Models`, `Services`, `Providers` and `View/Components`, and nothing else. Don't add repositories, DTOs, Actions, API Resources, observers or enums unless the task asks for them.
- Routes are explicit (`Route::get(...)`; no `Route::resource`). Web routes are named `resource.action` (`audit.report.show`, `questions.import.store`); API routes are unnamed. Route parameters are a raw `{id}` resolved with `findOrFail`.
- Where logic goes:
  - Used once: a private method on the controller (`buildAuditData`, `renderPdf`).
  - Used in two places: a class in `app/Services`, resolved as `app(QuestionHierarchyService::class)`, or a model scope.
- `ApiController` holds six near-identical location-tree builders. Don't add a seventh copy, and don't merge the existing ones unless asked.

## Models

- Set `$table` on every model.
- Reference models (the `*_iaudit` lookups) set a custom `$primaryKey`, `$incrementing = false` and `$timestamps = false`. Transactional models use the default `id` and timestamps.
- New models declare `$fillable` only. Several existing models also carry `$guarded = []`; don't copy that.
- Name a new model after its neighbours (`…Iaudit`). Both `Iaudit` and `IAudit` suffixes exist; don't rename them.
- `User`, `Company`, `Fleet` and `Ship` map legacy tables. Those tables have `deleted_at`, but the models don't use `SoftDeletes`, so queries return soft-deleted rows.
- `QuestionIaudit` does use `SoftDeletes`: deleting a question hides it (`deleted_at`) so its id stays valid for cached mobile apps and is never reused. Queries skip hidden rows; use `withTrashed()` where ids or codes must stay unique (id and code assignment, the importer's lookup). `AnswerIaudit::question()` includes hidden questions so past audits keep them.
- `QuestionIaudit::ANSWER_OPTIONS` and `::PRIORITIES` hold the allowed values of `answer_options` and `priority`; validate with `Rule::in(array_keys(...))`.
- Type relationship return values in new code, as `Audit` does.

## Validation

- Validate inline with `$request->validate([...])`, rules as arrays, and `Rule::in([...])` for fixed sets. Every project endpoint does this.
- Form Requests: Breeze's, plus `QuestionRequest` (the admin question form, shared by add and edit). A Form Request is fine for a new admin form with many rules. Don't convert existing endpoints.
- An `exists:` rule on an array item (`answers.*.question_id`) runs one query per item. For a large array, check the ids with one `whereIn` query.

## Mobile API contract

- Never change the keys, types or nesting of an existing endpoint. An addition goes to a new versioned route, as `/api/v2/questions` did. The v1 endpoint keeps its own copy of the tree traversal on purpose.
- A new endpoint returns `{"success": true, "data": …}`, built as arrays with `map`, `groupBy` and `values`. An error returns `{"message": …}` with the right status code. Validation errors are Laravel's default 422 `{message, errors}`.
- The existing outliers stay as they are: `login`, `logout`, `companies` (a bare array), `answers` (201 with its own body), and the four endpoints that add `count`.
- Errors render as JSON only when the client sends `Accept: application/json`. Test with that header.

## Admin responses

- The admin panel has no JSON endpoints. An action is a form post that ends in `back()->with('success', …)` or `back()->with('error', …)`. A structured result goes in its own flash key (`importResult`). Breeze code uses `status`.
- If a task needs a JSON endpoint for the panel, use the API shapes above.

## Queries

- Eloquent only. `app/` has no `DB::table` and no raw SQL. If raw SQL is unavoidable, bind its parameters.
- Eager-load with `with([...])`, nested where needed (`ship.fleet.company`, `answers.question`).
- Read questions through `QuestionHierarchyService::buildTree()` and the `questionRows()` and `active()` scopes on `QuestionIaudit`. A direct query usually misses either the legacy rows or the imported ones.
- Listings use `paginate(15)->withQueryString()`.
- Don't load a whole shared table (`users`, `ships`) for a page that doesn't show it.
- For many rows, use one `whereIn` update or delete, or `upsert`. The importers write row by row; don't extend that to larger data.

## Migrations and schema

- Change the schema only when the task requires it.
- Follow the `2026_08_29_*` migrations: an anonymous class, additive columns that are nullable or safely defaulted, a comment saying why, a working `down()`, and a file named `add_<x>_to_<table>_table`.
- A foreign key declared in a migration is not necessarily enforced. Legacy ids are `int unsigned`, reference keys are signed `bigint`, and some production tables were MyISAM. Check `SHOW CREATE TABLE` before relying on a constraint.
- Reference primary keys are hand-assigned (`max() + 1`). Question, department, heading, subheading and category ids and name lookups go through `App\Services\QuestionReferenceData`, shared by the importer and the admin question form; use one instance per import run or request. On its own that is not safe for two runs at the same moment; the panel's writes run inside `QuestionVersionService::record()`, whose lock makes them take turns.
- Index a new column that is used in `where`, a join or ordering.

## Transactions and errors

- Wrap multi-table writes in a transaction. `submitAudit` uses `DB::beginTransaction()`, `commit()` and `rollBack()` in a try/catch. Excel imports are already wrapped by `config/excel.php` (`transactions.handler` is `db`).
- A write to the question bank from the panel goes through `QuestionVersionService::record()` (see "Version history"), which is its transaction. Don't wrap it in `DB::transaction`.
- Catch `Throwable`, log with context (`Log::error('…', ['exception' => $e])`), and give the user a generic message. Don't show exception or upstream response text; the `abort(502, …)` in `renderPdf` does, and it is not a pattern to copy.
- A stored file is not rolled back with the transaction. Store it after the commit, or delete it on failure.

## Auth

- The panel uses the `web` session guard (Breeze). The API uses Sanctum tokens, one new `mobile-{uuid}` token per login.
- `verified` passes for everyone, because `User` does not implement `MustVerifyEmail`.
- Database management has roles (Week 4), and since 2026-12-11 so do the Audits list and the reports: `view-audits`, Administrators only for now. The API has none.
  - The roles and the fixed permission matrix are in `config/database-management.php` (`roles`, `permissions`). `AppServiceProvider` defines one Gate per permission, with a deny message built from the config. Gate names are descriptive (`edit-questions`), so they never collide with a policy. There are no policies.
  - Each database-management route has `->middleware('can:<gate>')`; a new one needs it too. Form Requests keep `authorize()` returning true.
  - `User::databaseRole()` decides a user's role: a holder of the other system's `administrator` role (`shared_roles` config) is an Administrator; otherwise the row in `user_roles_iaudit`, which counts only while the user is staff. The fixed test accounts in `database-management.test_access` count as staff only on local development and the named staging host. The relations it reads (`iauditRole`, `sharedRoles`) load once per request on the guard's user.
  - The shared spatie tables (`roles`, `model_has_roles`, `permissions`…) belong to the other system. Read them only through `User::sharedRoles()` / `SharedRole`; never write them, and don't add the spatie package.
  - Roles are normally given, changed and removed only by `AccessController`, which writes the role row and an audit trail row in one transaction. It refuses your own row and giving a role to a Nutrastat administrator; removing a row always works. `TestUsersSeeder` is the documented test-only exception: it seeds the configured test roles with System audit-trail entries, and is restricted to local development/the named staging host.

## Files and PDF

- Audit uploads use `$file->store("audits/{$audit->id}", 'public')`, with `path`, `url`, `original_name`, `size` and `mime` saved in the `files` JSON column.
- Uploaded import files are archived on the `local` disk under `question-imports/`.
- `renderPdf()` reads its settings from `config/services.php` (`pdfshift.key`, `browsershot.*`) and runs inside the request with a 120-second timeout.
- `barryvdh/laravel-dompdf` is installed and unused. Don't build on it.

## Excel imports

- Admin import (Weeks 2 and 3): `ExcelImportController` runs `App\Imports\QuestionFileImport` in steps (upload, map, dry run, commit) for any CSV or Excel file.
  - It reads one sheet with `Excel::toArray`, picked by position: the workbook's marker-row sheet, otherwise the first sheet.
  - The session holds the stored file's path, the mapping, the version the file was exported from (`baseVersion`) and the conflict rows set to "Use file", never the rows. Each step reads the file again. Merge/Replace is a query parameter, like the row filter.
  - It matches `[template, short_code]`, ignoring case as the unique index does, so each `question_id` stays stable.
  - Step 3 is a dry run (`check()`): each row is new, changed, conflict, unchanged or error, with before/after values, plus the "Not in file" rows. It compares three ways: the file, the live question, and the bank at the file's version (read from the export's file name, `QuestionExport::versionInFileName()`). A field the file didn't edit never undoes a newer change; a field changed in both is a conflict the admin resolves.
  - The commit (`save()`) runs inside `QuestionVersionService::record()` as one version, with the version the dry run was drawn at; if the bank moved on, it is refused. It adds and updates; "Replace" retires active questions missing from the file. Nothing is deleted, and a row with an error or no change is not written.
  - Its fields are exactly the prototype's (Question ID, Section, Question, Answer options, Priority). It writes those to `questions_iaudit` and nothing else; a new question has no heading, subheading or category until edited. Add a column only when the client asks.
  - The export (`App\Exports\QuestionExport`) writes the prototype's columns; each heading is a synonym of an import field, so an export imports back unchanged.
  - Read the class docblocks before changing it.
- Switched off: `QuestionWorkbookImport` → `QuestionDataSheetImport`, the full workbook import used until Week 2 (it also retired or hid questions missing from the sheet). Kept in case the client wants it back; nothing calls it. `docs/database-management-progress.md` (Week 2) says how to reconnect it, inside `QuestionVersionService::record()`.
- Seeders: `WorkbookImport` and the per-sheet `ToModel` importers. No controller calls them.
- Heading keys are slugged (`config/excel.php`), so the `Short_Code` column arrives as `short_code`.

## Version history

- `App\Services\QuestionVersionService` keeps every change to the question bank as a version (Week 3): `question_versions_iaudit` (one row per version, `number` is the "v12") and `question_version_items_iaudit` (each question a version changed, with its state before and after).
- Every panel write to `questions_iaudit` goes through `record($action, $note, fn () => …)`: the question form, retire, reactivate, delete, the import commit and restore. It locks the latest version first, then reads the bank, so it must be the outermost transaction. A new writer must use it too, or its change is missing from history.
- Only the fields the panel edits are versioned (`QuestionVersionService::FIELDS`): section, heading, subheading, category, wording, answer options, priority, status, plus hidden or not. Report text, criteria, templates and the other workbook columns are not.
- A restore never removes a row: a question that isn't in the restored version is hidden when it has no answers and retired when it has. A restore is itself a new version.
- `storeVersion()` also writes the audit trail (`audit_trail_iaudit`, `AuditTrailIaudit`) through `storeTrail()`, in the same transaction, from the before and after states it already has: one row per changed question (created, updated, retired, reactivated, deleted; restored and removed for a restore), a summary row for an import or a restore, and one row for v1. A new writer that goes through `record()` gets its trail rows for free.

## Not in use

Jobs, queues, events, listeners, scheduled tasks, mail, notifications, cache calls and custom artisan commands do not exist here. Don't introduce one for a small task. If a task needs one, say so before building it.

## Tests

- Pest 3 on in-memory SQLite, with `RefreshDatabase` applied to `tests/Feature` in `tests/Pest.php`.
- Feature tests fail at migration time (see "Commands" in `CLAUDE.md`); a new feature test fails the same way until that migration is fixed. Database-independent Unit tests can run, as `tests/Unit/UserDatabaseRoleTest.php` does.
