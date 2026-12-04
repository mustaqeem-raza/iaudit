<?php

namespace App\Imports;

use App\Http\Requests\QuestionRequest;
use App\Models\DepartmentIaudit;
use App\Models\QuestionIaudit;
use App\Services\QuestionReferenceData;
use App\Services\QuestionVersionService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Excel;
use Maatwebsite\Excel\Facades\Excel as ExcelFacade;

/**
 * Imports questions from a CSV or Excel file whose columns the admin has
 * mapped to question fields (Weeks 2 and 3 of the database management
 * module). ExcelImportController runs it in four steps: upload, map, dry run,
 * commit.
 *
 * The fields are exactly the prototype's (IMP_FIELDS): Question ID, Section,
 * Question, Answer options and Priority (critical). Other columns are added
 * only when the client asks for them.
 *
 * The dry run (check()) compares every row with the live question and writes
 * nothing. The commit (save()) runs inside QuestionVersionService::record(),
 * so every import is a version that can be restored. It adds and updates;
 * questions missing from the file are kept, unless the admin chose "Replace",
 * which retires them. Nothing is ever deleted, and a row with an error changes
 * nothing. (The full workbook import, QuestionDataSheetImport, is kept in the
 * code but switched off.)
 *
 * Rows are matched to questions by [template, short_code], the natural key of
 * templated questions, ignoring case as the table's unique index does; the
 * Question ID column holds the short code. A blank ID creates a new question
 * with the next NEW### code; an unknown ID creates one with that code. A new
 * question has no heading, subheading or category until they are set on the
 * Questions page. The section must already exist, as on the question form. If
 * no column is mapped to Priority, questions keep their current priority.
 *
 * The question workbook is read like any other file: its own columns are
 * matched by WORKBOOK_COLUMNS, and its template, text and criteria rows are
 * left out. It has no Answer options column, which every file needs.
 */
class QuestionFileImport
{
    /** A dry run row's possible results, in the order the tiles show them. */
    public const STATUSES = ['new', 'changed', 'conflict', 'error', 'missing', 'unchanged'];

    /**
     * The fields a column can be mapped to: the prototype's IMP_FIELDS, with
     * its labels, required flags and synonyms. Synonyms are matched against
     * the column header (lower case, underscores as spaces); see autoMap().
     */
    public const FIELDS = [
        'code'           => ['label' => 'Question ID',         'required' => true,  'synonyms' => ['ref', 'id', 'question id', 'qid', 'code', 'number', 'no']],
        'section'        => ['label' => 'Section',             'required' => true,  'synonyms' => ['section', 'department', 'dept', 'area']],
        'question'       => ['label' => 'Question',            'required' => true,  'synonyms' => ['question wording', 'question', 'wording', 'text', 'description']],
        'answer_options' => ['label' => 'Answer options',      'required' => true,  'synonyms' => ['answer options', 'answer type', 'options', 'type', 'answers']],
        'priority'       => ['label' => 'Priority (critical)', 'required' => false, 'synonyms' => ['critical?', 'critical', 'priority', 'severity']],
    ];

    /** The question workbook's own columns for these fields, by header. */
    public const WORKBOOK_COLUMNS = [
        'code'     => 'Short_Code',
        'section'  => 'Departments',
        'question' => 'QTN',
    ];

    /** The workbook column that holds each row's type, and the types that aren't questions. */
    public const WORKBOOK_ROW_TYPE_COLUMN = 'Criteria';
    public const WORKBOOK_OTHER_ROW_TYPES = ['template', 'text', 'criteria'];

    /** Upload extension => maatwebsite reader. A .txt file is read as CSV. */
    public const READER_TYPES = [
        'csv'  => Excel::CSV,
        'txt'  => Excel::CSV,
        'xlsx' => Excel::XLSX,
        'xls'  => Excel::XLS,
    ];

    /** Spellings accepted for answer options besides the stored keys and labels (the prototype's normType). */
    private const ANSWER_OPTION_ALIASES = [
        'y/n/na' => 'yes_no_na',
        'y/n'    => 'yes_no',
    ];

    /**
     * Spellings accepted for priority besides the stored keys and labels (the
     * prototype's normCrit, for its "Critical?" Y/N column). A blank cell is
     * Standard, as in the prototype.
     */
    private const PRIORITY_ALIASES = [
        'y' => 'critical', 'yes' => 'critical', 'true' => 'critical', '1' => 'critical',
        'n' => 'standard', 'no' => 'standard', 'false' => 'standard', '0' => 'standard', '' => 'standard',
    ];

