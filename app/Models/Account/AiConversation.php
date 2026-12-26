<?php

namespace App\Models\Account;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiConversation extends Model
{
    use HasUuids;

    protected $table = 'ai_conversations';

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'account_id',
        'user_id',
        'gemini_contents',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'gemini_contents' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class);
    }

    public function pendingActions(): HasMany
    {
        return $this->hasMany(AiPendingAction::class);
    }
}
