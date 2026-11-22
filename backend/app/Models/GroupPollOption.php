<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GroupPollOption extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function votes()
    {
        return $this->hasMany(GroupPollVote::class, 'option_id');
    }
}
