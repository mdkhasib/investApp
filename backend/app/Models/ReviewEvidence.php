<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReviewEvidence extends Model
{
    protected $table = 'review_evidence';

    protected $guarded = [];

    protected $hidden = ['path'];
}
