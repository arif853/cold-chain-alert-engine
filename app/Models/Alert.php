<?php

namespace App\Models;

use App\Enums\AlertState;
use App\Support\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alert extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'alert_rule_id', 'sensor_id', 'state', 'breach_started_at', 'started_at',
        'ended_at', 'trigger_value', 'resolved_value', 'open_key',
    ];

    protected function casts(): array
    {
        return [
            'state' => AlertState::class,
            'breach_started_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'trigger_value' => 'float',
            'resolved_value' => 'float',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class, 'alert_rule_id');
    }

    public function sensor(): BelongsTo
    {
        return $this->belongsTo(Sensor::class);
    }
}
