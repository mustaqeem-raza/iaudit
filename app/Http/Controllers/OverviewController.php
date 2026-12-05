<?php

namespace App\Http\Controllers;

use App\Models\QuestionIaudit;
use App\Models\QuestionVersionIaudit;
use App\Services\QuestionVersionService;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * The database management Overview page: the mockup's first screen, with its
 * "things to try" box replaced by live numbers from the question bank and
 * each capability marked done or coming, from config/database-management.php.
 */
class OverviewController extends Controller
{
    public function index(): View
    {
        $total = QuestionIaudit::questionRows()->count();
        $active = QuestionIaudit::questionRows()->active()->count();
        $latestVersion = app(QuestionVersionService::class)->latestNumber();

        // An import that only retires questions writes no imported_at, so the
        // import's version is the better date; imported_at covers the time
        // before version history.
        $lastImport = QuestionVersionIaudit::where('action', 'import')->max('created_at')
            ?? QuestionIaudit::questionRows()->max('imported_at');

        return view('overview', [
            'stats' => [
                'Questions'       => $total,
                'Active'          => $active,
                'Retired'         => $total - $active,
                // Added on screen, or imported without a code: both get NEW### codes.
                'With a NEW code' => QuestionIaudit::questionRows()
                    ->where('short_code', 'like', QuestionIaudit::SCREEN_CODE_PREFIX . '%')
                    ->count(),
                'Templates'       => QuestionIaudit::templateCodes()->implode(', '),
                'Live version'    => $latestVersion ? 'v' . $latestVersion : 'None yet',
                'Last import'     => $lastImport ? Carbon::parse($lastImport)->format('d M Y, H:i') : 'Never',
            ],
            'capabilities' => config('database-management.capabilities'),
            'weeksDone'    => config('database-management.weeks_done'),
        ]);
    }
}
