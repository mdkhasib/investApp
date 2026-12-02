<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BusinessPostComment extends Model
{
    protected $guarded = [];

    public function post()
    {
        return $this->belongsTo(BusinessPost::class, 'business_post_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
