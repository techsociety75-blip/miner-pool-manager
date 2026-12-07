<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Stored with Laravel's "encrypted" cast, so a DB dump alone does not leak it.
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            // Last accepted TOTP time-step: blocks replay of the same 6-digit code.
            $table->unsignedBigInteger('two_factor_last_step')->nullable();
            // Path on the PRIVATE disk (storage/app/private), never under public/.
            $table->string('avatar_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_confirmed_at', 'two_factor_last_step', 'avatar_path']);
        });
    }
};
