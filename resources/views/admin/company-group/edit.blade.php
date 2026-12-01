<x-admin-layout>
    @php
        $group = \App\Models\CompanyGroup::with('company:id,title')->find($id);
        $company = $group?->company;
    @endphp
    <x-admin.page :title="'Edit group' . ($group ? ' — ' . $group->title : '')"
                  :description="$company ? 'A group of ' . $company->title . '.' : null"
                  padded>
        <x-slot:actions>
            @if($company)
                <x-admin.action :href="route('company.show-detail', $company->id)" variant="outline">&larr; {{ $company->title }}</x-admin.action>
            @else
                <x-admin.action :href="route('company.index')" variant="outline">&larr; All companies</x-admin.action>
            @endif
        </x-slot:actions>

        <livewire:form.company-group :data-id="$id"/>
    </x-admin.page>
</x-admin-layout>
