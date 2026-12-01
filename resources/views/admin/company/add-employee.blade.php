<x-admin-layout>
    @php $company = \App\Models\Company::find($id); @endphp
    <x-admin.page title="Add employee"
                  :description="'The new person is linked to ' . ($company?->title ?? 'this company') . ' automatically.'"
                  padded>
        <x-slot:actions>
            <x-admin.action :href="route('company.show', $id)" variant="outline">&larr; Employees</x-admin.action>
        </x-slot:actions>

        <livewire:form.user action="create" :company-id="$id"/>
    </x-admin.page>
</x-admin-layout>
