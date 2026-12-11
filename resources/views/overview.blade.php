{{--
    Database management overview for admin panel users: the live question bank,
    with numbers from OverviewController. The feature list (Available / Coming
    soon) was removed on request on 2026-12-11.
--}}
<x-app-layout title="Database management" subtitle="The question bank at a glance">
    <section class="card hero">
        <div>
            <h2>Audit question bank</h2>
            <p class="lead">
                The questions the iAudit app asks during an inspection. Edit them on the Questions page,
                or import and export them as CSV and Excel files.
            </p>
            <div class="row hero-actions">
                <a class="btn primary" href="{{ route('questions.index') }}">Open questions</a>
                @can('import-export')
                    <a class="btn" href="{{ route('questions.import.show') }}">Import &amp; export</a>
                @endcan
            </div>
        </div>

        <div class="try">
            <h3>Live question bank</h3>
            <dl class="stats">
                @foreach ($stats as $label => $value)
                    <div>
                        <dt>{{ $label }}</dt>
                        <dd>{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>
</x-app-layout>
