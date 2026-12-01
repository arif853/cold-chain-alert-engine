<?php

namespace App\Models;

use App\Support\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class WebhookDeliveryAttempt extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['webhook_delivery_id', 'attempt_no', 'status', 'response_code', 'error', 'duration_ms', 'next_retry_at'];

    protected function casts(): array
    {
        return ['next_retry_at' => 'datetime'];
    }
}
