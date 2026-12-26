<?php

namespace App\Models\Account;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiPendingAction extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_FAILED = 'failed';

    protected $table = 'ai_pending_actions';

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'ai_conversation_id',
        'account_id',
        'user_id',
        'status',
        'plan',
        'summaries',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'plan' => 'array',
        'summaries' => 'array',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }
}
