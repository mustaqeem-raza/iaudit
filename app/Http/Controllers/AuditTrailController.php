<?php

namespace App\Http\Controllers;

use App\Models\AuditTrailIaudit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The Audit trail page (Week 4 of the database management module), as in the
 * mockup: who changed what, newest first, filtered by action with chips. The
 * rows are written by QuestionVersionService (question changes, with each
 * version) and AccessController (role changes); this page only reads them.
 */
class AuditTrailController extends Controller
{
    /** Rows listed per page. */
    private const PER_PAGE = 15;

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'action' => ['nullable', Rule::in(array_keys(AuditTrailIaudit::ACTIONS))],
        ]);
        $action = $validated['action'] ?? null;

        $entries = AuditTrailIaudit::with(['user:id,first_name,last_name,email', 'version:id,number'])
            ->when($action, fn ($query) => $query->where('action', $action))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A chip for each action the trail holds, in ACTIONS order.
        $present = AuditTrailIaudit::distinct()->pluck('action')->all();

        return view('audit-trail', [
            'entries' => $entries,
            'action'  => $action,
            'actions' => AuditTrailIaudit::ACTIONS,
            'chips'   => array_intersect_key(AuditTrailIaudit::ACTIONS, array_flip($present)),
        ]);
    }
}
