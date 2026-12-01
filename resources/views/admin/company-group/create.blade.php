<x-admin-layout>
    @php
        $fromCompany = (int) request()->query('company', 0);
        $company = $fromCompany > 0 ? \App\Models\Company::find($fromCompany) : null;
    @endphp
    <x-admin.page
        :title="$company ? 'New group in ' . $company->title : 'New group'"
        description="Give the group a title, then add its members on the next screen. A leader and members turn on 1-on-1 Alignment Capture in WordPress."
        padded
    >
        <x-slot:actions>
            @if($company)
                <x-admin.action :href="route('company.show-detail', $company->id)" variant="outline">&larr; {{ $company->title }}</x-admin.action>
            @else
                <x-admin.action :href="route('company.index')" variant="outline">&larr; All companies</x-admin.action>
            @endif
        </x-slot:actions>

        <livewire:form.company-group/>
    </x-admin.page>
</x-admin-layout>
