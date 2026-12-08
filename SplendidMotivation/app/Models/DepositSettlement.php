<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Acerto da caução de uma reserva devolvida (domínio Pagamentos).
 *
 * review → (Admin aprova) → proposed → (prazo sem contestação) → settled
 *                             proposed → disputed → (Admin decide) → settled
 */
class DepositSettlement extends Model
{
    public const REVIEW = 'review';

    public const PROPOSED = 'proposed';

    public const DISPUTED = 'disputed';

    public const SETTLED = 'settled';

    /** Estados em que ainda nada foi capturado (a caução tem de continuar garantida). */
    public const OPEN = [self::REVIEW, self::PROPOSED, self::DISPUTED];

    protected $fillable = [
        'reservations_id',
        'user_id',
        'devolution_id',
        'status',
        'payment_method',
        'deposit',
        'proposed_late_fee',
        'proposed_damage_fee',
        'suggested_late_fee',
        'late_fee',
        'damage_fee',
        'contest_deadline',
        'dispute_reason',
        'disputed_at',
        'decided_by',
        'decision_note',
        'decided_at',
        'charged',
        'returned',
        'outstanding',
        'outstanding_paid_at',
        'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'deposit' => 'decimal:2',
            'proposed_late_fee' => 'decimal:2',
            'proposed_damage_fee' => 'decimal:2',
            'suggested_late_fee' => 'decimal:2',
            'late_fee' => 'decimal:2',
            'damage_fee' => 'decimal:2',
            'charged' => 'decimal:2',
            'returned' => 'decimal:2',
            'outstanding' => 'decimal:2',
            'contest_deadline' => 'datetime',
            'disputed_at' => 'datetime',
            'decided_at' => 'datetime',
            'outstanding_paid_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    public function amountDue(): float
    {
        return round((float) $this->late_fee + (float) $this->damage_fee, 2);
    }

    public function canContest(): bool
    {
        return $this->status === self::PROPOSED && $this->contest_deadline !== null && $this->contest_deadline->isFuture();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
