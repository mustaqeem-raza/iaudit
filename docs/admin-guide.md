# iAudit admin guide: database management

For the Administrators and Directors who look after the audit question bank in the iAudit admin panel. It covers who can do what, each screen under **Database management** in the sidebar, what the mobile app receives, and the limits to know about.

## Getting access

- **Nutrastat staff can use database management.** Staff are the people who hold the *administrator* or *ipm consultant* role in the main Nutrastat system. Ship and head-office logins never get access.
- **Test-only exception:** the three accounts listed in `database-management.test_access` can be used without Nutrastat roles on local development and the named staging host only. `TestUsersSeeder` assigns their iAudit roles; this exception is not active on production.
- **Nutrastat administrators are Administrators here automatically.** Anyone with the *administrator* role in the main Nutrastat system is an iAudit Administrator. That role is managed in the main system, not in iAudit. If every Administrator is locked out, someone gives the role again there.
- **Everyone else is given a role on the Access page** by an Administrator.
- **A role stops working when the person is no longer staff.** If their role in the main Nutrastat system is removed, their iAudit role has no effect from their next click. The Access page marks such rows.
- **Nobody can change or remove their own role.**
- **Without a role**, the Database management section is hidden.
- **Submitted audits and their reports are for Administrators only, for now,** until it is agreed who else should see them.
- **After signing in**, Administrators land on Audits, Directors and IPM Consultants on the Overview, and anyone else on a "No access yet" page that still lets them log out.

## The roles

| What you can do | Administrator | Director | IPM Consultant |
|---|:-:|:-:|:-:|
| View questions and versions | ✓ | ✓ | ✓ |
| Create and edit questions | ✓ | ✓ | |
| Retire and reactivate questions | ✓ | ✓ | |
| Import and export data | ✓ | ✓ | |
| Restore a previous version | ✓ | ✓ | |
| View the audit trail | ✓ | ✓ | |
| Delete (hide) unanswered questions | ✓ | | |
| Manage users and roles | ✓ | | |
| View audits and reports (for now) | ✓ | | |

- **Administrator**: everything.
- **Director**: every Database management capability except deleting questions and managing roles. Submitted audits and reports remain Administrator-only for now.
- **IPM Consultant**: can look, not change. Buttons you can't use are hidden, and a question opens read only.

The sidebar shows only the pages your role can open:

- **Administrator:** Audits, Overview, Questions, Import & export, Versions, Audit trail, Access.
- **Director:** Overview, Questions, Import & export, Versions, Audit trail.
- **IPM Consultant:** Overview, Questions, Versions.
- **No role** (ship and head-office logins included): nothing; they see "No access yet".

Below the menu, the sidebar names the template, its live version and the number of active questions, for example "IPM Audit Template · Live version v12 · 300 active questions". The same template and version open the header of each Database management page.

The matrix is fixed, as agreed in the delivery plan. Changing it is a change to the software, not a setting.

## The screens

### Overview

Live numbers for the question bank (questions, active, retired, templates, the live version, the last import).

### Questions

- Search by wording or ID, and filter by section and status. 15 questions per page.
- The **Changed** column shows the last version that changed each question, for example v12.
- **Add question**: pick the section, heading, subheading and category, write the wording, and choose the answer options and priority. The form's first row shows the ID the new question will get, such as `NEW001` (it is assigned when you save), and its template.
- **Edit**: change any of those fields. Without the right role the button reads **View** and the page is read only.
- **Retire** keeps a question but stops the app from asking it. **Reactivate** brings it back.
- **Delete** is only offered for a question that has never been answered. It hides the question; it isn't erased, so audits already on phones still submit. A question with answers can only be retired.
- Every save (the button reads **Save as new version**) is kept as a version (see Versions). The message after a save names it, for example "Saved as v13". After a delete it also names the version before it, which still holds the question: "Saved as v13. v12 still holds it."

### Import & export

