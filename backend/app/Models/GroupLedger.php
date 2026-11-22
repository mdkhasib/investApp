<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Append-only: entries are never edited or deleted. A mistake is corrected with a reversal entry.
 */
class GroupLedger extends Model
{
    public const TYPES = ['investment', 'profit', 'principal_return', 'expense', 'loss'];

    protected $table = 'group_ledger';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'amount' => 'decimal:2', 'admin_fee' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function allocations()
    {
        return $this->hasMany(GroupLedgerAllocation::class, 'ledger_id');
    }

    public function comments()
    {
        return $this->hasMany(GroupLedgerComment::class, 'ledger_id')->orderBy('id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function reversal()
    {
        return $this->hasOne(GroupLedger::class, 'reverses_id');
    }
}
