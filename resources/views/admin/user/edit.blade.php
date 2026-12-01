<x-admin-layout>
    @php $person = \App\Models\User::find($id); @endphp
    <x-admin.page :title="'Edit ' . ($person?->display_name ?? 'user')"
                  :description="$person?->user_email"
                  padded>
        <x-slot:actions>
            <x-admin.action :href="route('user.detail', $id)" variant="soft">User detail</x-admin.action>
            <x-admin.action :href="route('user.tag-list', $id)" variant="soft">Access</x-admin.action>
            <x-admin.action :href="route('user.index')" variant="outline">&larr; All users</x-admin.action>
        </x-slot:actions>

        <livewire:form.user action="update" :data-id="$id"/>
    </x-admin.page>
</x-admin-layout>
