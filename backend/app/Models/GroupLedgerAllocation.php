<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GroupLedgerAllocation extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime', 'profit_amount' => 'decimal:2', 'principal_amount' => 'decimal:2', 'writeoff_amount' => 'decimal:2', 'fee_amount' => 'decimal:2'];
    }

    public function ledger()
    {
        return $this->belongsTo(GroupLedger::class, 'ledger_id');
    }

    public function member()
    {
        return $this->belongsTo(GroupMember::class, 'group_member_id');
    }
}
