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
        'title',
        'gemini_contents',
        'prompt_token_count',
        'candidates_token_count',
        'thoughts_token_count',
        'total_token_count',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'gemini_contents' => 'array',
        'prompt_token_count' => 'integer',
        'candidates_token_count' => 'integer',
        'thoughts_token_count' => 'integer',
        'total_token_count' => 'integer',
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
