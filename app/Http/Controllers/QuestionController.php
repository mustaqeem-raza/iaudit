<?php

namespace App\Http\Controllers;

use App\Exports\QuestionExport;
use App\Http\Requests\QuestionRequest;
use App\Models\CategoryIaudit;
use App\Models\DepartmentIaudit;
use App\Models\HeadingIaudit;
use App\Models\QuestionIaudit;
use App\Models\QuestionVersionIaudit;
use App\Services\QuestionReferenceData;
use App\Services\QuestionVersionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Admin screens for the question bank (Week 1 of the database management
 * module): list, add, edit, retire, reactivate and delete questions.
 *
 * Each action is a plain form post that redirects with a flash message.
 * - Delete hides the row (QuestionIaudit uses SoftDeletes) and is refused
 *   for a question that has answers: retire it instead.
 * - Every write runs inside QuestionVersionService::record() (Week 3), which
 *   keeps it as a version that can be compared and restored on /versions. A
 *   save that changes nothing makes no version.
 * - Export (Week 2) downloads the question set as CSV or Excel, named after
 *   the version it holds.
 */
class QuestionController extends Controller
{
    /** Status filter: query value => label. */
    private const STATUSES = [
        'active'  => 'Active',
        'retired' => 'Retired',
    ];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $department = $request->query('department');
        $status = $request->query('status');

