<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('telescope:prune')->daily();
// After the nightly runs of the aggregator, which start at 00:00 and 01:00.
Schedule::command('resources:scrape-proficinema')->monthlyOn(1, '03:00')->timezone('Europe/Moscow')->withoutOverlapping();
// news:scrape and events:scrape are replaced by kinokonstructor-aggregator and no longer run on a schedule.
