<?php

namespace App\Exports;

use App\Models\QuestionIaudit;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Excel;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/**
 * The live question set as a CSV or Excel file (Week 2 of the database
 * management module): every question on the Questions page, active and
 * retired, in the same order. Hidden (deleted) questions are left out.
 *
 * The columns are exactly the prototype's export (HEADINGS). Each is a
 * synonym of a QuestionFileImport field, so an exported file can be edited in
 * Excel and imported back with every column matched automatically; the
 * import ignores Status. Other columns are added only when the client asks.
 *
 * Every cell is written as text (StringValueBinder): a question that starts
 * with "=" stays text instead of becoming an Excel formula, and codes such as
 * "007" keep their leading zeros.
 */
class QuestionExport extends StringValueBinder implements FromQuery, WithHeadings, WithMapping, WithCustomCsvSettings, WithCustomValueBinder
{
    /** Download formats: route value => button label. */
    public const FORMATS = [
        'csv'  => 'CSV',
        'xlsx' => 'Excel',
    ];

    /** The prototype's export columns, in its order. */
    public const HEADINGS = ['Ref', 'Section', 'Question wording', 'Answer options', 'Critical?', 'Status'];

    /** The maatwebsite writer for each format. */
    public const WRITER_TYPES = [
        'csv'  => Excel::CSV,
        'xlsx' => Excel::XLSX,
    ];

    public function query(): Builder
    {
        return QuestionIaudit::questionRows()
            ->with('department')
            ->orderBy('department_id')
            ->orderBy('ordinal')
            ->orderBy('question_id');
    }

    /** @return string[] */
    public function headings(): array
    {
        return self::HEADINGS;
    }

    /**
     * @param QuestionIaudit $question
     * @return array<int, ?string>
     */
    public function map($question): array
    {
        return [
            $question->displayCode(),
            $question->department?->name,
            $question->question_text,
            QuestionIaudit::ANSWER_OPTIONS[$question->answer_options] ?? $question->answer_options,
            $question->priority === 'critical' ? 'Y' : 'N',
            $question->is_active ? 'Active' : 'Retired',
        ];
    }

    /** A byte-order mark, so Excel opens the UTF-8 CSV with accents intact. */
    public function getCsvSettings(): array
    {
        return ['use_bom' => true];
    }
}
