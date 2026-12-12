<?php

/*
 * The database management module (Option A of the proposal), delivered in
 * four weeks per Revamp/iAudit_Database_Management_Estimate.pdf.
 * Progress is tracked in docs/database-management-progress.md.
 */
return [

    /*
     * The three roles of the delivery plan (Week 4): key => label. A user's
     * role is stored in user_roles_iaudit, except for Nutrastat administrators
     * (see 'shared_roles'), who are always Administrators.
     */
    'roles' => [
        'administrator' => 'Administrator',
        'director'      => 'Director',
        'consultant'    => 'IPM Consultant',
    ],

    /*
     * Test-only access bootstrap. These identities count as staff only on
     * local development or the named staging host; production is not included.
     */
    'test_access' => [
        'administrator_email' => 'iaudit.administrator@example.com',
        'staff_emails'         => [
            'iaudit.administrator@example.com',
            'iaudit.director@example.com',
            'iaudit.consultant@example.com',
        ],
        'staging_host'         => 'audit.mustaqeemraza.com',
    ],

    /*
     * The permission matrix, fixed as in the prototype's Access screen: gate =>
     * label and the roles allowed. AppServiceProvider defines one Gate per
     * entry, and each route checks its gate with a can: middleware. Gate names
     * are descriptive so they never collide with a future policy; if the
     * matrix ever has to be edited on screen, only the gate definitions change.
     *
     * view-audits is not in the prototype: the submitted audits and their
     * reports were open to every logged-in user until 2026-12-11, when they
     * were limited to Administrators until the client says who else may see
     * them (open question 9 in docs/database-management-progress.md).
     */
    'permissions' => [
        'view-questions'   => ['label' => 'View questions and versions',     'roles' => ['administrator', 'director', 'consultant']],
        'edit-questions'   => ['label' => 'Create and edit questions',       'roles' => ['administrator', 'director']],
        'retire-questions' => ['label' => 'Retire and reactivate questions', 'roles' => ['administrator', 'director']],
        'import-export'    => ['label' => 'Import and export data',          'roles' => ['administrator', 'director']],
        'restore-versions' => ['label' => 'Restore a previous version',      'roles' => ['administrator', 'director']],
        'view-audit-trail' => ['label' => 'View the audit trail',            'roles' => ['administrator', 'director']],
        'delete-questions' => ['label' => 'Delete questions permanently',    'roles' => ['administrator']],
        'manage-roles'     => ['label' => 'Manage users and roles',          'roles' => ['administrator']],
        'view-audits'      => ['label' => 'View audits and reports',         'roles' => ['administrator']],
    ],

    /*
     * Readable names for template codes, shown in the header and sidebar of the
     * database management pages as the prototype names its template. The
     * question bank stores only the code (questions_iaudit.template), so a
     * code without an entry here is shown as it is.
     */
    'template_labels' => [
        'ARTEMPLATE' => 'IPM Audit Template',
    ],

    /*
     * How the other Nutrastat system's roles are read (spatie tables in the
     * shared database: roles, model_has_roles). iAudit only reads them; another
     * system owns them, so they are never written from here.
     *
     * - model_type: the user class that system stores in model_has_roles. If it
     *   ever renames that class, nobody gets database management until this
     *   value is updated.
     * - administrator: holders of this role are iAudit Administrators. The
     *   client manages it in the main system, which is also where a lock-out
     *   is fixed.
     * - staff: only holders of these roles (Nutrastat staff) can be given an
     *   iAudit role, and a role counts only while they still hold one.
     */
    'shared_roles' => [
        'model_type'    => 'App\Models\Auth\User',
        'guard'         => 'web',
        'administrator' => 'administrator',
        'staff'         => ['administrator', 'ipm consultant'],
    ],

    /*
     * Text for sections that show the "Coming soon" page until their week.
     * When a section's real screen lands, point its route at the controller
     * and remove its entry here. Every section is built since Week 4; the
     * mechanism (coming-soon.blade.php) is kept for later ones.
     */
    'coming_soon' => [],

];
