<?php

namespace App\View\Components;

use App\Models\QuestionIaudit;
use App\Services\QuestionVersionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    /**
     * The database management pages: their header names the question bank and
     * its live version before the page's own subtitle, as the prototype's does.
     */
    private const BANK_ROUTES = ['overview.*', 'questions.*', 'versions.*', 'audit-trail.*', 'access.*'];

    /**
     * A page passes its heading as plain attributes, and the layout draws the
     * teal header and the browser tab title from them:
     * <x-app-layout title="Questions" subtitle="Create, edit, retire">
     */
    public function __construct(
        public string $title = '',
        public string $subtitle = '',
    ) {
    }

    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        return view('layouts.app', ['bank' => $this->questionBank()]);
    }

    /**
     * The live question bank, as the prototype shows it in the sidebar and the
     * header: the template's name, the live version (0 before the first one)
     * and the active questions. 'header' is what the header puts before the
     * page's subtitle, on database management pages only. Null for a user
     * without database management, who sees neither. Read here so the layout
     * runs no query.
     *
     * @return ?array{template: string, version: int, active: int, header: ?string}
     */
    private function questionBank(): ?array
    {
        if (! Auth::user()?->can('view-questions')) {
            return null;
        }

        $template = QuestionIaudit::templatesLabel();
        $version = app(QuestionVersionService::class)->latestNumber();

        return [
            'template' => $template,
            'version'  => $version,
            'active'   => QuestionIaudit::questionRows()->active()->count(),
            'header'   => request()->routeIs(self::BANK_ROUTES)
                ? $template . ($version ? " · live v{$version}" : '')
                : null,
        ];
    }
}