    /** @var ?array<string, int> lower-cased section name => department_id, loaded once per run */
    private ?array $departments = null;

    /** @var array<string, QuestionIaudit> "template|lower-cased code" => question, deleted ones included */
    private array $existing = [];

    /** One instance per run, so ids, codes and places are handed out once. */
    public function __construct(
        private QuestionReferenceData $references = new QuestionReferenceData(),
        private QuestionVersionService $versions = new QuestionVersionService(),
    ) {
    }

    /**
     * Every row of one sheet, header row first, as raw cell values.
     *
     * The sheet is picked by position, not name: with a name the library loads
     * only that sheet, and a formula pointing at another sheet then reads as
     * #REF!. Formula cells are read as their values.
     *
     * @return array<int, array<int, mixed>>
     */
    public static function read(string $absolutePath, string $readerType, int $sheetIndex): array
    {
        $import = new class ($sheetIndex) implements WithMultipleSheets {
            public function __construct(private int $sheetIndex)
            {
            }

            public function sheets(): array
            {
                return [$this->sheetIndex => new class implements WithCalculatedFormulas {}];
            }
        };

        return ExcelFacade::toArray($import, $absolutePath, null, $readerType)[$sheetIndex] ?? [];
    }

    /** The header row as trimmed text; a byte-order mark on the first header is dropped. */
    public static function headers(array $rows): array
    {
        return array_map(
            fn ($header) => trim(str_replace("\u{FEFF}", '', (string) $header)),
            $rows[0] ?? []
        );
    }

    /**
     * Matches columns to fields by header, as the prototype does: first every
     * exact synonym, then a header that contains a synonym longer than three
     * letters. Exact matches go first so a header can't be taken by a looser
     * match before its own field sees it. Each column is used once. Columns
     * already matched in $columns (the workbook's own) are kept.
     *
     * @param array<int, string> $columns column index => field key, matched already
     * @return array<int, string> column index => field key
     */
    public static function autoMap(array $headers, array $columns = []): array
    {
        $normalized = array_map(fn ($header) => self::normalizeHeader($header), $headers);

        foreach ([true, false] as $exact) {
            foreach (self::FIELDS as $key => $field) {
                if (in_array($key, $columns, true)) {
                    continue;
                }

                foreach ($normalized as $index => $header) {
                    if (isset($columns[$index]) || $header === '') {
                        continue;
                    }

                    $matches = $exact
                        ? in_array($header, $field['synonyms'], true)
                        : collect($field['synonyms'])->contains(fn ($synonym) => strlen($synonym) > 3 && str_contains($header, $synonym));

                    if ($matches) {
                        $columns[$index] = $key;
                        break;
                    }
                }
            }
        }

        ksort($columns);

        return $columns;
    }

    /**
     * The workbook's mapping (its own columns, then any other column matched
     * by name), its row-type column and its template (the Short_Code of its
     * Template row).
     *
     * @return array{columns: array<int, string>, rowTypeColumn: ?int, template: ?string}
     */
    public static function workbookLayout(array $rows): array
    {
        $headers = self::headers($rows);
        $normalized = array_map(fn ($header) => self::normalizeHeader($header), $headers);
        $find = fn (string $name) => array_search(self::normalizeHeader($name), $normalized, true);

        $rowTypeColumn = $find(self::WORKBOOK_ROW_TYPE_COLUMN);
        $rowTypeColumn = $rowTypeColumn === false ? null : $rowTypeColumn;

        $columns = [];
        foreach (self::WORKBOOK_COLUMNS as $field => $header) {
            if (($index = $find($header)) !== false) {
                $columns[$index] = $field;
            }
        }

        // The row-type column is never a field; keep it out of the name matching.
        $others = $rowTypeColumn === null ? $headers : array_replace($headers, [$rowTypeColumn => '']);
        $columns = self::autoMap($others, $columns);

        $codeColumn = array_search('code', $columns, true);
        $template = null;
        foreach (array_slice($rows, 1) as $cells) {
            if ($rowTypeColumn !== null && self::rowType($cells, $rowTypeColumn) === 'template') {
                $template = $codeColumn === false ? null : self::text($cells[$codeColumn] ?? null);
                break;
            }
        }

        return ['columns' => $columns, 'rowTypeColumn' => $rowTypeColumn, 'template' => $template ?: null];
    }

