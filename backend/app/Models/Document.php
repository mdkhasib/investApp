<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    protected $guarded = [];

    protected $hidden = ['path'];

    public function documentable()
    {
        return $this->morphTo();
    }
}
