<?php

namespace App\Models;

use App\Support\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sensor extends Model
{
    use BelongsToTenant;

    protected $fillable = ['external_id', 'name', 'location', 'unit', 'offline_after_minutes'];

    protected function casts(): array
    {
        return [
            'last_reading_at' => 'datetime',
            'offline_since' => 'datetime',
            'is_offline' => 'boolean',
            'last_value' => 'float',
        ];
    }

    public function readings(): HasMany
    {
        return $this->hasMany(Reading::class);
    }

    public function rules(): HasMany
    {
        return $this->hasMany(AlertRule::class);
    }

    public function isCurrentlyOffline(): bool
    {
        if ($this->is_offline) {
            return true;
        }
        $ref = $this->last_reading_at ?? $this->created_at;

        return $ref !== null && $ref->copy()->addMinutes($this->offline_after_minutes)->isPast();
    }
}
