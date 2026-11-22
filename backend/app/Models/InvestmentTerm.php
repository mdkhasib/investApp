<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvestmentTerm extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['rate_percent' => 'decimal:4', 'fixed_amount' => 'decimal:2', 'expected_monthly_profit' => 'decimal:2', 'maturity_amount' => 'decimal:2'];
    }

    public function investment()
    {
        return $this->belongsTo(Investment::class);
    }
}