    /**
     * The data rows (keyed by their line in the file), without blank rows and,
     * for the workbook, without its template, text and criteria rows.
     *
     * @return array{rows: array<int, array<int, mixed>>, blank: int, leftOut: int}
     */
    public static function dataRows(array $rows, ?int $rowTypeColumn): array
    {
        $data = [];
        $blank = 0;
        $leftOut = 0;

        foreach (array_slice($rows, 1, null, true) as $index => $cells) {
            if (collect($cells)->every(fn ($value) => self::text($value) === '')) {
                $blank++;
            } elseif ($rowTypeColumn !== null && in_array(self::rowType($cells, $rowTypeColumn), self::WORKBOOK_OTHER_ROW_TYPES, true)) {
                $leftOut++;
            } else {
                $data[$index + 1] = $cells;
            }
        }

        return ['rows' => $data, 'blank' => $blank, 'leftOut' => $leftOut];
    }

    /**
     * Labels of the required fields that no column is mapped to.
     *
     * @param array<int, string> $columns column index => field key
     * @return string[]
     */
    public static function missingFields(array $columns): array
    {
        return collect(self::FIELDS)
            ->filter(fn ($field, $key) => $field['required'] && ! in_array($key, $columns, true))
            ->pluck('label')
            ->values()
            ->all();
    }

    /**
     * Labels of the fields mapped to more than one column.
     *
     * @param array<int, string> $columns column index => field key
     * @return string[]
     */
    public static function duplicateFields(array $columns): array
    {
        return collect($columns)
            ->countBy()
            ->filter(fn ($count) => $count > 1)
            ->keys()
            ->map(fn ($key) => self::FIELDS[$key]['label'])
            ->values()
            ->all();
    }

    /**
     * The dry run: checks every data row against the mapping and compares it
     * with the live question. Writes nothing.
     *
     * Each file row comes back with a status:
     * - error: skipped; its messages say why.
     * - new: creates a question.
     * - changed: edits an existing question; changes lists each field, live → file.
     * - conflict: a field the file edits was changed in the panel too, since the
     *   version the file was exported from. The admin chooses which to keep.
     * - unchanged: nothing to write.
     * Then come the missing rows: active questions of the template that no file
     * row names (rows with errors count as naming theirs). Only "Replace"
     * retires them, except those added after the base version.
     *
     * $base is the bank at the version the file was exported from
     * (QuestionVersionService::stateAtNumber()). With it, a field counts as
     * edited only where the file differs from that version: a value the admin
     * didn't touch never undoes a newer change made in the panel (keptNewer
     * lists those fields). Without it, every difference from the live question
     * counts as an edit, and nothing can be flagged as a conflict.
     *
     * @param array<int, array<int, mixed>> $dataRows line => cells, from dataRows()
     * @param array<int, string> $columns column index => field key
     * @param string $template the template every row goes into
     * @param ?int $rowTypeColumn the workbook's Criteria column, if the file is the workbook
     * @param ?array<int, array> $base question_id => state at the base version; null when unknown
     * @return array{rows: array<int, array>, counts: array<string, int>}
     */
    public function check(array $dataRows, array $columns, string $template, ?int $rowTypeColumn = null, ?array $base = null): array
    {
        $this->loadLookups();

        $fieldColumns = array_flip($columns);
        $codeColumn = $fieldColumns['code'];

        // IDs written in the file, so a generated NEW### never repeats one of them.
        $fileCodes = collect($dataRows)->map(fn ($cells) => self::text($cells[$codeColumn] ?? null))->filter()->values()->all();

        $seen = [];
        $results = [];
        foreach ($dataRows as $line => $cells) {
            $results[] = $this->checkRow($line, $cells, $fieldColumns, $template, $fileCodes, $seen, $rowTypeColumn, $base);
        }

        array_push($results, ...$this->missingRows($template, $seen, $base));

        $counts = collect($results)->countBy('status');

        return [
            'rows'   => $results,
            'counts' => collect(self::STATUSES)->mapWithKeys(fn ($status) => [$status => $counts->get($status, 0)])->all(),
        ];
    }

