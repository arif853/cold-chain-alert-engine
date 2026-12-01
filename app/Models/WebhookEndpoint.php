<?php

namespace App\Models;

use App\Support\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class WebhookEndpoint extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = ['url', 'secret', 'events', 'is_active'];

    protected $hidden = ['secret']; // never serialised

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'events' => 'array', 'is_active' => 'boolean'];
    }

    public function subscribesTo(string $type): bool
    {
        return in_array($type, $this->events ?? [], true);
    }
}
