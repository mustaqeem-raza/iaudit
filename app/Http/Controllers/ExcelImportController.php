<?php

namespace App\Http\Controllers;

use App\Exports\QuestionExport;
use App\Imports\QuestionFileImport;
use App\Models\QuestionIaudit;
use App\Services\QuestionVersionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;
use UnexpectedValueException;

/**
 * The Import & export page (Weeks 2 and 3 of the database management module),
 * in the prototype's steps: upload a file, map its columns, review a dry run
 * of every change, and commit it as one version. QuestionFileImport does the
 * matching, comparing and writing; QuestionVersionService keeps the commit as
 * a version that can be restored on /versions.
 *
 * Each step is its own GET page, so the panel needs no script. Between steps
 * the session holds the stored file's path, the mapping, the version the file
 * was exported from and the conflicts the admin set to "Use file", never the
 * rows: the file is read again on each step (the session lives in the shared
 * database). "Merge" or "Replace" is a query parameter, like the row filter.
 *
 * The dry run is drawn against the live bank at one version, which the commit
 * form sends back: if the bank changed in between, the commit is refused, so
 * what is committed is always what was reviewed.
 */
class ExcelImportController extends Controller
{
    /** Session key for the import in progress. */
    private const SESSION_KEY = 'questionImport';

    /** Upload limit in kilobytes (10 MB). */
    private const MAX_KILOBYTES = 10240;

    /** Rows per page on the Dry run step, as on every listing. */
    private const PER_PAGE = 15;

    /** Skipped rows listed on the Committed step; the rest are only counted. */
    private const SKIPPED_SHOWN = 100;

    /**
     * The Dry run tiles, as in the prototype: filter => label. "changes" is
     * every row except the unchanged ones; the others are a row status.
     */
    private const FILTERS = [
        'changes'   => 'All changes',
        'new'       => 'New',
        'changed'   => 'Changed',
        'conflict'  => 'Conflicts',
        'error'     => 'Errors',
        'missing'   => 'Not in file',
        'unchanged' => 'Unchanged',
    ];

    /** What happens to questions missing from the file: mode => label. The first is the default. */
    private const MODES = [
        'merge'   => 'Merge: keep missing',
        'replace' => 'Replace: retire missing',
    ];

    /** The row that marks the question workbook's sheet — not its tab name, not the filename. */
    private const MARKER_TITLE = 'Audit Report';

    /** Step 1, or step 4 right after an import. */
    public function showImportForm(): View
    {
        $result = session('importResult');

        return $this->page($result ? 4 : 1, ['result' => $result]);
    }

    /** Stores the upload, picks the sheet, matches the columns, then goes to step 2. */
    public function import(Request $request): RedirectResponse
    {
        $extensions = implode(',', array_keys(QuestionFileImport::READER_TYPES));

        $request->validate([
            'file' => ['required', 'file', 'max:' . self::MAX_KILOBYTES, 'extensions:' . $extensions, 'mimes:' . $extensions],
        ]);

        $file = $request->file('file');
        $readerType = QuestionFileImport::READER_TYPES[strtolower($file->getClientOriginalExtension())];

        // Kept on the private 'local' disk as a record of what was uploaded;
        // timestamped so uploads never collide.
        $storedPath = $file->storeAs(
            'question-imports',
            now()->format('Ymd_His') . '_' . $file->getClientOriginalName(),
            'local'
        );

        try {
            $sheet = $this->chooseSheet(Storage::disk('local')->path($storedPath), $readerType);
            $rows = QuestionFileImport::read(Storage::disk('local')->path($storedPath), $readerType, $sheet['index']);
        } catch (Throwable $e) {
            // The extension rules only look at the file's name and type; a
            // corrupted file still gets here and fails to load.
            Log::error('Question import: could not read uploaded file', ['file' => $storedPath, 'exception' => $e]);

            return back()->with('error', 'This file could not be read. It may be damaged, or not a real CSV or Excel file.');
        }

        if ($sheet['workbook']) {
            $layout = QuestionFileImport::workbookLayout($rows);
            $columns = $layout['columns'];
            $rowTypeColumn = $layout['rowTypeColumn'];
            $template = $layout['template'];
        } else {
            $columns = QuestionFileImport::autoMap(QuestionFileImport::headers($rows));
            $rowTypeColumn = null;
            $template = null;
        }

        if (QuestionFileImport::dataRows($rows, $rowTypeColumn)['rows'] === []) {
            return back()->with('error', 'That file has no data rows.');
        }

        $templates = QuestionIaudit::templateCodes();

        // An export names the version it holds; a number that doesn't exist is ignored.
        $baseVersion = QuestionExport::versionInFileName($file->getClientOriginalName());
        if ($baseVersion !== null && ($baseVersion < 1 || $baseVersion > $this->highestBase())) {
            $baseVersion = null;
        }

        session([self::SESSION_KEY => [
            'path'          => $storedPath,
            'name'          => $file->getClientOriginalName(),
            'readerType'    => $readerType,
            'sheet'         => $sheet['index'],
            'sheetName'     => $sheet['name'],
            'workbook'      => $sheet['workbook'],
            'rowTypeColumn' => $rowTypeColumn,
            'template'      => $templates->contains($template) ? $template : $templates->first(),
            'columns'       => $columns,
            'baseVersion'   => $baseVersion,
            'useFile'       => [],
        ]]);

        return redirect()->route('questions.import.map');
    }