    /**
     * Commits a dry run. Run it inside QuestionVersionService::record(), which
     * makes it one transaction and one version. It writes new rows, changed
     * rows, the conflict rows set to "Use file" (the others keep the current
     * value) and, in "replace" mode, retires the missing questions that existed
     * at the base version. Unchanged rows and rows with errors are not touched.
     * Questions are written row by row, as the form does; the questions to
     * update are loaded in one query, and the retirements are one update.
     *
     * @param array{rows: array<int, array>} $checked from check()
     * @param string $mode "merge" keeps missing questions, "replace" retires them
     * @param int[] $useFile lines of the conflict rows to take from the file
     * @return array{created: int, updated: int, retired: int, conflictsKept: int}
     */
    public function save(array $checked, string $mode, array $useFile): array
    {
        $rows = collect($checked['rows']);
        $conflicts = $rows->where('status', 'conflict');
        $useFileRows = $conflicts->filter(fn ($row) => in_array($row['line'], $useFile, true));
        $updates = $rows->where('status', 'changed')->merge($useFileRows);

        $existing = QuestionIaudit::whereIn('question_id', $updates->pluck('values.question_id'))
            ->get()
            ->keyBy('question_id');

        $now = now();

        // Only the fields the file edits; everything else stays as it is.
        foreach ($updates as $row) {
            $existing[$row['values']['question_id']]->fill($row['values']['fields'] + ['imported_at' => $now])->save();
        }

        $created = 0;
        foreach ($rows->where('status', 'new') as $row) {
            $values = $row['values'];

            // Heading, subheading and category are not in the file: they are set on the Questions page.
            // Priority is null when no column is mapped to it: a new question is Standard.
            QuestionIaudit::create(array_filter($values['fields'], fn ($value) => $value !== null) + [
                'imported_at' => $now,
                'question_id' => $this->references->nextQuestionId(),
                'template'    => $values['template'],
                'short_code'  => $values['code'],
                'row_type'    => 'question',
                'ordinal'     => $this->references->nextOrdinal($values['template']),
                'is_active'   => true,
                'priority'    => array_key_first(QuestionIaudit::PRIORITIES),
            ]);
            $created++;
        }

        $retire = $mode === 'replace'
            ? $rows->where('status', 'missing')->where('addedSinceBase', false)->pluck('values.question_id')->all()
            : [];
        if ($retire !== []) {
            QuestionIaudit::whereIn('question_id', $retire)->update(['is_active' => false]);
        }

        return [
            'created'       => $created,
            'updated'       => $updates->count(),
            'retired'       => count($retire),
            'conflictsKept' => $conflicts->count() - $useFileRows->count(),
        ];
    }

    /**
     * @param array<string, int> $fieldColumns field key => column index
     * @param string[] $fileCodes
     * @param array<string, true> $seen lower-cased IDs met so far in the file
     * @param ?array<int, array> $base the bank at the file's version, see check()
     */
    private function checkRow(int $line, array $cells, array $fieldColumns, string $template, array $fileCodes, array &$seen, ?int $rowTypeColumn, ?array $base): array
    {
        // null: the field isn't mapped. '': the cell is blank.
        $value = fn (string $field) => isset($fieldColumns[$field]) ? self::text($cells[$fieldColumns[$field]] ?? null) : null;

        $errors = [];

        // dataRows() already left out the workbook's template, text and criteria rows.
        if ($rowTypeColumn !== null && ($rowType = self::text($cells[$rowTypeColumn] ?? null)) !== '') {
            $errors[] = "Unrecognised row type \"{$rowType}\" in the " . self::WORKBOOK_ROW_TYPE_COLUMN . ' column.';
        }

        $code = $value('code');
        $question = null;
        if (str_starts_with($code, '#')) {
            $errors[] = "ID {$code} belongs to an older question without a code. Change it on the Questions page.";
        } elseif (mb_strlen($code) > 191) {
            $errors[] = 'ID is longer than 191 characters.';
        } elseif ($code !== '') {
            // Matched ignoring case, as the (template, short_code) unique index does.
            $key = mb_strtolower($code);
            if (isset($seen[$key])) {
                $errors[] = "Duplicate ID {$code} in this file.";
            }
            $seen[$key] = true;

            $question = $this->existing["{$template}|{$key}"] ?? null;
            if ($question?->trashed()) {
                $errors[] = "ID {$code} belongs to a deleted question.";
            }
        }

        $sectionName = $value('section');
        $departmentId = $sectionName === '' ? null : ($this->departments[mb_strtolower($sectionName)] ?? null);
        if ($sectionName === '') {
            $errors[] = 'Section is empty.';
        } elseif ($departmentId === null) {
            $errors[] = "Unknown section \"{$sectionName}\".";
        }

        // The question form's own rules for the wording.
        $questionText = $value('question');
        $validator = Validator::make(
            ['question_text' => $questionText],
            Arr::only(QuestionRequest::contentRules(), ['question_text']),
            [
                'required' => ':Attribute is empty.',
                'min'      => ['string' => ':Attribute must be at least :min characters.'],
                'max'      => ['string' => ':Attribute must be at most :max characters.'],
            ],
            (new QuestionRequest())->attributes()
        );
        array_push($errors, ...$validator->errors()->all());

        $answerOptions = $this->answerOption($value('answer_options') ?? '', $errors);
        $priority = $this->priority($value('priority'), $errors);

        $isNew = $question === null;
        $generatedCode = $isNew && $code === '' && $errors === [];

        // Resolved once here, so the ID shown on the Dry run step is the one save() writes.
        if ($generatedCode) {
            $code = $this->references->nextScreenCode($template, $fileCodes);
        }

        // The file's values as the version history stores them. Priority is
        // null when no column is mapped to it: the current value stays.
        $fileValues = [
            'department_id'  => $departmentId === null ? null : (int) $departmentId,
            'question_text'  => QuestionVersionService::normalizeText($questionText),
            'answer_options' => $answerOptions,
            'priority'       => $priority,
        ];

        $comparison = $errors === [] && ! $isNew
            ? $this->compare($question, $fileValues, $base)
            : ['status' => $errors !== [] ? 'error' : 'new', 'fields' => $fileValues, 'changes' => [], 'keptNewer' => []];

        return [
            'line'           => $line,
            'code'           => $question?->short_code ?? $code,
            'generatedCode'  => $generatedCode,
            'section'        => $sectionName,
            'question'       => $questionText,
            'status'         => $comparison['status'],
            'retired'        => $question !== null && ! $question->is_active,
            'addedSinceBase' => false,
            'messages'       => $errors,
            'changes'        => $comparison['changes'],
            'keptNewer'      => $comparison['keptNewer'],
            'values'         => [
                'question_id' => $question === null ? null : (int) $question->question_id,
                'template'    => $template,
                'code'        => $code,
                'fields'      => $comparison['fields'],
            ],
        ];
    }

