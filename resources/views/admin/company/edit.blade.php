<x-admin-layout>
    @php $company = \App\Models\Company::find($id); @endphp
    <x-admin.page :title="'Edit ' . ($company?->title ?? 'company')"
                  description="Name, custom web address, logo, website, leader and organizational context."
                  padded>
        <x-slot:actions>
            <x-admin.action :href="route('company.show-detail', $id)" variant="soft">&larr; Company detail</x-admin.action>
            <x-admin.action :href="route('company.show', $id)" variant="soft">Employees</x-admin.action>
            <x-admin.action :href="route('company.index')" variant="outline">All companies</x-admin.action>
        </x-slot:actions>

        <x-admin.ssl-notice />
        <livewire:form.company action="update" :data-id="$id"/>
    </x-admin.page>
</x-admin-layout>
