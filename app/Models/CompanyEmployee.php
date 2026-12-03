<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property integer $id
 * @property integer $user_id
 * @property integer $company_id
 * @property string $created_at
 * @property string $updated_at
 */

class CompanyEmployee extends Model
{
    /**
     * Koneksi WordPress memakai prefix `wp_` (config/database.php). Nama tabel di sini
     * harus suffix saja (`wp_company_employees` di MySQL). Jangan set `wp_company_employees`
     * atau jadi double: `wp_wp_company_employees`.
     */
    protected $connection = 'wordpress';

    protected $table = 'company_employees';

    use HasFactory;
    protected $fillable=['user_id', 'company_id'];

    /**
     * Every join and leave is written to the membership history, so a person's entries stay with the
     * company they were in (see App\Services\CompanyMembershipService). A bulk ->delete() on a query
     * fires no model event: callers that do that call CompanyMembershipService::sync() themselves.
     */
    protected static function booted(): void
    {
        static::created(fn (CompanyEmployee $row) => \App\Services\CompanyMembershipService::sync((int) $row->user_id));
        static::deleted(fn (CompanyEmployee $row) => \App\Services\CompanyMembershipService::sync((int) $row->user_id));
    }

    public function user()
    {
        return $this->belongsTo(User::class,'user_id');
    }

    public function company()
    {
        return $this->belongsTo(Company::class,'company_id');
    }
}