    /** Step 2: each column in the file, its first value, and the field it maps to. */
    public function showMapping(): View|RedirectResponse
    {
        if (! $state = session(self::SESSION_KEY)) {
            return $this->startAgain('Upload a file first.');
        }

        if (! $rows = $this->readRows($state)) {
            return $this->startAgain('The uploaded file could not be read again. Please upload it once more.');
        }

        $data = QuestionFileImport::dataRows($rows, $state['rowTypeColumn']);

        return $this->page(2, [
            'state'       => $state,
            'rowCount'    => count($data['rows']),
            'fileColumns' => $this->fileColumns($rows, $data['rows']),
            'fields'      => QuestionFileImport::FIELDS,
            'templates'   => QuestionIaudit::templateCodes(),
            'missing'     => QuestionFileImport::missingFields($state['columns']),
            'highestBase' => $this->highestBase(),
        ]);
    }

    /** Saves the mapping; it must cover every required field once before the dry run. */
    public function storeMapping(Request $request): RedirectResponse
    {
        if (! $state = session(self::SESSION_KEY)) {
            return $this->startAgain('Upload a file first.');
        }

        $validated = $request->validate([
            'columns'      => ['array'],
            'columns.*'    => ['nullable', Rule::in(array_keys(QuestionFileImport::FIELDS))],
            'template'     => ['required', Rule::in(QuestionIaudit::templateCodes()->all())],
            'base_version' => ['nullable', 'integer', 'min:1', 'max:' . $this->highestBase()],
        ]);

        // Kept even when incomplete, so the mapping page shows the choices just made.
        // A new mapping is a new dry run: conflict choices start again.
        $state['columns'] = array_filter($validated['columns'] ?? [], fn ($field) => $field !== null && $field !== '');
        $state['template'] = $validated['template'];
        $state['baseVersion'] = isset($validated['base_version']) ? (int) $validated['base_version'] : null;
        $state['useFile'] = [];
        session([self::SESSION_KEY => $state]);

        return $this->unusableMapping($state['columns']) ?? redirect()->route('questions.import.check');
    }

