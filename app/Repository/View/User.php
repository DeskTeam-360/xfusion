<?php

namespace App\Repository\View;

use App\Models\Company;
use App\Models\WpUserMeta;
use App\Repository\View;
use App\Support\RowMenu;
use App\Support\CompanyAdmin;
use App\Support\UserAccessCoder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use KeapGeek\Keap\Facades\Keap;

class User extends \App\Models\User implements View
{
    public static function tableSearch($params = null): Builder
    {
        $query = $params['query'] ?? '';
        $companyId = $params['param1'] ?? null;
        $role = $params['param2'] ?? null;
        $keap = $params['param3'] ?? null;

        $base = static::query();

        if ($companyId !== null && $companyId !== '') {
            $base->with('meta')->whereHas('companyEmployee', function ($q) use ($companyId) {
                $q->where('company_id', '=', $companyId);
            });
        }

        if ($role !== null && $role !== '') {
            $base->whereHas('meta', function ($q) use ($role) {
                $q->where('meta_key', 'user_role')->where('meta_value', $role);
            });
        }

        if ($keap === 'yes') {
            $base->whereHas('meta', function ($q) {
                $q->where('meta_key', 'keap_contact_id')->whereNotNull('meta_value')->where('meta_value', '!=', '');
            })->whereHas('meta', function ($q) {
                $q->where('meta_key', 'keap_status')->whereIn('meta_value', ['1', 'true']);
            });
        } elseif ($keap === 'no') {
            $base->where(function ($qb) {
                $qb->whereDoesntHave('meta', function ($q) {
                    $q->where('meta_key', 'keap_contact_id')->whereNotNull('meta_value')->where('meta_value', '!=', '');
                })->orWhereDoesntHave('meta', function ($q) {
                    $q->where('meta_key', 'keap_status')->whereIn('meta_value', ['1', 'true']);
                });
            });
        }

        if ($query !== '' && $query !== null) {
            $base->where(function ($qb) use ($query) {
                $qb->where('user_nicename', 'like', "%{$query}%")
                    ->orWhere('user_email', 'like', "%{$query}%")
                    ->orWhereHas('meta', function ($q2) use ($query) {
                        $q2->where('meta_value', 'like', "%{$query}%");
                    });
            });
        }

        return $base;
    }

    public static function tableView(): array
    {
        return ['searchable' => true,];
    }

    /** @return list<array{param: string, label: string, options: array<string|int, string>}> */
    public static function tableFilters(): array
    {
        return [
            [
                'param' => 'param1',
                'label' => 'Company',
                'options' => Company::orderBy('title')->pluck('title', 'id')->all(),
            ],
            [
                'param' => 'param2',
                'label' => 'Role',
                'options' => WpUserMeta::where('meta_key', 'user_role')
                    ->whereNotNull('meta_value')
                    ->where('meta_value', '!=', '')
                    ->distinct()
                    ->orderBy('meta_value')
                    ->pluck('meta_value', 'meta_value')
                    ->all(),
            ],
            [
                'param' => 'param3',
                'label' => 'Keap',
                'options' => ['yes' => 'Connected', 'no' => 'Not connected'],
            ],
        ];
    }

    public static function tableField(): array
    {
        if (CompanyAdmin::isCompanyAdminPortalUser(Auth::user())) {
            return [
                ['label' => '#', 'sort' => 'ID', 'width' => '3.25rem'],
                ['label' => 'Employee'],
                ['label' => 'Email', 'sort' => 'user_email'],
                ['label' => 'Role'],
                ['label' => 'Access'],
                ['label' => 'Actions', 'text-align' => 'center', 'class' => 'admin-table__col-actions'],
            ];
        }

        $roleUser = self::authWpCapabilityFirst();
        if ($roleUser === 'administrator') {
            return self::administratorTableFields();
        }

        return [
            ['label' => '#', 'sort' => 'ID', 'width' => '7%'],
            ['label' => 'Name', 'sort' => 'user_nicename'],
            ['label' => 'Company'],
            ['label' => 'Access'],
            ['label' => 'Role'],
            ['label' => 'Actions', 'text-align' => 'center', 'class' => 'admin-table__col-actions'],
        ];
    }

    public function keapMailSend($contactId)
    {
        Keap::contact()->tag($contactId, [1942]);
    }

    /** @phpstan-return list<array<string, mixed>> */
    public static function tableData($data = null): array
    {
        $roleUser = self::authWpCapabilityFirst();

        if ($roleUser === 'administrator') {
            return self::administratorTableRow($data);
        }

        if (CompanyAdmin::isCompanyAdminPortalUser(Auth::user())) {
            return self::buildCompanyPortalRow($data);
        }

        return self::buildEditorRow($data);
    }

