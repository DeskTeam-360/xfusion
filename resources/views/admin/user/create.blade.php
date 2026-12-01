<x-admin-layout>
    <x-admin.page title="Create user"
                  description="Account, profile, access and company in one place."
                  padded>
        <x-slot:actions>
            <x-admin.action :href="route('user.index')" variant="outline">&larr; All users</x-admin.action>
        </x-slot:actions>

        <livewire:form.user action="create"/>
    </x-admin.page>
</x-admin-layout>
