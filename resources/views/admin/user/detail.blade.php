<x-admin-layout>
    <div class="container full-container py-5">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <h1 class="text-2xl font-semibold">User detail</h1>
            <div class="flex flex-wrap gap-2">
                <x-admin.action :href="route('user.course', $user)" variant="soft">Activity check</x-admin.action>
                <x-admin.action :href="route('user.tag-list', $user)" variant="soft">Access</x-admin.action>
                <x-admin.action :href="route('user.index')" variant="outline">&larr; All users</x-admin.action>
            </div>
        </div>

        <livewire:user-detail :user="$user" />
    </div>
</x-admin-layout>
