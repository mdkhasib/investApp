<?php

use Illuminate\Support\Facades\Schedule;

// Daily job for due / overdue checks and reminders. Run `php artisan schedule:work` (or a cron entry
// calling `php artisan schedule:run` every minute) on the server.
Schedule::command('invest:send-reminders')->dailyAt('08:00')->timezone('Asia/Dhaka');
