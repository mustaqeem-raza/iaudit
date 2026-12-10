{{--
    Version history (Week 3), laid out like the mockup's Versions screen: the versions on the
    left, the one chosen on the right with what restoring it would do. VersionController passes
    the list, the chosen version and its restore plan (QuestionVersionService::restorePlan()).
--}}
@php
    // The compare panel's groups, in the order shown: plan key => [pill label, pill colour].
    $groups = [
        'back'    => ['Comes back', 'good'],
        'removed' => ['Removed', 'bad'],
        'retired' => ['Retired instead', 'warn'],
        'changed' => ['Changed', 'teal'],
        'gone'    => ["Can't come back", ''],
    ];
@endphp

<x-app-layout title="Versions" subtitle="History and rollback">
    <section class="card">
        <h2>Version history</h2>
        <p class="sub">Every save and import creates a version. Restoring creates a new version, so no history is ever overwritten.</p>
    </section>

    @if (! $selected)
        <section class="card">
            <p class="sub">
                No versions yet. The first time a question is saved, retired, deleted or imported, the question bank as it
                was is kept as v1 and the change as v2.
            </p>
        </section>
    @else
        @php
            $isLive = $selected->number === $latest;
            $back = count($plan['back']);
            $removed = count($plan['removed']) + count($plan['retired']);
            $changed = count($plan['changed']);
            $restorable = $back + $removed + $changed;
        @endphp

        <div class="vlayout">
            <div class="stack">
                <nav class="vlist" aria-label="Versions">
                    @foreach ($list as $version)
                        <a class="vitem" href="{{ route('versions.show', ['id' => $version->id, 'page' => $list->currentPage()]) }}"
                           @if ($version->id === $selected->id) aria-current="true" @endif>
                            <b>
                                <span>v{{ $version->number }}</span>
                                @if ($version->number === $latest)
                                    <span class="pill good">Live</span>
                                @endif
                            </b>
                            <span>{{ $version->note }}</span>
                            <small>{{ $version->byName() }} · {{ $version->created_at->format('d M Y, H:i') }}</small>
                        </a>
                    @endforeach
                </nav>

                {{ $list->links() }}
            </div>

            <section class="card stack">
                <div>
                    <h2>
                        v{{ $selected->number }}
                        @if ($isLive)
                            <span class="pill good">Live</span>
                        @endif
                    </h2>
                    <p class="sub">
                        {{ $selected->note }}<br>
                        {{ $selected->byName() }} · {{ $selected->created_at->format('d M Y, H:i') }} ·
                        {{ $selected->question_count }} {{ Str::plural('question', $selected->question_count) }}, {{ $selected->active_count }} active
                    </p>
                </div>

                @if ($restorable === 0 && $plan['gone'] === [])
                    <p class="sub">{{ $isLive ? 'This is the live version. Nothing to restore.' : 'Identical to the live version.' }}</p>
                @else
                    @if ($isLive)
                        <p class="note">
                            The live question bank no longer matches v{{ $selected->number }}: it was changed outside the admin panel
                            (for example directly in the database). Restoring v{{ $selected->number }} undoes those changes.
                        </p>
                    @endif

                    <p>
                        <b>If you restore v{{ $selected->number }}</b>,
                        {{ $back }} {{ Str::plural('question', $back) }} {{ $back === 1 ? 'comes' : 'come' }} back,
                        {{ $removed }} {{ $removed === 1 ? 'is' : 'are' }} removed and
                        {{ $changed }} {{ $changed === 1 ? 'is' : 'are' }} changed.
                        @if ($plan['retired'])
                            {{ count($plan['retired']) }} of the removed {{ count($plan['retired']) === 1 ? 'question has answers, so it is' : 'questions have answers, so they are' }}
                            retired instead.
                        @endif
                    </p>

                    <div class="dlist">
                        @foreach ($groups as $group => [$label, $colour])
                            @foreach (array_slice($plan[$group], 0, $shown) as $entry)
                                <div class="dli">
                                    <div class="row">
                                        <span @class(['pill', $colour => $colour !== ''])>{{ $label }}</span>
                                        <span class="mono">{{ $entry['state']['code'] }}</span>
                                        <span class="grow">{{ $entry['state']['question_text'] }}</span>
                                    </div>
                                    @if ($entry['changes'])
                                        @include('versions.diff', ['changes' => $entry['changes']])
                                    @elseif ($group === 'gone')
                                        <p class="sub">Its row is no longer in the database, so a restore can't bring it back.</p>
                                    @endif
                                </div>
                            @endforeach
                            @if (count($plan[$group]) > $shown)
                                <p class="sub">…and {{ count($plan[$group]) - $shown }} more ({{ $label }}).</p>
                            @endif
                        @endforeach
                    </div>
                @endif

                @if ($plan['keptRetired'])
                    <p class="sub">
                        {{ $plan['keptRetired'] }} retired {{ Str::plural('question', $plan['keptRetired']) }} with answers
                        {{ $plan['keptRetired'] === 1 ? "isn't" : "aren't" }} part of v{{ $selected->number }}; a restore leaves
                        {{ $plan['keptRetired'] === 1 ? 'it' : 'them' }} as {{ $plan['keptRetired'] === 1 ? 'it is' : 'they are' }}.
                    </p>
                @endif

                @if ($restorable > 0)
                    @can('restore-versions')
                        <form method="POST" action="{{ route('versions.restore', $selected->id) }}" class="row"
                              data-confirm="Create v{{ $nextVersion }} with the content of v{{ $selected->number }}?">
                            @csrf
                            {{-- The version this page was drawn at: the restore is refused if the bank has moved on. --}}
                            <input type="hidden" name="expected" value="{{ $latest }}">
                            <button class="btn primary" type="submit">Restore this version</button>
                            <span class="sub">Creates v{{ $nextVersion }}. v{{ $latest }} and every earlier version are kept.</span>
                        </form>
                    @else
                        <p class="sub">{{ Gate::inspect('restore-versions')->message() }}</p>
                    @endcan
                @endif
            </section>
        </div>
    @endif
</x-app-layout>
