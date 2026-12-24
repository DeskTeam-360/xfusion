<?php

namespace App\Livewire\Form;

use App\Models\CompanyEmployee;
use App\Models\WpUserMeta;
use App\Support\CompanyAdmin;
use App\Support\SubRole;
use App\Support\SystemRole;
use Carbon\Carbon;
use Hautelook\Phpass\PasswordHash;
use KeapGeek\Keap\Facades\Keap;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Auth;

class User extends Component
{
    use WithFileUploads;

    public $action;
    public $companyId;
    public $dataId;
    #[Validate('required|max:255')]
    public $username;
    #[Validate('required|max:255|email|unique:wp_users,user_email')]
    public $email;
    #[Validate('required|max:255')]
    public $first_name;
    #[Validate('required|max:255')]
    public $last_name;
    #[Validate('max:255')]
    public $website;
    #[Validate('required|max:255')]
    public $password;
    #[Validate('required|max:255|same:password')]
    public $rePassword;

    #[Validate('required|max:255')]
    public $role;

    public $company_id=null;

    /** Staff Company or Super Admin. Admin Company is not picked here: it follows the company's owner. */
    public $systemRole = SystemRole::STAFF;

    #[Validate('required|in:company_owner,executive,leadership,individual', as: 'sub-role')]
    public $subRole = SubRole::INDIVIDUAL;

    #[Validate('nullable|max:255')]
    public $work_type = '';

    public $userMeta;
    public $keap;
    public $keapMailSend;
    public $keapIntegration;
    public $skipRevitalize;

    public $optionAccess;
    public $optionCompany;

    /** Inline company creation on admin user/create (new user becomes company leader). */
    public $createNewCompany = false;

    public $new_company_title = '';

    public $new_company_url = '';

    public $new_company_logo;


    public function mount()
    {
        if ($this->companyId !== null) {
            abort_unless(SystemRole::mayManageUser(Auth::user(), (int) $this->companyId, $this->dataId !== null ? (int) $this->dataId : null), 403);
        } else {
            abort_unless(SystemRole::isSuperAdmin((int) Auth::id()), 403);
        }

        $this->optionAccess = [];

        foreach (\App\Models\UserRole::get() as $role) {
            $this->optionAccess[$role->id] = $role->title;
        }

        $this->optionCompany = [];

        foreach (\App\Models\Company::get() as $company) {
            $this->optionCompany[$company->id] = $company->title;
        }

        if ($this->dataId != null) {
            $data = \App\Models\User::find($this->dataId,);
            $this->username = $data->user_nicename ?: $data->user_login;
            $this->first_name = $data->first_name ?? '';
            $this->last_name = $data->last_name ?? '';
            $this->password = $data->user_pass ?? '';

            $this->rePassword = $this->password;

            $this->email = $data->user_email;
            $this->website = $data->user_url;


            // The course package; before the role migration it was stored in user_role.
            $package = $data->meta()->where('meta_key', 'course_package')->first()->meta_value
                ?? $data->meta()->where('meta_key', 'user_role')->first()->meta_value ?? '';
            if ($package) {
                $this->role = \App\Models\UserRole::where('title', $package)->first()?->id;
            }
            $this->systemRole = SystemRole::isSuperAdmin((int) $this->dataId) ? SystemRole::SUPER_ADMIN : SystemRole::STAFF;
            $this->subRole = SubRole::of((int) $this->dataId);
            $company = $data->meta()->where('meta_key', 'company',)->first()->meta_value ?? '';
            if ($company) {
                $this->company_id = $company;
            }

            $keapStatus = $data->meta()->where('meta_key', 'keap_status',)->first()->meta_value ?? '';
            if ($keapStatus) {
                $this->keapIntegration = $keapStatus == '1' ? true : false;
            }

            $this->work_type = $data->meta()->where('meta_key', 'work_type')->first()->meta_value ?? '';
        }
    }

    /** Server-side rules for who may save what. False = an error was added and nothing may be written. */
    private function roleChangeAllowed(): bool
    {
        $target = $this->dataId !== null ? (int) $this->dataId : null;
        $scope = $this->companyId !== null ? (int) $this->companyId : null;
        abort_unless(SystemRole::mayManageUser(Auth::user(), $scope, $target), 403);

        if (! SystemRole::isSuperAdmin((int) Auth::id())) {
            abort_if($this->systemRole === SystemRole::SUPER_ADMIN, 403);
            if ($target !== null) {
                $this->company_id = $scope; // an Admin Company cannot move people to another company
            }

            return true;
        }

        if (! in_array($this->systemRole, [SystemRole::STAFF, SystemRole::SUPER_ADMIN], true)) {
            $this->addError('systemRole', 'Choose Staff Company or Super Admin.');

            return false;
        }
        if ($this->systemRole === SystemRole::SUPER_ADMIN
            && ($this->createNewCompany || ($target !== null && SystemRole::ownsAnyCompany($target)))) {
            $this->addError('systemRole', 'A Super Admin cannot be the owner of a company. Choose another owner first.');

            return false;
        }
        if ($target !== null && $target === (int) Auth::id() && $this->systemRole !== SystemRole::SUPER_ADMIN) {
            $this->addError('systemRole', 'You cannot remove your own Super Admin role.');

            return false;
        }

        return true;
    }