- **Export** the questions as CSV or Excel, including retired ones. The file name carries the version it holds, for example `iaudit-questions-v12-2026-12-05.csv`.
- **Import** a CSV or Excel file in four steps:
  1. **Upload file.** CSV, .xlsx or .xls, up to 10 MB.
  2. **Map fields.** Columns are matched by name; change any that look wrong. Question ID, Section, Question and Answer options are required; Priority is optional.
  3. **Dry run.** Every row is shown as New, Changed, Conflict, Error or Unchanged, with the values before and after. Nothing is saved yet.
     - **Merge: keep missing** leaves alone the questions the file doesn't list. **Replace: retire missing** retires them; it never deletes.
     - A **conflict** is a field the file changes that someone also changed in the panel after the file was exported. Choose **Keep current** or **Use file** for each one.
     - Rows with errors are skipped.
  4. **Committed.** The import is saved as one version. Links lead to the version history and the audit trail.

### Versions

- Every save, import and restore is a version. The first change ever also keeps the bank as it was before it, as v1.
- Pick a version to compare it with the live questions: which would come back, be removed or be changed.
- **Restore this version** makes a new version with that content, so no history is lost. A restore never deletes: a question that isn't in the restored version is hidden, or retired if it has answers.

### Audit trail

Who changed what, newest first: when, who, the action, the question code (or file name, version or email), the values before and after, and the version it belongs to.

- One row per question a change touched. An import or a restore also gets a summary row, shown above its questions.
- Role changes are recorded too.
- Filter with the chips at the top: Created, Updated, Retired, Reactivated, Deleted, Imported, Restored, Removed, Role changed, Start of history. Only the actions the trail holds are shown.
- The trail starts on the day this feature went live. Earlier changes are in the version history but not in the trail.

### Access

- Administrators only. It shows the permission matrix (✓ allowed, – not allowed, your role's column highlighted) and who has which role, and lets you:
  - **give access**: choose a person from the list of Nutrastat staff (plus the configured test accounts on local/staging), choose a role, then **Give access**;
  - **change** a role with the list on that person's row, then **Save**;
  - **remove** a role with **Remove**.
- Nutrastat administrators are listed with a "From Nutrastat" label and can't be changed here.
- Every give, change and remove is recorded in the audit trail.
- **Why the Person list is short.** It holds Nutrastat staff and the configured local/staging test accounts who can still be given a role. Ship and head-office logins, which make up most accounts, can't hold a role. Nutrastat administrators and anyone who already has an iAudit role are left out too (they are in the table instead). That leaves a handful of people.

### Searching long lists

Any dropdown with six or more choices (Person, Section, Heading, Subheading, the section filter, the import's column mapping) can be searched: click it and type part of a name, using any words in any order. Then pick with the mouse, or with the arrow keys and Enter. Escape puts back the previous choice.

## What the mobile app receives

- **Only active questions**, from both question endpoints (`/api/questions` and `/api/v2/questions`). A retired question disappears from the app the next time it loads questions.
- Answers to a question retired after a phone loaded it are still accepted, so an audit in progress is never lost.
- The app doesn't use answer options or priority yet; they are stored and sent by the newer endpoint only.

## When the page says the question bank changed

A dry run and a version comparison are drawn at one version. If someone saves a change before you commit or restore, iAudit refuses rather than undo a change you weren't shown:

- "The question bank changed after this dry run (it is now at vN). Check the rows again, then commit."
- "The question bank changed while this page was open (it is now at vN). Check the comparison again, then restore."

Open the page again, check what changed, and try once more.

## Known limits

- **The current question workbook can't be imported as it is**: every import needs an Answer options column.
- **An import doesn't change** heading, subheading, category, report (non-compliance) text, text blocks, criteria, templates or the workbook's other columns. A question added from a file has no heading until one is set on its edit page.
- **Questions added on screen don't appear in the PDF report**, which is built by hand.
- **Older questions without a code** are exported with `#id` IDs and refused on import; edit them on screen.
- **A rollback hides the questions an import created**, and their codes are then refused by a new import. Leave the ID blank in the file, or restore a version that has them.
- **Changes made outside the panel** (directly in the database) don't create versions or trail rows. They show up as differences on the Versions page.
