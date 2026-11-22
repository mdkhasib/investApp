<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Group extends Model
{
    public const MAX_MEMBERS = 5;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['admin_fee_percent' => 'decimal:2'];
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function investment()
    {
        return $this->hasOne(Investment::class);
    }

    public function members()
    {
        return $this->hasMany(GroupMember::class);
    }

    public function activeMembers()
    {
        return $this->hasMany(GroupMember::class)->where('status', 'accepted');
    }

    public function shareVersions()
    {
        return $this->hasMany(GroupShareVersion::class)->orderBy('effective_from')->orderBy('version');
    }

    public function ledger()
    {
        return $this->hasMany(GroupLedger::class);
    }

    public function messages()
    {
        return $this->hasMany(GroupMessage::class);
    }

    public function polls()
    {
        return $this->hasMany(GroupPoll::class);
    }

    public function documents()
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