    public function update()
    {
        if (! $this->roleChangeAllowed()) {
            return;
        }
        $this->validate([
            'role' => 'required|exists:wp_user_roles,id',
            'subRole' => 'required|in:company_owner,executive,leadership,individual',
        ], [], ['role' => 'course access', 'subRole' => 'sub-role']);
        $user = \App\Models\User::find($this->dataId,);
        $user->update([
            'user_nicename'   => $this->username,
            'user_email'      => $this->email,
            'user_url'        => $this->website ?? 'http://' . $this->first_name,
            // user_registered is the sign-up date: editing must not move it.
            'user_status'     => 0,
            'display_name'    => $this->first_name . ' ' . $this->last_name,
        ],);

        $ur = \App\Models\UserRole::find($this->role,);

        $currentTag = $user->meta()->where('meta_key', 'access_tags')->first()->meta_value ?? '';
        
        $currentTag = $currentTag ? explode(';', $currentTag) : [];

        $currentTag = array_merge($currentTag, json_decode($ur->tag_starter,));
        // dd($currentTag);
        // if ($this->skipRevitalize) {
        //     if (str_contains($ur->accesses, '"sustain"',)) {
        //         $currentTag = array_merge($currentTag, [322],);
        //     }
        //     if (str_contains($ur->accesses, '"transform"',)) {
        //         $currentTag = array_merge($currentTag, [1012],);
        //     }
        // }

        $currentTag = array_merge($currentTag, [1960],);

        // Keap only for people with Keap integration on: a save no longer creates or tags a Keap
        // contact for everyone else.
        $contact = $this->keapIntegration ? $this->updateContact() : null;

        // $currentTag = remove duplicate $currentTag
        $currentTag = array_unique($currentTag);
        // $currentTag = implode(';', $currentTag);
        // $this->updateOrCreateMeta('access_tags', $currentTag,);



        if ($this->company_id && $this->company_id!=0){

            $this->updateOrCreateMeta('company', $this->company_id,);

            // Same company as now: leave the employee row alone (no leave / re-join in the history).
            $rows = CompanyEmployee::where('user_id', $this->dataId)->pluck('company_id')->map(fn ($c) => (int) $c)->all();
            if ($rows !== [(int) $this->company_id]) {
                CompanyEmployee::where('user_id', $this->dataId)->delete();

                \App\Repository\View\CompanyEmployee::create([
                    'user_id' => $user->ID,
                    'company_id' => $this->company_id
                ]);
            }
        }else{
            CompanyEmployee::where('user_id', $this->dataId)->delete();
            WpUserMeta::where('user_id', $user->ID)->where('meta_key','company')->delete();
        }
        // A bulk delete fires no model event: record the leave (and the join above) in the history.
        \App\Services\CompanyMembershipService::sync((int) $user->ID);

        $this->updateOrCreateMeta('last_name', $this->last_name);
        $this->updateOrCreateMeta('first_name', $this->first_name);
        $this->updateOrCreateMeta('user_access', $ur->accesses);
        $this->updateOrCreateMeta('access_tags', implode(';', $currentTag));
        $this->updateOrCreateMeta('course_package', $ur->title);
        $this->updateOrCreateMeta('work_type', $this->work_type ?? '');
        SubRole::save((int) $user->ID, $this->subRole);
        if (SystemRole::isSuperAdmin((int) Auth::id())) {
            $wantsSuper = $this->systemRole === SystemRole::SUPER_ADMIN;
            if ($wantsSuper !== SystemRole::isSuperAdmin((int) $user->ID)) {
                SystemRole::setSuperAdmin((int) $user->ID, $wantsSuper);
            }
        }
        SystemRole::syncLabel((int) $user->ID);

        if(isset($contact['id'])){
            $contactId = $contact['id'];
            Keap::contact()->tag($contactId, $currentTag);

            if ($this->keapIntegration) {
                Keap::contact()->tag($contactId, [1958]);
                $this->updateOrCreateMeta('keap_contact_id', $contactId);
                $this->updateOrCreateMeta('keap_status', true);
            } else {
                $this->updateOrCreateMeta('keap_status', false);
            }


            if ($this->keapMailSend) {
                $this->keapMailSend($contactId);
            }
        } elseif (! $this->keapIntegration) {
            $this->updateOrCreateMeta('keap_status', false);
        }

        $this->dispatch('swal:alert', data: [
            'icon'  => 'success',
            'title' => 'successfully changed the user',
        ],);
        if ($this->companyId != null) {
            $this->redirectAfterCompanyScopedUserSave();

            return;
        }
        $this->redirect(route('user.index',),);
    }

