<?php

namespace App\Repository\View;

use App\Repository\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class Company extends \App\Models\Company implements View
{
    public static function tableSearch($params = null): Builder
    {
        $query = $params['query'];
        if (empty($query)) {
            return static::query();
        }

        // The slug column only exists after wp_companies_add_slug.sql has been run.
        $searchSlug = Schema::hasColumn((new static)->getTable(), 'slug');

        return static::query()->where(function (Builder $q) use ($query, $searchSlug) {
            $q->where('title', 'like', "%$query%");
            if ($searchSlug) {
                $q->orWhere('slug', 'like', "%$query%");
            }
        });
    }

    public static function tableView(): array
    {
        return [
            'searchable' => true,
        ];
    }

    public static function tableField(): array
    {
        return [
            ['label' => '#', 'sort' => 'id', 'width' => '7%'],
            ['label' => 'Company Info', 'sort' => 'title'],
//            ['label' => 'Company Qrcode',],
            ['label' => 'Action', 'width' => '16.5rem', 'text-align' => 'right'],
        ];
    }

    public static function tableData($data = null): array
    {
        $logo_url = $data->logo_url ? Storage::url($data->logo_url) : null;
        $link = route('company.edit', $data->id);
        $link2 = route('company.show', $data->id);
        $link3 = route('company.show-detail', $data->id);
        $link4 = route('company.dashboard', $data->id);
        // Only http(s) links, and always escaped: these values go into raw HTML below.
        $safeCompanyUrl = preg_match('#^https?://#i', (string) $data->company_url) ? e($data->company_url) : null;

        $user = \App\Models\User::find($data->user_id);
        $leader = $user === null ? 'User has been deleted' : (string) $user->user_nicename;

        $slug = (string) ($data->slug ?? '');
        $address = '';
        if ($slug !== '') {
            $tenantUrl = \App\Support\WordpressPublicUrl::tenantUrl($slug);
            $label = \App\Support\WordpressPublicUrl::tenantBase() ? $slug . '.' . \App\Support\WordpressPublicUrl::tenantBase() : $slug;
            $address = $tenantUrl
                ? "<a href='" . e($tenantUrl) . "' target='_blank' rel='noopener' style='display:inline-block;margin-top:.2rem;padding:.1rem .6rem;border-radius:999px;font-size:.75rem;font-weight:600;background:#dcfce7;color:#166534;text-decoration:none;overflow-wrap:anywhere'>" . e($label) . '</a>'
                : "<code style='font-size:.78rem'>" . e($slug) . '</code>';
        } else {
            $address = "<span style='display:inline-block;margin-top:.2rem;font-size:.75rem;color:#9ca3af'>No custom URL</span>";
        }

        $initial = e(mb_strtoupper(mb_substr(trim((string) $data->title) ?: '?', 0, 1)));
        $logo = $logo_url
            ? "<img src='" . e($logo_url) . "' alt='' style='width:4.25rem;height:3.25rem;object-fit:contain;border:1px solid #e5e7eb;border-radius:.5rem;background:#fff;padding:.25rem'>"
            : "<div style='width:4.25rem;height:3.25rem;border-radius:.5rem;display:flex;align-items:center;justify-content:center;font-size:1.25rem;font-weight:700;color:#fff;background:linear-gradient(135deg,#1e2a52,#5f9a3f)'>{$initial}</div>";

        $employees = (int) $data->companyEmployees()->count();
        $groups = (int) \App\Models\CompanyGroup::query()->where('company_id', $data->id)->count();
        $website = $safeCompanyUrl
            ? "<a href='{$safeCompanyUrl}' target='_blank' rel='noopener' style='color:#2563eb;overflow-wrap:anywhere'>{$safeCompanyUrl}</a>"
            : "<span style='color:#9ca3af'>No website</span>";

        $companyInfo = "<div style='display:flex;align-items:center;gap:1rem'>{$logo}"
            . "<div style='min-width:0'>"
            . "<div style='font-weight:700;font-size:.95rem;line-height:1.25'>" . e($data->title) . '</div>'
            . $address
            . "<div style='margin-top:.4rem;display:flex;flex-wrap:wrap;gap:.25rem 1rem;font-size:.8rem;color:#4b5563'>"
            . '<span>Leader: <strong style="font-weight:600">' . e($leader) . '</strong></span>'
            . '<span>' . $employees . ' ' . ($employees === 1 ? 'employee' : 'employees') . '</span>'
            . '<span>' . $groups . ' ' . ($groups === 1 ? 'group' : 'groups') . '</span>'
            . '<span>' . $website . '</span>'
            . '</div></div></div>';

        $items = [
            ['label' => 'Show employees', 'href' => $link2],
            ['label' => 'Dashboard', 'href' => $link4],
        ];
        if ($safeCompanyUrl) {
            $items[] = ['label' => 'Company website', 'href' => (string) $data->company_url, 'attrs' => "target='_blank' rel='noopener'"];
        }
        $items[] = ['label' => '-'];
        $items[] = ['label' => 'Delete', 'danger' => true, 'attrs' => "wire:click.prevent='deleteItem({$data->id})'"];

        return [
            ['type' => 'string', 'data' => $data->id],
            ['type' => 'raw_html', 'data' => $companyInfo],
            ['type' => 'raw_html', 'text-align' => 'right', 'data' => \App\Support\RowMenu::html(
                \App\Support\RowMenu::button('Detail', $link3, 'soft')
                . \App\Support\RowMenu::button('Edit', $link, 'primary'),
                $items
            )],
        ];
    }
}
