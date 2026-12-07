<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserWarning extends Model
{
    protected $table = 'user_warnings';
    public $timestamps = false;

    protected $fillable = ['user_id', 'issued_by', 'post_id', 'topic_id', 'forum_id', 'points', 'title', 'note', 'expires_at', 'revoked_at', 'revoked_by', 'revoke_reason'];

    protected $casts = ['expires_at' => 'datetime', 'revoked_at' => 'datetime', 'created_at' => 'datetime', 'points' => 'integer'];

    /** İptal edilmemiş ve süresi dolmamış uyarılar. */
    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('revoked_at')->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', date('Y-m-d H:i:s')));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /** Uyarının kaynak mesajı (varsa; Mod CP uyarı listesi). */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'post_id');
    }
}
