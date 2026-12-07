<?php

namespace App\Models;

use Database\Factories\MinerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Miner extends Model
{
    /** @use HasFactory<MinerFactory> */
    use HasFactory;

    // user_id is deliberately NOT fillable: it is always set from the logged-in user.
    protected $fillable = ['name', 'ip_address', 'pool_url', 'worker_name'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function poolChanges(): HasMany
    {
        return $this->hasMany(PoolChangeLog::class)->latest('created_at');
    }
}
