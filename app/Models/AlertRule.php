<?php

namespace App\Models;

use App\Enums\AlertState;
use App\Support\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertRule extends Model
{
    use BelongsToTenant;

    // state / breach_started_at / last_evaluated_at are engine-owned: not mass assignable
    protected $fillable = ['sensor_id', 'condition', 'threshold', 'duration_minutes', 'is_active'];

    protected function casts(): array
    {
        return [
            'threshold' => 'float',
            'is_active' => 'boolean',
            'state' => AlertState::class,
            'breach_started_at' => 'datetime',
            'last_evaluated_at' => 'datetime',
        ];
    }

    public function sensor(): BelongsTo
    {
        return $this->belongsTo(Sensor::class);
    }

    public function breaks(float $value): bool
    {
        return $this->condition === '>' ? $value > $this->threshold : $value < $this->threshold;
    }
}
