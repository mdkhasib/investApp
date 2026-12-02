<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BusinessPost extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['offer_ends_on' => 'date'];
    }

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function comments()
    {
        return $this->hasMany(BusinessPostComment::class)->oldest();
    }

    public function isExpiredOffer(): bool
    {
        return $this->kind === 'offer' && $this->offer_ends_on !== null && $this->offer_ends_on->isBefore(today());
    }
}