    /** Step 3, the dry run: every row's result, with before and after values. Nothing is written. */
    public function showCheck(Request $request): View|RedirectResponse
    {
        if (! $state = session(self::SESSION_KEY)) {
            return $this->startAgain('Upload a file first.');
        }

        if ($redirect = $this->unusableMapping($state['columns'])) {
            return $redirect;
        }

        if (! $rows = $this->readRows($state)) {
            return $this->startAgain('The uploaded file could not be read again. Please upload it once more.');
        }

        $versions = app(QuestionVersionService::class);

        // Read before the dry run: the commit form sends it back, and the commit is
        // refused if the bank has moved on since.
        $checkedVersion = $versions->latestNumber();

        $data = QuestionFileImport::dataRows($rows, $state['rowTypeColumn']);
        $checked = $this->runCheck(new QuestionFileImport(), $state, $data, $versions);

        $mode = $this->mode($request->query('mode'));
        $show = array_key_exists((string) $request->query('show'), self::FILTERS) ? $request->query('show') : 'changes';
        $shown = collect($checked['rows'])
            ->when($show === 'changes', fn ($rows) => $rows->where('status', '!=', 'unchanged'))
            ->when($show !== 'changes', fn ($rows) => $rows->where('status', $show))
            ->values();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $pageRows = $shown->forPage($page, self::PER_PAGE)->values();

        // The version each conflict on this page was last changed in, so the row can name it
        // ("Changed in v7 after this file was exported from v4"). One query, only when needed.
        $conflictIds = $pageRows->where('status', 'conflict')->pluck('values.question_id')->all();
        $lastChanged = $conflictIds === [] ? [] : QuestionIaudit::withTrashed()
            ->whereIn('question_id', $conflictIds)
            ->withMax('versions', 'number')
            ->pluck('versions_max_number', 'question_id')
            ->all();

        // Columns left unmapped, so the admin sees what this import won't change.
        // The workbook's Criteria column is only used to leave rows out.
        $ignoredColumns = collect($this->fileColumns($rows, $data['rows']))
            ->except(array_keys($state['columns']))
            ->except($state['rowTypeColumn'] ?? [])
            ->pluck('header');

        $counts = $checked['counts'];
        $useFile = $this->useFileLines($checked, $state);
        $retiring = $mode === 'replace'
            ? collect($checked['rows'])->where('status', 'missing')->where('addedSinceBase', false)->count()
            : 0;

        return $this->page(3, [
            'state'          => $state,
            'rows'           => new LengthAwarePaginator(
                $pageRows,
                $shown->count(),
                self::PER_PAGE,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            ),
            'show'           => $show,
            'filters'        => self::FILTERS,
            'mode'           => $mode,
            'modes'          => self::MODES,
            'counts'         => ['changes' => count($checked['rows']) - $counts['unchanged']] + $counts,
            'useFile'        => $useFile,
            'lastChanged'    => $lastChanged,
            'retiring'       => $retiring,
            'commitCount'    => $counts['new'] + $counts['changed'] + count($useFile) + $retiring,
            'checkedVersion' => $checkedVersion,
            'nextVersion'    => $versions->nextNumber($checkedVersion),
            'leftOut'        => $data['leftOut'],
            'ignoredColumns' => $ignoredColumns,
        ]);
    }

    /**
     * Sets a conflict row to "Use file" or "Keep current" (the default), or all
     * of them at once when no line is given. Back to the same dry run page.
     */
    public function resolve(Request $request): RedirectResponse
    {
        if (! $state = session(self::SESSION_KEY)) {
            return $this->startAgain('Upload a file first.');
        }

        $validated = $request->validate([
            'line' => ['nullable', 'integer', 'min:1'],
            'use'  => ['required', Rule::in(['file', 'current'])],
        ]);

        if (isset($validated['line'])) {
            $line = (int) $validated['line'];
            $lines = array_values(array_diff($state['useFile'] ?? [], [$line]));
            if ($validated['use'] === 'file') {
                $lines[] = $line;
            }
        } elseif ($validated['use'] === 'file') {
            if (! $rows = $this->readRows($state)) {
                return $this->startAgain('The uploaded file could not be read again. Please upload it once more.');
            }

            $checked = $this->runCheck(
                new QuestionFileImport(),
                $state,
                QuestionFileImport::dataRows($rows, $state['rowTypeColumn']),
                app(QuestionVersionService::class)
            );
            $lines = collect($checked['rows'])->where('status', 'conflict')->pluck('line')->all();
        } else {
            $lines = [];
        }

        $state['useFile'] = $lines;
        session([self::SESSION_KEY => $state]);

        return back();
    }

