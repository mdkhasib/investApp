<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GroupShareVersionMember extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['contribution' => 'decimal:2', 'share_percent' => 'decimal:6'];
    }

    public function member()
    {
        return $this->belongsTo(GroupMember::class, 'group_member_id');
    }
}
