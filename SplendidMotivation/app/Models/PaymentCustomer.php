<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cliente de um utilizador num gateway de pagamentos (ex.: `cus_...` do Stripe). Domínio Pagamentos.
 */
class PaymentCustomer extends Model
{
    protected $fillable = ['user_id', 'provider', 'customer_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