    /**
     * Commits the dry run as one version, then shows step 4. The rows are
     * checked again under the version lock; the version the dry run was drawn
     * at must still be the latest, or nothing is written.
     */
    public function save(Request $request): RedirectResponse
    {
        if (! $state = session(self::SESSION_KEY)) {
            return $this->startAgain('Upload a file first.');
        }

        if ($redirect = $this->unusableMapping($state['columns'])) {
            return $redirect;
        }

        $validated = $request->validate([
            'checked_version' => ['required', 'integer', 'min:0'],
            'mode'            => ['required', Rule::in(array_keys(self::MODES))],
        ]);
        $mode = $validated['mode'];

        if (! $rows = $this->readRows($state)) {
            return $this->startAgain('The uploaded file could not be read again. Please upload it once more.');
        }

        $data = QuestionFileImport::dataRows($rows, $state['rowTypeColumn']);
        $versions = app(QuestionVersionService::class);
        $import = new QuestionFileImport();

        try {
            [$outcome, $version] = $versions->record(
                'import',
                'Import of ' . $state['name'],
                function () use ($import, $state, $data, $versions, $mode) {
                    $checked = $this->runCheck($import, $state, $data, $versions);

                    return [
                        'checked' => $checked,
                        'saved'   => $import->save($checked, $mode, $this->useFileLines($checked, $state)),
                    ];
                },
                ['file_name' => Str::limit($state['name'], QuestionVersionService::TEXT_LIMIT)],
                (int) $validated['checked_version']
            );
        } catch (UnexpectedValueException $e) {
            return redirect()->route('questions.import.check', ['mode' => $mode])->with('error',
                "The question bank changed after this dry run (it is now at v{$versions->latestNumber()}). Check the rows again, then commit.");
        } catch (Throwable $e) {
            Log::error('Question import failed', ['file' => $state['path'], 'exception' => $e]);

            return redirect()->route('questions.import.check', ['mode' => $mode])
                ->with('error', 'The import could not be saved, so nothing was changed. Please try again.');
        }

        if ($version === null) {
            return redirect()->route('questions.import.check', ['mode' => $mode])
                ->with('error', 'Nothing to commit: no row changes the question bank. Fix the errors in the file and upload it again.');
        }

        session()->forget(self::SESSION_KEY);

        $saved = $outcome['saved'];
        $skipped = collect($outcome['checked']['rows'])->where('status', 'error');

        Log::info('Question import completed', [
            'file'           => $state['path'],
            'version'        => $version->number,
            'created'        => $saved['created'],
            'updated'        => $saved['updated'],
            'retired'        => $saved['retired'],
            'conflicts_kept' => $saved['conflictsKept'],
            'skipped'        => $skipped->count(),
            'left_out'       => $data['leftOut'],
        ]);

        return redirect()->route('questions.import.show')->with('importResult', [
            'file'          => $state['name'],
            'version'       => $version->number,
            'versionId'     => $version->id,
            'created'       => $saved['created'],
            'updated'       => $saved['updated'],
            'retired'       => $saved['retired'],
            'conflictsKept' => $saved['conflictsKept'],
            'skippedCount'  => $skipped->count(),
            'skipped'       => $skipped->take(self::SKIPPED_SHOWN)
                ->map(fn ($row) => ['line' => $row['line'], 'code' => $row['code'], 'messages' => $row['messages']])
                ->values()
                ->all(),
        ]);
    }

    /** The import page at one step; every step also shows the Export card. */
    private function page(int $step, array $data): View
    {
        return view('questions-import', $data + [
            'step'    => $step,
            'formats' => QuestionExport::FORMATS,
        ]);
    }

    private function startAgain(string $message): RedirectResponse
    {
        return redirect()->route('questions.import.show')->with('error', $message);
    }

    /** The dry run of the stored file, compared with the bank at the file's version when it is known. */
    private function runCheck(QuestionFileImport $import, array $state, array $data, QuestionVersionService $versions): array
    {
        $base = $state['baseVersion'] === null ? null : $versions->stateAtNumber($state['baseVersion']);

        return $import->check($data['rows'], $state['columns'], $state['template'], $state['rowTypeColumn'], $base);
    }

    /** The conflict rows of this dry run that the admin set to "Use file". */
    private function useFileLines(array $checked, array $state): array
    {
        $conflicts = collect($checked['rows'])->where('status', 'conflict')->pluck('line')->all();

        return array_values(array_intersect($state['useFile'] ?? [], $conflicts));
    }

    /** A mode from the query string, or the default one. */
    private function mode(mixed $value): string
    {
        return array_key_exists((string) $value, self::MODES) ? (string) $value : array_key_first(self::MODES);
    }

