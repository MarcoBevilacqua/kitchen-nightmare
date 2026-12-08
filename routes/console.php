<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Spec 000 (AC-14): tokens expire 30 days after sign-in; remove expired rows daily.
 */
Schedule::command('sanctum:prune-expired --hours=24')->daily();
