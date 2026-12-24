@php
    // A tick box with a label and one line of explanation (same look for every option below).
    $roleOptions = collect($optionAccess ?? [])->map(fn ($title, $value) => ['value' => $value, 'title' => $title])->values()->all();
@endphp
<form wire:submit.prevent="{{ $action }}">

    <x-form-section title="Account" description="How this person signs in."/>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(16rem,1fr));gap:0 1.5rem">
        @if($action=="create")
            <x-input title="Username" model="username" required="true"/>
            <x-input title="Email" model="email" required="true"/>
            <x-input title="Password" model="password" type="password" required="true"/>
            <x-input title="Re-type password" model="rePassword" type="password" required="true"/>
        @endif
        @if($action=="update")
            <x-input title="Nickname" model="username" required="true"/>
        @endif
    </div>

    <x-form-section title="Profile"/>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(16rem,1fr));gap:0 1.5rem">
        <x-input title="First name" model="first_name" required="true"/>
        <x-input title="Last name" model="last_name" required="true"/>
        <x-input title="Website" model="website"/>
        <x-input title="Work type" model="work_type" help="Optional. Free text, for example the person's job title."/>
    </div>

    <x-form-section title="Access and company" description="What this person can open, their sub-role, and which company they belong to."/>

    <style>
        .xf-user-access-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 1.5rem;align-items:start}
        @media (max-width:40rem){.xf-user-access-grid{grid-template-columns:1fr}}
    </style>
    <div class="xf-user-access-grid">
        @php($viewerIsSuper = \App\Support\SystemRole::isSuperAdmin((int) auth()->id()))
        @if($action == 'update' && \App\Support\SystemRole::ownsAnyCompany((int) $dataId))
            <div class="mb-3">
                <div class="form-label mb-2">Role</div>
                <p class="form-control bg-gray-50 rounded px-3 py-2 mb-0">Admin Company</p>
                <p style="margin:.35rem 0 0;font-size:.85rem;color:#374151">This person owns a company. To change that, pick another owner on the company's edit page.</p>
            </div>
        @elseif($viewerIsSuper)
            <div>
                <x-select model="systemRole" :options="[['value' => 'Staff Company', 'title' => 'Staff Company'], ['value' => 'Super Admin', 'title' => 'Super Admin']]" required="true" title="Role"/>
                <p style="margin:-.35rem 0 1rem;font-size:.85rem;color:#374151">Super Admin is a full WordPress administrator with access to every company.</p>
            </div>
        @endif
        <x-select model="subRole" :options="\App\Support\SubRole::options()" required="true" title="Sub-role"
                  help="Company owner, executive, leadership, or individual. Company ownership is still set on the company page."/>
        <x-select model="role" :options="$roleOptions" required="true" title="Course access"/>

        <div class="mb-3">
            <label for="f-company" class="form-label mb-2">Company</label>

            @if($action=="create" && empty($companyId))
                @if($createNewCompany)
                    <div style="padding:1rem;border:1px solid #e5e7eb;border-radius:.5rem;background:#f9fafb">
                        <x-input title="New company name" model="new_company_title" required="true"/>
                        <x-input model="new_company_logo" type="file" accept="image/jpeg,image/png,image/jpg,image/gif" ignore="{{true}}" title="Company logo (optional)"
                                 help='Must be 140×60 to 160×80 pixels. Resize on <a href="https://www.iloveimg.com/resize-image#resize-options,pixels" target="_blank" rel="noopener" class="text-blue-600 hover:text-blue-800">iLoveIMG</a>.'/>
                        <x-input title="Company website (optional)" model="new_company_url"/>
                    </div>
                @else
                    <select id="f-company" wire:model="company_id" class="py-2.5 px-4 form-control">
                        <option value="0">No company</option>
                        @foreach($optionCompany as $key=>$value)
                            <option value="{{ $key }}">{{ $value }}</option>
                        @endforeach
                    </select>
                @endif
                <label for="create-new-company" style="display:flex;align-items:center;gap:.6rem;margin:.6rem 0 0;cursor:pointer">
                    <input type="checkbox" id="create-new-company" wire:model.live="createNewCompany">
                    <span>Create a new company <span style="color:#4b5563">(this person becomes its leader)</span></span>
                </label>
            @elseif($action=="create" && !empty($companyId))
                <p class="form-control bg-gray-50 dark:bg-darkborder rounded px-3 py-2 mb-0">
                    {{ $optionCompany[$companyId] ?? ('Company #' . $companyId) }}
                </p>
                <p style="margin:.35rem 0 0;font-size:.85rem;color:#374151">New users are linked to this company automatically.</p>
            @else
                <select id="f-company" wire:model="company_id" class="py-2.5 px-4 form-control">
                    <option value="0">No company</option>
                    @foreach($optionCompany as $key=>$value)
                        <option value="{{ $key }}">{{ $value }}</option>
                    @endforeach
                </select>
            @endif
        </div>
    </div>

    <x-form-section title="Options"/>

    @foreach(array_filter([
        ['keap-integration', 'keapIntegration', 'Keap integration', 'Connect this person to Keap (tags and contact).', true],
        ['skip-revitalize', 'skipRevitalize', 'Skip Revitalize', 'Start this person after the Revitalize course.', $action == 'create'],
        ['keap-mail-send', 'keapMailSend', 'Send email and password access', 'Email the sign-in details to this person.', $action == 'create'],
    ], fn ($o) => $o[4]) as [$id, $model, $label, $help])
        <label for="{{ $id }}" style="display:flex;align-items:flex-start;gap:.65rem;margin:0 0 .8rem;cursor:pointer">
            <input type="checkbox" id="{{ $id }}" wire:model="{{ $model }}" style="margin-top:.3rem"
                   @if($model === 'keapIntegration' && $keapIntegration) checked @endif>
            <span>
                <span style="display:block;font-weight:600">{{ $label }}</span>
                <span style="display:block;font-size:.85rem;color:#4b5563">{{ $help }}</span>
            </span>
        </label>
    @endforeach

    <div style="position:sticky;bottom:0;z-index:5;margin-top:1rem;padding:.75rem 0;background:#fff;border-top:1px solid #e5e7eb">
        @if ($errors->any())
            <div role="alert" style="margin-bottom:.75rem;padding:.65rem .9rem;border-radius:.375rem;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:.875rem">
                <ul style="margin:0;padding-left:1.1rem">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div style="display:flex;align-items:center;gap:.75rem">
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="{{ $action }}">{{ $action === 'create' ? 'Create user' : 'Save changes' }}</span>
                <span wire:loading wire:target="{{ $action }}">Saving…</span>
            </button>
            <a href="{{ route('user.index') }}" onclick="if (history.length > 1) { history.back(); return false; }" style="font-size:.875rem;font-weight:600;color:#6b7280;text-decoration:none">Cancel</a>
        </div>
    </div>

</form>
