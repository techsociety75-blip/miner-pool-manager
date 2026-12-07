<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('miners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('ip_address', 45); // fits IPv6
            $table->string('pool_url', 255);
            $table->string('worker_name', 100);
            $table->timestamps();

            $table->index('user_id');
        });

        Schema::create('pool_change_logs', function (Blueprint $table) {
            $table->id();
            // Keep the history even if the miner is deleted later (no cascade).
            $table->foreignId('miner_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('old_pool_url', 255)->nullable();
            $table->string('new_pool_url', 255);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['miner_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pool_change_logs');
        Schema::dropIfExists('miners');
    }
};
