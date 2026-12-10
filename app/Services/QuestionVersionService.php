<?php

namespace App\Services;

use App\Models\AuditTrailIaudit;
use App\Models\CategoryIaudit;
use App\Models\DepartmentIaudit;
use App\Models\HeadingIaudit;
use App\Models\QuestionIaudit;
use App\Models\QuestionVersionIaudit;
use App\Models\QuestionVersionItemIaudit;
use App\Models\SubHeadingIaudit;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnexpectedValueException;

/**
 * Version history of the question bank (Week 3 of the database management
 * module). Every save on the Questions page, every import and every restore
 * runs through record(), which stores what changed as a new version. Shared by
 * QuestionController, ExcelImportController (with QuestionFileImport) and
 * VersionController.
 *
 * - A version stores only the questions it changed (question_version_items_iaudit),
 *   each with its state before and after (stateOf()). The first version, written
 *   automatically before the first change, holds every question. A question's
 *   state at any version is its latest item up to that version (stateAt()).
 * - "The bank" is every question row that isn't hidden: the Questions page's set,
 *   legacy and templated alike. Only the fields the panel edits are versioned
 *   (FIELDS); report text, criteria, templates and the other workbook columns
 *   are frozen and never change here.
 * - record() takes a row lock on the latest version first, so panel writes to
 *   the bank happen one at a time. That keeps version numbers gap-free and the
 *   max()+1 ids of QuestionReferenceData safe while it is held.
 * - A restore never removes a row: a question that isn't in the restored
 *   version is hidden (as Delete does) or, when it has answers, retired.
 * - Each version also writes the audit trail (audit_trail_iaudit, Week 4), in
 *   the same transaction: a row per question it changed, a summary row for an
 *   import or a restore, and a single row for v1 (storeTrail()).
 *
 * Writes made outside the panel (seeders, SQL) are not recorded; they show up
 * as differences when a version is compared with the live questions.
 */
class QuestionVersionService
{
    /** Fields a version compares and a restore writes back: column => label. */
    public const FIELDS = [
        'department_id'  => 'Section',
        'heading_id'     => 'Heading',
        'subheading_id'  => 'Subheading',
        'category_id'    => 'Category',
        'question_text'  => 'Question',
        'answer_options' => 'Answer options',
        'priority'       => 'Priority',
        'is_active'      => 'Status',
    ];

    /** The note of the automatic first version. */
    public const START_NOTE = 'Question bank when version history started';

    /** Columns read to build a question's state. */
    private const COLUMNS = [
        'question_id', 'short_code', 'template', 'department_id', 'heading_id', 'subheading_id',
        'category_id', 'question_text', 'answer_options', 'priority', 'is_active',
    ];

    /** The lookup behind each id field, for display names: field => [model, key]. */
    private const LOOKUPS = [
        'department_id' => [DepartmentIaudit::class, 'department_id'],
        'heading_id'    => [HeadingIaudit::class, 'heading_id'],
        'subheading_id' => [SubHeadingIaudit::class, 'subheading_id'],
        'category_id'   => [CategoryIaudit::class, 'category_id'],
    ];

    /** Items written per insert query. */
    private const INSERT_CHUNK = 200;

    /**
     * Longest note or file name kept, with room for Str::limit's "...": both
     * columns are varchar(191), Schema::defaultStringLength in AppServiceProvider.
     */
    public const TEXT_LIMIT = 185;

    /** @var array<string, array<int, string>> field => id => name, loaded on first use */
    private array $names = [];

