<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    public const TYPES = ['investment', 'profit', 'principal_return', 'penalty_bonus', 'loss_writeoff'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function investment()
    {
        return $this->belongsTo(Investment::class);
    }
}
