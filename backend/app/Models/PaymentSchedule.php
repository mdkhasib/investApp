<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentSchedule extends Model
{
    protected $table = 'payment_schedule';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'last_paid_on' => 'date', 'expected_profit' => 'decimal:2', 'expected_principal' => 'decimal:2', 'expected_amount' => 'decimal:2', 'received_amount' => 'decimal:2'];
    }

    public function investment()
    {
        return $this->belongsTo(Investment::class);
    }
}
