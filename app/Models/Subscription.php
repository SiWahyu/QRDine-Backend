<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    protected $fillable = [
        'restaurant_id',
        'plan_id',
        'status',
        'trial_ends_at',
        'current_period_end',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'immutable_datetime',
            'current_period_end' => 'immutable_datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    public function periodEnd(): ?CarbonImmutable
    {
        $periodEnd = $this->status === 'trial'
            ? $this->trial_ends_at
            : $this->current_period_end;

        return $periodEnd !== null
            ? CarbonImmutable::instance($periodEnd)
            : null;
    }

    public function graceEndsAt(): ?CarbonImmutable
    {
        $periodEnd = $this->periodEnd();

        return $periodEnd?->addDays((int) config('tenancy.grace_days', 3));
    }

    public function effectiveStatus(?CarbonInterface $now = null): string
    {
        if (in_array($this->status, ['canceled', 'expired'], true)) {
            return 'expired';
        }

        $now = $now !== null
            ? CarbonImmutable::instance($now)
            : CarbonImmutable::now();
        $periodEnd = $this->periodEnd();

        if ($periodEnd === null) {
            return $this->status === 'trial' ? 'trial' : 'active';
        }

        if ($now->lessThanOrEqualTo($periodEnd)) {
            return $this->status === 'trial' ? 'trial' : 'active';
        }

        if ($now->lessThanOrEqualTo($periodEnd->addDays((int) config('tenancy.grace_days', 3)))) {
            return 'grace';
        }

        return 'expired';
    }

    public function daysRemaining(?CarbonInterface $now = null): ?int
    {
        $periodEnd = $this->periodEnd();

        if ($periodEnd === null) {
            return null;
        }

        $now = $now !== null
            ? CarbonImmutable::instance($now)
            : CarbonImmutable::now();
        $seconds = $periodEnd->getTimestamp() - $now->getTimestamp();

        if ($seconds <= 0) {
            return 0;
        }

        return (int) ceil($seconds / 86400);
    }
}
