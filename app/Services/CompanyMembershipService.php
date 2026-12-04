<?php

namespace App\Services;

use App\Models\CompanyEmployee;
use App\Models\CompanyMembership;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the membership history (wp_xfusion_company_memberships) in step with who is in which company
 * (wp_company_employees), and answers "which entries belong to this company".
 *
 * A person who moves from A to B: their stay in A is closed (left_at = now) and a stay in B opens.
 * Their entries are never moved or deleted: an entry counts for the company it was stamped with when
 * it was submitted (entry meta xfusion_company_id, set by the WordPress plugin), and an older entry
 * without a stamp counts for the company the person was in on the day it was submitted.
 */
class CompanyMembershipService
{
    public const ENTRY_COMPANY_META = 'xfusion_company_id';

    /** LearnDash's own course progress (one per person). */
    public const LD_PROGRESS_META = '_sfwd-course_progress';

    /** A person's course progress kept per company while they are elsewhere: _xfusion_progress_company_{id}. */
    public const PROGRESS_ARCHIVE_PREFIX = '_xfusion_progress_company_';

    /** Is the history table there? (Until database/sql/wp_xfusion_company_memberships.sql is run, everything works as before.) */
    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= rescue(fn () => Schema::connection('wordpress')->hasTable('xfusion_company_memberships'), false, false);
    }

    /**
     * Bring one person's history in line with their current company rows: close the stays in companies
     * they are no longer in, open a stay in each company they are in but had no open stay for.
     */
    public static function sync(int $userId): void
    {
        if ($userId < 1 || ! self::ready()) {
            return;
        }

        try {
            $current = CompanyEmployee::query()->where('user_id', $userId)->pluck('company_id')
                ->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();

            $open = CompanyMembership::query()->where('user_id', $userId)->whereNull('left_at')->get();
            $now = now('UTC')->toDateTimeString();

            $left = [];
            foreach ($open as $stay) {
                if (! in_array((int) $stay->company_id, $current, true)) {
                    $stay->update(['left_at' => $now]);
                    $left[] = (int) $stay->company_id;
                }
            }

            $openCompanies = $open->pluck('company_id')->map(fn ($id) => (int) $id)->all();
            $joined = [];
            foreach ($current as $companyId) {
                if (! in_array($companyId, $openCompanies, true)) {
                    CompanyMembership::query()->create([
                        'user_id' => $userId,
                        'company_id' => $companyId,
                        'joined_at' => $now,
                    ]);
                    $joined[] = $companyId;
                }
            }

            // Left every company they were in: their course progress goes with that company, and they
            // start the next one with the progress they had there before (or none).
            $stillIn = array_values(array_diff($openCompanies, $left));
            if ($left !== [] && $stillIn === []) {
                self::swapProgress($userId, $left, $joined[0] ?? null);
            }
        } catch (\Throwable $e) {
            // Recording history must never stop a save of the person or the company.
            Log::warning("company-membership: sync of user {$userId} failed: ".$e->getMessage());
        }
    }

    /**
     * Keep the person's LearnDash progress with the companies they left, and load the progress they
     * had in the company they join (empty when they were never there). Nothing is deleted: the
     * progress of each company stays in its own user meta (_xfusion_progress_company_{id}).
     *
     * @param  list<int>  $leftCompanyIds
     */
    public static function swapProgress(int $userId, array $leftCompanyIds, ?int $joinedCompanyId): void
    {
        $meta = \App\Models\WpUserMeta::class;
        $current = $meta::query()->where('user_id', $userId)->where('meta_key', self::LD_PROGRESS_META)->first();
        $currentValue = $current?->meta_value;

        foreach ($leftCompanyIds as $companyId) {
            if ($currentValue === null) {
                continue;
            }
            $meta::query()->updateOrCreate(
                ['user_id' => $userId, 'meta_key' => self::PROGRESS_ARCHIVE_PREFIX.$companyId],
                ['meta_value' => $currentValue]
            );
        }

        $next = $joinedCompanyId
            ? $meta::query()->where('user_id', $userId)->where('meta_key', self::PROGRESS_ARCHIVE_PREFIX.$joinedCompanyId)->value('meta_value')
            : null;
        $nextValue = $next ?? serialize([]);

        if ($current) {
            $current->update(['meta_value' => $nextValue]);
        } elseif ($next !== null) {
            $meta::query()->create(['user_id' => $userId, 'meta_key' => self::LD_PROGRESS_META, 'meta_value' => $nextValue]);
        }

        Log::info("company-membership: user {$userId} left ".implode(',', $leftCompanyIds).($joinedCompanyId ? ", joined {$joinedCompanyId}" : '').'; course progress '.($next !== null ? 'restored from that company' : 'starts empty'));
    }

    /** The company a person is in now (their open stay; the newest when several), or null. */
    public static function currentCompanyId(int $userId): ?int
    {
        if ($userId < 1) {
            return null;
        }

        if (self::ready()) {
            $id = CompanyMembership::query()->where('user_id', $userId)->whereNull('left_at')->orderByDesc('joined_at')->value('company_id');
            if ($id) {
                return (int) $id;
            }
        }

        $id = CompanyEmployee::query()->where('user_id', $userId)->orderByDesc('id')->value('company_id');

        return $id ? (int) $id : null;
    }

    /**
     * A person's own entries, limited to the company they are in now (so a person who moved starts
     * afresh). A person in no company, or without the history table: all their entries.
     */
    public static function limitEntriesToCurrentCompany($query, int $userId)
    {
        $companyId = self::currentCompanyId($userId);

        return $companyId && self::ready() ? self::limitEntriesToCompany($query, $companyId) : $query;
    }

    /**
     * Everyone whose entries can count for a company: its members now and its former members
     * (their past entries stay with the company). Without the history table: the members now.
     *
     * @return list<int>
     */
    public static function userIdsEverIn(int $companyId): array
    {
        $ids = CompanyEmployee::query()->where('company_id', $companyId)->pluck('user_id');

        if (self::ready()) {
            $ids = $ids->merge(CompanyMembership::query()->where('company_id', $companyId)->pluck('user_id'));
        }

        return $ids->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
    }

    /**
     * People who were in a company and are not any more (for marking them as former in reports).
     *
     * @return list<int>
     */
    public static function formerUserIds(int $companyId): array
    {
        if (! self::ready()) {
            return [];
        }

        $now = CompanyEmployee::query()->where('company_id', $companyId)->pluck('user_id')->map(fn ($id) => (int) $id)->all();

        return CompanyMembership::query()->where('company_id', $companyId)->pluck('user_id')
            ->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0 && ! in_array($id, $now, true))
            ->unique()->values()->all();
    }

    /**
     * The Report page: entries of the people picked by name (all of theirs), plus the entries that
     * belong to the picked companies. Without the history table, or with no company picked: unchanged.
     *
     * @param  list<int>  $companyIds
     * @param  list<int>  $pickedUserIds
     */
    public static function limitEntriesToCompanies($query, array $companyIds, array $pickedUserIds = [])
    {
        $companyIds = array_values(array_filter(array_map('intval', $companyIds)));
        if ($companyIds === [] || ! self::ready()) {
            return $query;
        }

        return $query->where(function ($q) use ($companyIds, $pickedUserIds) {
            $pickedUserIds = array_values(array_filter(array_map('intval', $pickedUserIds)));
            if ($pickedUserIds !== []) {
                $q->orWhereIn('created_by', $pickedUserIds);
            }
            foreach ($companyIds as $companyId) {
                $q->orWhere(fn ($w) => self::limitEntriesToCompany($w, $companyId));
            }
        });
    }

    /**
     * Limit a query on wp_gf_entry to the entries that belong to a company:
     *   - stamped with this company, or
     *   - not stamped, and submitted while the person was a member of this company.
     * Without the history table nothing is limited (the old behaviour).
     *
     * @param  Builder|\Illuminate\Database\Query\Builder  $query  a query on WpGfEntry (table gf_entry)
     */
    public static function limitEntriesToCompany($query, int $companyId)
    {
        if (! self::ready()) {
            return $query;
        }

        $meta = self::ENTRY_COMPANY_META;

        return $query->where(function ($q) use ($companyId, $meta) {
            $q->whereExists(function ($s) use ($companyId, $meta) {
                $s->selectRaw('1')->from('gf_entry_meta as xcm')
                    ->whereColumn('xcm.entry_id', 'gf_entry.id')
                    ->where('xcm.meta_key', $meta)
                    ->where('xcm.meta_value', (string) $companyId);
            })->orWhere(function ($q2) use ($companyId, $meta) {
                $q2->whereNotExists(function ($s) use ($meta) {
                    $s->selectRaw('1')->from('gf_entry_meta as xcm2')
                        ->whereColumn('xcm2.entry_id', 'gf_entry.id')
                        ->where('xcm2.meta_key', $meta);
                })->whereExists(function ($s) use ($companyId) {
                    $s->selectRaw('1')->from('xfusion_company_memberships as xm')
                        ->whereColumn('xm.user_id', 'gf_entry.created_by')
                        ->where('xm.company_id', $companyId)
                        ->whereColumn('gf_entry.date_created', '>=', 'xm.joined_at')
                        ->where(function ($w) {
                            $w->whereNull('xm.left_at')->orWhereColumn('gf_entry.date_created', '<', 'xm.left_at');
                        });
                });
            });
        });
    }
}
