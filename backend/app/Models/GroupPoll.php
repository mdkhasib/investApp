<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GroupPoll extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['closes_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return $this->status === 'open' && (! $this->closes_at || $this->closes_at->isFuture());
    }

    public function options()
    {
        return $this->hasMany(GroupPollOption::class, 'poll_id');
    }

    public function votes()
    {
        return $this->hasMany(GroupPollVote::class, 'poll_id');
    }
}
