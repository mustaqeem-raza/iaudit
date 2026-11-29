<?php

namespace App\Http\Controllers;

use App\Exports\QuestionExport;
use App\Imports\QuestionFileImport;
use App\Models\QuestionIaudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * The Import & export page (Week 2 of the database management module), in
 * the prototype's steps: upload a file, map its columns, check its rows, and
 * import the valid ones. QuestionFileImport does the matching, checking and
 * writing; it only adds and updates questions, never removes any.
 *
 * Each step is its own GET page, so the panel needs no script. Between steps
 * the session holds the stored file's path and the mapping, never the rows:
 * the file is read again on each step (the session lives in the shared
 * database).
 */
class ExcelImportController extends Controller
{
    /** Session key for the import in progress. */
    private const SESSION_KEY = 'questionImport';

    /** Upload limit in kilobytes (10 MB). */
    private const MAX_KILOBYTES = 10240;

    /** Rows per page on the Check rows step, as on every listing. */
    private const PER_PAGE = 15;

    /** Skipped rows listed on the Imported step; the rest are only counted. */
    private const SKIPPED_SHOWN = 100;

    /** The Check rows tiles: status filter => label. */
    private const FILTERS = [
        'all'    => 'All rows',
        'new'    => 'New',
        'update' => 'Update',
        'error'  => 'Errors',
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
        ]);
    }

    /** Saves the mapping; it must cover every required field once before rows are checked. */
    public function storeMapping(Request $request): RedirectResponse
    {
        if (! $state = session(self::SESSION_KEY)) {
            return $this->startAgain('Upload a file first.');
        }

        $validated = $request->validate([
            'columns'   => ['array'],
            'columns.*' => ['nullable', Rule::in(array_keys(QuestionFileImport::FIELDS))],
            'template'  => ['required', Rule::in(QuestionIaudit::templateCodes()->all())],
        ]);

        // Kept even when incomplete, so the mapping page shows the choices just made.
        $state['columns'] = array_filter($validated['columns'] ?? [], fn ($field) => $field !== null && $field !== '');
        $state['template'] = $validated['template'];
        session([self::SESSION_KEY => $state]);

        return $this->unusableMapping($state['columns']) ?? redirect()->route('questions.import.check');
    }

    /** Step 3: every row's result. Nothing is written yet. */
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

        $data = QuestionFileImport::dataRows($rows, $state['rowTypeColumn']);
        $checked = (new QuestionFileImport())->check($data['rows'], $state['columns'], $state['template'], $state['rowTypeColumn']);

        $show = array_key_exists((string) $request->query('show'), self::FILTERS) ? $request->query('show') : 'all';
        $shown = collect($checked['rows'])->when($show !== 'all', fn ($rows) => $rows->where('status', $show))->values();
        $page = LengthAwarePaginator::resolveCurrentPage();

        // Columns left unmapped, so the admin sees what this import won't change.
        // The workbook's Criteria column is only used to leave rows out.
        $ignoredColumns = collect($this->fileColumns($rows, $data['rows']))
            ->except(array_keys($state['columns']))
            ->except($state['rowTypeColumn'] ?? [])
            ->pluck('header');

        return $this->page(3, [
            'state'          => $state,
            'rows'           => new LengthAwarePaginator(
                $shown->forPage($page, self::PER_PAGE)->values(),
                $shown->count(),
                self::PER_PAGE,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            ),
            'show'           => $show,
            'filters'        => self::FILTERS,
            'counts'         => ['all' => count($checked['rows'])] + $checked['counts'],
            'leftOut'        => $data['leftOut'],
            'ignoredColumns' => $ignoredColumns,
        ]);
    }

    /** Checks the file again and writes its valid rows in one transaction, then shows step 4. */
    public function save(): RedirectResponse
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

        $data = QuestionFileImport::dataRows($rows, $state['rowTypeColumn']);
        $import = new QuestionFileImport();
        $checked = $import->check($data['rows'], $state['columns'], $state['template'], $state['rowTypeColumn']);

        if ($checked['counts']['new'] + $checked['counts']['update'] === 0) {
            return redirect()->route('questions.import.check')
                ->with('error', 'No row can be imported. Fix the errors in the file and upload it again.');
        }

        try {
            $saved = DB::transaction(fn () => $import->save($checked));
        } catch (Throwable $e) {
            Log::error('Question import failed', ['file' => $state['path'], 'exception' => $e]);

            return redirect()->route('questions.import.check')
                ->with('error', 'The import could not be saved, so nothing was changed. Please try again.');
        }

        session()->forget(self::SESSION_KEY);

        $skipped = collect($checked['rows'])->where('status', 'error');

        Log::info('Question import completed', [
            'file'     => $state['path'],
            'created'  => $saved['created'],
            'updated'  => $saved['updated'],
            'skipped'  => $skipped->count(),
            'left_out' => $data['leftOut'],
        ]);

        return redirect()->route('questions.import.show')->with('importResult', [
            'file'         => $state['name'],
            'created'      => $saved['created'],
            'updated'      => $saved['updated'],
            'skippedCount' => $skipped->count(),
            'skipped'      => $skipped->take(self::SKIPPED_SHOWN)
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
