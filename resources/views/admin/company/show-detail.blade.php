<x-admin-layout>
    @php
        $wpBase = \App\Support\WordpressPublicUrl::base();
        $websiteModules = ['arp' => 'ARP', 'arr' => 'ARR', 'qbr' => 'QBR', 'irr' => 'IRR', '1on1' => '1-on-1'];
        $navy = '#1e2a52';
        $green = '#5f9a3f';

        $leaderUser = \App\Models\User::find($company->user_id);
        $leaderName = $leaderUser ? (string) $leaderUser->user_nicename : null;
        $logoUrl = $company->logo_url ? \Illuminate\Support\Facades\Storage::url($company->logo_url) : null;
        $initial = mb_strtoupper(mb_substr(trim((string) $company->title) ?: '?', 0, 1));
        $tenantUrl = filled($company->slug) ? \App\Support\WordpressPublicUrl::tenantUrl($company->slug) : null;
        $tenantBase = \App\Support\WordpressPublicUrl::tenantBase();
        $employeeCount = $company->companyEmployees()->count();
        $groupCount = \App\Models\CompanyGroup::query()->where('company_id', $company->id)->count();
    @endphp

    <div class="px-5 py-5" style="display:flex;flex-direction:column;gap:1.5rem">

        {{-- ===== Header ===== --}}
        <section class="card shadow-md" style="overflow:hidden">
            <div style="height:4.5rem;background:linear-gradient(120deg,#141d3d 0%,{{ $navy }} 55%,{{ $green }} 140%)"></div>
            <div class="card-body" style="padding-top:0">
                <div style="display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:1rem;margin-top:-2rem">
                    <div style="display:flex;align-items:flex-end;gap:1rem;min-width:0">
                        @if($logoUrl)
                            <img src="{{ $logoUrl }}" alt="" style="width:6rem;height:4.5rem;object-fit:contain;background:#fff;border:3px solid #fff;border-radius:.75rem;box-shadow:0 2px 8px rgba(0,0,0,.15);padding:.35rem">
                        @else
                            <div style="width:4.5rem;height:4.5rem;border-radius:.75rem;display:flex;align-items:center;justify-content:center;font-size:1.6rem;font-weight:700;color:#fff;background:linear-gradient(135deg,{{ $navy }},{{ $green }});border:3px solid #fff;box-shadow:0 2px 8px rgba(0,0,0,.15)">{{ $initial }}</div>
                        @endif
                        <div style="min-width:0;padding-bottom:.25rem">
                            <h1 class="text-dark dark:text-white" style="margin:2.25rem 0 0;font-size:1.4rem;font-weight:700;line-height:1.2">{{ $company->title }}</h1>
                        </div>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:.5rem;padding-top:2.5rem">
                        <x-admin.action :href="route('company.edit', $id)" variant="primary">Edit</x-admin.action>
                        <x-admin.action :href="route('company.show', $id)" variant="soft">Employees</x-admin.action>
                        <x-admin.action :href="route('company.dashboard', $id)" variant="warning">Dashboard</x-admin.action>
                        <x-admin.action :href="route('company.index')" variant="outline">&larr; All companies</x-admin.action>
                    </div>
                </div>

                <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(14rem,1fr));gap:1rem 2rem;margin:1.25rem 0 0">
                    <div>
                        <dt class="text-muted dark:text-darklink" style="font-size:.72rem;font-weight:600;text-transform:uppercase;letter-spacing:.04em">Custom URL</dt>
                        <dd style="margin:.2rem 0 0">
                            @if($tenantUrl)
                                <a href="{{ $tenantUrl }}" target="_blank" rel="noopener" style="display:inline-block;padding:.1rem .65rem;border-radius:999px;font-size:.82rem;font-weight:600;background:#dcfce7;color:#166534;text-decoration:none;overflow-wrap:anywhere">{{ $tenantBase ? $company->slug.'.'.$tenantBase : $company->slug }}</a>
                            @elseif(filled($company->slug))
                                <code>{{ $company->slug }}</code>
                            @else
                                <span style="color:#9ca3af">Not set</span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted dark:text-darklink" style="font-size:.72rem;font-weight:600;text-transform:uppercase;letter-spacing:.04em">Leader</dt>
                        <dd class="text-dark dark:text-white" style="margin:.2rem 0 0">{{ $leaderName ?? 'User has been deleted' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted dark:text-darklink" style="font-size:.72rem;font-weight:600;text-transform:uppercase;letter-spacing:.04em">Website</dt>
                        <dd style="margin:.2rem 0 0;overflow-wrap:anywhere">
                            @if(preg_match('#^https?://#i', (string) $company->company_url))
                                <a href="{{ $company->company_url }}" target="_blank" rel="noopener" style="color:#2563eb">{{ $company->company_url }}</a>
                            @else
                                <span style="color:#9ca3af">Not set</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </div>
        </section>

        {{-- ===== Open on website ===== --}}
        <section class="card shadow-md">
            <div class="card-body" style="padding-top:1rem;padding-bottom:1rem">
                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.75rem 1.25rem">
                    <div>
                        <h2 class="text-dark dark:text-white" style="margin:0;font-size:1rem;font-weight:600">Open on the website</h2>
                        <p class="text-muted dark:text-darklink" style="margin:.1rem 0 0;font-size:.8rem">Opens in a new tab, signed in as you.</p>
                    </div>
                    @if(filled($company->slug))
                        <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-left:auto">
                            @foreach($websiteModules as $moduleKey => $moduleLabel)
                                <a href="{{ \App\Support\WpSso::link($wpBase.'/'.$company->slug.'/'.$moduleKey.'/') }}" target="_blank" rel="noopener"
                                   style="display:inline-flex;align-items:center;gap:.35rem;padding:.4rem .9rem;border-radius:999px;border:1px solid #c7d2fe;background:#eef2ff;color:#3730a3;font-size:.85rem;font-weight:600;text-decoration:none">
                                    {{ $moduleLabel }} <i class="ti ti-external-link" style="font-size:.9rem"></i>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <p class="text-muted dark:text-darklink" style="margin:0;font-size:.85rem">This company has no custom URL yet. Edit it and save (leave the field empty to use the company name) to enable these links.</p>
                    @endif
                </div>
            </div>
        </section>

        {{-- ===== Numbers ===== --}}
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(13rem,1fr));gap:1rem">
            @foreach([
                ['Employees', number_format($employeeCount), 'ti-users', $navy],
                ['Groups', number_format($groupCount), 'ti-users-group', $navy],
                ['Courses completed', number_format($companyEmployeesEntries->count()), 'ti-circle-check', $green],
                ['Company created', $company->created_at->format('d M Y'), 'ti-calendar-event', $navy],
            ] as [$label, $value, $icon, $accent])
                <div class="card shadow-md" style="border-top:3px solid {{ $accent }}">
                    <div class="card-body" style="padding:1rem 1.25rem;display:flex;align-items:center;gap:1rem">
                        <div style="width:2.75rem;height:2.75rem;flex-shrink:0;border-radius:999px;display:flex;align-items:center;justify-content:center;color:#fff;background:{{ $accent }}"><i class="ti {{ $icon }}" style="font-size:1.4rem"></i></div>
                        <div>
                            <div class="text-muted dark:text-darklink" style="font-size:.72rem;font-weight:600;text-transform:uppercase;letter-spacing:.04em">{{ $label }}</div>
                            <div class="text-dark dark:text-white" style="font-size:1.5rem;font-weight:700;line-height:1.2">{{ $value }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- ===== FUSION Operating System activity ===== --}}
        <section>
            <h2 class="text-dark dark:text-white" style="margin:0 0 .75rem;font-size:1.1rem;font-weight:600">FUSION Operating System&trade; activity</h2>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(15rem,1fr));gap:1rem">
                @foreach($fusionActivity as $item)
                    <a href="{{ route('company.activity-detail', [$id, $item['type']]) }}" style="text-decoration:none;color:inherit">
                        <div class="card shadow-md" style="height:100%;cursor:pointer;transition:box-shadow .15s" onmouseover="this.style.boxShadow='0 6px 18px rgba(30,42,82,.18)'" onmouseout="this.style.boxShadow=''">
                            <div class="card-body" style="padding:1rem 1.25rem;display:flex;align-items:center;gap:1rem">
                                <div style="width:2.75rem;height:2.75rem;flex-shrink:0;border-radius:.75rem;display:flex;align-items:center;justify-content:center;color:#fff;background:linear-gradient(135deg,{{ $navy }},{{ $green }})"><i class="ti {{ $item['icon'] }}" style="font-size:1.4rem"></i></div>
                                <div style="min-width:0;flex:1">
                                    <div class="text-dark dark:text-white" style="font-weight:600;line-height:1.25">{{ $item['label'] }}</div>
                                    <div class="text-muted dark:text-darklink" style="font-size:.78rem;margin-top:.15rem">
                                        @if($item['last_at'])
                                            Last created {{ \Illuminate\Support\Carbon::parse($item['last_at'])->format('d M Y') }}
                                        @else
                                            No activity yet
                                        @endif
                                    </div>
                                </div>
                                <span style="font-size:1.6rem;font-weight:700;color:{{ $item['count'] > 0 ? $navy : '#9ca3af' }};font-variant-numeric:tabular-nums">{{ $item['count'] }}</span>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>

        {{-- ===== Groups of this company ===== --}}
        <section>
            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:.75rem">
                <div>
                    <h2 class="text-dark dark:text-white" style="margin:0;font-size:1.1rem;font-weight:600">Groups <span style="margin-left:.3rem;padding:.1rem .6rem;border-radius:999px;font-size:.78rem;font-weight:700;background:#e0e7ff;color:#3730a3">{{ $groupCount }}</span></h2>
                    <p class="text-muted dark:text-darklink" style="margin:.1rem 0 0;font-size:.82rem">Teams inside {{ $company->title }}. A leader and members turn on 1-on-1 Alignment Capture.</p>
                </div>
                <x-admin.action :href="route('company-group.create', ['company' => $id])" variant="primary">+ New group</x-admin.action>
            </div>
            <livewire:table.master name="CompanyGroupTable" :param1="$id" wire:key="company-groups-{{ $id }}" />
        </section>

        {{-- ===== Employees ===== --}}
        <section>
            <h2 class="text-dark dark:text-white" style="margin:0 0 .75rem;font-size:1.1rem;font-weight:600">Employees</h2>
            <livewire:table.master name="CompanyEmployee2" :param1="$id" />
        </section>
    </div>
</x-admin-layout>
