<?php

namespace App\Models\Account;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiActionLog extends Model
{
    protected $table = 'ai_action_logs';

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'ai_conversation_id',
        'ai_pending_action_id',
        'user_id',
        'tool',
        'arguments',
        'result',
        'status',
        'error',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'arguments' => 'array',
        'result' => 'array',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }
}