    /**
     * Runs $change and stores what it changed in the bank as a new version.
     * Nothing changed: no version. The first call ever also writes v1, the
     * bank as it was before the change. This is the outermost transaction:
     * callers must not wrap it in another one, or the bank would be read from
     * a snapshot taken before the lock.
     *
     * @param string|Closure $note the version's note, or a closure given $change's result
     * @param array<string, mixed> $attributes extra version columns (file_name, restored_from)
     * @param ?int $expectedLatest the version the caller showed; another one means the bank
     *                             changed since, and UnexpectedValueException is thrown
     * @return array{0: mixed, 1: ?QuestionVersionIaudit} $change's result, and the new version
     */
    public function record(string $action, string|Closure $note, callable $change, array $attributes = [], ?int $expectedLatest = null): array
    {
        return DB::transaction(function () use ($action, $note, $change, $attributes, $expectedLatest) {
            // The lock comes first: InnoDB's read snapshot starts at the first
            // plain read, so the bank read below sees every committed change.
            $latest = QuestionVersionIaudit::orderByDesc('number')->lockForUpdate()->first();
            $latestNumber = $latest?->number ?? 0;

            if ($expectedLatest !== null && $expectedLatest !== $latestNumber) {
                throw new UnexpectedValueException("The question bank is at v{$latestNumber}, not v{$expectedLatest}.");
            }

            $before = $this->live();

            if ($latest === null) {
                $this->storeVersion(1, 'start', self::START_NOTE, [], $before, ['user_id' => null]);
                $latestNumber = 1;
            }

            $result = $change();

            $version = $this->storeVersion(
                $latestNumber + 1,
                $action,
                $note instanceof Closure ? $note($result) : $note,
                $before,
                $this->live(),
                $attributes
            );

            return [$result, $version];
        });
    }

    /**
     * Makes the bank match $version again, as a new version ("Restored vN").
     * Returns the new version, or null when the bank already matched.
     *
     * @throws UnexpectedValueException when the bank is no longer at $expectedLatest
     */
    public function restore(QuestionVersionIaudit $version, ?int $expectedLatest = null): ?QuestionVersionIaudit
    {
        [, $restored] = $this->record(
            'restore',
            "Restored v{$version->number}",
            fn () => $this->applyRestorePlan($this->restorePlan($this->stateAt($version), $this->live())),
            ['restored_from' => $version->number],
            $expectedLatest
        );

        return $restored;
    }

    /**
     * Every question in the bank now: question_id => state.
     *
     * @return array<int, array<string, mixed>>
     */
    public function live(): array
    {
        return QuestionIaudit::questionRows()
            ->get(self::COLUMNS)
            ->mapWithKeys(fn (QuestionIaudit $question) => [(int) $question->question_id => $this->stateOf($question)])
            ->all();
    }

    /**
     * The bank as it was at $version: question_id => state. One query that
     * returns only each question's latest item up to that version, so its cost
     * doesn't grow with the length of the history.
     *
     * @return array<int, array<string, mixed>>
     */
    public function stateAt(QuestionVersionIaudit $version): array
    {
        return QuestionVersionItemIaudit::from('question_version_items_iaudit as item')
            ->where('item.version_id', '<=', $version->id)
            ->whereNotExists(fn ($later) => $later
                ->from('question_version_items_iaudit as later')
                ->whereColumn('later.question_id', 'item.question_id')
                ->whereColumn('later.version_id', '>', 'item.version_id')
                ->where('later.version_id', '<=', $version->id))
            ->get(['item.question_id', 'item.new_values'])
            ->filter(fn (QuestionVersionItemIaudit $item) => $item->new_values !== null)
            ->mapWithKeys(fn (QuestionVersionItemIaudit $item) => [(int) $item->question_id => $item->new_values])
            ->all();
    }

    /**
     * The bank at version $number, or null when there is no such version.
     * Before the first version exists, "v1" is the live bank: the first change
     * will record exactly that state as v1 (an export names it so).
     *
     * @return ?array<int, array<string, mixed>>
     */
    public function stateAtNumber(int $number): ?array
    {
        if ($version = QuestionVersionIaudit::where('number', $number)->first()) {
            return $this->stateAt($version);
        }

        return $number === 1 && $this->latestNumber() === 0 ? $this->live() : null;
    }

