{{--
    Import & export, laid out like the mockup's import screen. ExcelImportController
    shows one step at a time ($step 1–4) and passes that step's data; the Export card
    is on every step. Week 3 adds the before/after preview and versions.
--}}
@php($steps = ['Upload file', 'Map fields', 'Check rows', 'Imported'])

<x-app-layout title="Import & export" subtitle="CSV and Excel files, mapped and checked">
    <section class="card stack">
        <div>
            <h2>Import &amp; export</h2>
            <p class="sub">Map fields, check every row, then import the valid ones.</p>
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
                    (Priority is optional). An import adds and updates questions; questions that are not in the file are left as they are.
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
                                <option value="{{ $template }}" @selected($state['template'] === $template)>{{ $template }}</option>
                            @endforeach
                        </select>
                    </label>
                @else
                    <input type="hidden" name="template" value="{{ $templates->first() }}">
                @endif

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
                    <button class="btn primary" type="submit">Check rows</button>
                    <a class="btn" href="{{ route('questions.import.show') }}">Choose another file</a>
                </div>
            </form>
        @elseif ($step === 3)
            @php($importable = $counts['new'] + $counts['update'])

            <div>
                <h3>Checked {{ $state['name'] }}</h3>
                <p class="sub">
                    Nothing has been saved yet. Rows with errors will be skipped, and questions that are not in the file are left as they are.
                </p>
            </div>

            <div class="tiles">
                @foreach ($filters as $key => $label)
                    <a class="tile" href="{{ route('questions.import.check', ['show' => $key]) }}" @if ($show === $key) aria-current="true" @endif>
                        <b>{{ $counts[$key] }}</b><span>{{ $label }}</span>
                    </a>
                @endforeach
            </div>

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
                            <tr>
                                <td class="num">{{ $row['line'] }}</td>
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
                                    <span @class(['pill', 'good' => $row['status'] === 'new', 'teal' => $row['status'] === 'update', 'bad' => $row['status'] === 'error'])>
                                        {{ ['new' => 'New', 'update' => 'Update', 'error' => 'Error'][$row['status']] }}
                                    </span>
                                </td>
                                <td>
                                    @if ($row['status'] === 'error')
                                        {{ implode(' ', $row['messages']) }} This row will be skipped.
                                    @elseif ($row['status'] === 'new')
                                        New question.{{ $row['generatedCode'] ? " ID {$row['code']} will be assigned." : '' }}
                                    @else
                                        Updates the existing question{{ $row['retired'] ? ', which stays retired' : '' }}.
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="empty">No rows match this filter.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $rows->links() }}

            <form method="POST" action="{{ route('questions.import.save') }}" class="row">
                @csrf
                <button class="btn primary" type="submit" @disabled($importable === 0)>Import {{ $importable }} {{ Str::plural('row', $importable) }}</button>
                <a class="btn" href="{{ route('questions.import.map') }}">Back to mapping</a>
                @if ($counts['error'])
                    <span class="sub">{{ $counts['error'] }} {{ Str::plural('row', $counts['error']) }} with errors will be skipped.</span>
                @endif
            </form>
        @else
            <div>
                <h3>Import finished</h3>
                <p class="sub">
                    {{ $result['created'] }} new and {{ $result['updated'] }} updated from {{ $result['file'] }}.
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
                <a class="btn primary" href="{{ route('questions.index') }}">See questions</a>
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
