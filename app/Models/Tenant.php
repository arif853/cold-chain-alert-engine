<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Tenant extends Model
{
    protected $fillable = ['name'];

    protected $hidden = ['sensor_key_hash'];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    /** @return array{0: Tenant, 1: string} tenant + plaintext sensor key (shown only once) */
    public static function provision(string $name): array
    {
        $tenant = new self(['name' => $name]);
        $key = $tenant->issueSensorKey(save: false);
        $tenant->save();

        return [$tenant, $key];
    }

    public function issueSensorKey(bool $save = true): string
    {
        $key = 'ccs_'.Str::random(40);
        $this->sensor_key_hash = hash('sha256', $key); // high-entropy random key => fast hash is fine and allows indexed lookup
        $this->sensor_key_prefix = substr($key, 0, 8);
        if ($save) {
            $this->save();
        }

        return $key;
    }
}
