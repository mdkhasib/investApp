<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    public const TYPES = ['positive', 'negative', 'warning', 'general'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['evidence_verified' => 'boolean', 'published_at' => 'datetime'];
    }

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function evidence()
    {
        return $this->hasMany(ReviewEvidence::class);
    }

    public function replies()
    {
        return $this->hasMany(ReviewReply::class)->orderBy('id');
    }

    public function disputes()
    {
        return $this->hasMany(Dispute::class);
    }
}