    /**
     * Compares a valid row with its live question, and with the question at
     * the base version when that is known (see check()). The row's fields are
     * the ones the file edits whose value differs from the live one.
     *
     * @param array<string, mixed> $file the row's values, as in the version history
     * @param ?array<int, array> $base
     * @return array{status: string, fields: array<string, mixed>, changes: array, keptNewer: string[]}
     */
    private function compare(QuestionIaudit $question, array $file, ?array $base): array
    {
        $live = $this->versions->stateOf($question);
        $atBase = $base === null ? null : ($base[(int) $question->question_id] ?? null);

        $fields = [];
        $changes = [];
        $keptNewer = [];
        $conflict = false;

        foreach ($file as $field => $value) {
            if ($value === null) {
                continue;
            }

            // Unknown base: every difference is an edit. A question added after
            // the base wasn't in the exported file, so the file's values for it
            // are all edits.
            $edited = $atBase === null ? $value !== $live[$field] : $value !== ($atBase[$field] ?? null);

            if (! $edited) {
                if ($value !== $live[$field]) {
                    $keptNewer[] = QuestionVersionService::FIELDS[$field];
                }

                continue;
            }

            if ($value === $live[$field]) {
                continue;
            }

            $fields[$field] = $value;
            $changes[$field] = [$live[$field], $value];

            // Edited in the file and changed in the panel since the base: the admin decides.
            if ($base !== null && ($atBase === null || $live[$field] !== ($atBase[$field] ?? null))) {
                $conflict = true;
            }
        }

        return [
            'status'    => $fields === [] ? 'unchanged' : ($conflict ? 'conflict' : 'changed'),
            'fields'    => $fields,
            'changes'   => $this->versions->describe($changes),
            'keptNewer' => $keptNewer,
        ];
    }

