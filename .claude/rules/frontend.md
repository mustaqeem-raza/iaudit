---
paths:
  - "resources/**"
  - "public/css/**"
  - "public/js/**"
---

# Frontend rules

These add frontend specifics to the principles in `CLAUDE.md`. Keep existing classes, ids and markup unless the requested change needs them altered.

## Stack

- Admin views are plain HTML in Blade, styled by one hand-written stylesheet, `public/css/admin.css`. Its look and class names come from the approved mockup (`Revamp/iAudit_Revamp.html`, outside the repo). A page should read like the mockup's HTML.
- No Tailwind, Alpine, axios, jQuery or DataTables, and no build step: no Vite, no npm scripts, no `resources/js` or `resources/css`. Don't add a CSS framework or a JS library.
- Fonts are Inter (body) and Space Grotesk (headings), loaded from Google Fonts in `layouts/head.blade.php`.

## Simple and not repeated

Pages are plain HTML anyone can read, and nothing is written twice. Repetition is removed with the simplest tool that works, in this order:

1. **The layout does it once.** The page header, the browser tab title, success/error flashes, validation errors and the delete confirmation are all handled by the layouts. Pages don't print them.
2. **`@include` a plain HTML file** for a block used in more than one place: `layouts/head.blade.php`, `layouts/brand.blade.php`, `layouts/messages.blade.php`. Pass a variable only when needed (`@include('layouts.brand', ['href' => route('dashboard')])`).
3. **A loop over a short list** where items repeat in one place, with the list at the top of the same file (the sidebar's `$sections`), or a constant / config value (`QuestionIaudit::PRIORITIES`, `config/database-management.php`).

Don't write Blade components with props or slots (`resources/views/components` is gone on purpose): they hide the HTML in another file. The only components are the two layouts.

## Layouts

- A logged-in page is `<x-app-layout title="…" subtitle="…">`; an auth page is `<x-guest-layout>`. `title` and `subtitle` are plain attributes (bind with `:title="…"` for a PHP value); the layout draws the teal header and the tab title from them. `@extends`, `@section`, `@stack` and `@push` are not used, except in `errors/minimal.blade.php` (below).
- `layouts/head.blade.php` is the one `<head>`, used by both layouts. It links `admin.css` with a `?v=filemtime` query so browsers pick up edits. The tab title comes from `config('app.name')`, so set `APP_NAME=iAudit` in `.env`. There is no CSRF meta tag; forms carry `@csrf`.
- `layouts/messages.blade.php`, included by both layouts, shows `session('success')`, `session('error')` and every validation error from every error bag. The guest layout also shows a `session('status')` sentence (Breeze password reset). Pages show only their own special messages (profile's "Saved.", verify-email's link-sent notice).
- `errors/minimal.blade.php` replaces Laravel's error layout, so every error page (401–503) has the iAudit look inside the guest layout. It uses `@yield('code')` / `@yield('message')` because Laravel's error views `@extends('errors::minimal')`.
- `/` redirects to `/dashboard`; there is no welcome page.
- Page shell:

  ```blade
  <x-app-layout title="Questions" subtitle="Create, edit, retire">
      <section class="card">
          <h2>Card title</h2>
          <p class="sub">Short description.</p>
          …
      </section>
  </x-app-layout>
  ```

- The sidebar is `layouts/navigation.blade.php`. To add a section, add one line to `$sections` at the top and one `<symbol id="icon-…">` to the icon list under it. A `['heading' => '…']` line prints a group title (`.nav-group`), as for "Database management". A line's `'can'` is the permission it needs, the same gate its route checks; the loop skips lines the user can't open. Under 900px wide the CSS turns the sidebar into a scrolling row; there is no hamburger menu.
- The question bank's live context (since 2026-12-11, as in the prototype) comes from `App\View\Components\AppLayout`. It passes `$bank` (template name, live version, active count) to the layout, and Blade runs no query for it.
  - The sidebar's `.live` block, between the menu and the account, shows it.
  - Pages matched by `AppLayout::BANK_ROUTES` (the database-management routes) also get "IPM Audit Template · live v12 · " before their subtitle in the header.
  - `$bank` is null for users without `view-questions`, so neither shows.
  - The template's readable name is `template_labels` in `config/database-management.php`, read through `QuestionIaudit::templateLabel()` / `templatesLabel()`.
- A section that isn't built yet points its route at `coming-soon.blade.php` with `Route::view(...)`, taking its text from `coming_soon` in `config/database-management.php`. When the real screen lands, point the route at its controller and remove the config entry, then update `docs/database-management-progress.md`. Since Week 4 no section uses it; the view and the empty config key are kept for later sections.
- Database management pages follow the user's role (Week 4): a button or link the user can't use is left out with `@can('<gate>')` / `@cannot`, never shown disabled. Where that leaves a page read only, a `p.sub` says why with `Gate::inspect('<gate>')->message()`, so no role names are written in Blade. A read-only form wraps its fields in `<fieldset disabled>`.
- The Overview page (`overview.blade.php`) is for admin users: live numbers and links. The prototype's Option A/B, comparison and diagram sections were removed on request, and so was the feature list (Available / Coming soon) on 2026-12-11.
- `/dashboard` is not a page: `DashboardController` sends each user to Audits (Administrators), the Overview (other roles), or `no-access.blade.php`, a plain page in the app layout so Log out stays reachable. Links that mean "home" (the logo, the site root, the login redirect) point at `dashboard`.

## CSS classes (from `admin.css`)

- Layout: `.card`, `.stack` (vertical gap), `.row` (horizontal, wraps), `.spread` (space-between), `.actions` (right-aligned buttons), `.form` (two-column form grid, `.wide` spans both), `.measure` (narrow form column), `.grow`, `.filters`.
- Text: `.sub` (muted), `.mono`, `.num`, `.list`.
- Buttons: `.btn`, plus `.primary`, `.danger`, `.sm`, `.link`. A link that looks like a button is `<a class="btn">`.
- Badges: `.pill`, plus `.good`, `.warn`, `.bad`, `.teal`, `.lav`. Use `@class([...])` when the variant depends on data.
- Messages: `.flash.good`, `.flash.bad`, `.note` (warning box).
- Tables: `.tablewrap > table.data`, `td.q` for long text, `tr.retired`, `td.empty` for the empty-state row, `.acts` for row buttons (they wrap, as in the prototype, rather than push the table wider; forms inside it are laid out inline).
- Sidebar: `.live` (the question bank's template, live version and active count; hidden under 900px), beside `.account`.
- Overview: `.hero`, `.lead`, and `.try` with a `<dl class="stats">` (the live numbers).
- Import: `<ol class="steps">` of `li.step` (`.on` with `aria-current="step"`, `.done`); `.drop` (the start box); `.tiles` of `a.tile` filter links (`aria-current="true"` on the one shown); `.seg`, a two-way toggle of links (`aria-current="true"`) or of one form's two submit buttons (`aria-pressed="true"`); `.detail` stacks the Dry run's Detail cell.
- Versions: `.vlayout` (list left, detail right; one column on small screens), `.vlist` of `a.vitem` (`aria-current="true"` on the one shown), `.dlist` of `.dli` (one line per question a restore changes). Before/after values are `@include('versions.diff', ['changes' => …])`, a `.diff` of `<del>` and `<ins>`, shared with the import's Dry run step.
- Audit trail: `<nav class="chips">` of `a.chip` filter links (`aria-current="true"` on the one shown).
- Searchable dropdown (built by the layout script, never written in a page):
  - `div.combo` holds `input.combo-input` and the hidden select;
  - `ul.combo-list` holds `li[role=option]`, with `.is-current` on the chosen one and `aria-selected` on the highlighted one;
  - it also holds `li.combo-group` (optgroup headers) and `li.combo-empty`.
- Paging: `{{ $paginator->links() }}` renders `resources/views/pagination.blade.php` ("Showing 1 to 15 of 80" and the page numbers; set in `AppServiceProvider`). Pages don't write their own count line.
- Colours, fonts and corner radii are CSS variables at the top of `admin.css` (one dark-mode block follows the system setting). Use a variable, never a raw value, in new rules. Add a class to `admin.css` rather than an inline `style`. The file starts with a contents list; put new rules in the matching section.

## Forms

- A field is a label wrapping its control, as in the mockup. No `id`/`for` pair is needed:

  ```blade
  <label class="field">Email
      <input name="email" type="email" value="{{ old('email') }}" required>
  </label>
  ```

  The same works for `<select>` and `<textarea>`. Add `wide` (`class="field wide"`) to span both columns of a `.form` grid.
- A field that is shown but never sent is an `<input readonly>` with no `name`, like the question form's ID. The CSS gives it the disabled field's colours.
- Validation errors are listed once, at the top of the page, by the layout. Don't add `@error` blocks under fields.
- Every form has `@csrf`. Verbs other than POST use `@method(...)`. Repopulate with `old()`.
- Client-side validation is HTML5 attributes only (`required`, `type`, `minlength`, `accept`). The server decides.
- Add and edit are their own pages, not pop-ups; one view can serve both, as `questions/form.blade.php` does.
- A destructive form asks first by carrying the message: `<form … data-confirm="Delete question {{ $code }}?">`. The app layout's one script shows the confirm box.
- Filters on a list page are a `GET` form, so they stay in the URL and work with paging.

## JavaScript

- The only script is in `layouts/app.blade.php`. Pages have none. It does two things:
  - it shows the confirm box for any form with `data-confirm`;
  - it makes every long `<select>` searchable (since 2026-12-11).
- How the searchable dropdown works:
  - A select with `MIN_OPTIONS` (6) choices or more gets a text box (`role=combobox`) listing the choices that contain every typed word, with arrow keys, Enter and Escape.
  - The real select stays in the form, hidden, so the value sent and server validation don't change. `required` moves to the text box.
  - A required select's empty first option becomes the placeholder; a non-required one's ("All sections") stays a choice.
  - Pages write plain `<select>`s and need nothing more. Shorter lists stay native.
  - The list is appended to `<body>` with `position: fixed`, so a `.tablewrap` can't clip it.
- If a page truly needs more, write a small inline vanilla `<script>` at the end of that page and say why in a comment. Don't add a library.
- The panel has no AJAX: every action is a form post followed by a redirect and a flash message.

## Performance

- No queries or lazy-loaded relationships in Blade. The controller passes eager-loaded data.
- Encode a base64 image once into a variable and reuse it, as `audit-pdf-report.blade.php` does.

## PDF report views

`audit-pdf-report.blade.php` (live) and `static-audit-pdf-report.blade.php` (the design mockup) are standalone HTML documents, not layout pages, and don't use `admin.css`.

- Edit the live view. Touch the mockup only if asked.
- JavaScript does not run when the PDF is rendered, so no script-driven layout. All styling is `public/css/pdf-style.css`, inlined with `file_get_contents`.
- Each sheet is one `<section class="page">` with a fixed aspect ratio and `overflow: hidden`. Pagination is manual: content that doesn't fit is clipped, not moved to the next page. There are no `@page` or `page-break` rules.
- Sizes use `clamp(min, Nvw, max)` against the fixed viewport described in `CLAUDE.md`.
- Keep the constraints noted in the CSS comments: font weight at most 700, no `mix-blend-mode`, and an Arial-first font stack.
- Answer cells come from the `$answerCell('question text')` closure at the top of the live view. The string must match the database `question_text` after normalization. The normalizer is duplicated in `AuditReportController::buildAuditData()`: change both or neither.
- `{!! !!}` is used only for helpers that escape their own output with `e()`. A new helper that returns HTML must do the same.
- After any change, check `/audit/{id}/report` and `/audit/{id}/pdf`.

## Escaping and accessibility

- Output with `{{ }}`. The admin views contain no `{!! !!}`.
- Every input has a label (wrapping it, or `aria-label` for search boxes and filter selects), `aria-hidden="true"` on decorative SVG icons, `role="status"` / `role="alert"` on flash messages.
- Admin pages target current evergreen browsers. The PDF renders in Chromium (PDFShift or Browsershot).

## Known gaps in the views

- The profile form still uses a `name` field, but `users` has `first_name` and `last_name`. The sidebar shows `first_name last_name`.
