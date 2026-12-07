<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only moderasyon günlüğü: güncelleme/silme yapılmaz. ip ikili (inet_pton); göstermek için inet_ntop. */
class ModerationLog extends Model
{
    protected $table = 'moderation_logs';
    public $timestamps = false;

    protected $fillable = ['actor_id', 'actor_role_id', 'action', 'target_type', 'target_id', 'forum_id', 'topic_id', 'user_id', 'reason', 'meta', 'ip'];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function affectedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function ipText(): ?string
    {
        $ip = $this->attributes['ip'] ?? null;
        $t = $ip !== null ? @inet_ntop($ip) : false;
        return $t === false ? null : $t;
    }
}
