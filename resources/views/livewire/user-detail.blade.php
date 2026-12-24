@php
    $gaugeMax = \App\Livewire\UserDetail::SCORING_GROUP_GAUGE_MAX;
    $zoneRedBelow = \App\Livewire\UserDetail::SCORING_GAUGE_ZONE_RED_BELOW;
    $zoneAmberBelow = \App\Livewire\UserDetail::SCORING_GAUGE_ZONE_AMBER_BELOW;
    $gaugeArcSegments = \App\Livewire\UserDetail::scoringGaugeArcSegmentPaths();

    // Brand colours of the platform (same as the WordPress side).
    $navy = '#1e2a52';
    $green = '#5f9a3f';

    $name = $identity['name'] ?? '—';
    $initials = collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';

    $totalDone = collect($courseProgress)->sum('completed');
    $totalTopics = collect($courseProgress)->sum('total');
    $overallPercent = $totalTopics > 0 ? (int) round($totalDone / $totalTopics * 100) : 0;
    $coursesStarted = collect($courseProgress)->where('completed', '>', 0)->count();

    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
@endphp

<div class="w-full" style="display:flex;flex-direction:column;gap:1.5rem">

    {{-- ===== Profile ===== --}}
    <section class="card shadow-md" style="overflow:hidden">
        <div style="height:5rem;background:linear-gradient(120deg,#141d3d 0%,{{ $navy }} 55%,{{ $green }} 140%)"></div>
        <div class="card-body" style="padding-top:0">
            <div style="display:flex;flex-wrap:wrap;align-items:flex-end;gap:1.25rem;margin-top:-2.25rem">
                <div style="width:4.5rem;height:4.5rem;border-radius:999px;display:flex;align-items:center;justify-content:center;font-size:1.5rem;font-weight:700;color:#fff;background:linear-gradient(135deg,{{ $navy }},{{ $green }});border:4px solid #fff;box-shadow:0 2px 8px rgba(0,0,0,.15)">{{ $initials }}</div>
                <div style="flex:1;min-width:14rem;padding-top:2.5rem">
                    <h2 class="text-dark dark:text-white" style="margin:0;font-size:1.4rem;font-weight:700;line-height:1.2">{{ $name }}</h2>
                    <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.5rem">
                        @if(($identity['role'] ?? '—') !== '—')
                            <span style="padding:.15rem .7rem;border-radius:999px;font-size:.78rem;font-weight:600;background:#e0e7ff;color:#3730a3">{{ $identity['role'] }}</span>
                        @endif
                        @if(($identity['sub_role'] ?? '') !== '')
                            <span style="padding:.15rem .7rem;border-radius:999px;font-size:.78rem;font-weight:600;background:#e0e7ff;color:#3730a3">{{ $identity['sub_role'] }}</span>
                        @endif
                        @if(($identity['company'] ?? '—') !== '—')
                            <span style="padding:.15rem .7rem;border-radius:999px;font-size:.78rem;font-weight:600;background:#dcfce7;color:#166534">{{ $identity['company'] }}</span>
                        @endif
                    </div>
                </div>
            </div>
            <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(14rem,1fr));gap:1rem 2rem;margin:1.5rem 0 0">
                @foreach([['Email', $identity['email'] ?? '—'], ['Username', $identity['login'] ?? '—'], ['Nicename', $identity['nicename'] ?? '—']] as [$label, $value])
                    <div>
                        <dt class="text-muted dark:text-darklink" style="font-size:.72rem;font-weight:600;text-transform:uppercase;letter-spacing:.04em">{{ $label }}</dt>
                        <dd class="text-dark dark:text-white" style="margin:.15rem 0 0;word-break:break-all">{{ $value !== '' ? $value : '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>

    {{-- ===== Company history (who sees which entries) ===== --}}
    <section class="card shadow-md">
        <div class="card-body">
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:baseline;gap:.5rem;margin-bottom:.75rem">
                <h2 class="text-dark dark:text-white" style="margin:0;font-size:1.1rem;font-weight:600">Company history</h2>
                <span class="text-muted dark:text-darklink" style="font-size:.8rem">{{ number_format($entryTotals['total']) }} active entries, {{ number_format($entryTotals['stamped']) }} stamped with a company</span>
            </div>
            <p class="text-muted dark:text-darklink" style="margin:0 0 1rem;font-size:.82rem">
                This page always shows all of this person's data. A company's pages (dashboard, Company detail, Report) count only the entries in the last column: entries stamped with that company, or made while the person was in it.
            </p>
            @if(count($companyHistory) === 0)
                <p class="text-muted dark:text-darklink" style="margin:0;font-size:.88rem">No company history recorded yet (the history table is missing, or this person has never been in a company).</p>
            @else
                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.86rem">
                        <thead>
                            <tr style="border-bottom:2px solid #e5e7eb">
                                <th class="text-muted dark:text-darklink" style="text-align:left;padding:.5rem .6rem;font-size:.72rem;text-transform:uppercase;letter-spacing:.04em">Company</th>
                                <th class="text-muted dark:text-darklink" style="text-align:left;padding:.5rem .6rem;font-size:.72rem;text-transform:uppercase;letter-spacing:.04em">Joined (UTC)</th>
                                <th class="text-muted dark:text-darklink" style="text-align:left;padding:.5rem .6rem;font-size:.72rem;text-transform:uppercase;letter-spacing:.04em">Left (UTC)</th>
                                <th class="text-muted dark:text-darklink" style="text-align:right;padding:.5rem .6rem;font-size:.72rem;text-transform:uppercase;letter-spacing:.04em">Entries counted for this company</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($companyHistory as $stay)
                                <tr style="border-bottom:1px solid #f3f4f6">
                                    <td class="text-dark dark:text-white" style="padding:.55rem .6rem;font-weight:600">
                                        @if(! empty($stay['company_id']))
                                            <a href="{{ route('company.dashboard', $stay['company_id']) }}" title="Open this company's dashboard" style="color:#3b5bdb;text-decoration:none">{{ $stay['company'] }} <span aria-hidden="true">&rarr;</span></a>
                                        @else
                                            {{ $stay['company'] }}
                                        @endif
                                        @if($stay['left'] === null)
                                            <span style="margin-left:.35rem;padding:.05rem .5rem;border-radius:999px;font-size:.7rem;font-weight:700;background:#dcfce7;color:#166534">current</span>
                                        @endif
                                    </td>
                                    <td class="text-dark dark:text-white" style="padding:.55rem .6rem;white-space:nowrap">{{ $stay['joined'] ?? '—' }}</td>
                                    <td class="text-dark dark:text-white" style="padding:.55rem .6rem;white-space:nowrap">{{ $stay['left'] ?? '—' }}</td>
                                    <td class="text-dark dark:text-white" style="padding:.55rem .6rem;text-align:right;font-weight:700;font-variant-numeric:tabular-nums">{{ number_format($stay['counted']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    {{-- ===== Which company's view ===== --}}
    @if(count($companyHistory) > 0)
        @php
            $viewing = collect($companyHistory)->firstWhere('company_id', $viewCompanyId);
            $isCurrentView = $viewCompanyId === $currentCompanyId;
        @endphp
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;padding:.75rem 1rem;border-radius:.75rem;border:1px solid {{ $isCurrentView ? '#c7d2fe' : '#fcd34d' }};background:{{ $isCurrentView ? '#eef2ff' : '#fffbeb' }}">
            <span style="font-size:.85rem;font-weight:600;color:{{ $isCurrentView ? '#3730a3' : '#92400e' }}">
                Progress and answers below:
                {{ $viewing['company'] ?? 'no company' }}{{ $isCurrentView ? ' (current company)' : ' (a company this person left)' }}
            </span>
            <span style="flex:1"></span>
            @foreach(collect($companyHistory)->unique('company_id') as $stay)
                @if(! empty($stay['company_id']))
                    <button type="button" wire:click="viewCompany({{ $stay['company_id'] }})" wire:loading.attr="disabled"
                            style="padding:.3rem .8rem;border-radius:999px;font-size:.78rem;font-weight:600;cursor:pointer;border:1px solid {{ $stay['company_id'] === $viewCompanyId ? '#3b5bdb' : '#d1d5db' }};background:{{ $stay['company_id'] === $viewCompanyId ? '#3b5bdb' : '#fff' }};color:{{ $stay['company_id'] === $viewCompanyId ? '#fff' : '#374151' }}">
                        {{ $stay['company'] }}{{ $stay['left'] === null ? ' · current' : '' }}
                    </button>
                @endif
            @endforeach
        </div>
    @endif

    {{-- ===== At a glance ===== --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(11rem,1fr));gap:1rem">
        @foreach([
            ['Overall progress', $overallPercent.'%', $totalDone.' of '.number_format($totalTopics).' topics', $green],
            ['Courses started', $coursesStarted.' / '.count($courseProgress), 'with at least one topic done', $navy],
            ['Topics completed', number_format($totalDone), 'across all courses', $navy],
            ['Scoring groups', count($scoringGroups), 'with a gauge below', $navy],
        ] as [$label, $value, $note, $accent])
            <div class="card shadow-md" style="border-top:3px solid {{ $accent }}">
                <div class="card-body" style="padding:1rem 1.25rem">
                    <div class="text-muted dark:text-darklink" style="font-size:.72rem;font-weight:600;text-transform:uppercase;letter-spacing:.04em">{{ $label }}</div>
                    <div class="text-dark dark:text-white" style="font-size:1.75rem;font-weight:700;line-height:1.2;margin-top:.15rem">{{ $value }}</div>
                    <div class="text-muted dark:text-darklink" style="font-size:.8rem">{{ $note }}</div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- ===== Course progress ===== --}}
    <section class="card shadow-md">
        <div class="card-body">
            <h2 class="text-dark dark:text-white" style="margin:0 0 .15rem;font-size:1.1rem;font-weight:600">Course progress</h2>
            <p class="text-muted dark:text-darklink" style="margin:0 0 1.25rem;font-size:.85rem">Completed topics against the published topics of each LearnDash course.</p>

            @if (count($courseProgress) === 0)
                <p class="text-muted dark:text-darklink" style="font-size:.9rem">No course progress yet (<code>_sfwd-course_progress</code> is empty for this person).</p>
            @else
                <div style="display:flex;flex-direction:column;gap:1rem">
                    @foreach ($courseProgress as $row)
                        <div>
                            <div style="display:flex;justify-content:space-between;align-items:baseline;gap:1rem;margin-bottom:.35rem">
                                <span class="text-dark dark:text-white" style="font-weight:600">{{ $row['title'] }}</span>
                                <span class="text-muted dark:text-darklink" style="font-size:.85rem;white-space:nowrap">{{ $row['completed'] }} / {{ $row['total'] }} topics &middot; <strong style="color:{{ $row['percent'] > 0 ? $green : '#9ca3af' }}">{{ $row['percent'] }}%</strong></span>
                            </div>
                            <div style="height:.6rem;border-radius:999px;background:#e5e7eb;overflow:hidden" role="progressbar" aria-valuenow="{{ $row['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $row['title'] }}">
                                {{-- At least a sliver, so a started course is visible even at 1%. --}}
                                <div style="height:100%;width:{{ $row['percent'] > 0 ? max($row['percent'], 2) : 0 }}%;border-radius:999px;background:linear-gradient(90deg,{{ $green }},#7cb356)"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    {{-- ===== Scoring groups ===== --}}
    <section class="card shadow-md">
        <div class="card-body">
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:1rem;margin-bottom:1.25rem">
                <div style="max-width:42rem">
                    <h2 class="text-dark dark:text-white" style="margin:0 0 .15rem;font-size:1.1rem;font-weight:600">Course scoring groups</h2>
                    <p class="text-muted dark:text-darklink" style="margin:0;font-size:.85rem">
                        From this person's latest active Gravity Forms answer to each configured field. The needle shows the group average on a 0&ndash;{{ (int) $gaugeMax }} scale.
                    </p>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                    <span style="padding:.2rem .7rem;border-radius:999px;font-size:.75rem;font-weight:600;background:#fee2e2;color:#991b1b">Needs improvement &lt; {{ $fmt($zoneRedBelow) }}</span>
                    <span style="padding:.2rem .7rem;border-radius:999px;font-size:.75rem;font-weight:600;background:#fef3c7;color:#92400e">Progressing {{ $fmt($zoneRedBelow) }}&ndash;{{ $fmt($zoneAmberBelow) }}</span>
                    <span style="padding:.2rem .7rem;border-radius:999px;font-size:.75rem;font-weight:600;background:#dcfce7;color:#166534">Excellent &ge; {{ $fmt($zoneAmberBelow) }}</span>
                </div>
            </div>

            @if (count($scoringGroups) === 0)
                <p class="text-muted dark:text-darklink" style="font-size:.9rem">No scoring groups are configured, or all of them have no fields.</p>
            @else
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(12rem,1fr));gap:1rem">
                    @foreach ($scoringGroups as $group)
                        @php
                            $isOpen = in_array($group['id'], $openGroups, true);
                            $overScale = $group['average'] !== null && $group['average'] > $gaugeMax;
                            $zoneBg = ['#dc2626' => '#fee2e2', '#ca8a04' => '#fef3c7', '#16a34a' => '#dcfce7'][$group['gauge_needle_color']] ?? '#f3f4f6';
                        @endphp
                        <div style="display:flex;flex-direction:column;align-items:center;text-align:center;padding:1rem .75rem;border:1px solid {{ $isOpen ? $green : '#e5e7eb' }};border-radius:.75rem;background:#fff;box-shadow:{{ $isOpen ? '0 0 0 3px rgba(95,154,63,.18)' : '0 1px 2px rgba(0,0,0,.04)' }};transition:box-shadow .15s,border-color .15s">
                            <svg viewBox="0 0 220 130" role="img" aria-label="{{ $group['title'] }}: {{ $group['average'] ?? 'no data' }} on a scale of 0 to {{ (int) $gaugeMax }}" style="width:100%;max-width:9rem;height:auto">
                                @foreach ($gaugeArcSegments as $seg)
                                    <path d="{{ $seg['d'] }}" fill="none" stroke="{{ $seg['stroke'] }}" stroke-width="12" stroke-linecap="round"/>
                                @endforeach
                                @for ($i = 0; $i <= 5; $i++)
                                    @php
                                        $theta = pi() * (1 - $i / 5);
                                        $lx = 110 + 50 * cos($theta);
                                        $ly = 110 - 50 * sin($theta);
                                    @endphp
                                    <text x="{{ $lx }}" y="{{ $ly + 4 }}" text-anchor="middle" fill="#9ca3af" font-size="12" font-weight="600">{{ $i }}</text>
                                @endfor
                                <g transform="rotate({{ number_format($group['gauge_needle_deg'], 2, '.', '') }} 110 110)">
                                    <line x1="110" y1="112" x2="110" y2="40" stroke="{{ $navy }}" stroke-width="4" stroke-linecap="round"/>
                                </g>
                                <circle cx="110" cy="110" r="8" fill="{{ $navy }}"/>
                                <circle cx="110" cy="110" r="3.5" fill="#fff"/>
                            </svg>

                            <h3 title="{{ $group['title'] }}" style="margin:.5rem 0 0;font-size:.85rem;font-weight:600;line-height:1.25;color:#111827;min-height:2.1rem;display:flex;align-items:center">{{ $group['title'] }}</h3>

                            @if ($group['average'] !== null)
                                <div style="font-size:1.6rem;font-weight:700;line-height:1.2;color:{{ $group['gauge_needle_color'] }}">{{ $fmt($group['average']) }}</div>
                                <span style="margin-top:.25rem;padding:.1rem .6rem;border-radius:999px;font-size:.72rem;font-weight:600;background:{{ $zoneBg }};color:{{ $group['gauge_needle_color'] }}">{{ $group['gauge_zone_label'] }}</span>
                                @if ($overScale)
                                    <span style="margin-top:.35rem;font-size:.7rem;line-height:1.3;color:#92400e" title="The average is above the 0-{{ (int) $gaugeMax }} scale, so the needle stops at {{ (int) $gaugeMax }}. The stored answers may be percentages.">above the scale</span>
                                @endif
                            @else
                                <div style="font-size:1.1rem;font-weight:600;color:#9ca3af;margin-top:.25rem">No data</div>
                            @endif

                            <div style="margin-top:.5rem;font-size:.75rem;color:#6b7280">{{ $group['responses_answered'] }} of {{ $group['total_fields'] }} scored</div>

                            <button type="button" wire:click="toggleGroup({{ $group['id'] }})" wire:loading.attr="disabled"
                                    style="margin-top:.75rem;padding:.3rem .85rem;border-radius:999px;border:1px solid {{ $isOpen ? $green : '#d1d5db' }};background:{{ $isOpen ? $green : '#fff' }};color:{{ $isOpen ? '#fff' : '#374151' }};font-size:.75rem;font-weight:600;cursor:pointer">
                                {{ $isOpen ? 'Hide fields' : 'Show fields' }}
                            </button>
                        </div>
                    @endforeach
                </div>

                {{-- Field-by-field tables, one per opened group (built only when opened). --}}
                @foreach ($scoringGroups as $group)
                    @if (in_array($group['id'], $openGroups, true))
                        @php
                            $allRows = $this->rowsFor($group['id']);
                            $isFilled = static fn (array $r): bool => $r['value'] !== '—';
                            $filledCount = count(array_filter($allRows, $isFilled));
                            $emptyCount = count($allRows) - $filledCount;

                            // Per form: how many of its fields are answered (for the form headings).
                            $perForm = [];
                            foreach ($allRows as $r) {
                                $perForm[$r['form_title']]['total'] = ($perForm[$r['form_title']]['total'] ?? 0) + 1;
                                $perForm[$r['form_title']]['filled'] = ($perForm[$r['form_title']]['filled'] ?? 0) + ($isFilled($r) ? 1 : 0);
                            }

                            $needle = mb_strtolower(trim($fieldSearch));
                            $fieldRows = array_values(array_filter($allRows, function (array $r) use ($isFilled, $needle) {
                                if ($this->fieldFilter === 'filled' && ! $isFilled($r)) {
                                    return false;
                                }
                                if ($this->fieldFilter === 'empty' && $isFilled($r)) {
                                    return false;
                                }

                                return $needle === '' || str_contains(mb_strtolower($r['form_title'].' '.$r['field_label'].' '.$r['value']), $needle);
                            }));
                        @endphp
                        <div wire:key="fields-{{ $group['id'] }}" style="margin-top:1.5rem;border:1px solid #e5e7eb;border-radius:.75rem;overflow:hidden;background:#fff">
                            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.5rem;padding:.85rem 1.1rem;background:#f9fafb;border-bottom:1px solid #e5e7eb">
                                <div>
                                    <h3 style="margin:0;font-size:.95rem;font-weight:600;color:#111827">{{ $group['title'] }}</h3>
                                    @if (! empty($group['description']))
                                        <p style="margin:.15rem 0 0;font-size:.8rem;color:#6b7280">{{ $group['description'] }}</p>
                                    @endif
                                </div>
                                <span style="font-size:.78rem;color:#6b7280">{{ $group['responses_answered'] }} of {{ $group['total_fields'] }} scored</span>
                            </div>

                            {{-- Filter: all / filled in / not filled in, plus a text search --}}
                            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;padding:.7rem 1.1rem;border-bottom:1px solid #e5e7eb">
                                @foreach ([['all', 'All', count($allRows)], ['filled', 'Filled in', $filledCount], ['empty', 'Not filled in', $emptyCount]] as [$key, $label, $n])
                                    @php $on = $fieldFilter === $key; @endphp
                                    <button type="button" wire:click="setFieldFilter('{{ $key }}')"
                                            style="padding:.3rem .8rem;border-radius:999px;border:1px solid {{ $on ? $green : '#d1d5db' }};background:{{ $on ? $green : '#fff' }};color:{{ $on ? '#fff' : '#374151' }};font-size:.78rem;font-weight:600;cursor:pointer">
                                        {{ $label }} <span style="opacity:.8">{{ number_format($n) }}</span>
                                    </button>
                                @endforeach
                                <input type="search" wire:model.live.debounce.300ms="fieldSearch" placeholder="Search form, field or answer…"
                                       style="margin-left:auto;min-width:14rem;flex:0 1 20rem;padding:.35rem .75rem;border:1px solid #d1d5db;border-radius:.5rem;font-size:.82rem">
                            </div>

                            <p style="margin:0;padding:.55rem 1.1rem;font-size:.78rem;color:#6b7280;background:#fffbeb;border-bottom:1px solid #fde68a">
                                Only whole-number answers from 1 to 5 are scores. The group value is the weighted mean: sum(score &times; weight) &divide; sum(weight). Other answers are listed but not counted.
                            </p>

                            <div style="max-height:34rem;overflow:auto">
                                <table style="width:100%;border-collapse:collapse;font-size:.85rem;table-layout:fixed">
                                    <colgroup>
                                        <col style="width:58%"><col style="width:32%"><col style="width:10%">
                                    </colgroup>
                                    <thead>
                                        <tr style="position:sticky;top:0;z-index:1;background:#fff;box-shadow:0 1px 0 #e5e7eb">
                                            <th style="text-align:left;padding:.6rem 1.1rem;font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:#6b7280">Field</th>
                                            <th style="text-align:left;padding:.6rem 1.1rem;font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:#6b7280">Answer</th>
                                            <th style="text-align:right;padding:.6rem 1.1rem;font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:#6b7280">Weight</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php $previousForm = null; @endphp
                                        @forelse ($fieldRows as $r)
                                            @if ($r['form_title'] !== $previousForm)
                                                @php $previousForm = $r['form_title']; @endphp
                                                <tr>
                                                    <td colspan="3" style="padding:.6rem 1.1rem;background:#eef2ff;border-top:1px solid #e0e7ff;border-bottom:1px solid #e0e7ff">
                                                        <span style="font-weight:600;color:{{ $navy }}">{{ $r['form_title'] }}</span>
                                                        <span style="margin-left:.5rem;font-size:.75rem;color:#6b7280">{{ $perForm[$r['form_title']]['filled'] }} of {{ $perForm[$r['form_title']]['total'] }} filled in</span>
                                                    </td>
                                                </tr>
                                            @endif
                                            <tr style="border-bottom:1px solid #f3f4f6">
                                                <td style="padding:.55rem 1.1rem;color:#111827;vertical-align:top;overflow-wrap:anywhere">{{ $r['field_label'] }}</td>
                                                <td style="padding:.55rem 1.1rem;vertical-align:top;overflow-wrap:anywhere">
                                                    @if ($r['numeric'] !== null)
                                                        <span title="Counts toward the group average" style="display:inline-block;min-width:1.6rem;text-align:center;padding:.05rem .5rem;border-radius:999px;font-weight:700;background:#dcfce7;color:#166534">{{ (int) $r['numeric'] }}</span>
                                                    @elseif ($r['value'] === '—')
                                                        <span title="Not answered" style="color:#9ca3af">&mdash;</span>
                                                    @else
                                                        <span title="Not a 1-5 score, so it does not count" style="color:#111827">{{ $r['value'] }}</span>
                                                    @endif
                                                </td>
                                                <td style="padding:.55rem 1.1rem;vertical-align:top;text-align:right;color:#6b7280;font-variant-numeric:tabular-nums">{{ $fmt($r['weight']) }}</td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="3" style="padding:1.5rem;text-align:center;color:#6b7280">No fields match this filter.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                @endforeach
            @endif
        </div>
    </section>
</div>
