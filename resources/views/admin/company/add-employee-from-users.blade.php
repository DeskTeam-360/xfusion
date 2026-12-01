<x-admin-layout>
    @php $company = \App\Models\Company::find($id); @endphp
    <x-admin.page title="Add employees from existing users"
                  :description="'Pick people who already have an account to join ' . ($company?->title ?? 'this company') . '.'"
                  padded>
        <x-slot:actions>
            <x-admin.action :href="route('company.show', $id)" variant="outline">&larr; Employees</x-admin.action>
        </x-slot:actions>

        <livewire:add-employee-from-users :companyId="$id"/>
    </x-admin.page>
</x-admin-layout>
