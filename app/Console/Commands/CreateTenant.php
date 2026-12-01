<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateTenant extends Command
{
    protected $signature = 'tenant:create {name} {owner_email} {--password=}';

    protected $description = 'Create a tenant, its owner and print the sensor API key (shown once)';

    public function handle(): int
    {
        [$tenant, $key] = Tenant::provision($this->argument('name'));

        $password = $this->option('password') ?: Str::password(16);
        $user = User::firstOrCreate(
            ['email' => $this->argument('owner_email')],
            ['name' => Str::before($this->argument('owner_email'), '@'), 'password' => $password]
        );
        $tenant->users()->attach($user->id, ['role' => 'owner']);

        $this->info("Tenant #{$tenant->id} created.");
        $this->line("Owner: {$user->email}".($user->wasRecentlyCreated ? "  password: {$password}" : ' (existing user)'));
        $this->warn("Sensor API key (store it now, it cannot be shown again): {$key}");

        return self::SUCCESS;
    }
}
