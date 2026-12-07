<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserBan extends Model
{
    protected $table = 'user_bans';
    public $timestamps = false;

    protected $fillable = ['user_id', 'banned_by', 'reason', 'public_reason', 'expires_at', 'lifted_at', 'lifted_by'];

    protected $casts = ['expires_at' => 'datetime', 'lifted_at' => 'datetime', 'created_at' => 'datetime'];

    /** Kaldırılmamış ve süresi dolmamış yasaklar. */
    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('lifted_at')->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', date('Y-m-d H:i:s')));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function banner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'banned_by');
    }

    /** Yasağı kaldıran yetkili (Mod CP ban listesi). */
    public function lifter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lifted_by');
    }
}
