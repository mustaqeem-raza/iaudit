# Week 4 plan: audit trail, access control, API, testing and release

Planned on 2026-12-05 and approved by the project owner. The roles design was revised on 2026-12-10: the first Administrators come from the other system's `administrator` role instead of an `IAUDIT_ADMINS` list in `.env`, and only Nutrastat staff can be given a role. **Built and verified locally on 2026-12-10** (not committed yet); client testing and the production release remain. What was built, how it was verified and the decisions taken while building are in [database-management-progress.md](database-management-progress.md).

How long the rest will take:

- **Code, migrations, docs and the end-to-end check:** about one to two hours of focused work.
- **Client testing and the production release:** they depend on the client.

## Resuming

1. Read this file, then the Week 4 section of the progress doc.
2. Check the code hasn't moved: `git log --oneline -3` (latest was `ee58691`, Week 3) and `git status`. If the pages listed under [Page checklists](#page-checklists) changed, recount those lines.
3. Retake the baseline (step 0). The baseline taken on 2026-12-05 was in a temporary folder and is gone.
4. Follow [Implementation](#implementation-in-order) from step 1.

## Scope

From the delivery plan (`Revamp/iAudit_Database_Management_Estimate.pdf`):

- **Audit trail:** user, time, action, record, before and after values.
- **Roles:** three (Administrator, Director, IPM Consultant), assigned per user. "Roles and permissions are fixed as in the prototype."
- **API:** the mobile app receives only active questions.
- **Release:** regression testing, client testing, production release, admin guide.

The proposal (`iAudit_Database_Management.docx`) asks for "a comprehensive activity log recording user actions, timestamps, modifications, and before/after values".

## Findings

**Shared database:**

- **The other system's roles** (rechecked 2026-12-10). The shared database already has spatie tables used by another system:
  - Tables: `roles` (8 rows), `permissions` (1,688), `model_has_roles` (3,476), `model_has_permissions` (166,514) and `role_has_permissions` (377).
  - Model type: `App\Models\Auth\User`.
  - Roles: administrator (1 user, id 1), ipm consultant (16), ship account (1,513), head office (208), each for both the web and api guards.
  - There is no director role, and spatie is not in `composer.json`.
  - **Roles there barely control anything.** Apart from administrator (187 permissions), each role grants only "view backend". Access is given per user in `model_has_permissions`, often per record ("read ship Amadea", "update fleet Crystal Fleet").
  - The administrator and the 16 ipm consultants are all "ns user", that is Nutrastat staff: the people the database management screens are for. In this copy user 1 last logged in on 2025-06-19.
  - Week 4 reads `roles` and `model_has_roles` to find administrators and staff, and never writes any of these tables (see Decisions).
  - If the other system ever renames its user class, `model_type` stops matching and nobody gets database management, Administrators included, until `shared_roles.model_type` is updated in config.
- **Who can log in.** Any of the 1,739 `users` can log in to the panel today.
  - By `account_type`: 17 "ns user", 1,513 "ship position", 208 "Head Office" and 1 with no type.
  - The local panel account (id 1760) has no role in the other system, so after Week 4 it isn't staff and gets no database management. Step 1 covers local access.
- **`users.email`.** varchar(191), unique, `utf8mb4_unicode_ci`. 271 emails contain capitals, so compare emails case-insensitively.
- **Strict mode.** `sql_mode` includes `STRICT_TRANS_TABLES`: a value longer than its column throws instead of being cut, and rolls back the whole save.
- **Table engine.** All iAudit tables are InnoDB locally. Production still needs checking (open question 7).

**Code:**

- **Version history is the trail's source.** Every panel write goes through `QuestionVersionService::record()` → `storeVersion()` (lines 397–443).
  - `storeVersion()` already has each changed question's state before and after (`$items`), the version's action and its attributes (`file_name`, `restored_from`).
  - Take the user from the version, not `Auth::id()`: v1 is written with `user_id` null on purpose ("System").
- **Locally there are 2 versions** (v1 `start`, v2 `import` by user 1760) and no trail rows. They won't get any: the trail starts at deployment.
- **v1 `/api/questions`** reaches legacy rows through `templates.questions` (`ApiController` 107–109) with no `is_active` filter.
  - Add `active()` only. `questionRows()` would also drop non-question rows.
  - A department left with no questions keeps `details: []`, the same shape.
  - `is_active` is NOT NULL DEFAULT 1.
  - `POST /api/answers` validates with `exists:questions_iaudit,question_id`, so answers to retired questions stay accepted.
- **v2 `/api/v2/questions`** already filters active questions (`QuestionHierarchyService`, `questionRows()->active()`).
- **There are 0 legacy questions locally** (313 templated, 311 active), so v1 returns empty `details` for all 13 departments here. Testing the v1 filter needs temporary legacy rows (see Verification).
- **The 403 page needs no changes.** Laravel turns a Gate deny message into the 403 page's text, inside `errors/minimal.blade.php` (guest layout).
  - `can` is a default middleware alias, so `bootstrap/app.php` stays empty.
  - Don't make the error layout switch to the app layout: a 404 runs without the session.
- **Registration** (`routes/auth.php` 15–18) is open but fails today: it writes `name`, and `users` has no such column; `uuid` is also NOT NULL.
  - Even if it worked, a new account holds no shared role, so it isn't staff and can't be given an iAudit role.
- **Gate checks** cost two small queries per request (the role row and the user's shared roles), loaded once on the cached user. A role change, here or in the other system, applies on the user's next click.
- **`QuestionRequest::authorize()`** stays `true`; only its comment ("until Week 4 brings roles") changes. Route middleware runs first.
- **Where each change goes:**

  | File | Lines | What changes there |
  |---|---|---|
  | `questions/index.blade.php` | 9–10 | Export, Add |
  | `questions/index.blade.php` | 76–95 | Row actions |
  | `questions/form.blade.php` | 95–98 | Buttons |
  | `versions/index.blade.php` | 127–136 | Restore form |
  | `questions-import.blade.php` | 337–341 | Committed step buttons |
  | `overview.blade.php` | 16–17 | Hero buttons |
  | `overview.blade.php` | 44–46 | "Open" links |
  | `layouts/navigation.blade.php` | 5–14 | `$sections` |
  | `ExcelImportController::save()` | 347–360 | Records action `import`, note "Import of {name}", `file_name` |
  | `QuestionController` | 86 / 123 / 237 / 187 | Records `create` / `edit` / `retire`, `reactivate` / `delete` |

## Decisions

| Topic | Decision | Decided by |
|---|---|---|
| Role storage | iAudit's own table, `user_roles_iaudit`. The shared spatie tables are read, never written: another system owns them and may reset a user's roles when it saves one; spatie caches permissions for 24 hours; the role names don't match (no Director, and their ipm consultants can manage permissions); and assignments are stored against `App\Models\Auth\User`. | Project owner |
| First Administrators | Anyone holding the shared `administrator` role on the web guard, read only. The client manages that role in the main system, which is also where a lock-out is fixed. They can't be changed on the Access page. No `.env` entry. (Revised 2026-12-10; replaces `IAUDIT_ADMINS`.) | Project owner |
| Eligibility | Only Nutrastat staff can be given a role: holders of the shared `administrator` or `ipm consultant` role, not deleted. The Access page picks from that list instead of an email box. | Project owner |
| Staff check | A role counts only while the user is still staff, so removing their shared role in the other system also removes iAudit access. | Developer |
| Shared ipm consultants | No automatic access. Each person is given a role on the Access page. | Developer, approved by project owner |
| No role | No database management: the nav group is hidden and the routes return 403. The Audits list and PDF reports are unchanged. | Project owner |
| Permissions | Fixed, exactly the prototype's matrix (below), kept in `config/database-management.php`. Changing it is a code change, deliberately. If the client later needs editable permissions, only the gate definitions change (for example to spatie with iAudit's own tables); gate names, routes and views stay. | Delivery plan |
| v1 API | Also stops sending retired questions: same keys and nesting. Answers to retired questions are still accepted. | Project owner |
| Testing | Manual end to end against the local database, as in Weeks 2 and 3. The Pest suite stays broken. | Project owner |
| Admin guide | `docs/admin-guide.md`, for the client's Administrators and Directors. Deploy steps go in the progress doc, as for Weeks 1–3. | Project owner |
| Audit trail filter | The mockup's action chips: a new `.chips` / `a.chip` in `admin.css`. | Project owner |
| Permission table | A plain `table.data` with "Allowed" / "—". No matrix CSS. | Project owner |
| User names | No `User::displayName()` extraction. The trail model gets its own `byName()`, written like `QuestionVersionIaudit::byName()`; the Access list writes names inline, as `audit-listing` does. | Project owner |
| Trail storage | Its own table, written in the same transaction as each version (`storeVersion()`). Role changes are recorded there too. | Developer |
| Trail history | No backfill. Weeks 3 and 4 deploy together: production has no versions yet. | Developer |
| Self-change | You can't change or remove your own role. With the shared administrators as the fallback, this replaces a "last Administrator" guard, which also couldn't stop two admins demoting each other at once. | Developer |
| Gate names | Descriptive (`edit-questions`, not `edit`), so they never collide with a future policy. | Developer |
| Registration | Left as it is (a known issue). It can't lead to a role: a new account holds no shared role, so it isn't staff. | Developer |

**Permission matrix** (gate → roles). The labels are the prototype's.

| Gate | Label | Administrator | Director | IPM Consultant |
|---|---|:-:|:-:|:-:|
| `view-questions` | View questions and versions | ✓ | ✓ | ✓ |
| `edit-questions` | Create and edit questions | ✓ | ✓ | |
| `retire-questions` | Retire and reactivate questions | ✓ | ✓ | |
| `import-export` | Import and export data | ✓ | ✓ | |
| `restore-versions` | Restore a previous version | ✓ | ✓ | |
| `view-audit-trail` | View the audit trail | ✓ | ✓ | |
| `delete-questions` | Delete questions permanently | ✓ | | |
| `manage-roles` | Manage users and roles | ✓ | | |

## Implementation (in order)

**0. Baseline, before any edit.** Save:

- a fingerprint (row count and md5 of the sorted rows) of:
  - `questions_iaudit` (with `imported_at` left out) and `question_ncs_iaudit`;
  - the department, heading, subheading, category, criteria, text box, template and template-ref tables;
  - `answers_iaudit` and `audits`;
  - both version tables;
  - the shared `users`, `roles`, `permissions`, `model_has_roles`, `role_has_permissions` and `personal_access_tokens`;
- the `/api/questions` and `/api/v2/questions` bodies;
- the list of files in `storage/app/private/question-imports`.

**1. Config and environment.**

- `config/database-management.php`:
  - `roles`: administrator ⇒ Administrator, director ⇒ Director, consultant ⇒ IPM Consultant.
  - `permissions`: gate ⇒ `['label', 'roles']`, the matrix above.
  - `shared_roles`, how the other system's roles are read:
    - `model_type` ⇒ `App\Models\Auth\User` (the type stored in `model_has_roles`);
    - `guard` ⇒ `web`;
    - `administrator` ⇒ `administrator` (the shared role that makes an iAudit Administrator);
    - `staff` ⇒ `['administrator', 'ipm consultant']` (the shared roles that can be given an iAudit role).
  - Add a `can` key to each capability.
  - Remove both `coming_soon` entries, leaving `'coming_soon' => []`, and keep `coming-soon.blade.php` (the documented mechanism).
  - Leave `weeks_done` at 3 until verification passes.
- No `.env` entry.
- **Local developer access.** User 1760 holds no shared role, so the local panel would lock its own user out.
  - At build time, with the project owner's OK, add one row to the **local copy's** `model_has_roles`: the web `administrator` role, `model_type` from config, `model_id` 1760.
  - Do it before step 0, so the baseline includes it.
  - Never on production: there, the client gives the role in the other system.

**2. Migrations.** Both follow the house style: an anonymous class, a why-comment, InnoDB and a working `down()`.

- `2026_12_05_000003_create_user_roles_iaudit_table`:
  - `id`;
  - `user_id`: unsignedInteger, unique, no FK (shared `users`, as `question_versions_iaudit.user_id`);
  - `role`: string(20);
  - timestamps.
- `2026_12_05_000004_create_audit_trail_iaudit_table`:
  - `id`;
  - `user_id`: unsignedInteger, nullable, indexed;
  - `action`: string(20), indexed;
  - `record`: string;
  - `version_id`: nullable, FK to `question_versions_iaudit`;
  - `detail`: **text**, because wording can be 2,000 characters and strict mode would otherwise roll back the save;
  - `changes`: json;
  - timestamps.

**3. Models.**

- `UserRoleIaudit`: `$table`, `$fillable` (`user_id`, `role`), `user()`.
- `SharedRole`: `$table = 'roles'`, read only, with a comment that the table belongs to the other system. It exists so the lookups below stay Eloquent-only.
- `AuditTrailIaudit`:
  - `ACTIONS` (key ⇒ label): created, updated, retired, reactivated, deleted, imported, restored, removed, role ("Role changed"), start ("Start of history").
  - `changes` cast to array.
  - `user()`, `version()` and `byName()`.

**4. `User`.**

- `iauditRole()` (hasOne).
- `sharedRoles()`: belongsToMany `SharedRole` through `model_has_roles` (`model_id`, `role_id`), with `wherePivot('model_type', …)` and `where('guard_name', …)` from `shared_roles`. Read only.
- `isSharedAdministrator()` and `isStaff()`: the loaded `sharedRoles` names against `shared_roles.administrator` and `shared_roles.staff`. `isStaff()` is also false when `deleted_at` is set.
- `scopeStaff()`: `whereNull('deleted_at')` and `whereHas('sharedRoles', …)` in the staff list. The Access picker and `assign()` use it.
- `databaseRole(): ?string`:
  - `administrator` for a shared administrator;
  - otherwise the row's role, if the user is staff and the role is a configured key;
  - otherwise null.
- A comment that the guard's cached user loads both relations once per request.

**5. `AppServiceProvider`.**

- One `Gate::define` per configured permission.
- Each returns `Response::allow()`, or `Response::deny()` with a sentence built from config, for example "You need the Administrator or Director role to create and edit questions."
- Views reuse that sentence through `Gate::inspect(...)->message()`, so no role names are hard-coded in Blade.

**6. `QuestionVersionService::storeVersion()`.** A private `storeTrail($version, $items)` runs right after the item inserts.

- It is one chunked `insert()`, JSON encoded by hand as the items are.
- `user_id` and `created_at` come from the version.
- `record` is `($new ?? $old)['code']`, limited with `Str::limit(…, TEXT_LIMIT)`.
- Rows per question:

  | Change | Version action | Trail row |
  |---|---|---|
  | Question appears | restore | Restored, detail "Section: wording" |
  | Question appears | create, import | Created, detail "Section: wording" |
  | Question disappears | restore | Removed, detail "Not part of vN" |
  | Question disappears | delete | Deleted, detail "Section: wording" |
  | Only Status changed | any | Retired / Reactivated, with the Status before → after |
  | Any other field changed | any | Updated, with `describe(changedFields())`, Status included. This covers a restore that both rewords and retires. |
  | Only code or template changed | any | no row |

- Summary rows:
  - import: record = file name, detail "N new, N changed, N retired", counted from the items;
  - restore: record "Version vN", detail "Created as a new version, history is kept";
  - `start` (v1): one row only, "N questions when version history started", never one per question.
- Order: insert the item rows in descending code order, then the summary last, so a list sorted by `id desc` shows the summary above its items.
- The restore plan's "gone" group writes nothing, so it gets no row.
- Add a line to the class docblock.

**7. Controllers.**

- `AuditTrailController::index()`:
  - `?action=` is validated against `ACTIONS`;
  - eager-loads `user:id,first_name,last_name,email` and `version:id,number`;
  - lists with `orderByDesc('id')->paginate(15)->withQueryString()`;
  - the chips are "All" plus the actions present (one `distinct()->pluck`), in `ACTIONS` order.
- `AccessController`:
  - `index()`:
    - for everyone with a role: the matrix and their own role;
    - with `manage-roles`, also:
      - the role rows (paginated);
      - the shared administrators (`User::staff()` holding the administrator role, one query);
      - the picker's list: staff with no role row who aren't shared administrators (one query; 17 people today).
  - `store()`: `user_id` and role. The user must be in `User::staff()`, which also refuses deleted users and ship and head-office accounts.
  - `update()` and `destroy()` take `{id}`, the role row's id.
  - All three go through one private `assign()`: a `DB::transaction` that writes the role row and a trail row (action `role`, record = the user's email, changes `[{label: 'Role', before, after}]`, "—" for none).
  - It refuses your own row and shared administrators ("already an Administrator in Nutrastat").
  - The role is validated with `Rule::in(array_keys(config('database-management.roles')))`.
- `ApiController::questions()` (107–109): `$q->active()->with([...])`, with a why-comment. Update the v1 comment in `routes/api.php` to match.
- `QuestionRequest`: the comment only.

**8. `routes/web.php`.** Add `->middleware('can:…')` to each existing line; don't regroup.

| Gate | Routes |
|---|---|
| `view-questions` | `overview.index`, `questions.index`, `questions.edit` (read-only for consultants), `versions.index`, `versions.show`, `access.index` |
| `edit-questions` | create, store, update |
| `retire-questions` | retire, reactivate |
| `delete-questions` | destroy |
| `import-export` | the seven import routes and the export route |
| `restore-versions` | `versions.restore` |
| `view-audit-trail` | `audit-trail.index`, now `AuditTrailController` |
| `manage-roles` | `POST /access` (`access.store`, takes `user_id`), `PATCH /access/{id}` (`access.update`), `DELETE /access/{id}` (`access.destroy`), all `whereNumber` |

The Audits and report routes stay as they are.

**9. Views and CSS.**

- `layouts/navigation.blade.php`: a `can` on each `$sections` line, the "Database management" heading included, and `@can` in the loop.
- `questions/index.blade.php`:
  - Export only with `import-export`, Add only with `edit-questions`.
  - Edit reads "View" without `edit-questions`.
  - Retire/Reactivate only with `retire-questions`, Delete only with `delete-questions`.
  - A read-only `p.sub` with the deny sentence.
- `questions/form.blade.php`, without `edit-questions`:
  - the fields sit in `<fieldset disabled>`;
  - Save is hidden and Cancel reads "Back";
  - the title is "Question CODE".
- `versions/index.blade.php`: the restore form only with `restore-versions`, otherwise a `p.sub` with the deny sentence.
- `questions-import.blade.php`: a "See the audit trail" `a.btn` on the Committed step with `view-audit-trail`, as in the prototype.
- `overview.blade.php`: the hero "Import & export" button and each feature's "Open" link follow their `can`.
- New `audit-trail.blade.php` and `access.blade.php` (checklists below).
- `public/css/admin.css`:
  - In "7. Forms": `fieldset { margin: 0; padding: 0; border: 0; min-width: 0; }`.
  - A new section "15. Audit trail" with `.chips`, `.chip`, `.chip:hover` and `.chip[aria-current="true"]`, using tokens only.
  - "Small screens" becomes 16; update the contents list.

**10.** Run `php artisan migrate` (two new tables), verify, then raise `weeks_done` to 4.

**11. Docs.**

- New `docs/admin-guide.md`:
  - getting access (only Nutrastat staff; Administrators are the holders of the Nutrastat `administrator` role), the roles and the matrix;
  - each screen: Questions, Import & export, Versions, Audit trail, Access;
  - what the app receives;
  - the "bank changed" messages;
  - known limits.
- `docs/database-management-progress.md`:
  - Week 4 ticks, leaving client testing and the production release open;
  - how it works, verification, decisions and changelog;
  - open question 1: both endpoints now filter;
  - the Week 3 limit "restore open to anyone" is resolved;
  - "Deploying Weeks 3 and 4 together", with the pre-checks below, including who holds the shared `administrator` role;
  - known issues.
- `CLAUDE.md`: the known issues and "no roles" lines; the version-history section mentions the trail.
- `.claude/rules/backend.md`: the Auth section (gates, roles, the read-only `shared_roles` lookup) and the trail written by `storeVersion()`.
- `.claude/rules/frontend.md`: `can` in the sidebar, `@can` for buttons, the chips, and the now unused coming-soon mechanism.
- `refactor-schema.md` §8: a one-line note that Week 4 supersedes it.

## Page checklists

These come from the UI-consistency pass, read on 2026-12-05; if these pages change, recount.

- The kind is a listing: `card → .spread header → filter → table.data → links()`.
- The reference is `questions/index`.
- The family is `questions/index` and `audit-listing`: 2 members out of 8 logged-in candidates, in `resources/views` and `admin.css`.

**Audit trail** (`audit-trail.blade.php`):

- [ ] Holder: `<x-app-layout title="Audit trail" subtitle="Who changed what">`. All 8 pages use it; the text is the prototype's.
- [ ] One `section.card.stack`, as the reference (audit-listing has no `.stack`: 1 of 2; corrected by the checker on 2026-12-10).
- [ ] Header: `.spread` with `h2` "Audit trail" and a `p.sub` count ("N recorded actions…", `Str::plural`) (2 of 2).
- [ ] Action filter:
  - `.chips` of `a.chip` links: "All" first, `aria-current="true"` on the one shown, the filter kept in paging links;
  - in the header, as the prototype places it;
  - links with `aria-current`, the way the project writes the mockup's filter buttons (`.tiles`, `.seg`: 2 of 2).
- [ ] `.tablewrap > table.data` with When, User, Action, Record, Change, Version (2 of 2).
- [ ] When: `td.num`, `format('d M Y, H:i')`, as versions/index and the prototype. Not audit-listing's `Y-m-d`. (Corrected: overview prints no date, so it is 1 against 1, no convention by count; the prototype decides.)
- [ ] Action: `@class(['pill', colour])` from a `@php` map at the top of the file. (Corrected: all 4 data-coloured pills use `@class`, but only versions/index and questions-import take the colour from a map; questions/index and audit-listing use inline conditions.)
  - Colours, from the prototype: Created and Reactivated good, Updated teal, Retired warn, Deleted and Removed bad, Imported and Restored lav.
  - Role changed and Start of history: plain.
- [ ] Record is `td.mono`. Change is `td.q` with `@include('versions.diff')` (the shared partial, 3 uses) or the detail text.
- [ ] Version: `vN` linking to `versions.show`; "—" for role rows.
- [ ] Empty row: `td.empty` "No recorded actions match this filter." Paging: `{{ $entries->links() }}`.
- [ ] Not copied from `questions/index`: its GET filter form and search box, its row actions, `tr.retired`.
- [ ] Chip CSS, all tokens:
  - gap 6px (as `.dlist`);
  - padding 4px 11px;
  - radius 999px (as `.pill`);
  - type 12.5px / 600 / `--muted` (the `.seg` bundle);
  - border `--line`, background `--surface`, hover `--surface2` (as `.tile`);
  - current chip: `--teal-bg` / `--teal` / `--teal-text` (corrected: the triple with a teal border is `.step.on`'s; `pill.teal` has no border).

**Access** (`access.blade.php`):

- [ ] Holder: `<x-app-layout title="Access" subtitle="Roles and permissions">`.
- [ ] Card 1:
  - `h2` "Roles and permissions";
  - a `p.sub`: "Access to database administration is limited to authorised users. You are signed in as X.";
  - `.tablewrap > table.data` with Capability and the three roles, your role's header reading "Director (you)" and the cells "Allowed" or "—".
- [ ] Card 2 (`manage-roles` only):
  - Header: `.spread` with `h2` "Users and roles" and a count.
  - Give-access `form.row`: `label.field` Person (a `select` of eligible staff, `required`), a Role select, and `btn primary` "Give access". With no eligible person left, a `p.sub` says so instead of the form.
  - `table.data` with these columns:
    - Name: `<b>name</b><br><span class="sub">email</span>`, as audit-listing;
    - Role: an inline select and Save in `.acts`;
    - Since: `d M Y, H:i`;
    - Actions: Remove, with `data-confirm`.
  - Shared administrators show an Administrator pill and a "From Nutrastat" pill, with no forms; your own row shows "You", with no forms.
  - `td.empty`, then `links()`.
- [ ] The existing pages only gain `@can` / `@cannot` and the deny sentence in a `p.sub` (step 9). Their markup stays as it is.

## Verification

Manual end to end; Pest not run.

**Static checks:**

- `php -l` on every changed PHP file.
- `route:list -v`: every database-management route shows its `can:`; the Audits routes show none.
- `view:cache`, then `config:cache` / `config:clear`.
- `pint --test` on the new files only.

**The test script:**

- A throwaway PHP script drives the real HTTP kernel (`MakesHttpRequests`), with real sessions and the CSRF `_token`.
- Acting as a user: `auth()->guard('web')->setUser(User::find($id))`. Never `login()`, which writes `remember_token`.
- The users:
  - A: the shared administrator (user 1);
  - B and C: two shared ipm consultants, given Director and IPM Consultant by A through `POST /access`;
  - D: a shared ipm consultant with no iAudit role;
  - E: a ship account.
- The whole run is inside `DB::beginTransaction()` … `rollBack()` (`record()` nests as savepoints; no other writers locally).
- Uploaded files and `storage/framework/cache/laravel-excel` temp files are deleted afterwards.
- Then the fingerprint is compared with the baseline: question bank, history, role and trail tables, and the shared tables.

**Permission matrix.** A to E against every database-management route, compared with the matrix above written into the script.

- Allowed is not 403. Refused is 403 with the deny sentence. A form with no CSRF token is 419.
- The sidebar, Overview links and buttons follow the role.
- C sees View links, a `fieldset disabled` with no Save, and the Versions note.
- B has no Delete, and sees only the matrix on Access.

**Trail.** One row for each of these, with before → after:

- edit, add, retire, reactivate, delete;
- a Replace import, with its summary above its items and the right counts;
- a restore with a question that is both reworded and retired (Updated, with a Status line).

Also:

- A fresh history gives one System `start` row.
- `?action=` filters, and paging keeps it.
- The Version links work.

**Access:**

- Give, change and remove each write a "Role changed" row.
- Self-change and shared administrators are refused.
- E (a ship account) is not in the picker, and `POST /access` with E's id is refused.
- Lost staff status: with `ipm consultant` removed from `shared_roles.staff` through `config()` at runtime, B and C get 403 and drop out of the picker. No shared table is written.

**API:**

- v2 and v1 are byte-identical to the baseline.
- Inside the transaction, insert two legacy rows: template NULL, an existing `reference_id`, ids `max(withTrashed)+1/+2`.
  - v1 drops a retired one and nothing else.
  - With both retired, the department gives `details: []` with the same keys.
  - `POST /api/answers` with the retired id returns 201.

**Reports:** `/audit/{id}/report` and `/audit/{id}/pdf` still render.

**Screens:**

- Screenshots of the trail, Access (as A and as C), the read-only edit page and a 403.
- Then `ui-consistency:verifying` against the checklists above.

**Production pre-checks** (go into the progress doc):

- `SELECT COUNT(*) FROM questions_iaudit WHERE reference_id IS NOT NULL AND is_active = 0`: how many questions v1 stops sending.
- The table engine (open question 7).
- At least one person who still uses the panel holds the shared `administrator` role on the web guard (open question 8):
  `SELECT u.id, u.last_login_at FROM model_has_roles m JOIN roles r ON r.id = m.role_id JOIN users u ON u.id = m.model_id WHERE r.name = 'administrator' AND r.guard_name = 'web' AND m.model_type = 'App\\Models\\Auth\\User' AND u.deleted_at IS NULL;`
