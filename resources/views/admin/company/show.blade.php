<x-admin-layout>
    @php
        $company = \App\Models\Company::find($id);
        $navy = '#1e2a52';
        $green = '#5f9a3f';
        $initial = mb_strtoupper(mb_substr(trim((string) ($company?->title ?? '')) ?: '?', 0, 1));
        $logoUrl = $company?->logo_url ? \Illuminate\Support\Facades\Storage::url($company->logo_url) : null;
        $employeeCount = $company ? $company->companyEmployees()->count() : 0;

        // Import and export live in one menu; adding people stays as buttons.
        $moreActions = \App\Support\RowMenu::html('', [
            ['label' => 'Export to CSV', 'href' => route('export-user-company', $id)],
            ['label' => 'Import from CSV', 'href' => route('to-import-user-company', $id)],
            ['label' => '-'],
            ['label' => 'Export dashboard', 'href' => route('company.dashboard', $id)],
        ], 'Import / export');
    @endphp

    <div class="container full-container py-5" style="display:flex;flex-direction:column;gap:1.25rem">

        {{-- Header: whose employees these are, and what can be done here --}}
        <section class="card shadow-md" style="overflow:hidden">
            <div style="height:3.5rem;background:linear-gradient(120deg,#141d3d 0%,{{ $navy }} 55%,{{ $green }} 140%)"></div>
            <div class="card-body" style="padding-top:0">
                <div style="display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:1rem;margin-top:-1.75rem">
                    <div style="display:flex;align-items:flex-end;gap:1rem;min-width:0">
                        @if($logoUrl)
                            <img src="{{ $logoUrl }}" alt="" style="width:5rem;height:3.75rem;object-fit:contain;background:#fff;border:3px solid #fff;border-radius:.7rem;box-shadow:0 2px 8px rgba(0,0,0,.15);padding:.3rem">
                        @else
                            <div style="width:3.75rem;height:3.75rem;border-radius:.7rem;display:flex;align-items:center;justify-content:center;font-size:1.4rem;font-weight:700;color:#fff;background:linear-gradient(135deg,{{ $navy }},{{ $green }});border:3px solid #fff;box-shadow:0 2px 8px rgba(0,0,0,.15)">{{ $initial }}</div>
                        @endif
                        <div style="padding-top:2rem;min-width:0">
                            <div class="text-muted dark:text-darklink" style="font-size:.72rem;font-weight:600;text-transform:uppercase;letter-spacing:.04em">Employees of</div>
                            <h1 class="text-dark dark:text-white" style="margin:0;font-size:1.3rem;font-weight:700;line-height:1.2">{{ $company?->title ?? 'Company #'.$id }}
                                <span style="margin-left:.4rem;padding:.1rem .6rem;border-radius:999px;font-size:.78rem;font-weight:700;background:#e0e7ff;color:#3730a3;vertical-align:middle">{{ number_format($employeeCount) }}</span>
                            </h1>
                        </div>
                    </div>

                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;padding-top:1.75rem">
                        <x-admin.action :href="route('company.add-employee', $id)" variant="primary">+ Add employee</x-admin.action>
                        <x-admin.action :href="route('company.add-employee-from-users', $id)" variant="soft">Add from existing users</x-admin.action>
                        {!! $moreActions !!}
                        <x-admin.action :href="route('company.dashboard', $id)" variant="warning">Dashboard</x-admin.action>
                        <x-admin.action :href="route('company.show-detail', $id)" variant="outline">&larr; Company detail</x-admin.action>
                    </div>
                </div>
            </div>
        </section>

        <livewire:table.master name="User" :param1="$id"/>
    </div>
</x-admin-layout>