    /**
     * A question's versioned state. QuestionIaudit has no casts, so every value
     * is cast here; the wording is normalised (normalizeText()).
     *
     * @return array<string, mixed>
     */
    public function stateOf(QuestionIaudit $question): array
    {
        return [
            'code'           => $question->displayCode(),
            'template'       => $question->template,
            'department_id'  => self::intOrNull($question->department_id),
            'heading_id'     => self::intOrNull($question->heading_id),
            'subheading_id'  => self::intOrNull($question->subheading_id),
            'category_id'    => self::intOrNull($question->category_id),
            'question_text'  => self::normalizeText($question->question_text),
            'answer_options' => $question->answer_options,
            'priority'       => $question->priority,
            'is_active'      => (bool) $question->is_active,
        ];
    }

    /**
     * Question wording as it is compared: trimmed, with Windows line endings
     * as plain newlines. The form sends CRLF and an Excel round trip gives LF;
     * without this a multi-line question would always look changed.
     */
    public static function normalizeText(?string $text): string
    {
        return Str::trim(str_replace(["\r\n", "\r"], "\n", (string) $text));
    }

    /**
     * The fields (of FIELDS) that differ between two states, compared one by
     * one (MySQL reorders the keys of stored JSON).
     *
     * @return array<string, array{0: mixed, 1: mixed}> field => [old, new]
     */
    public function changedFields(array $old, array $new): array
    {
        $changes = [];
        foreach (array_keys(self::FIELDS) as $field) {
            if (($old[$field] ?? null) !== ($new[$field] ?? null)) {
                $changes[$field] = [$old[$field] ?? null, $new[$field] ?? null];
            }
        }

        return $changes;
    }

    /**
     * Changes as the screens show them: label, before and after as text.
     *
     * @param array<string, array{0: mixed, 1: mixed}> $changes from changedFields()
     * @return array<int, array{label: string, before: string, after: string}>
     */
    public function describe(array $changes): array
    {
        $lines = [];
        foreach ($changes as $field => [$before, $after]) {
            $lines[] = [
                'label'  => self::FIELDS[$field],
                'before' => $this->display($field, $before),
                'after'  => $this->display($field, $after),
            ];
        }

        return $lines;
    }

    /** One field's value as text: names for ids, labels for stored keys. */
    public function display(string $field, mixed $value): string
    {
        if (isset(self::LOOKUPS[$field])) {
            return $value === null ? '—' : ($this->names($field)[$value] ?? "#{$value}");
        }

        return match ($field) {
            'answer_options' => QuestionIaudit::ANSWER_OPTIONS[$value] ?? (string) $value,
            'priority'       => QuestionIaudit::PRIORITIES[$value] ?? (string) $value,
            'is_active'      => $value ? 'Active' : 'Retired',
            default          => (string) $value !== '' ? (string) $value : '(empty)',
        };
    }

    /**
     * What a restore of $target would do to $live; the Versions page shows it
     * and restore() applies the same plan. Each entry is [id, state, changes]:
     * - back: in the version, hidden now; it comes back.
     * - gone: in the version, but its row no longer exists; it can't come back.
     * - removed: not in the version and never answered; it is hidden, as Delete does.
     * - retired: not in the version but answered; it is retired instead.
     * - changed: in both, with different values; changes shows live → version.
     * keptRetired counts answered questions that aren't in the version and are
     * already retired: a restore leaves them as they are.
     *
     * @return array{back: array, gone: array, removed: array, retired: array, changed: array, keptRetired: int}
     */
    public function restorePlan(array $target, array $live): array
    {
        $plan = ['back' => [], 'gone' => [], 'removed' => [], 'retired' => [], 'changed' => [], 'keptRetired' => 0];

        $missing = array_diff_key($target, $live);
        $hidden = $missing === []
            ? []
            : array_flip(QuestionIaudit::onlyTrashed()->questionRows()->whereIn('question_id', array_keys($missing))->pluck('question_id')->map(fn ($id) => (int) $id)->all());
        foreach ($missing as $id => $state) {
            $plan[isset($hidden[$id]) ? 'back' : 'gone'][] = ['id' => $id, 'state' => $state, 'changes' => []];
        }

        $extra = array_diff_key($live, $target);
        $answered = $extra === []
            ? []
            : array_flip(QuestionIaudit::whereIn('question_id', array_keys($extra))->has('answers')->pluck('question_id')->map(fn ($id) => (int) $id)->all());
        foreach ($extra as $id => $state) {
            if (! isset($answered[$id])) {
                $plan['removed'][] = ['id' => $id, 'state' => $state, 'changes' => []];
            } elseif ($state['is_active']) {
                $plan['retired'][] = ['id' => $id, 'state' => $state, 'changes' => []];
            } else {
                $plan['keptRetired']++;
            }
        }

        foreach (array_intersect_key($target, $live) as $id => $state) {
            if ($changes = $this->changedFields($live[$id], $state)) {
                $plan['changed'][] = ['id' => $id, 'state' => $state, 'changes' => $this->describe($changes)];
            }
        }

        foreach (['back', 'gone', 'removed', 'retired', 'changed'] as $group) {
            usort($plan[$group], fn ($a, $b) => strnatcasecmp($a['state']['code'], $b['state']['code']));
        }

        return $plan;
    }