    /**
     * The highest version a file can be based on. Before the first version it
     * is 1: an export made then is named v1, the state the first change records.
     */
    private function highestBase(): int
    {
        return max(app(QuestionVersionService::class)->latestNumber(), 1);
    }

    /** The stored file's rows, or null if it can no longer be read. */
    private function readRows(array $state): ?array
    {
        try {
            return QuestionFileImport::read(Storage::disk('local')->path($state['path']), $state['readerType'], $state['sheet']) ?: null;
        } catch (Throwable $e) {
            Log::error('Question import: could not read stored file', ['file' => $state['path'], 'exception' => $e]);

            return null;
        }
    }

    /**
     * Back to step 2 while the mapping can't be used, or null when it covers
     * every required field once. Step 2 lists missing fields itself ("Still
     * needed"), so only a field chosen twice needs a message.
     */
    private function unusableMapping(array $columns): ?RedirectResponse
    {
        if ($duplicates = QuestionFileImport::duplicateFields($columns)) {
            return redirect()->route('questions.import.map')
                ->with('error', 'Each field can be chosen for one column only: ' . implode(', ', $duplicates) . '.');
        }

        return QuestionFileImport::missingFields($columns) ? redirect()->route('questions.import.map') : null;
    }

    /**
     * The file's columns with their header (or "Column C" when it has none)
     * and first non-blank value. A column with neither is left out: it is
     * spreadsheet formatting, not data.
     *
     * @return array<int, array{header: string, first: string}>
     */
    private function fileColumns(array $rows, array $dataRows): array
    {
        $columns = [];

        foreach (QuestionFileImport::headers($rows) as $index => $header) {
            $first = '';
            foreach ($dataRows as $cells) {
                if (($first = trim((string) ($cells[$index] ?? ''))) !== '') {
                    break;
                }
            }

            if ($header !== '' || $first !== '') {
                $columns[$index] = [
                    'header' => $header !== '' ? $header : 'Column ' . Coordinate::stringFromColumnIndex($index + 1),
                    'first'  => Str::limit($first, 80),
                ];
            }
        }

        return $columns;
    }

    /**
     * The sheet to read: the question workbook's sheet when the file has one
     * (a row with Criteria = "Template" and Title = "Audit Report"), otherwise
     * the first sheet. A CSV is one sheet, but is checked the same way.
     *
     * @return array{index: int, name: ?string, workbook: bool}
     */
    private function chooseSheet(string $absolutePath, string $readerType): array
    {
        $spreadsheet = IOFactory::createReader($readerType)->load($absolutePath);
        $names = $spreadsheet->getSheetNames();
        $isCsv = $readerType === QuestionFileImport::READER_TYPES['csv'];

        foreach ($names as $index => $name) {
            if ($this->sheetHasMarkerRow($spreadsheet->getSheet($index))) {
                return ['index' => $index, 'name' => $isCsv ? null : $name, 'workbook' => true];
            }
        }

        return ['index' => 0, 'name' => $isCsv ? null : ($names[0] ?? null), 'workbook' => false];
    }

    private function sheetHasMarkerRow(Worksheet $sheet): bool
    {
        $headerRow = $sheet->rangeToArray('A1:' . $sheet->getHighestColumn() . '1')[0];

        $criteriaCol = null;
        $titleCol = null;

        foreach ($headerRow as $index => $header) {
            $header = strtolower(trim((string) $header));
            if ($header === 'criteria') {
                $criteriaCol = $index + 1; // 1-based column number
            } elseif ($header === 'title') {
                $titleCol = $index + 1;
            }
        }

        if ($criteriaCol === null || $titleCol === null) {
            return false;
        }

        $highestRow = $sheet->getHighestRow();

        for ($row = 2; $row <= $highestRow; $row++) {
            $criteriaValue = strtolower(trim((string) $sheet->getCellByColumnAndRow($criteriaCol, $row)->getValue()));
            $titleValue = trim((string) $sheet->getCellByColumnAndRow($titleCol, $row)->getValue());

            if ($criteriaValue === 'template' && strcasecmp($titleValue, self::MARKER_TITLE) === 0) {
                return true;
            }
        }

        return false;
    }
}
