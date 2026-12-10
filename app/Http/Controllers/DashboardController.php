<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Where /dashboard leads: the page login, the site root and the logo all send
 * people to. Since 2026-12-11 the Audits list is for Administrators only
 * (view-audits), so this sends each user to the first part of the panel they
 * may open, instead of a 403 right after signing in.
 */
class DashboardController extends Controller
{
    public function index(): RedirectResponse|View
    {
        if (Gate::allows('view-audits')) {
            return redirect()->route('audit.index');
        }

        if (Gate::allows('view-questions')) {
            return redirect()->route('overview.index');
        }

        // No part of the panel yet. A page in the app layout, not a 403, so the
        // sidebar still offers Profile and Log out.
        return view('no-access');
    }
}
