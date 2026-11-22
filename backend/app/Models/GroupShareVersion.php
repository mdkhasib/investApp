<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GroupShareVersion extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['effective_from' => 'date'];
    }

    public function members()
    {
        return $this->hasMany(GroupShareVersionMember::class, 'share_version_id');
    }
}