    public function updateContact()
    {
        try {
            if ($this->action == 'create') {
                $contact = Keap::contact()->createOrUpdate([
                    'given_name'      => $this->first_name,
                    'family_name'     => $this->last_name,
                    'email_addresses' => [
                        [
                            'email' => $this->email,
                            'field' => 'EMAIL1',
                        ],
                    ],
                    'custom_fields'   => [
                        [
                            'id'      => '96',
                            'content' => $this->email,
                        ],
                        [
                            'id'      => '98',
                            'content' => $this->password,
                        ],
                    ],
                ]);
            } elseif ($this->action == 'update') {
                $contact = Keap::contact()->createOrUpdate([
                    'given_name'      => $this->first_name,
                    'family_name'     => $this->last_name,
                    'email_addresses' => [
                        [
                            'email' => $this->email,
                            'field' => 'EMAIL1',
                        ],
                    ],
                    'custom_fields'   => [
                        [
                            'id'      => '96',
                            'content' => $this->email,
                        ],
                    ],
                ]);
            }

            return $contact;
        } catch (\Exception $e) {
            \Log::error('Error updating Keap contact: ' . $e->getMessage());
            return null;
        }
    }


    public function updateOrCreateMeta($key, $value)
    {
        WpUserMeta::updateOrCreate([
            'user_id'  => $this->dataId,
            'meta_key' => $key,
        ], ['meta_value' => $value]);
    }

    public function keapMailSend($contactId)
    {
        Keap::contact()->tag($contactId, [1942]);
    }