    /**
     * Active questions of the template that no file row names: the dry run's
     * "Not in file" rows. addedSinceBase marks those that weren't in the bank
     * at the base version: the file never had them, so "Replace" keeps them.
     *
     * @param array<string, true> $named lower-cased IDs the file names
     * @param ?array<int, array> $base
     * @return array<int, array>
     */
    private function missingRows(string $template, array $named, ?array $base): array
    {
        $rows = [];

        foreach ($this->existing as $question) {
            if ($question->template !== $template
                || $question->trashed()
                || ! $question->is_active
                || ! in_array($question->row_type, [null, 'question'], true)
                || isset($named[mb_strtolower((string) $question->short_code)])) {
                continue;
            }

            $rows[] = [
                'line'           => null,
                'code'           => $question->displayCode(),
                'generatedCode'  => false,
                'section'        => $this->versions->display('department_id', $question->department_id === null ? null : (int) $question->department_id),
                'question'       => $question->question_text,
                'status'         => 'missing',
                'retired'        => false,
                'addedSinceBase' => $base !== null && ! isset($base[(int) $question->question_id]),
                'messages'       => [],
                'changes'        => [],
                'keptNewer'      => [],
                'values'         => ['question_id' => (int) $question->question_id],
                'ordinal'        => (int) $question->ordinal,
            ];
        }

        usort($rows, fn ($a, $b) => $a['ordinal'] <=> $b['ordinal'] ?: strnatcasecmp($a['code'], $b['code']));

        return $rows;
    }

    /** The stored answer-options key; the column is required, so a blank cell is an error. */
    private function answerOption(string $cell, array &$errors): ?string
    {
        if ($cell === '') {
            $errors[] = 'Answer options is empty.';

            return null;
        }

        $normalize = fn (string $text) => str_replace(['n/a', '_'], ['na', '/'], preg_replace('/[\s.]+/', '', mb_strtolower($text)));
        $accepted = self::ANSWER_OPTION_ALIASES;
        foreach (QuestionIaudit::ANSWER_OPTIONS as $key => $label) {
            $accepted[$normalize($key)] = $key;
            $accepted[$normalize($label)] = $key;
        }

        $key = $accepted[$normalize($cell)] ?? null;
        if ($key === null) {
            $errors[] = "Answer options \"{$cell}\" not recognised. Use " . implode(' or ', QuestionIaudit::ANSWER_OPTIONS) . '.';
        }

        return $key;
    }

    /** The stored priority key, or null when no column is mapped to it (the current value stays). */
    private function priority(?string $cell, array &$errors): ?string
    {
        if ($cell === null) {
            return null;
        }

        $accepted = self::PRIORITY_ALIASES;
        foreach (QuestionIaudit::PRIORITIES as $key => $label) {
            $accepted[$key] = $key;
            $accepted[mb_strtolower($label)] = $key;
        }

        $key = $accepted[mb_strtolower($cell)] ?? null;
        if ($key === null) {
            $errors[] = "Priority \"{$cell}\" should be Y or N.";
        }

        return $key;
    }

    /**
     * Sections and the existing templated questions, each in one query, so
     * checking a row runs none. Section names and codes are matched
     * lower-cased, as the tables' case-insensitive collation matches them;
     * where a name repeats, the lowest id wins. The questions are loaded with
     * every versioned field, for the dry run's before and after values.
     */
    private function loadLookups(): void
    {
        if ($this->departments !== null) {
            return;
        }

        $this->departments = DepartmentIaudit::get(['department_id', 'name'])
            ->sortByDesc('department_id')
            ->mapWithKeys(fn ($department) => [mb_strtolower($department->name) => $department->department_id])
            ->all();

        $this->existing = QuestionIaudit::withTrashed()
            ->whereNotNull('template')
            ->get([
                'question_id', 'template', 'short_code', 'row_type', 'ordinal', 'department_id', 'heading_id', 'subheading_id',
                'category_id', 'question_text', 'answer_options', 'priority', 'is_active', 'deleted_at',
            ])
            ->keyBy(fn ($question) => $question->template . '|' . mb_strtolower((string) $question->short_code))
            ->all();
    }

    /**
     * A cell as trimmed text, trimmed as the question form trims its input
     * (TrimStrings), so a no-break space doesn't make a row look changed. A
     * whole-number float such as 12.0 reads as "12".
     */
    private static function text(mixed $value): string
    {
        return Str::trim((string) $value);
    }

    /** A workbook row's type: the Criteria cell, lower-cased. Blank means a question. */
    private static function rowType(array $cells, int $rowTypeColumn): string
    {
        return mb_strtolower(self::text($cells[$rowTypeColumn] ?? null));
    }

    /** A header as autoMap() compares it: lower case, underscores and runs of spaces as one space. */
    private static function normalizeHeader(?string $header): string
    {
        return trim(preg_replace('/[\s_]+/', ' ', mb_strtolower(str_replace("\u{FEFF}", '', (string) $header))));
    }
}
