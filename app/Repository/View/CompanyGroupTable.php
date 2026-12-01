<?php

namespace App\Repository\View;

use App\Models\CompanyGroupDetail;
use App\Repository\View;
use Illuminate\Database\Eloquent\Builder;

class CompanyGroupTable extends \App\Models\CompanyGroup implements View
{
    protected $table = 'wp_company_groups';

    /** Set when the table sits inside one company's page (param1 = company id): then the Company column is left out. */
    private static ?int $withinCompany = null;

    public static function tableSearch($params = null): Builder
    {
        $query = $params['query'] ?? '';
        self::$withinCompany = ! empty($params['param1']) ? (int) $params['param1'] : null;
        $groupsTable = (new static)->getTable();
        $detailsTable = (new CompanyGroupDetail)->getTable();

        $q = static::query()
            ->select("{$groupsTable}.*")
            ->with('company:id,title')
            ->with(['details' => function ($detailsQuery) {
                $detailsQuery->where('status', \App\Models\CompanyGroup::STATUS_LEADER)
                    ->with('user:ID,display_name,user_nicename');
            }])
            ->selectSub(
                CompanyGroupDetail::query()
                    ->from("{$detailsTable} as cgd")
                    ->whereColumn('cgd.company_group_id', "{$groupsTable}.id")
                    ->selectRaw('COUNT(*)'),
                'members_count'
            );

        if (self::$withinCompany !== null) {
            $q->where("{$groupsTable}.company_id", self::$withinCompany);
        }

        return $query === '' || $query === null
            ? $q
            : $q->where(static function ($w) use ($query) {
                $w->where('title', 'like', "%{$query}%")
                    ->orWhere('description', 'like', "%{$query}%")
                    ->orWhereHas('company', static function ($c) use ($query) {
                        $c->where('title', 'like', "%{$query}%");
                    });
            });
    }

    public static function tableView(): array
    {
        return ['searchable' => true];
    }

    public static function tableField(): array
    {
        $fields = [
            ['label' => '#', 'sort' => 'id', 'width' => '7%'],
            ['label' => 'Company', 'sort' => 'company_id'],
            ['label' => 'Title', 'sort' => 'title'],
            ['label' => 'Members', 'text-align' => 'center', 'width' => '9%'],
            ['label' => 'Leader'],
            ['label' => 'Actions', 'text-align' => 'right'],
        ];

        // Inside a company's page the company is already known.
        return self::$withinCompany !== null ? array_values(array_filter($fields, fn ($f) => $f['label'] !== 'Company')) : $fields;
    }

    public static function tableData($data = null): array
    {
        $linkEdit = route('company-group.edit', $data->id);

        $membersCount = (int) ($data->members_count ?? 0);
        $companyTitle = $data->company?->title ?? '—';

        $leaderNames = $data->details
            ->map(fn ($detail) => $detail->user?->display_name ?: $detail->user?->user_nicename)
            ->filter()
            ->implode(', ');

        $cells = [
            ['type' => 'string', 'data' => $data->id],
            ['type' => 'string', 'data' => $companyTitle],
            ['type' => 'string', 'data' => $data->title],
            [
                'type' => 'raw_html',
                'text-align' => 'center',
                'data' => "<span class='tabular-nums font-medium text-dark dark:text-white'>{$membersCount}</span>",
            ],
            ['type' => 'string', 'data' => $leaderNames ?: '—'],
            ['type' => 'raw_html', 'text-align' => 'right', 'class' => 'admin-table__cell-actions', 'data' =>
                \App\Support\RowMenu::html(
                    \App\Support\RowMenu::button('Edit', $linkEdit, 'primary'),
                    [['label' => 'Delete', 'danger' => true, 'attrs' => "wire:click.prevent='deleteItem({$data->id})'"]]
                )],
        ];

        if (self::$withinCompany !== null) {
            unset($cells[1]);
        }

        return array_values($cells);
    }
}
