<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * FR1a — a one-time code e-mailed to a staff member, either to prove the address on the
 * account (VERIFY_EMAIL) or to set a new password without signing in (RESET_PASSWORD).
 * Only the bcrypt hash is stored. See EmailCodeService for how a code is issued and checked.
 */
class StaffEmailCode extends Model
{
    public const VERIFY_EMAIL = 'VERIFY_EMAIL';

    public const RESET_PASSWORD = 'RESET_PASSWORD';

    protected $table = 'staff_email_code';

    protected $primaryKey = 'code_id';

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['code_hash'];

    protected $casts = ['attempts' => 'integer', 'expires_at' => 'datetime', 'created_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(StaffUser::class, 'user_id');
    }
}
