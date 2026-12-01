<?php

namespace App\Models;

use App\Support\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Reading extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = []; // written only by ProcessReading (insertOrIgnore)

    protected function casts(): array
    {
        return ['value' => 'float', 'recorded_at' => 'datetime', 'received_at' => 'datetime'];
    }
}
