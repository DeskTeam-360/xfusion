<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One stay of a person in a company: joined_at .. left_at (UTC; left_at null = still there).
 * See database/sql/wp_xfusion_company_memberships.sql and App\Services\CompanyMembershipService.
 *
 * @property int $id
 * @property int $user_id
 * @property int $company_id
 * @property string $joined_at
 * @property string|null $left_at
 */
class CompanyMembership extends Model
{
    /** WordPress connection: prefix wp_ is added, so the table is wp_xfusion_company_memberships. */
    protected $connection = 'wordpress';

    protected $table = 'xfusion_company_memberships';

    protected $fillable = ['user_id', 'company_id', 'joined_at', 'left_at'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
