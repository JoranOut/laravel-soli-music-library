<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('music:sync-catalog')->hourly();

// Shared hosting has no supervisor or SSH from CI: the scheduler runs updates requested on /admin/updates.
Schedule::command('app:update --pending')->everyMinute()->withoutOverlapping(60)->runInBackground();
