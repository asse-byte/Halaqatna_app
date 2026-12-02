<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR1a — password recovery by e-mail, and the e-mail verification it depends on.
 *
 *  1. staff_user.email_verified_at — when the account holder proved they receive mail at
 *     the address on the account, by typing back a code sent to it. NULL means unproven:
 *     the address is only well-formed, and no reset code is ever sent to it. Changing the
 *     address sets it back to NULL (StaffUser::booted).
 *
 *  2. staff_email_code — the one-time codes themselves. Only a bcrypt hash of the code is
 *     stored, never the code. One live row per account and purpose: issuing a new code
 *     replaces the previous one. `email` is the address the code was sent to, so a code
 *     sent before the address changed proves nothing about the new one. `attempts` counts
 *     wrong guesses; at the limit the row is deleted and a new code must be requested.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_user', function (Blueprint $t) {
            $t->dateTime('email_verified_at')->nullable()->after('email');
        });

        Schema::create('staff_email_code', function (Blueprint $t) {
            $t->increments('code_id');
            $t->unsignedInteger('user_id');
            $t->enum('purpose', ['VERIFY_EMAIL', 'RESET_PASSWORD']);
            $t->string('email', 160);
            $t->char('code_hash', 60);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->dateTime('expires_at');
            $t->dateTime('created_at');
            $t->unique(['user_id', 'purpose']);
            $t->foreign('user_id')->references('user_id')->on('staff_user')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_email_code');
        Schema::table('staff_user', function (Blueprint $t) {
            $t->dropColumn('email_verified_at');
        });
    }
};
