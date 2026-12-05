<?php

namespace App\Http\Controllers;

use App\Models\QuestionVersionIaudit;
use App\Services\QuestionVersionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;
use UnexpectedValueException;

/**
 * The Versions page (Week 3 of the database management module), laid out like
 * the mockup's: every version of the question bank on the left; on the right,
 * the one chosen, compared with the live questions, and a button to restore
 * it. A restore is itself a new version, so no history is ever overwritten
 * (QuestionVersionService does the work).
 *
 * The restore form sends back the latest version the page was drawn at: if
 * the bank changed in the meantime, the restore is refused, so it never undoes
 * a change the admin wasn't shown.
 */
class VersionController extends Controller
{
    /** Versions listed per page. */
    private const PER_PAGE = 15;

    /** Differences listed per group on the compare panel; the rest are only counted. */
    private const SHOWN = 200;

    /** The latest version, or the empty state before the first one. */
    public function index(): View
    {
        return $this->page(QuestionVersionIaudit::orderByDesc('number')->first());
    }

    public function show(int $id): View
    {
        return $this->page(QuestionVersionIaudit::findOrFail($id));
    }

    /** Makes the bank match the version again, as a new version. */
    public function restore(Request $request, int $id): RedirectResponse
    {
        $version = QuestionVersionIaudit::findOrFail($id);

        $validated = $request->validate([
            'expected' => ['required', 'integer', 'min:1'],
        ]);

        $versions = app(QuestionVersionService::class);

        try {
            $restored = $versions->restore($version, (int) $validated['expected']);
        } catch (UnexpectedValueException $e) {
            return back()->with('error',
                "The question bank changed while this page was open (it is now at v{$versions->latestNumber()}). Check the comparison again, then restore.");
        } catch (Throwable $e) {
            Log::error('Version restore failed', ['version' => $version->number, 'exception' => $e]);

            return back()->with('error', "v{$version->number} could not be restored, so nothing was changed. Please try again.");
        }

        if ($restored === null) {
            return back()->with('error', "v{$version->number} matches the live question bank. Nothing to restore.");
        }

        return redirect()->route('versions.show', $restored->id)
            ->with('success', "Restored v{$version->number} as new version v{$restored->number}.");
    }

    /** The page with $selected shown on the right (null: no version yet). */
    private function page(?QuestionVersionIaudit $selected): View
    {
        $versions = app(QuestionVersionService::class);
        $latest = $versions->latestNumber();

        $list = QuestionVersionIaudit::with('user:id,first_name,last_name,email')
            ->orderByDesc('number')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $plan = null;
        if ($selected) {
            $selected->load('user:id,first_name,last_name,email');
            $plan = $versions->restorePlan($versions->stateAt($selected), $versions->live());
        }

        return view('versions.index', [
            'list'        => $list,
            'selected'    => $selected,
            'plan'        => $plan,
            'latest'      => $latest,
            'nextVersion' => $versions->nextNumber($latest),
            'shown'       => self::SHOWN,
        ]);
    }
}
