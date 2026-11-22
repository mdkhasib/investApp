<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Dispute extends Model
{
    protected $guarded = [];

    public function review()
    {
        return $this->belongsTo(Review::class);
    }

    public function raiser()
    {
        return $this->belongsTo(User::class, 'raised_by');
    }
}
