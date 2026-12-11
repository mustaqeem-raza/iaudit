{{--
    Audit trail (Week 4), laid out like the mockup's: who changed what, newest first, filtered by
    action with chips. AuditTrailController passes the rows, the action shown and the chips.
--}}
@php
    // Pill colour per action, from the mockup. Role changed and Start of history stay plain.
    $colours = [
        'created'     => 'good',
        'reactivated' => 'good',
        'updated'     => 'teal',
        'retired'     => 'warn',
        'deleted'     => 'bad',
        'removed'     => 'bad',
        'imported'    => 'lav',
        'restored'    => 'lav',
    ];
@endphp

<x-app-layout title="Audit trail" subtitle="Who changed what">
    <section class="card stack">
        <div class="spread">
            <div>
                <h2>Audit trail</h2>
                <p class="sub">{{ $entries->total() }} recorded {{ Str::plural('action', $entries->total()) }} with user, time and before and after values.</p>
            </div>

            {{-- Links, so the filter stays in the URL and in the page links. --}}
            <nav class="chips" aria-label="Filter by action">
                <a class="chip" href="{{ route('audit-trail.index') }}" @if ($action === null) aria-current="true" @endif>All</a>
                @foreach ($chips as $key => $label)
                    <a class="chip" href="{{ route('audit-trail.index', ['action' => $key]) }}" @if ($action === $key) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        </div>

        <div class="tablewrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>User</th>
                        <th>Action</th>
                        <th>Record</th>
                        <th>Change</th>
                        <th>Version</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($entries as $entry)
                        @php($colour = $colours[$entry->action] ?? '')
                        <tr>
                            <td class="num">{{ $entry->created_at->format('d M Y, H:i') }}</td>
                            <td>{{ $entry->byName() }}</td>
                            <td><span @class(['pill', $colour => $colour !== ''])>{{ $actions[$entry->action] ?? $entry->action }}</span></td>
                            <td class="mono">{{ $entry->record }}</td>
                            <td class="q">
                                @if ($entry->changes)
                                    @include('versions.diff', ['changes' => $entry->changes])
                                @else
                                    {{ $entry->detail }}
                                @endif
                            </td>
                            <td class="num">
                                @if ($entry->version)
                                    <a href="{{ route('versions.show', $entry->version_id) }}">v{{ $entry->version->number }}</a>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="empty">No recorded actions match this filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $entries->links() }}
    </section>
</x-app-layout>
