<x-app-layout title="Questions" subtitle="Create, edit, retire">
    <section class="card stack">
        <div class="spread">
            <div>
                <h2>Audit questions</h2>
                <p class="sub">{{ $templateLabel }} · {{ $totalCount }} questions, {{ $activeCount }} active · every save becomes a version.</p>
                @cannot('edit-questions')
                    <p class="sub">{{ Gate::inspect('edit-questions')->message() }}</p>
                @endcannot
            </div>
            <div class="row">
                @can('import-export')
                    <a class="btn" href="{{ route('questions.export', 'csv') }}">Export CSV</a>
                @endcan
                @can('edit-questions')
                    <a class="btn primary" href="{{ route('questions.create') }}">Add question</a>
                @endcan
            </div>
        </div>

        {{-- Filters are a plain GET form, so they stay in the URL and in the page links. --}}
        <form method="GET" action="{{ route('questions.index') }}" class="row">
            <input type="search" name="search" value="{{ request('search') }}" class="grow"
                   placeholder="Search questions or IDs" aria-label="Search questions">

            <select name="department" aria-label="Filter by section">
                <option value="">All sections</option>
                @foreach ($departments as $department)
                    <option value="{{ $department->department_id }}" @selected(request('department') == $department->department_id)>{{ $department->name }}</option>
                @endforeach
            </select>

            <select name="status" aria-label="Filter by status">
                <option value="">All statuses</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>

            <button class="btn" type="submit">Filter</button>

            @if (request()->filled('search') || request()->filled('department') || request()->filled('status'))
                <a class="btn link" href="{{ route('questions.index') }}">Clear</a>
            @endif
        </form>

        <div class="tablewrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Section</th>
                        <th>Question</th>
                        <th>Answers</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Changed</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($questions as $question)
                        <tr @class(['retired' => ! $question->is_active])>
                            <td class="mono">{{ $question->displayCode() }}</td>
                            <td>{{ $question->department?->name ?? '—' }}</td>
                            <td class="q">
                                {{ $question->question_text }}
                                {{-- A question imported from a file has no heading until one is set on its edit page. --}}
                                @if ($question->heading)
                                    <br><span class="sub">{{ $question->heading->name }} › {{ $question->subHeading?->name }}</span>
                                @endif
                            </td>
                            <td>{{ $answerOptions[$question->answer_options] ?? $question->answer_options }}</td>
                            <td>
                                <span @class(['pill', 'bad' => $question->priority === 'critical'])>
                                    {{ $priorities[$question->priority] ?? $question->priority }}
                                </span>
                            </td>
                            <td>
                                <span @class(['pill', 'good' => $question->is_active, 'warn' => ! $question->is_active])>
                                    {{ $question->is_active ? 'Active' : 'Retired' }}
                                </span>
                            </td>
                            {{-- The version it last changed in; none before version history started. --}}
                            <td class="num">{{ $question->versions_max_number ? 'v' . $question->versions_max_number : '—' }}</td>
                            <td>
                                <div class="acts">
                                    <a class="btn sm" href="{{ route('questions.edit', $question->question_id) }}">@can('edit-questions') Edit @else View @endcan</a>

                                    @can('retire-questions')
                                        <form method="POST" action="{{ route($question->is_active ? 'questions.retire' : 'questions.reactivate', $question->question_id) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="btn sm" type="submit">{{ $question->is_active ? 'Retire' : 'Reactivate' }}</button>
                                        </form>
                                    @endcan

                                    {{-- Answered questions can only be retired, so past audits keep them. --}}
                                    @if (! $question->answers_exists && Auth::user()->can('delete-questions'))
                                        <form method="POST" action="{{ route('questions.destroy', $question->question_id) }}"
                                              data-confirm="Delete question {{ $question->displayCode() }} permanently?">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn sm" type="submit">Delete</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="empty">No questions match these filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $questions->links() }}
    </section>
</x-app-layout>
