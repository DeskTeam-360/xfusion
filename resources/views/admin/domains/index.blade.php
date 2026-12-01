<x-admin-layout>
    <div class="px-5 py-5">
        <div class="mb-5">
            <h1 class="text-2xl font-semibold text-dark dark:text-white">Domains</h1>
            <p class="mt-1 max-w-3xl text-sm text-muted dark:text-darklink">
                Company subdomains
                @if($overview['base']) under <code>{{ $overview['base'] }}</code>@endif:
                which are in use by a company, which are still missing, and which no company owns.
            </p>
        </div>

        <x-admin.ssl-notice />

        @if($overview['error'])
            <x-admin.alert type="warning">{{ $overview['error'] }}</x-admin.alert>
        @elseif(! $automation)
            <x-admin.alert type="warning">
                cPanel is not connected, so only the companies' expected addresses are listed and their state is unknown.
                Set <code>CPANEL_AUTOMATION_ENABLED</code> and the other <code>CPANEL_*</code> values (see <code>config/cpanel.php</code>).
            </x-admin.alert>
        @endif

        @if($overview['base'])
            <div class="grid grid-cols-12 gap-4 mb-5">
                @foreach([
                    ['In use', $overview['counts']['in_use'], '#166534', '#dcfce7'],
                    ['Missing', $overview['counts']['missing'], '#92400e', '#fef3c7'],
                    ['Unused', $overview['counts']['unused'], '#991b1b', '#fee2e2'],
                    ['Need a certificate', collect($overview['rows'])->filter(fn ($r) => $r['status'] === 'in_use' && in_array($r['ssl'], ['none', 'self-signed', 'expired', 'expiring'], true))->count(), '#92400e', '#fef3c7'],
                ] as [$label, $count, $ink, $bg])
                    <div class="lg:col-span-3 md:col-span-6 sm:col-span-12 col-span-12">
                        <div class="card shadow-md h-full">
                            <div class="card-body py-4 flex items-center gap-3">
                                <span style="display:inline-block;min-width:2.5rem;text-align:center;padding:.25rem .7rem;border-radius:999px;font-weight:700;background:{{ $bg }};color:{{ $ink }}">{{ $count }}</span>
                                <span class="text-lg font-semibold">{{ $label }}</span>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="admin-data-table w-full">
                <div class="overflow-x-auto">
                    <table class="admin-table" style="min-width:0; table-layout:auto">
                        <thead>
                            <tr>
                                <th>Domain</th>
                                <th>Company</th>
                                <th>Employees</th>
                                <th>State</th>
                                <th>Certificate</th>
                                <th>Checklist</th>
                                <th style="width:11rem; text-align:right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($overview['rows'] as $row)
                                @php
                                    $badge = [
                                        'in_use' => ['In use', '#dcfce7', '#166534'],
                                        'missing' => ['Missing', '#fef3c7', '#92400e'],
                                        'unused' => ['Unused', '#fee2e2', '#991b1b'],
                                        'unknown' => ['Unknown', '#f3f4f6', '#374151'],
                                        'system' => ['System', '#e0e7ff', '#3730a3'],
                                    ][$row['status']];
                                    $sslBadge = [
                                        'valid' => ['Valid', '#dcfce7', '#166534'],
                                        'expiring' => ['Expiring', '#fef3c7', '#92400e'],
                                        'expired' => ['Expired', '#fee2e2', '#991b1b'],
                                        'self-signed' => ['Self-signed', '#fee2e2', '#991b1b'],
                                        'none' => ['None yet', '#fef3c7', '#92400e'],
                                    ][$row['ssl']] ?? null;
                                @endphp
                                <tr>
                                    <td>
                                        <a href="{{ $row['url'] }}" target="_blank" rel="noopener" class="font-semibold">{{ $row['fqdn'] }}</a>
                                        @if($row['dir'])<div class="text-muted text-xs">{{ $row['dir'] }}</div>@endif
                                    </td>
                                    <td>
                                        @if($row['company'])
                                            <a href="{{ route('company.show-detail', $row['company_id']) }}">{{ $row['company'] }}</a>
                                        @else
                                            <span class="text-muted">{{ $row['status'] === 'system' ? '— system site, not a company' : '— no company' }}</span>
                                        @endif
                                    </td>
                                    <td>{{ $row['employees'] !== null ? number_format($row['employees']) : '—' }}</td>
                                    <td>
                                        <span style="display:inline-block;padding:.15rem .65rem;border-radius:999px;font-size:.8rem;font-weight:600;background:{{ $badge[1] }};color:{{ $badge[2] }}">{{ $badge[0] }}</span>
                                    </td>
                                    <td>
                                        @if($sslBadge)
                                            <span style="display:inline-block;padding:.15rem .65rem;border-radius:999px;font-size:.8rem;font-weight:600;background:{{ $sslBadge[1] }};color:{{ $sslBadge[2] }}">{{ $sslBadge[0] }}</span>
                                            @if($row['ssl_expires'])
                                                @php $daysLeft = (int) floor((strtotime($row['ssl_expires']) - time()) / 86400); @endphp
                                                <div class="text-muted text-xs">until {{ $row['ssl_expires'] }}@if($daysLeft >= 0) ({{ $daysLeft }} {{ \Illuminate\Support\Str::plural('day', $daysLeft) }} left)@endif</div>
                                            @endif
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td style="font-size:.8rem;line-height:1.5">
                                        @if($row['status'] === 'missing' || $row['status'] === 'unknown')
                                            <span class="text-muted">1. Create the subdomain</span>
                                        @elseif(! empty($row['health']))
                                            @foreach(['dns' => 'Name resolves', 'tls' => 'Certificate trusted', 'http' => 'Site answers'] as $key => $label)
                                                @php $step = $row['health']['steps'][$key] ?? null; @endphp
                                                <div title="{{ $step['note'] ?? '' }}" style="color:{{ ($step['ok'] ?? false) ? '#166534' : '#991b1b' }}">{{ ($step['ok'] ?? false) ? '✓' : '✗' }} {{ $label }}</div>
                                            @endforeach
                                            <div class="text-muted" style="font-size:.7rem">checked {{ \Illuminate\Support\Carbon::createFromTimestamp($row['health']['checked_at'])->diffForHumans() }}</div>
                                        @else
                                            <span class="text-muted">Not checked yet — press Re-check</span>
                                        @endif
                                    </td>
                                    <td style="text-align:right">
                                        <div style="display:inline-flex;gap:.4rem;justify-content:flex-end;flex-wrap:wrap">
                                            @if($row['status'] === 'missing')
                                                <form method="post" action="{{ route('domains.create', $row['slug']) }}" data-busy="Creating…">
                                                    @csrf
                                                    <button type="submit" class="xf-act xf-act--primary">Create</button>
                                                </form>
                                            @endif
                                            @if(in_array($row['status'], ['in_use', 'unused'], true))
                                                <form method="post" action="{{ route('domains.check', $row['slug']) }}" data-busy="Checking…">
                                                    @csrf
                                                    <button type="submit" class="xf-act xf-act--soft">Re-check</button>
                                                </form>
                                            @endif
                                            @if($row['status'] === 'unused' && $canRemove)
                                                <form method="post" action="{{ route('domains.remove', $row['slug']) }}" data-busy="Removing…"
                                                      onsubmit="return confirm('Remove {{ $row['fqdn'] }} from cPanel? Nothing uses it.')">
                                                    @csrf
                                                    <button type="submit" class="xf-act xf-act--danger">Remove</button>
                                                </form>
                                            @endif
                                            @if(in_array($row['status'], ['system', 'unknown'], true))
                                                <span class="text-muted">—</span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="py-10 text-center text-muted dark:text-darklink">No company has a custom URL yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <p class="mt-3 text-xs text-muted dark:text-darklink">
                <strong>In use</strong>: a company owns the name and the subdomain exists. <strong>Missing</strong>: a company has the custom URL but the subdomain does not exist in cPanel yet.
                <strong>Unused</strong>: the subdomain exists but no company owns it. <strong>System</strong>: a site of its own (such as the admin) that is not a company subdomain; it is never offered for removal.
                @unless($canRemove) Removing is switched off (<code>CPANEL_DELETE_ON_REMOVE</code>). @endunless
            </p>
        @endif
    </div>

    <style>
        .xf-act { display:inline-flex; align-items:center; gap:.45rem; padding:.4rem .85rem; border:0; border-radius:.5rem; font-size:.82rem; font-weight:600; line-height:1.25; white-space:nowrap; cursor:pointer; transition:opacity .15s, background-color .15s; }
        .xf-act--primary { background:#5d87ff; color:#fff; }
        .xf-act--soft { background:#e3ebff; color:#3b5bdb; }
        .xf-act--danger { background:#fee2e2; color:#b91c1c; }
        .xf-act[disabled] { cursor:progress; }
        .xf-spin { width:.9rem; height:.9rem; border-radius:999px; border:2px solid currentColor; border-right-color:transparent; animation:xf-spin .7s linear infinite; }
        @keyframes xf-spin { to { transform:rotate(360deg); } }
        /* While one domain is being worked on, the rest of the table waits. */
        .xf-table-busy tbody tr:not(.xf-row-busy) { opacity:.45; pointer-events:none; transition:opacity .2s; }
        .xf-table-busy .xf-row-busy { background:#f0f5ff; }
        .xf-checklist-busy { color:#6b7280; font-style:italic; }
        @media (prefers-reduced-motion: reduce) { .xf-spin { animation-duration:1.6s; } }
    </style>
    <script>
        // Re-check / Create / Remove take seconds (DNS, a TLS handshake, cPanel). Show that something is
        // happening right away, and make a second click impossible until the page comes back.
        document.querySelectorAll('form[data-busy]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (form.dataset.sent === '1') { event.preventDefault(); return; }
                // The Remove form asks "are you sure?" first; if that was cancelled, nothing is sent: stay as is.
                if (event.defaultPrevented) { return; }
                form.dataset.sent = '1';

                var table = form.closest('table');
                var row = form.closest('tr');
                if (table) { table.classList.add('xf-table-busy'); }
                if (row) {
                    row.classList.add('xf-row-busy');
                    var checklist = row.children[5];
                    if (checklist) { checklist.innerHTML = '<span class="xf-checklist-busy">Checking DNS, certificate and the site…</span>'; }
                }

                document.querySelectorAll('.xf-act').forEach(function (b) { b.disabled = true; });
                var button = form.querySelector('button[type=submit]');
                if (button) {
                    button.innerHTML = '<span class="xf-spin" aria-hidden="true"></span>' + form.dataset.busy;
                    button.setAttribute('aria-busy', 'true');
                }
            });
        });
        // The back button must not bring the page back frozen in its busy state.
        window.addEventListener('pageshow', function (e) { if (e.persisted) { location.reload(); } });
    </script>
</x-admin-layout>