    /** The highest version number, 0 before the first version. */
    public function latestNumber(): int
    {
        return (int) QuestionVersionIaudit::max('number');
    }

    /**
     * The number the next change will get. Before the first version it is 2:
     * the first change also writes v1.
     */
    public function nextNumber(?int $latest = null): int
    {
        return max($latest ?? $this->latestNumber(), 1) + 1;
    }

    /** Writes a restore plan to the bank (inside record()'s transaction). */
    private function applyRestorePlan(array $plan): array
    {
        $targets = fn (string $group) => collect($plan[$group])->mapWithKeys(fn ($entry) => [$entry['id'] => $entry['state']])->all();

        if ($back = $targets('back')) {
            foreach (QuestionIaudit::onlyTrashed()->whereIn('question_id', array_keys($back))->get() as $question) {
                $question->fill($this->writable($back[$question->question_id]));
                $question->restore(); // clears deleted_at and saves the filled fields with it
            }
        }

        if ($changed = $targets('changed')) {
            foreach (QuestionIaudit::whereIn('question_id', array_keys($changed))->get() as $question) {
                $question->fill($this->writable($changed[$question->question_id]))->save();
            }
        }

        if ($removed = array_keys($targets('removed'))) {
            QuestionIaudit::whereIn('question_id', $removed)->delete(); // SoftDeletes: hides them
        }

        if ($retired = array_keys($targets('retired'))) {
            QuestionIaudit::whereIn('question_id', $retired)->update(['is_active' => false]);
        }

        return $plan;
    }

    /** A state's FIELDS as column values for QuestionIaudit::fill(). */
    private function writable(array $state): array
    {
        $values = array_intersect_key($state, self::FIELDS);
        $values['is_active'] = (int) $values['is_active']; // an int, so an unchanged 1 isn't dirty

        return $values;
    }

    /**
     * Stores version $number with an item for every question whose state
     * differs between $before and $after. Returns null (and stores nothing)
     * when none differs.
     */
    private function storeVersion(int $number, string $action, string $note, array $before, array $after, array $attributes): ?QuestionVersionIaudit
    {
        $items = [];
        foreach (array_keys($before + $after) as $id) {
            $old = $before[$id] ?? null;
            $new = $after[$id] ?? null;

            if ($old === null || $new === null ? $old !== $new : $this->differs($old, $new)) {
                $items[$id] = [$old, $new];
            }
        }

        if ($items === []) {
            return null;
        }

        $version = QuestionVersionIaudit::create($attributes + [
            'number'         => $number,
            'action'         => $action,
            'note'           => Str::limit($note, self::TEXT_LIMIT),
            'user_id'        => Auth::id(),
            'question_count' => count($after),
            'active_count'   => count(array_filter($after, fn (array $state) => $state['is_active'])),
            'change_count'   => count($items),
        ]);

        // One insert per chunk. insert() skips the model's casts, so the JSON is
        // encoded here; null must stay SQL NULL, not the JSON value null.
        $now = now();
        $json = fn (?array $state) => $state === null ? null : json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        foreach (array_chunk($items, self::INSERT_CHUNK, true) as $chunk) {
            $rows = [];
            foreach ($chunk as $id => [$old, $new]) {
                $rows[] = [
                    'version_id'  => $version->id,
                    'question_id' => $id,
                    'old_values'  => $json($old),
                    'new_values'  => $json($new),
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ];
            }
            QuestionVersionItemIaudit::insert($rows);
        }

        $this->storeTrail($version, $items);

        return $version;
    }

