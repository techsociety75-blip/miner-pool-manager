<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only audit record. There is no update/delete route for it, and the
 * model refuses updates so a bug elsewhere cannot rewrite history.
 */
class PoolChangeLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['miner_id', 'user_id', 'old_pool_url', 'new_pool_url', 'ip_address', 'user_agent'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    public function miner(): BelongsTo
    {
        return $this->belongsTo(Miner::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
