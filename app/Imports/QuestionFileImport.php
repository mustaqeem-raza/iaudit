<?php

namespace App\Imports;

use App\Http\Requests\QuestionRequest;
use App\Models\DepartmentIaudit;
use App\Models\QuestionIaudit;
use App\Services\QuestionReferenceData;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Excel;
use Maatwebsite\Excel\Facades\Excel as ExcelFacade;

/**
 * Imports questions from a CSV or Excel file whose columns the admin has
 * mapped to question fields (Week 2 of the database management module).
 * ExcelImportController runs it in four steps: upload, map, check, save.
 *
 * The fields are exactly the prototype's (IMP_FIELDS): Question ID, Section,
 * Question, Answer options and Priority (critical). Other columns are added
 * only when the client asks for them.
 *
 * It only adds and updates. Nothing is ever retired, hidden or deleted:
 * questions missing from the file, and questions whose row has an error, are
 * left exactly as they are. (The full workbook import, QuestionDataSheetImport,
 * removed every question of the template that wasn't in the file; it is kept
 * in the code but switched off.) Week 3 adds an explicit "retire missing"
 * choice behind a preview.
 *
 * Rows are matched to questions by [template, short_code], the natural key of
 * templated questions; the Question ID column holds the short code. A blank
 * ID creates a new question with the next NEW### code; an unknown ID creates
 * one with that code. A new question has no heading, subheading or category
 * until they are set on the Questions page. The section must already exist,
 * as on the question form. If no column is mapped to Priority, questions keep
 * their current priority.
 *
 * The question workbook is read like any other file: its own columns are
 * matched by WORKBOOK_COLUMNS, and its template, text and criteria rows are
 * left out. It has no Answer options column, which every file needs.
 */
class QuestionFileImport
{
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

    /** @var array<string, QuestionIaudit> "template|code" => question, deleted ones included */
    private array $existing = [];

    /** One instance per run, so ids, codes and places are handed out once. */
    public function __construct(
        private QuestionReferenceData $references = new QuestionReferenceData(),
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
     * Checks every data row against the mapping. Writes nothing.
     *
     * Each row comes back with a status (new, update or error), the messages
     * for an error, and the resolved values save() writes.
     *
     * @param array<int, array<int, mixed>> $dataRows line => cells, from dataRows()
     * @param array<int, string> $columns column index => field key
     * @param string $template the template every row goes into
     * @param ?int $rowTypeColumn the workbook's Criteria column, if the file is the workbook
     * @return array{rows: array<int, array>, counts: array<string, int>}
     */
    public function check(array $dataRows, array $columns, string $template, ?int $rowTypeColumn = null): array
    {
        $this->loadLookups();

        $fieldColumns = array_flip($columns);
        $codeColumn = $fieldColumns['code'];

        // IDs written in the file, so a generated NEW### never repeats one of them.
        $fileCodes = collect($dataRows)->map(fn ($cells) => self::text($cells[$codeColumn] ?? null))->filter()->values()->all();

        $seen = [];
        $results = [];
        foreach ($dataRows as $line => $cells) {
            $results[] = $this->checkRow($line, $cells, $fieldColumns, $template, $fileCodes, $seen, $rowTypeColumn);
        }

        $counts = collect($results)->countBy('status');

        return [
            'rows'   => $results,
            'counts' => [
                'new'    => $counts->get('new', 0),
                'update' => $counts->get('update', 0),
                'error'  => $counts->get('error', 0),
            ],
        ];
    }

    /**
     * Writes every checked row that has no error. The caller wraps this in a
     * transaction. Questions are written row by row, as the form does; the
     * questions to update are loaded in one query.
     *
     * @param array{rows: array<int, array>} $checked from check()
     * @return array{created: int, updated: int}
     */
    public function save(array $checked): array
    {
        $valid = collect($checked['rows'])->where('status', '!=', 'error');
        $existing = QuestionIaudit::whereIn('question_id', $valid->where('status', 'update')->pluck('values.question_id'))
            ->get()
            ->keyBy('question_id');

        $now = now();
        $created = 0;
        $updated = 0;

        foreach ($valid as $row) {
            $values = $row['values'];

            // Priority is null when no column is mapped to it: the current value stays.
            $fields = array_filter(['priority' => $values['priority']], fn ($value) => $value !== null) + [
                'department_id'  => $values['department_id'],
                'question_text'  => $values['question_text'],
                'answer_options' => $values['answer_options'],
                'imported_at'    => $now,
            ];

            if ($row['status'] === 'update') {
                $existing[$values['question_id']]->fill($fields)->save();
                $updated++;
            } else {
                // Heading, subheading and category are not in the file: they are set on the Questions page.
                QuestionIaudit::create($fields + [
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
        }

        return ['created' => $created, 'updated' => $updated];
    }

    /**
     * @param array<string, int> $fieldColumns field key => column index
     * @param string[] $fileCodes
     * @param array<string, true> $seen IDs met so far in the file
     */
    private function checkRow(int $line, array $cells, array $fieldColumns, string $template, array $fileCodes, array &$seen, ?int $rowTypeColumn): array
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
            if (isset($seen[$code])) {
                $errors[] = "Duplicate ID {$code} in this file.";
            }
            $seen[$code] = true;

            $question = $this->existing["{$template}|{$code}"] ?? null;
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

        // Resolved once here, so the ID shown on the Check rows step is the one save() writes.
        if ($generatedCode) {
            $code = $this->references->nextScreenCode($template, $fileCodes);
        }

        return [
            'line'          => $line,
            'code'          => $code,
            'generatedCode' => $generatedCode,
            'section'       => $sectionName,
            'question'      => $questionText,
            'status'        => $errors !== [] ? 'error' : ($isNew ? 'new' : 'update'),
            'retired'       => $question !== null && ! $question->is_active,
            'messages'      => $errors,
            'values'        => [
                'question_id'    => $question?->question_id,
                'template'       => $template,
                'code'           => $code,
                'department_id'  => $departmentId,
                'question_text'  => $questionText,
                'answer_options' => $answerOptions,
                'priority'       => $priority,
            ],
        ];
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
     * checking a row runs none. Section names are matched lower-cased, as the
     * table's case-insensitive collation matches them; where a name repeats,
     * the lowest id wins.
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
            ->get(['question_id', 'template', 'short_code', 'is_active', 'deleted_at'])
            ->keyBy(fn ($question) => $question->template . '|' . $question->short_code)
            ->all();
    }

    /** A cell as trimmed text; a whole-number float such as 12.0 reads as "12". */
    private static function text(mixed $value): string
    {
        return trim((string) $value);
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
