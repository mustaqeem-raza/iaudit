<?php

namespace App\Services;

use App\Models\CategoryIaudit;
use App\Models\DepartmentIaudit;
use App\Models\HeadingIaudit;
use App\Models\QuestionIaudit;
use App\Models\SubHeadingIaudit;

/**
 * Resolves question-bank lookup names (department, heading, subheading,
 * category) to ids, creating a row when the name is new, and hands out new
 * question ids.
 *
 * Shared by the CSV/Excel import (QuestionFileImport) and the admin question
 * form, so both resolve names and assign ids, codes and places the same way.
 *
 * These tables use hand-assigned keys. max()+1 is read once per instance and
 * then incremented in PHP, so an import run does not query once per row and
 * two rows created in the same run cannot collide. It is not safe across two
 * runs at the same moment on its own; the panel's writes (form, import,
 * restore) run inside QuestionVersionService::record(), whose lock makes them
 * take turns. Use one instance per import run or per request.
 */
class QuestionReferenceData
{
    private ?int $nextQuestionId = null;
    private ?int $nextDepartmentId = null;
    private ?int $nextHeadingId = null;
    private ?int $nextSubheadingId = null;
    private ?int $nextCategoryId = null;

    /** @var array<string,int> template => last NEW### number handed out */
    private array $screenCodeNumbers = [];

    /** @var array<string,int> template => last ordinal handed out */
    private array $ordinals = [];

    /** @var array<string,int> name => id caches, filled lazily */
    private array $departmentIds = [];
    private array $headingIds = [];
    private array $subheadingIds = [];
    private array $categoryIds = [];

    /**
     * A new question_id. Counts deleted (hidden) questions too, so an id is
     * never handed out twice: cached mobile apps may still send answers for it.
     */
    public function nextQuestionId(): int
    {
        $this->nextQuestionId ??= (int) (QuestionIaudit::withTrashed()->max('question_id') ?? 0);

        return ++$this->nextQuestionId;
    }

    /**
     * The next on-screen code in a template: NEW001, NEW002… Counts deleted
     * questions too, so a code is never handed out twice. $taken lists codes
     * already claimed elsewhere, such as codes written in an import file, so
     * a generated code never collides with one of them.
     *
     * Codes are compared ignoring case, as the (template, short_code) unique
     * index does: "new004" in a file or the table takes NEW004.
     *
     * @param string[] $taken
     */
    public function nextScreenCode(string $template, array $taken = []): string
    {
        $prefix = QuestionIaudit::SCREEN_CODE_PREFIX;

        $this->screenCodeNumbers[$template] ??= (int) QuestionIaudit::withTrashed()
            ->where('template', $template)
            ->where('short_code', 'like', $prefix . '%')
            ->pluck('short_code')
            ->map(fn (string $code) => preg_match('/^' . preg_quote($prefix, '/') . '(\d+)$/i', $code, $match) ? (int) $match[1] : 0)
            ->max();

        $taken = array_map('mb_strtoupper', $taken);

        do {
            $code = $prefix . str_pad((string) ++$this->screenCodeNumbers[$template], 3, '0', STR_PAD_LEFT);
        } while (in_array(mb_strtoupper($code), $taken, true));

        return $code;
    }

    /**
     * The next place at the end of a template's order. Counts deleted
     * questions too, so a deleted question's place is not reused.
     */
    public function nextOrdinal(string $template): int
    {
        $this->ordinals[$template] ??= (int) QuestionIaudit::withTrashed()->where('template', $template)->max('ordinal');

        return ++$this->ordinals[$template];
    }

    /**
     * departments_iaudit's collation is case-insensitive, so a plain name
     * match is enough to avoid near-duplicate rows from casing drift.
     */
    public function departmentId(string $name): int
    {
        if (isset($this->departmentIds[$name])) {
            return $this->departmentIds[$name];
        }

        $department = DepartmentIaudit::where('name', $name)->first();
        if (! $department) {
            $this->nextDepartmentId ??= (int) (DepartmentIaudit::max('department_id') ?? 0);
            $department = DepartmentIaudit::create([
                'department_id' => ++$this->nextDepartmentId,
                'name'          => $name,
            ]);
        }

        return $this->departmentIds[$name] = $department->department_id;
    }

    public function headingId(string $name): int
    {
        if (isset($this->headingIds[$name])) {
            return $this->headingIds[$name];
        }

        $heading = HeadingIaudit::where('name', $name)->first();
        if (! $heading) {
            $this->nextHeadingId ??= (int) (HeadingIaudit::max('heading_id') ?? 0);
            $heading = HeadingIaudit::create([
                'heading_id' => ++$this->nextHeadingId,
                'name'       => $name,
            ]);
        }

        return $this->headingIds[$name] = $heading->heading_id;
    }

    /** Subheading names repeat under different headings, so the heading is part of the key. */
    public function subheadingId(string $name, ?int $headingId): int
    {
        $cacheKey = $headingId . '|' . $name;
        if (isset($this->subheadingIds[$cacheKey])) {
            return $this->subheadingIds[$cacheKey];
        }

        $subheading = SubHeadingIaudit::where('name', $name)
            ->where('heading_id', $headingId)
            ->first();

        if (! $subheading) {
            $this->nextSubheadingId ??= (int) (SubHeadingIaudit::max('subheading_id') ?? 0);
            $subheading = SubHeadingIaudit::create([
                'subheading_id' => ++$this->nextSubheadingId,
                'heading_id'    => $headingId,
                'name'          => $name,
            ]);
        }

        return $this->subheadingIds[$cacheKey] = $subheading->subheading_id;
    }

    public function categoryId(string $name): int
    {
        if (isset($this->categoryIds[$name])) {
            return $this->categoryIds[$name];
        }

        $category = CategoryIaudit::where('name', $name)->first();
        if (! $category) {
            $this->nextCategoryId ??= (int) (CategoryIaudit::max('category_id') ?? 0);
            $category = CategoryIaudit::create([
                'category_id' => ++$this->nextCategoryId,
                'name'        => $name,
            ]);
        }

        return $this->categoryIds[$name] = $category->category_id;
    }
}