    /**
     * Writes the audit trail for $version from its items (id => [old, new]),
     * in storeVersion()'s transaction. One row per changed question; an import
     * or a restore adds a summary row, written last so a list sorted newest
     * first shows it above its questions. v1 gets one row, not one per question.
     * A change of only code or template gets no row: the trail shows FIELDS.
     */
    private function storeTrail(QuestionVersionIaudit $version, array $items): void
    {
        $row = fn (string $action, string $record, ?string $detail = null, ?array $changes = null) => [
            'user_id'    => $version->user_id,
            'action'     => $action,
            'record'     => Str::limit($record, self::TEXT_LIMIT),
            'version_id' => $version->id,
            'detail'     => $detail,
            'changes'    => $changes === null ? null : json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => $version->created_at,
            'updated_at' => $version->created_at,
        ];

        if ($version->action === 'start') {
            AuditTrailIaudit::insert($row('start', 'Question bank', "{$version->question_count} questions when version history started"));

            return;
        }

        // Highest code first, so newest-first paging lists the questions in code order.
        uksort($items, fn ($a, $b) => strnatcasecmp(($items[$b][1] ?? $items[$b][0])['code'], ($items[$a][1] ?? $items[$a][0])['code']));

        $restore = $version->action === 'restore';
        $rows = [];
        foreach ($items as [$old, $new]) {
            $code = ($new ?? $old)['code'];

            if ($old === null) {
                $rows[] = $row($restore ? 'restored' : 'created', $code, $this->summary($new));
            } elseif ($new === null) {
                $rows[] = $restore
                    ? $row('removed', $code, "Not part of v{$version->restored_from}")
                    : $row('deleted', $code, $this->summary($old));
            } elseif ($changes = $this->changedFields($old, $new)) {
                $action = array_keys($changes) === ['is_active'] ? ($new['is_active'] ? 'reactivated' : 'retired') : 'updated';
                $rows[] = $row($action, $code, null, $this->describe($changes));
            }
        }

        if ($version->action === 'import') {
            $count = array_count_values(array_column($rows, 'action'));
            $rows[] = $row('imported', $version->file_name ?? $version->note,
                ($count['created'] ?? 0) . ' new, ' . ($count['updated'] ?? 0) . ' changed, ' . ($count['retired'] ?? 0) . ' retired');
        } elseif ($restore) {
            $rows[] = $row('restored', "Version v{$version->restored_from}", 'Created as a new version, history is kept');
        }

        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            AuditTrailIaudit::insert($chunk);
        }
    }

    /** A question as the trail describes it when it appears or goes: "Section: wording". */
    private function summary(array $state): string
    {
        return $this->display('department_id', $state['department_id']) . ': ' . $state['question_text'];
    }

    /** Whether two states of one question differ: a versioned field, or its code or template. */
    private function differs(array $old, array $new): bool
    {
        return $this->changedFields($old, $new) !== []
            || ($old['code'] ?? null) !== ($new['code'] ?? null)
            || ($old['template'] ?? null) !== ($new['template'] ?? null);
    }

    /** @return array<int, string> id => name for one id field, loaded once */
    private function names(string $field): array
    {
        [$model, $key] = self::LOOKUPS[$field];

        return $this->names[$field] ??= $model::pluck('name', $key)->all();
    }

    private static function intOrNull(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
