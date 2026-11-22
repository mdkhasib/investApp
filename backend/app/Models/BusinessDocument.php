<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BusinessDocument extends Model
{
    protected $guarded = [];

    protected $hidden = ['path'];

    public function business()
    {
        return $this->belongsTo(Business::class);
    }
}
