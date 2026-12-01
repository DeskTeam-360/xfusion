<x-admin-layout>
    @php
        $plugin = $result['plugin'];
        $migrations = $result['migrations'];
        $schema = $result['schema'];
        $problems = collect($schema['tables'])->filter(fn ($t) => $t['status'] !== 'ok')->values();

        $pluginBadge = [
            'ok' => ['Up to date', '#dcfce7', '#166534'],
            'outdated' => ['Older than expected', '#fee2e2', '#991b1b'],
            'newer' => ['Newer than expected', '#fef3c7', '#92400e'],
            'unknown' => ['Not reported', '#f3f4f6', '#374151'],
        ][$plugin['status']];
        $migrationBadge = [
            'ok' => ['All run', '#dcfce7', '#166534'],
            'pending' => $schema['ok']
                ? [count($migrations['pending']).' not recorded', '#fef3c7', '#92400e']
                : [count($migrations['pending']).' pending', '#fee2e2', '#991b1b'],
            'unknown' => ['Could not check', '#f3f4f6', '#374151'],
        ][$migrations['status']];
        $schemaBadge = $schema['ok']
            ? ['Complete', '#dcfce7', '#166534']
            : [$problems->count().' with problems', '#fee2e2', '#991b1b'];
    @endphp

    <div class="px-5 py-5">
        <div class="mb-5">
            <h1 class="text-2xl font-semibold text-dark dark:text-white">System check</h1>
            <p class="mt-1 max-w-3xl text-sm text-muted dark:text-darklink">
                Is everything installed and up to date: the WordPress plugin version, the Laravel migrations and the shared-database
                tables FUSION needs. Read-only; reload the page to check again.
            </p>
        </div>

        <div class="card shadow-md mb-4">
            <div class="card-body py-4 flex items-center gap-3 flex-wrap">
                <span class="text-lg font-semibold">System version</span>
                @if($result['system']['version'])
                    <span style="display:inline-block;padding:.15rem .8rem;border-radius:999px;font-weight:700;background:#e0e7ff;color:#3730a3">{{ $result['system']['version'] }}</span>
                    @if($result['system']['updated'])
                        <span class="text-muted text-xs">last changed {{ \Illuminate\Support\Carbon::createFromTimestamp($result['system']['updated'])->toDateString() }}</span>
                    @endif
                @else
                    <span class="text-muted text-sm">not set yet</span>
                @endif
                <span class="text-muted text-xs">Set in WordPress: Settings &rsaquo; FUSION System Version. The whole system (WordPress, Laravel, AI service), not the plugin.</span>
            </div>
        </div>

        @if($result['ok'])
            <div class="alert alert-success mb-4" role="alert"><strong>Everything is in order.</strong></div>
        @else
            <div class="alert alert-warning mb-4" role="alert"><strong>Something needs attention.</strong> See the cards below.</div>
        @endif
        @if($result['ok'] && $migrations['status'] === 'pending')
            <div class="alert alert-info mb-4" role="alert">{{ count($migrations['pending']) }} migrations are not recorded as run, but every table FUSION needs exists. See the note below before running anything.</div>
        @endif

        <div class="grid grid-cols-12 gap-4 mb-5">
            @foreach([
                ['WordPress plugin', $pluginBadge, $plugin['installed'] ? 'v'.$plugin['installed'] : 'no version reported'],
                ['Laravel migrations', $migrationBadge, null],
                ['Database tables', $schemaBadge, count($schema['tables']).' tables checked'],
            ] as [$label, $badge, $note])
                <div class="lg:col-span-4 md:col-span-4 sm:col-span-12 col-span-12">
                    <div class="card shadow-md h-full">
                        <div class="card-body py-4">
                            <div class="text-lg font-semibold mb-2">{{ $label }}</div>
                            <span style="display:inline-block;padding:.15rem .7rem;border-radius:999px;font-size:.85rem;font-weight:600;background:{{ $badge[1] }};color:{{ $badge[2] }}">{{ $badge[0] }}</span>
                            @if($note)<div class="text-muted text-xs mt-2">{{ $note }}</div>@endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card shadow-md mb-5">
            <div class="card-body">
                <h2 class="text-lg font-semibold mb-2">WordPress plugin</h2>
                <table class="admin-table" style="min-width:0;table-layout:auto">
                    <tbody>
                        <tr><td style="width:14rem">Installed (as reported by WordPress)</td><td><strong>{{ $plugin['installed'] ?? '—' }}</strong>@if($plugin['since']) <span class="text-muted text-xs">since {{ \Illuminate\Support\Carbon::createFromTimestamp($plugin['since'])->toDateString() }}</span>@endif</td></tr>
                        <tr><td>Expected by Laravel</td><td><strong>{{ $plugin['expected'] ?: '—' }}</strong> <span class="text-muted text-xs"><code>plugin_version</code> in <code>config/fusion_schema.php</code></span></td></tr>
                    </tbody>
                </table>
                <p class="mt-3 text-sm text-muted dark:text-darklink">
                    @if($plugin['status'] === 'ok')
                        The plugin on WordPress is the version this Laravel code expects.
                    @elseif($plugin['status'] === 'outdated')
                        WordPress runs an older plugin than this Laravel code expects. Pull the plugin on the WordPress server (the same environment as this Laravel).
                    @elseif($plugin['status'] === 'newer')
                        WordPress runs a newer plugin than Laravel lists. If Laravel now depends on it, raise <code>plugin_version</code> in <code>config/fusion_schema.php</code>.
                    @else
                        The plugin has not reported a version yet. It does so on the first page load after it is updated to a release that includes
                        <code>plugin-version-report.php</code>; open any page of the WordPress site, then reload this page.
                    @endif
                </p>
            </div>
        </div>

        @if($migrations['status'] === 'pending')
            <div class="card shadow-md mb-5">
                <div class="card-body">
                    <h2 class="text-lg font-semibold mb-2">Migrations {{ $schema['ok'] ? 'not recorded as run' : 'not run yet' }} ({{ count($migrations['pending']) }})</h2>
                    <ul style="margin-left:1.2rem;list-style:disc" class="text-sm">
                        @foreach($migrations['pending'] as $name)<li><code>{{ $name }}</code></li>@endforeach
                    </ul>
                    @if($schema['ok'])
                        <p class="mt-3 text-sm text-muted dark:text-darklink">
                            All required tables and columns exist, so these were most likely applied by hand (SQL files) and never recorded.
                            <strong>Do not run <code>php artisan migrate</code> blindly</strong>: it would try to create tables that already exist.
                            Preview first with <code>php artisan migrate --pretend</code>.
                        </p>
                    @else
                        <p class="mt-3 text-sm text-muted dark:text-darklink">Some required tables are missing (see below). Preview with <code>php artisan migrate --pretend</code>, then run <code>php artisan migrate</code> on the Laravel server.</p>
                    @endif
                </div>
            </div>
        @endif

        <div class="card shadow-md">
            <div class="card-body">
                <h2 class="text-lg font-semibold mb-2">Database tables</h2>
                @if($schema['ok'])
                    <p class="text-sm">All {{ count($schema['tables']) }} required tables and their columns exist.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="admin-table" style="min-width:0;table-layout:auto">
                            <thead><tr><th>Table</th><th>Problem</th><th>Missing columns</th><th>Fix</th></tr></thead>
                            <tbody>
                                @foreach($problems as $t)
                                    <tr>
                                        <td><code>{{ $t['table'] }}</code><div class="text-muted text-xs">needed by {{ $t['model'] }}</div></td>
                                        <td>{{ $t['status'] === 'missing_table' ? 'Table is missing' : 'Columns are missing' }}</td>
                                        <td>{{ $t['missing'] ? implode(', ', $t['missing']) : '—' }}</td>
                                        <td>
                                            @if($t['sql_hint'])
                                                Run <code>{{ $t['sql_hint'] }}</code>
                                            @else
                                                <span class="text-muted">No SQL file lists this table; add the table or column to the database by hand.</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-admin-layout>