    private static function authWpCapabilityFirst(): string
    {
        $rows = Auth::user()->meta->where('meta_key', '=', config('app.wp_prefix', 'wp_') . 'capabilities');
        foreach ($rows as $r) {
            $mv = $r['meta_value'] ?? '';
            $un = @unserialize(is_string($mv) ? $mv : '');
            if (is_array($un) && $un !== []) {
                return (string) array_key_first($un);
            }
        }

        return '';
    }

    private static function metaScalar(object $metaCollection, string $key): string
    {
        $row = $metaCollection->where('meta_key', '=', $key)->first();
        if ($row === null) {
            return '';
        }
        $v = $row->meta_value ?? (($row instanceof \Illuminate\Database\Eloquent\Model) ? $row->getAttribute('meta_value') : '');
        if (is_array($v)) {
            $v = $v[0] ?? '';
        }

        return trim((string) $v);
    }

    /** @return list<array<string, mixed>> */
    public static function administratorTableFields(): array
    {
        return [
            ['label' => '#', 'sort' => 'ID', 'width' => '4rem'],
            ['label' => 'Employee', 'sort' => 'user_nicename', 'width' => '20%'],
            ['label' => 'Email', 'sort' => 'user_email', 'width' => '24%'],
            ['label' => 'Company', 'width' => '18%'],
            ['label' => 'Role & Keap', 'width' => '18%'],
            ['label' => 'Actions', 'width' => '16.5rem', 'text-align' => 'right', 'class' => 'admin-table__col-actions'],
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function administratorTableRow($data): array
    {
        $fn = self::metaScalar($data->meta, 'first_name');
        $ln = self::metaScalar($data->meta, 'last_name');
        $fullName = trim("$fn $ln") ?: ($data->user_nicename ?? $data->user_login ?? '—');
        $role = self::metaScalar($data->meta, 'user_role');

        $keaps = self::metaScalar($data->meta, 'keap_contact_id');
        $keapStatusRaw = self::metaScalar($data->meta, 'keap_status');
        $keapStatus = filter_var($keapStatusRaw, FILTER_VALIDATE_BOOLEAN) || $keapStatusRaw === '1';

        $keapClass = 'text-error';
        $keapLabel = 'Not connected to Keap';
        if ($keaps !== '' && $keapStatus === true) {
            $keapClass = 'text-success';
            $keapLabel = 'Connected to Keap';
        }

        $company = 'Non Company';
        foreach ($data->meta->where('meta_key', '=', 'company') as $r) {
            $c = Company::find($r['meta_value']);
            $company = $c !== null ? $c->title : 'Company has been deleted';
        }

        $employeeHtml = '<div class="admin-table-user">'
            . '<div class="font-semibold leading-snug text-dark dark:text-white">' . e($fullName) . '</div>'
            . '<div class="text-xs text-warning">' . e($data->user_login ?? '') . '</div>'
            . '</div>';

        $dot = $keapClass === 'text-success' ? '#16a34a' : '#dc2626';
        $statusHtml = '<div style="display:flex;flex-direction:column;align-items:flex-start;gap:.35rem">'
            . ($role !== ''
                ? '<span style="padding:.1rem .6rem;border-radius:999px;font-size:.75rem;font-weight:600;background:#e0e7ff;color:#3730a3;line-height:1.4">' . e($role) . '</span>'
                : '<span style="color:#9ca3af">—</span>')
            . '<span style="display:inline-flex;align-items:center;gap:.35rem;font-size:.75rem;color:#4b5563">'
            . '<span style="width:.5rem;height:.5rem;border-radius:999px;background:' . $dot . '"></span>' . e($keapLabel) . '</span>'
            . '</div>';

        $emailHtml = '<span style="overflow-wrap:anywhere;color:#374151">' . e($data->user_email ?? '—') . '</span>';

        $toolbar = self::actionToolbarHtml($data, route('user.edit', $data->ID));

        return [
            ['type' => 'string', 'data' => $data->ID],
            ['type' => 'raw_html', 'data' => $employeeHtml],
            ['type' => 'raw_html', 'data' => $emailHtml],
            ['type' => 'raw_html', 'data' => $company === 'Non Company'
                ? '<span style="color:#9ca3af">No company</span>'
                : '<span style="font-weight:500">' . e($company) . '</span>'],
            ['type' => 'raw_html', 'data' => $statusHtml],
            ['type' => 'raw_html', 'class' => 'admin-table__cell-actions', 'data' => $toolbar],
        ];
    }

    private static function buildCompanyPortalRow($data): array
    {
        $fn = self::metaScalar($data->meta, 'first_name');
        $ln = self::metaScalar($data->meta, 'last_name');
        $fullName = trim("$fn $ln") ?: ($data->user_nicename ?? $data->user_login ?? '');

        $role = self::metaScalar($data->meta, 'user_role');

        $portalCid = CompanyAdmin::portalCompanyMetaId(Auth::user()) ?? '';
        $linkEdit = $portalCid !== '' ? route('company.edit-employee', [$portalCid, $data->ID]) : '#';

        $accessHtml = UserAccessCoder::badgesHtmlFromUser($data, 10);

        $toolbar = self::actionToolbarHtml($data, $linkEdit);

        return [
            ['type' => 'index'],
            ['type' => 'raw_html', 'data' => '<div><span class="font-semibold">' . e($fullName) . '</span><br>'
                . '<span class="text-xs text-muted">' . e($data->user_login ?? '') . '</span></div>'],
            ['type' => 'string', 'data' => $data->user_email ?? ''],
            ['type' => 'string', 'data' => $role !== '' ? $role : '—'],
            ['type' => 'raw_html', 'data' => $accessHtml],
            ['type' => 'raw_html', 'class' => 'admin-table__cell-actions', 'text-align' => 'center', 'data' => $toolbar],
        ];
    }

    private static function buildEditorRow($data): array
    {
        $fn = self::metaScalar($data->meta, 'first_name');
        $ln = self::metaScalar($data->meta, 'last_name');
        $fullName = trim("$fn $ln") ?: ($data->user_nicename ?? '');
        $role = self::metaScalar($data->meta, 'user_role');

        $companies = $data->meta->where('meta_key', '=', 'company');
        $company = 'Non Company';
        $companyId = null;

        foreach ($companies as $r) {
            $c = Company::find($r['meta_value']);
            if ($c != null) {
                $companyId = $c->id;
                $company = $c->title;
            } else {
                $company = 'Company has been delete';
            }
        }

        $linkEdit = route('company.edit-employee', [$companyId ?? 0, $data->ID]);

        $accessHtml = UserAccessCoder::badgesHtmlFromUser($data, 8);

        $toolbar = self::actionToolbarHtml($data, $linkEdit);

        return [
            ['type' => 'index'],
            ['type' => 'string', 'data' => $fullName ?: '—'],
            ['type' => 'string', 'data' => $company],
            ['type' => 'raw_html', 'data' => $accessHtml],
            ['type' => 'string', 'data' => $role !== '' ? $role : '—'],
            ['type' => 'raw_html', 'class' => 'admin-table__cell-actions', 'text-align' => 'center', 'data' => $toolbar],
        ];
    }

    /**
     * Full action toolbar
     */
    public static function actionToolbarHtml($data, string $editHref): string
    {
        $routeAccess = route('user.tag-list', $data->ID);

        $keaps = self::metaScalar($data->meta, 'keap_contact_id');
        $keapStatusRaw = self::metaScalar($data->meta, 'keap_status');
        $keapStatus = filter_var($keapStatusRaw, FILTER_VALIDATE_BOOLEAN) || $keapStatusRaw === '1';

        $activity = $data->meta->where('meta_key', '=', '_sfwd-course_progress')->first();

        $password = $data->meta->where('meta_key', '=', 'plain_password')->first();
        $passwordValJs = '';
        if ($password != null) {
            $passwordVal = is_object($password) ? ($password->meta_value ?? '') : ($password['meta_value'] ?? '');
            $passwordValJs = htmlspecialchars((string) $passwordVal, ENT_QUOTES, 'UTF-8');
        }

        $linkReset = route('user.show', $data->ID);
        $linkDetail = route('user.detail', $data->ID);

        $editHrefSafe = htmlspecialchars($editHref, ENT_QUOTES, 'UTF-8');

        $items = [['label' => 'Access', 'href' => $routeAccess]];
        if ($activity != null) {
            $items[] = ['label' => 'Activity check', 'href' => route('user.course', [$data->ID])];
        }
        if ($keaps !== '' && $keapStatus === true) {
            $items[] = ['label' => 'Send Keap mail', 'href' => route('user.keap-mail-send', $keaps)];
        }
        $items[] = ['label' => 'Reset password', 'href' => $linkReset];
        if ($password != null) {
            $items[] = ['label' => 'Show password', 'attrs' => "onclick='showPassword(\"{$passwordValJs}\")'"];
            $items[] = ['label' => 'Export password to Keap', 'href' => route('export-password-to-keap')];
        }
        $items[] = ['label' => '-'];
        if ($data->meta->where('meta_key', '=', 'company')->first() !== null) {
            $items[] = ['label' => 'Remove from company', 'attrs' => "wire:click.prevent='removeFromCompanyItem({$data->ID})'"];
        }
        $items[] = ['label' => 'Delete account', 'danger' => true, 'attrs' => "wire:click.prevent='deleteItem({$data->ID})'"];

        return RowMenu::html(
            RowMenu::button('Detail', $linkDetail, 'soft')
            . RowMenu::button('Edit', $editHref === '' ? '#' : $editHref, 'primary', $editHref === '#' || $editHref === ''),
            $items
        );
    }
}
