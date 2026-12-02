<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Business extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_verified' => 'boolean', 'risk_score' => 'float'];
    }

    /** The risk level shown to users: an admin override wins over the computed level. */
    public function effectiveRiskLevel(): string
    {
        return $this->risk_override_level ?: $this->risk_level;
    }

    public function documents()
    {
        return $this->hasMany(BusinessDocument::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function approvedReviews()
    {
        return $this->hasMany(Review::class)->where('status', 'approved');
    }

    public function posts()
    {
        return $this->hasMany(BusinessPost::class);
    }

    public function investments()
    {
        return $this->hasMany(Investment::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'claimed_by');
    }
}