    public function create()
    {

        $this->validate();
        if (! $this->roleChangeAllowed()) {
            return;
        }
        if (! SystemRole::isSuperAdmin((int) Auth::id())) {
            // An Admin Company only adds staff to their own company.
            $this->createNewCompany = false;
            $this->company_id = null;
        }

        if ($this->createNewCompany) {
            if ($this->companyId != null) {
                $this->addError('createNewCompany', 'Cannot create a new company while adding a user from a company page.');

                return;
            }
            if ($this->company_id && (int) $this->company_id !== 0) {
                $this->addError('company_id', 'Clear the company dropdown when creating a new company.');

                return;
            }
            $this->validate([
                'new_company_title' => 'required|max:255',
                'new_company_logo'  => 'nullable|image|mimes:jpeg,png,jpg,gif|max:4096|dimensions:min_width=140,min_height=60,max_width=160,max_height=80',
                'new_company_url'   => 'nullable|max:2048',
            ], [
                'new_company_logo.image'     => 'The company logo must be an image file.',
                'new_company_logo.mimes'     => 'The company logo must be jpeg, png, jpg, or gif.',
                'new_company_logo.max'       => 'The company logo may not be greater than 4MB.',
                'new_company_logo.dimensions' => 'The logo must be between 140x60 and 160x80 pixels.',
            ]);
        }

        $hasher = new PasswordHash(8, true,); // Sama seperti di WordPress
        $passwordHash = $hasher->HashPassword($this->password,);

        $user = \App\Models\User::create([
            'user_login'          => $this->username,
            'user_pass'           => $passwordHash,
            'user_nicename'       => $this->first_name,
            'user_email'          => $this->email,
            'user_url'            => $this->website ?? 'http://' . $this->first_name,
            'user_registered'     => Carbon::now()->toDateTimeString(),
            'user_activation_key' => '',
            'user_status'         => 0,
            'display_name'        => $this->first_name . ' ' . $this->last_name,
        ],);

        // if ($this->role == '1') {
        //     $wpRole = 'administrator';
        // } else {
        //     $wpRole = 'subscriber';
        // }

        $wpRole = 'subscriber';

        $this->userMeta['nickname'] = $this->first_name;
        $this->userMeta['first_name'] = $this->first_name;
        $this->userMeta['last_name'] = $this->last_name;
        $this->userMeta['description'] = '';
        $this->userMeta['rich_editing'] = true;
        $this->userMeta['syntax_highlighting'] = true;
        $this->userMeta['comment_shortcuts'] = false;
        $this->userMeta['admin_color'] = 'fresh';
        $this->userMeta['use_ssl'] = 0;
        $this->userMeta['show_admin_bar_front'] = true;
        $this->userMeta['locale'] = '';
        $this->userMeta['wp_capabilities'] = serialize([$wpRole => true],);

        $ur = \App\Models\UserRole::find($this->role,);
        if ($ur) {
            $this->userMeta['course_package'] = $ur->title;
            $this->userMeta['user_access'] = $ur->accesses;
            $this->userMeta['access_tags'] = implode(';', json_decode($ur->tag_starter,),);
            $this->userMeta['access_tags'] = $this->userMeta['access_tags'] . ';1960';
        }

        $newCompanyIdForRedirect = null;

        if ($this->createNewCompany) {
            $logoUrl = '';
            if ($this->new_company_logo != null) {
                $logoUrl = $this->new_company_logo->store(path: 'public/photos');
            }
            $company = \App\Models\Company::create([
                'user_id'     => $user->ID,
                'title'       => $this->new_company_title,
                'logo_url'    => $logoUrl,
                'qrcode_url'  => '',
                'company_url' => $this->new_company_url ?? '',
            ]);
            $this->userMeta['company'] = $company->id;
            \App\Repository\View\CompanyEmployee::create([
                'user_id'    => $user->ID,
                'company_id' => $company->id,
            ]);
            $newCompanyIdForRedirect = $company->id;
        } elseif ($this->company_id && (int) $this->company_id !== 0) {
            $this->userMeta['company'] = $this->company_id;

            \App\Repository\View\CompanyEmployee::create([
                'user_id' => $user->ID,
                'company_id' => $this->company_id
            ]);
        }


        if ($this->skipRevitalize) {
            if (str_contains($ur->accesses, '"sustain"',)) {
                $this->userMeta['access_tags'] = $this->userMeta['access_tags'] . ';322;1840;1864;1870;1888';
            }
            if (str_contains($ur->accesses, '"transform"',)) {
                $this->userMeta['access_tags'] = $this->userMeta['access_tags'] . ';1012;1840;1864;1870;1888';
            }
        }

        $contact = $this->updateContact();

        if (isset($contact['id'])) {
            Keap::contact()->tag($contact['id'], explode(';', $this->userMeta['access_tags']));

            if ($this->keapIntegration) {
                $this->userMeta['keap_contact_id'] = $contact['id'];
                $this->userMeta['keap_status'] = true;
                Keap::contact()->tag($contact['id'], [1958]);
            } else {
                $this->userMeta['keap_status'] = false;
            }

            if ($this->keapMailSend) {
                $this->keapMailSend($contact['id']);
            }
        }

        $this->userMeta['wp_user_level'] = 0;
        $this->userMeta['dismissed_wp_pointers'] = '';

        if ($this->companyId != null) {
            $this->userMeta['company'] = $this->companyId;
            CompanyEmployee::create([
                'user_id'    => $user->ID,
                'company_id' => $this->companyId,
            ],);
        }

        $this->userMeta['work_type'] = $this->work_type ?? '';
        $this->userMeta[SubRole::META_KEY] = SubRole::normalize($this->subRole);

        foreach ($this->userMeta as $key => $meta) {
            WpUserMeta::create([
                'meta_key'   => $key,
                'user_id'    => $user->ID,
                'meta_value' => $meta,
            ],);
        }

        if ($this->systemRole === SystemRole::SUPER_ADMIN && SystemRole::isSuperAdmin((int) Auth::id())) {
            SystemRole::setSuperAdmin((int) $user->ID, true);
        }
        SystemRole::syncLabel((int) $user->ID);

        $this->dispatch('swal:alert', data: [
            'icon'  => 'success',
            'title' => 'Successfully added user',
        ],);
        if ($this->companyId != null) {
            $this->redirectAfterCompanyScopedUserSave();

            return;
        }
        if ($newCompanyIdForRedirect !== null) {
            $this->redirect(route('company.show', $newCompanyIdForRedirect,),);

            return;
        }
        $this->redirect(route('user.index',),);
    }

    public function updatedCreateNewCompany($value): void
    {
        if ($value) {
            $this->company_id = 0;
        }
    }

    protected function redirectAfterCompanyScopedUserSave(): void
    {
        if ($this->companyId !== null && CompanyAdmin::isCompanyAdminPortalUser(Auth::user())) {
            $this->redirect(route('company.portal.users'));

            return;
        }
        $this->redirect(route('company.show', $this->companyId));
    }

    public function render()
    {
        return view('livewire.form.user',);
    }
}
