{{--
    Database management overview for admin panel users: the live question bank
    and what the section offers. Live numbers come from OverviewController; the
    feature list and the weeks finished come from config/database-management.php
    (a feature is Available once its week is signed off).
--}}
<x-app-layout title="Overview" subtitle="The question bank at a glance">
    <section class="card hero">
        <div>
            <h2>Audit question bank</h2>
            <p class="lead">
                The questions the iAudit app asks during an inspection. Edit them on the Questions page,
                or import and export them as CSV and Excel files.
            </p>
            <div class="row hero-actions">
                <a class="btn primary" href="{{ route('questions.index') }}">Open questions</a>
                <a class="btn" href="{{ route('questions.import.show') }}">Import &amp; export</a>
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

    <section class="card stack">
        <div>
            <h2>Features</h2>
            <p class="sub">What the database management section offers now, and what is coming.</p>
        </div>

        <ul class="features">
            @foreach ($capabilities as $capability)
                <li>
                    <span>{{ $capability['label'] }}</span>
                    <span class="row">
                        @if ($capability['week'] <= $weeksDone)
                            <span class="pill good">Available</span>
                            @if ($capability['route'])
                                <a class="btn link sm" href="{{ route($capability['route']) }}">Open</a>
                            @endif
                        @else
                            <span class="pill lav">Coming soon</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    </section>
</x-app-layout>
