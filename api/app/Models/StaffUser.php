<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StaffUser extends Model
{
    protected $table = 'staff_user';

    protected $primaryKey = 'user_id';

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['password_hash'];

    protected $casts = ['is_active' => 'boolean', 'email_verified_at' => 'datetime'];

    /**
     * §2.3 constraint — `circle_id` MUST be NULL when the role is SYS_ADMIN.
     *
     * MySQL cannot express this as a CHECK, because the role code lives in another table.
     * It is enforced here instead: §6 makes the Eloquent DAL the single path to the database,
     * so every writer — controllers, seeders and tinker alike — passes through this hook.
     * A System Administrator is deliberately circle-less: the role administers circles as
     * objects and `AuthRbacService::requireCircleAccess` refuses it every circle's contents,
     * so a stored `circle_id` would be both meaningless and misleading.
     */
    protected static function booted(): void
    {
        // FR1a — proof of an address is proof of THAT address. Whoever changes the e-mail
        // (the account holder, their supervisor, a seeder), the new one starts unverified and
        // any code still pending for the old one is void. Hooked here, not in a controller,
        // so that no writer can forget it.
        static::updating(function (self $user) {
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
                StaffEmailCode::where('user_id', $user->user_id)->delete();
            }
        });

        static::saving(function (self $user) {
            if ($user->circle_id === null) {
                return;
            }
            $code = Role::whereKey($user->role_id)->value('code');
            if ($code === 'SYS_ADMIN') {
                throw new \LogicException('§2.3: a SYS_ADMIN staff_user must have circle_id = NULL.');
            }
        });
    }

    public function role()
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function circle()
    {
        return $this->belongsTo(Circle::class, 'circle_id');
    }

    public function students()
    {
        return $this->belongsToMany(Student::class, 'student_teacher', 'user_id', 'student_id');
    }

    public function roleCode(): string
    {
        return $this->role->code;
    }

    public function toPublic(): array
    {
        return [
            'user_id' => $this->user_id, 'name' => $this->name, 'email' => $this->email,
            'email_verified' => $this->email_verified_at !== null,
            'phone' => $this->phone, 'address' => $this->address,
            'role' => $this->roleCode(), 'circle_id' => $this->circle_id, 'locale' => $this->locale,
            'is_active' => $this->is_active,
        ];
    }
}