        $questions = QuestionIaudit::questionRows()
            ->with(['department', 'heading', 'subHeading'])
            ->withExists('answers')
            // The version each question last changed in: the list's "Changed" column.
            ->withMax('versions', 'number')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('question_text', 'like', "%{$search}%")
                ->orWhere('short_code', 'like', "%{$search}%")))
            ->when($department, fn ($query) => $query->where('department_id', $department))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'retired', fn ($query) => $query->where('is_active', false))
            ->orderBy('department_id')
            ->orderBy('ordinal')
            ->orderBy('question_id')
            ->paginate(15)
            ->withQueryString();

        return view('questions.index', [
            'questions'     => $questions,
            'departments'   => DepartmentIaudit::orderBy('name')->get(['department_id', 'name']),
            'statuses'      => self::STATUSES,
            'answerOptions' => QuestionIaudit::ANSWER_OPTIONS,
            'priorities'    => QuestionIaudit::PRIORITIES,
            'templateLabel' => QuestionIaudit::templatesLabel(),
            'totalCount'    => QuestionIaudit::questionRows()->count(),
            'activeCount'   => QuestionIaudit::questionRows()->active()->count(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new QuestionIaudit([
            'answer_options' => array_key_first(QuestionIaudit::ANSWER_OPTIONS),
            'priority'       => array_key_first(QuestionIaudit::PRIORITIES),
        ]));
    }

    public function store(QuestionRequest $request): RedirectResponse
    {
        try {
            [$question, $version] = app(QuestionVersionService::class)->record(
                'create',
                fn (QuestionIaudit $question) => "Added {$question->displayCode()}",
                function () use ($request) {
                    $references = new QuestionReferenceData();
                    $template = $request->validated('template');

                    return QuestionIaudit::create($this->editableFields($request, $references) + [
                        'question_id' => $references->nextQuestionId(),
                        'template'    => $template,
                        'short_code'  => $references->nextScreenCode($template),
                        'row_type'    => 'question',
                        'ordinal'     => $references->nextOrdinal($template),
                        'is_active'   => true,
                    ]);
                }
            );
        } catch (Throwable $e) {
            Log::error('Question create failed', ['exception' => $e]);

            return back()->withInput()->with('error', 'The question could not be saved. Please try again.');
        }

        return redirect()->route('questions.index')
            ->with('success', "Question {$question->displayCode()} added." . $this->savedAs($version));
    }

    public function edit(int $id): View
    {
        return $this->form(QuestionIaudit::questionRows()->with('category')->findOrFail($id));
    }

    public function update(QuestionRequest $request, int $id): RedirectResponse
    {
        $question = QuestionIaudit::questionRows()->findOrFail($id);

        try {
            [$changed, $version] = app(QuestionVersionService::class)->record(
                'edit',
                "Edited {$question->displayCode()}",
                function () use ($request, $question) {
                    $question->fill($this->editableFields($request, new QuestionReferenceData()));

                    return $question->isDirty() && $question->save();
                }
            );
        } catch (Throwable $e) {
            Log::error('Question update failed', ['question_id' => $id, 'exception' => $e]);

            return back()->withInput()->with('error', 'The question could not be saved. Please try again.');
        }

        return redirect()->route('questions.index')->with('success', $changed
            ? "Question {$question->displayCode()} saved." . $this->savedAs($version)
            : "No changes to question {$question->displayCode()}.");
    }

    public function retire(int $id): RedirectResponse
    {
        return $this->setActive($id, false);
    }

    public function reactivate(int $id): RedirectResponse
    {
        return $this->setActive($id, true);
    }

    /**
     * Downloads the live question set (active and retired; hidden questions
     * are left out) in a format from QuestionExport::FORMATS. The columns are
     * the import's field labels, so the file can be edited and imported back.
     *
     * The file is named after the version it holds, read before the rows are.
     * Before the first version it is v1: the first change records this same
     * state as v1.
     */
    public function export(string $format): BinaryFileResponse
    {
        $version = max(app(QuestionVersionService::class)->latestNumber(), 1);

        return Excel::download(
            new QuestionExport(),
            QuestionExport::fileName($version, $format),
            QuestionExport::WRITER_TYPES[$format]
        );
    }

    /**
     * Hides the question (soft delete). Its row, id and report text stay, so a
     * phone that cached it can still submit and the id is never reused. The
     * version before the delete still holds it, so a restore can bring it back.
     */
    public function destroy(int $id): RedirectResponse
    {
        $question = QuestionIaudit::questionRows()->withExists('answers')->findOrFail($id);

        if ($question->answers_exists) {
            return back()->with('error', "Question {$question->displayCode()} has answers, so it can't be deleted. Retire it instead.");
        }

        try {
            [, $version] = app(QuestionVersionService::class)->record(
                'delete',
                "Deleted {$question->displayCode()}",
                fn () => $question->delete()
            );
        } catch (Throwable $e) {
            Log::error('Question delete failed', ['question_id' => $id, 'exception' => $e]);

            return back()->with('error', 'The question could not be deleted. Please try again.');
        }

        // The version before the delete still holds the question, so a restore brings it back.
        return back()->with('success', "Question {$question->displayCode()} deleted." . $this->savedAs($version)
            . ($version ? ' v' . ($version->number - 1) . ' still holds it.' : ''));
    }

    /** The add and edit pages share one form. */
    private function form(QuestionIaudit $question): View
    {
        $templates = QuestionIaudit::templateCodes();

        return view('questions.form', [
            'question'      => $question,
            'templates'     => $templates,
            // The ID a new question is likely to get, shown read only as the prototype does. It is
            // only read here; the code is assigned when the question is saved. With several
            // templates it depends on the one chosen, so none is shown.
            'nextCode'      => ! $question->exists && $templates->count() === 1
                ? (new QuestionReferenceData())->nextScreenCode($templates->first())
                : null,
            // The read-only Template field beside ID: the question's own template (none for a
            // legacy row), or the only one there is when adding. With several, a dropdown shows.
            'templateLabel' => $question->exists
                ? ($question->template ? QuestionIaudit::templateLabel($question->template) : null)
                : ($templates->count() === 1 ? QuestionIaudit::templateLabel($templates->first()) : null),
            'departments'   => DepartmentIaudit::orderBy('name')->get(['department_id', 'name']),
            'headings'      => HeadingIaudit::with(['subCategories' => fn ($query) => $query->orderBy('name')])
                ->orderBy('name')
                ->get(),
            'categories'    => CategoryIaudit::orderBy('name')->pluck('name'),
            'answerOptions' => QuestionIaudit::ANSWER_OPTIONS,
            'priorities'    => QuestionIaudit::PRIORITIES,
        ]);
    }

    /** The fields the form edits, with the category name resolved to an id (created if new). */
    private function editableFields(QuestionRequest $request, QuestionReferenceData $references): array
    {
        return [
            'department_id'  => $request->validated('department_id'),
            'heading_id'     => $request->validated('heading_id'),
            'subheading_id'  => $request->validated('subheading_id'),
            'category_id'    => $references->categoryId($request->validated('category')),
            'question_text'  => $request->validated('question_text'),
            'answer_options' => $request->validated('answer_options'),
            'priority'       => $request->validated('priority'),
        ];
    }

    private function setActive(int $id, bool $active): RedirectResponse
    {
        $question = QuestionIaudit::questionRows()->findOrFail($id);
        $verb = $active ? 'reactivated' : 'retired';

        try {
            [, $version] = app(QuestionVersionService::class)->record(
                $active ? 'reactivate' : 'retire',
                ucfirst($verb) . " {$question->displayCode()}",
                fn () => $question->update(['is_active' => $active])
            );
        } catch (Throwable $e) {
            Log::error("Question {$verb} failed", ['question_id' => $id, 'exception' => $e]);

            return back()->with('error', 'The question could not be ' . $verb . '. Please try again.');
        }

        return back()->with('success', "Question {$question->displayCode()} {$verb}." . $this->savedAs($version));
    }

    /** " Saved as v13." for a flash message, or nothing when no version was made. */
    private function savedAs(?QuestionVersionIaudit $version): string
    {
        return $version ? " Saved as v{$version->number}." : '';
    }
}
