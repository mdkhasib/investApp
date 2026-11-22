<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GroupMember extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_admin' => 'boolean', 'contribution' => 'decimal:2', 'contribution_confirmed_at' => 'datetime', 'joined_at' => 'datetime'];
    }

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
