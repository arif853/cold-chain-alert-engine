<?php

use App\Jobs\CheckOfflineSensors;
use App\Models\Tenant;
use Illuminate\Support\Facades\Schedule;

// Every minute: fan out one offline-check job PER TENANT (tenant context is explicit in each job).
Schedule::call(function () {
    Tenant::query()->select('id')->each(fn (Tenant $t) => CheckOfflineSensors::dispatch($t->id));
})->name('dispatch-offline-checks')->everyMinute()->withoutOverlapping()->onOneServer();
