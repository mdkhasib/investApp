<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Investment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['start_date' => 'date'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function terms()
    {
        return $this->hasOne(InvestmentTerm::class);
    }

    public function schedule()
    {
        return $this->hasMany(PaymentSchedule::class)->orderBy('due_date')->orderBy('seq');
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class)->orderBy('paid_on')->orderBy('id');
    }

    public function documents()
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
