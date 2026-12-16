@php
    $isCreate = $action === 'create';
    $tenantBase = \App\Support\WordpressPublicUrl::tenantBase();
    $urlLabel = $slug ?: \Illuminate\Support\Str::slug($title ?: 'company-name');
    $urlExample = $tenantBase
        ? e($urlLabel).'.'.e($tenantBase)
        : '/'.e($urlLabel).'/annual-readiness-plan/';

    // The logo already stored (a path); a freshly chosen file is an upload object and is shown after saving.
    $currentLogo = is_string($logo_url ?? null) && $logo_url !== '' ? \Illuminate\Support\Facades\Storage::url($logo_url) : null;
    $initial = mb_strtoupper(mb_substr(trim((string) $title) ?: '?', 0, 1));
    $grid = 'display:grid;grid-template-columns:repeat(auto-fit,minmax(18rem,1fr));gap:0 1.5rem';
    $cancel = $isCreate ? route('company.index') : route('company.show-detail', $dataId);
@endphp
<form wire:submit="{{ $action }}"
      @if(! $isCreate) x-data="{ owner: $wire.user_id }"
      x-on:submit.capture="if (String($wire.user_id) !== String(owner) && ! confirm('Change the company owner?\n\nThe new owner becomes Admin Company and the current owner becomes Staff Company.')) { $event.preventDefault(); $event.stopImmediatePropagation(); }" @endif>

    <x-form-section title="Company" description="What it is called and where it lives on the web."/>
    <div style="{{ $grid }}">
        <x-input model="title" required="true" title="Company name"/>
        <x-input model="slug" title="Custom URL"
                 :placeholder="\Illuminate\Support\Str::slug($title ?: 'company-name')"
                 :help="'Leave empty to use the company name. Lowercase letters, numbers and dashes only (max 63 characters). The company opens at: <code>'.$urlExample.'</code>'"/>
    </div>

    <x-form-section title="Branding and contact" description="Shown on the company's pages and dashboards."/>
    <div style="display:flex;flex-wrap:wrap;align-items:flex-start;gap:1.25rem 1.5rem">
        <div style="flex:0 0 auto">
            <div class="form-label" style="margin-bottom:.4rem">Current logo</div>
            @if($currentLogo)
                <img src="{{ $currentLogo }}" alt="" style="width:9rem;height:5rem;object-fit:contain;border:1px solid #e5e7eb;border-radius:.6rem;background:#fff;padding:.4rem">
            @else
                <div style="width:9rem;height:5rem;border-radius:.6rem;display:flex;align-items:center;justify-content:center;font-size:1.8rem;font-weight:700;color:#fff;background:linear-gradient(135deg,#1e2a52,#5f9a3f)">{{ $initial }}</div>
                <div style="margin-top:.3rem;font-size:.75rem;color:#6b7280">No logo yet</div>
            @endif
        </div>
        <div style="flex:1 1 20rem;min-width:0">
            <x-input model="logo_url" type="file" accept="image/jpeg,image/png,image/jpg,image/gif" ignore="{{true}}" title="{{ $currentLogo ? 'Replace the logo' : 'Company logo' }}"
                     help='Must be 140×60 to 160×80 pixels (recommended 150×70). Resize on <a href="https://www.iloveimg.com/resize-image#resize-options,pixels" target="_blank" rel="noopener" class="text-blue-600 hover:text-blue-800">iLoveIMG</a>.'/>
            <x-input model="company_url" title="Company website" placeholder="https://"/>
        </div>
    </div>

    <x-form-section title="Leadership" description="The owner of this company is its Admin Company. There is one per company; a Super Admin cannot be the owner."/>
    <div style="max-width:36rem">
        <x-select model="user_id" :options="$usersOption" required="true" title="Company owner (Admin Company)"/>
        @if($leaderWarning)
            <x-admin.alert type="warning">{{ $leaderWarning }}</x-admin.alert>
        @endif
    </div>

    <x-form-section title="Organizational Context&trade;"
                    description="Shown read-only in the 1-on-1 wizard's Step 1 evidence card. A group's own values (if set) override these company-level defaults."/>
    <div style="{{ $grid }}">
        <x-input model="role" title="Role"/>
        <x-input model="team" title="Team"/>
    </div>
    <div style="{{ $grid }}">
        <x-textarea model="organizational_goals" title="Organizational goals" rows="4"/>
        <x-textarea model="readiness_priorities" title="Readiness priorities" rows="4"/>
    </div>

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
                <span wire:loading.remove wire:target="{{ $action }}">{{ $isCreate ? 'Create company' : 'Save changes' }}</span>
                <span wire:loading wire:target="{{ $action }}">Saving…</span>
            </button>
            <a href="{{ $cancel }}" style="font-size:.875rem;font-weight:600;color:#6b7280;text-decoration:none">Cancel</a>
        </div>
    </div>

</form>
