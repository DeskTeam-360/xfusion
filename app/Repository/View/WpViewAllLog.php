<?php

namespace App\Repository\View;

use App\Repository\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;

class WpViewAllLog extends \App\Models\WpViewAllLog implements View
{
    /**
     * The log is a database view whose text columns carry a different collation (utf8mb4_general_ci)
     * from the connection (utf8mb4_unicode_ci); comparing them to a typed value failed with
     * "Illegal mix of collations … for operation 'like'". Naming the collation on the column (the typed value then follows it) settles it.
     */
    private const COLLATION = 'utf8mb4_unicode_ci';

    public static function tableSearch($params = null): Builder
    {
        $query = trim((string) ($params['query'] ?? ''));
        $source = trim((string) ($params['param2'] ?? ''));

        // The user and the gravity-form title of every row are loaded in two queries, not two per row.
        $builder = static::query()->with(['user', 'wpGfEntry.wpGfForm']);

        if ($query !== '') {
            // % and _ typed by the person are searched literally, not as wildcards.
            $like = '%'.addcslashes($query, '%_\\').'%';
            $searchUser = \App\Models\User::where('user_email', 'like', $like)->pluck('ID')->toArray();

            $searchWpGfEntry = \App\Models\WpGfEntry::whereHas('wpGfForm', function ($q) use ($like) {
                $q->where('title', 'like', $like);
            })->pluck('id')->toArray();

            $collation = self::COLLATION;
            $builder->where(function (Builder $q) use ($like, $searchUser, $searchWpGfEntry, $collation) {
                $q->whereRaw("note COLLATE {$collation} LIKE ?", [$like])
                    ->orWhereIn('user_id', $searchUser)
                    ->orWhereRaw("source COLLATE {$collation} LIKE ?", [$like])
                    ->orWhereRaw("reference COLLATE {$collation} LIKE ?", [$like])
                    ->orWhereIn('reference', $searchWpGfEntry);
            });
        }

        if ($source !== '') {
            $builder->whereRaw('source COLLATE '.self::COLLATION.' = ?', [$source]);
        }

        return $builder->orderByDesc('log_time');
    }

    /** The Source dropdown next to the search box (the "param2" value is what tableSearch() filters on). */
    public static function tableFilters(): array
    {
        $sources = Cache::remember('activity-log.sources', 600, function () {
            return static::query()->whereNotNull('source')->distinct()->orderBy('source')->pluck('source')->all();
        });

        $options = [];
        foreach ($sources as $value) {
            $options[$value] = ucwords(str_replace('_', ' ', (string) $value));
        }

        return [['label' => 'Source', 'param' => 'param2', 'options' => $options]];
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
            ['label' => 'Log Time', 'sort' => 'log_time'],
            ['label' => 'User'],
            ['label' => 'Source'],
            ['label' => 'Note']

        ];
    }

    public static function tableData($data = null): array
    {
        if($data->source == "gravity_form"){
            // The entry (or its form) can be gone by now; show the plain reference then.
            $data->reference = $data->wpGfEntry?->wpGfForm?->title ?? $data->reference;
        }else{
            $data->reference = $data->reference;
        }
        $user = '';
        if($data->user){
            $user = $data->user->user_email;
        }else{
            if($data->user_id){
                $user = 'Deleted User with ID: '.$data->user_id;
            }else{
                $user = 'User not logged in';
            }
        }
        $source = str_replace('_', ' ', $data->source);
        $source = ucwords($source);

        return [
            ['type' => 'string', 'data' => $data->log_time],
            ['type' => 'string', 'data' => $user],
            ['type' => 'string', 'data' => $source],
            ['type' => 'string', 'data' => $data->note. ' '. $data->reference],

        ];
    }
}
