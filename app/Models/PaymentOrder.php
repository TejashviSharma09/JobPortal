<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class PaymentOrder extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = ['*'];
    protected $hidden = ['checkout_url', 'qr_url', 'transaction_id', 'processor_transaction_key', 'external_id', 'request_key'];
    protected function casts(): array
    {
        return ['amount' => 'integer', 'days' => 'integer', 'paid_at' => 'immutable_datetime', 'review_required' => 'boolean', 'reconcile_after' => 'immutable_datetime'];
    }
}
