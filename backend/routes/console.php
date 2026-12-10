<?php

declare(strict_types=1);

use App\Models\Invitation;
use App\Models\Reading;
use Illuminate\Support\Facades\Schedule;

// Run by `php artisan schedule:work` in the worker container (host networking, so mDNS works).

// Keeps discovered devices fresh and updates paired devices' IPs after DHCP changes.
Schedule::command('devices:discover')->everyMinute()->withoutOverlapping()->runInBackground();

// Pushes alarm changes saved while a clock was unreachable (the listener also syncs on reconnect).
Schedule::command('alarms:sync')->everyMinute()->withoutOverlapping();

// Pushes settings (name, tz, brightness, snooze) saved while a clock was unreachable.
Schedule::command('settings:sync')->everyMinute()->withoutOverlapping();

// History retention (smarthome.history.retention_days, default 30) and old invitations.
Schedule::command('model:prune', ['--model' => [Reading::class, Invitation::class]])->daily();
