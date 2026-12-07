<?php

declare(strict_types=1);

namespace Modules\Contrib\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Suggestion extends Model
{
    protected $table = 'content_suggestions';

    protected $fillable = ['target_type', 'target_id', 'user_id', 'title', 'body', 'base_hash', 'note', 'status', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected $casts = ['reviewed_at' => 'datetime'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
