<x-admin-layout>
    <x-admin.page title="Create company"
                  description="A company groups its employees, owns a custom web address (its own subdomain) and has its own dashboard."
                  padded>
        <x-slot:actions>
            <x-admin.action :href="route('company.index')" variant="outline">&larr; All companies</x-admin.action>
        </x-slot:actions>

        <x-admin.ssl-notice />
        <livewire:form.company action="create"/>
    </x-admin.page>
</x-admin-layout>
