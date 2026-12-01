<x-admin-layout>
    @php $company = \App\Models\Company::find($id); @endphp
    <x-admin.page title="Edit employee"
                  :description="'Employee of ' . ($company?->title ?? 'this company') . '.'"
                  padded>
        <x-slot:actions>
            <x-admin.action :href="route('user.detail', $employee)" variant="soft">User detail</x-admin.action>
            <x-admin.action :href="route('company.show', $id)" variant="outline">&larr; Employees</x-admin.action>
        </x-slot:actions>

        <livewire:form.user action="update" :company-id="$id" :data-id="$employee"/>
    </x-admin.page>
</x-admin-layout>
