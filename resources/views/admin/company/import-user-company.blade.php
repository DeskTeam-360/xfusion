<x-admin-layout>
    @php $company = \App\Models\Company::find($id); @endphp
    <x-admin.page title="Import employees from CSV"
                  :description="'Create or link several people to ' . ($company?->title ?? 'this company') . ' at once.'"
                  padded>
        <x-slot:actions>
            <x-admin.action :href="route('company.show', $id)" variant="outline">&larr; Employees</x-admin.action>
        </x-slot:actions>

        <livewire:import-user-company :companyId="$id"/>
    </x-admin.page>
</x-admin-layout>
