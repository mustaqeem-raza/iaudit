{{--
    Import & export, laid out like the mockup's import screen. ExcelImportController
    shows one step at a time ($step 1–4) and passes that step's data; the Export card
    is on every step. Step 3 is the dry run: every change with its before and after
    values, nothing saved; step 4 commits it as one version (Week 3).
--}}
@php
    $steps = ['Upload file', 'Map fields', 'Dry run', 'Committed'];

    // The Dry run's result pills: row status => [label, pill colour].
    $results = [
        'new'       => ['New', 'good'],
        'changed'   => ['Changed', 'teal'],
        'conflict'  => ['Conflict', 'warn'],
        'error'     => ['Error', 'bad'],
        'missing'   => ['Not in file', 'lav'],
        'unchanged' => ['Unchanged', ''],
    ];
@endphp

<x-app-layout title="Import & export" subtitle="Dry run before committing">
    <section class="card stack">
        <div>
            <h2>Import and export</h2>
            <p class="sub">Map fields, preview the exact changes, then commit as one version.</p>
        </div>

        <ol class="steps">
            @foreach ($steps as $index => $name)
                <li @class(['step', 'on' => $index + 1 === $step, 'done' => $index + 1 < $step]) @if ($index + 1 === $step) aria-current="step" @endif>
                    {{-- The list already numbers the steps for screen readers; only the ✓ of a finished step is read out. --}}
                    <i @if ($index + 1 >= $step) aria-hidden="true" @endif>{{ $index + 1 < $step ? '✓' : $index + 1 }}</i>{{ $name }}
                </li>
            @endforeach
        </ol>

        @if ($step === 1)
            <div class="drop">
                <div class="grow">
                    <h3>Start from the current questions</h3>
                    <p class="sub">Download the live question set, edit it in Excel, then upload it below. Its columns are matched automatically.</p>
                </div>
                @include('questions.export-links')
            </div>

            <form method="POST" action="{{ route('questions.import.store') }}" enctype="multipart/form-data" class="stack measure">
                @csrf

                <label class="field">Or choose your own file (CSV or Excel)
                    <input name="file" type="file" accept=".csv,.txt,.xlsx,.xls" required>
                </label>
                <p class="sub">
                    CSV, .xlsx or .xls, up to 10 MB, with columns for Question ID, Section, Question and Answer options
                    (Priority is optional). Nothing is saved until you have reviewed every change in a dry run, and each
                    import is kept as a version you can restore.
                </p>

                <div class="row">
                    <button class="btn primary" type="submit">Upload</button>
                </div>
            </form>
        @elseif ($step === 2)
            <form method="POST" action="{{ route('questions.import.map.store') }}" class="stack">
                @csrf

                <div>
                    <h3>Map the columns in {{ $state['name'] }}</h3>
                    <p class="sub">
                        {{ $rowCount }} data {{ Str::plural('row', $rowCount) }} found{{ $state['sheetName'] ? ' on sheet ' . $state['sheetName'] : '' }}.
                        Columns were matched by name. Adjust any that look wrong.
                    </p>
                </div>

                @if ($state['workbook'])
                    <p class="note">
                        This is the question workbook. Only its question rows are read; its template, text and criteria rows
                        are left out. Every import needs an Answer options column, as well as Question ID, Section and Question.
                    </p>
                @endif

                {{-- Rows with no Template column (or a blank one) go to this template. It only needs choosing when there is more than one. --}}
                @if ($templates->count() > 1)
                    <label class="field measure">Template for rows that don't name one
                        <select name="template" required>
                            @foreach ($templates as $template)
                                <option value="{{ $template }}" @selected($state['template'] === $template)>{{ \App\Models\QuestionIaudit::templateLabel($template) }}</option>
                            @endforeach
                        </select>
                    </label>
                @else
                    <input type="hidden" name="template" value="{{ $templates->first() }}">
                @endif

                {{-- The base of the dry run's comparison; read from an export's file name (…-v12-…). --}}
                <div class="measure">
                    <label class="field">Exported from version
                        <input name="base_version" type="number" min="1" max="{{ $highestBase }}" value="{{ $state['baseVersion'] }}" placeholder="Unknown">
                    </label>
                    <p class="sub">
                        @if ($state['baseVersion'] !== null)
                            Read from the file name.
                        @endif
                        Rows changed in the panel since this version are shown as conflicts, so an older file never undoes a newer
                        change unseen. Leave it blank if you don't know.
                    </p>
                </div>

                <div class="tablewrap">
                    <table class="data">
                        <thead>
                            <tr>
                                <th>Column in file</th>
                                <th>First value</th>
                                <th>Maps to</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($fileColumns as $index => $column)
                                <tr>
                                    <td><b>{{ $column['header'] }}</b></td>
                                    <td class="q"><span class="sub">{{ $column['first'] }}</span></td>
                                    <td>
                                        <select name="columns[{{ $index }}]" aria-label="Field for column {{ $column['header'] }}">
                                            <option value="">Ignore this column</option>
                                            @foreach ($fields as $key => $field)
                                                <option value="{{ $key }}" @selected(($state['columns'][$index] ?? null) === $key)>{{ $field['label'] }}{{ $field['required'] ? ' (required)' : '' }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($missing)
                    <p class="note">Still needed: {{ implode(', ', $missing) }}.</p>
                @else
                    <p class="sub">All required fields are mapped.</p>
                @endif

                <div class="row">
                    <button class="btn primary" type="submit">Run dry run</button>
                    <a class="btn" href="{{ route('questions.import.show') }}">Choose another file</a>
                </div>
            </form>
        @elseif ($step === 3)
            @php($base = $state['baseVersion'])

            <div class="spread">
                <div>
                    <h3>Dry run of {{ $state['name'] }}</h3>
                    <p class="sub">Nothing has been saved. Review each change, then commit.</p>
                </div>
                {{-- What happens to questions missing from the file. A link, like the tiles, so it stays in the URL. --}}
                <div class="seg" role="group" aria-label="Records missing from the file">
                    @foreach ($modes as $key => $label)
                        <a href="{{ route('questions.import.check', ['show' => $show, 'mode' => $key]) }}" @if ($mode === $key) aria-current="true" @endif>{{ $label }}</a>
                    @endforeach
                </div>
            </div>

            @if ($base === null)
                <p class="note">
                    This file doesn't say which version it was exported from, so changes made in the panel since then can't be told
                    apart from the file's: every difference is shown as a change, and none as a conflict.
                    @if ($mode === 'replace')
                        Replace retires every active question that isn't in the file.
                    @endif
                </p>
            @else
                <p class="sub">Compared with v{{ $base }}, the version this file was exported from.</p>
            @endif

            <div class="tiles">
                @foreach ($filters as $key => $label)
                    <a class="tile" href="{{ route('questions.import.check', ['show' => $key, 'mode' => $mode]) }}" @if ($show === $key) aria-current="true" @endif>
                        <b>{{ $counts[$key] }}</b><span>{{ $label }}</span>
                    </a>
                @endforeach
            </div>

            @if ($counts['conflict'])
                <form method="POST" action="{{ route('questions.import.resolve') }}" class="row">
                    @csrf
                    <span class="sub">
                        {{ count($useFile) }} of {{ $counts['conflict'] }} {{ Str::plural('conflict', $counts['conflict']) }} set to "Use file";
                        the others keep the current value.
                    </span>
                    <button class="btn sm" type="submit" name="use" value="current">Keep current for all</button>
                    <button class="btn sm" type="submit" name="use" value="file">Use file for all</button>
                </form>
            @endif

            @if ($leftOut || $ignoredColumns->isNotEmpty())
                <p class="sub">
                    @if ($leftOut)
                        {{ $leftOut }} template, text and criteria {{ Str::plural('row', $leftOut) }} left out.
                    @endif
                    @if ($ignoredColumns->isNotEmpty())
                        Not imported: {{ $ignoredColumns->implode(', ') }}.
                    @endif
                </p>
            @endif

            <div class="tablewrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th>Row</th>
                            <th>ID</th>
                            <th>Section</th>
                            <th>Question</th>
                            <th>Result</th>
                            <th>Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            @php($usesFile = in_array($row['line'], $useFile, true))
                            <tr>
                                <td class="num">{{ $row['line'] ?? '—' }}</td>
                                <td class="mono">{{ $row['code'] !== '' ? $row['code'] : '(blank)' }}</td>
                                <td>{{ $row['section'] !== '' ? $row['section'] : '—' }}</td>
                                <td class="q">
                                    @if ($row['question'] !== '')
                                        {{ $row['question'] }}
                                    @else
                                        <span class="sub">(empty)</span>
                                    @endif
                                </td>
                                <td>
                                    <span @class(['pill', $results[$row['status']][1] => $results[$row['status']][1] !== ''])>{{ $results[$row['status']][0] }}</span>
                                </td>
                                <td>
                                    <div class="detail">
                                    @switch ($row['status'])
                                        @case ('error')
                                            <span>{{ implode(' ', $row['messages']) }} This row will be skipped.</span>
                                            @break
                                        @case ('new')
                                            <span>New question.{{ $row['generatedCode'] ? " ID {$row['code']} will be assigned." : '' }}</span>
                                            @break
                                        @case ('changed')
                                            @include('versions.diff', ['changes' => $row['changes']])
                                            @if ($row['retired'])
                                                <span class="sub">It stays retired.</span>
                                            @endif
                                            @break
                                        @case ('conflict')
                                            {{-- The version the panel last changed it in, as the prototype names it. --}}
                                            @php($changedIn = $lastChanged[$row['values']['question_id']] ?? null)
                                            <span>Changed in {{ $changedIn ? 'v' . $changedIn : 'the panel' }} after this file was exported from v{{ $base }}.</span>
                                            @include('versions.diff', ['changes' => $row['changes']])
                                            <form method="POST" action="{{ route('questions.import.resolve') }}" class="seg" role="group" aria-label="Resolve conflict for {{ $row['code'] }}">
                                                @csrf
                                                <input type="hidden" name="line" value="{{ $row['line'] }}">
                                                <button type="submit" name="use" value="current" aria-pressed="{{ $usesFile ? 'false' : 'true' }}">Keep current</button>
                                                <button type="submit" name="use" value="file" aria-pressed="{{ $usesFile ? 'true' : 'false' }}">Use file</button>
                                            </form>
                                            @break
                                        @case ('missing')
                                            <span>
                                                @if ($row['addedSinceBase'])
                                                    Added after v{{ $base }}, so it is kept.
                                                @elseif ($mode === 'replace')
                                                    Will be retired. It stays in history.
                                                @else
                                                    Kept as it is.
                                                @endif
                                            </span>
                                            @break
                                        @default
                                            <span>No difference.</span>
                                    @endswitch
                                    @if ($row['keptNewer'])
                                        <span class="sub">
                                            The file has the older {{ Str::lower(implode(', ', $row['keptNewer'])) }}; the newer value from the panel is kept.
                                        </span>
                                    @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="empty">Nothing in this group.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $rows->links() }}

            <form method="POST" action="{{ route('questions.import.save') }}" class="row"
                  @if ($retiring) data-confirm="Retire {{ $retiring }} {{ Str::plural('question', $retiring) }} that {{ $retiring === 1 ? 'is' : 'are' }} not in the file? Earlier versions keep {{ $retiring === 1 ? 'it' : 'them' }}." @endif>
                @csrf
                {{-- The version this dry run was drawn at: the commit is refused if the bank has moved on. --}}
                <input type="hidden" name="checked_version" value="{{ $checkedVersion }}">
                <input type="hidden" name="mode" value="{{ $mode }}">
                <button class="btn primary" type="submit" @disabled($commitCount === 0)>
                    Commit {{ $commitCount }} {{ Str::plural('change', $commitCount) }} as v{{ $nextVersion }}
                </button>
                <a class="btn" href="{{ route('questions.import.map') }}">Back to mapping</a>
                @if ($counts['error'])
                    <span class="sub">{{ $counts['error'] }} {{ Str::plural('row', $counts['error']) }} with errors will be skipped.</span>
                @endif
            </form>
        @else
            @php($kept = $result['conflictsKept'])

            <div>
                <h3>Import committed as v{{ $result['version'] }}</h3>
                <p class="sub">
                    {{ $result['created'] }} new, {{ $result['updated'] }} changed, {{ $result['retired'] }} retired, from {{ $result['file'] }}.
                    @if ($kept)
                        {{ $kept }} {{ Str::plural('conflict', $kept) }} kept as the current value.
                    @endif
                    @if ($result['skippedCount'])
                        {{ $result['skippedCount'] }} {{ Str::plural('row', $result['skippedCount']) }} skipped because of errors.
                    @endif
                </p>
            </div>

            @if ($result['skipped'])
                <details class="note">
                    <summary>{{ $result['skippedCount'] }} skipped {{ Str::plural('row', $result['skippedCount']) }}</summary>
                    <ul class="scroll">
                        @foreach ($result['skipped'] as $skipped)
                            <li>Row {{ $skipped['line'] }}{{ $skipped['code'] !== '' ? ' (' . $skipped['code'] . ')' : '' }}: {{ implode(' ', $skipped['messages']) }}</li>
                        @endforeach
                        @if ($result['skippedCount'] > count($result['skipped']))
                            <li>…and {{ $result['skippedCount'] - count($result['skipped']) }} more.</li>
                        @endif
                    </ul>
                </details>
            @endif

            <div class="row">
                <a class="btn primary" href="{{ route('versions.show', $result['versionId']) }}">See version history</a>
                @can('view-audit-trail')
                    <a class="btn" href="{{ route('audit-trail.index') }}">See the audit trail</a>
                @endcan
                <a class="btn" href="{{ route('questions.index') }}">See questions</a>
                <a class="btn" href="{{ route('questions.import.show') }}">Import another file</a>
            </div>
        @endif
    </section>

    <section class="card">
        <div class="spread">
            <div>
                <h2>Export</h2>
                <p class="sub">Download the live question set, including retired questions, for review in Excel.</p>
            </div>
            @include('questions.export-links')
        </div>
    </section>
</x-app-layout>
