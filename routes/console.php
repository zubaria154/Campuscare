<?php

use App\Support\CampusSnapshot;
use Illuminate\Support\Facades\Artisan;

Artisan::command('campus:backup', function (CampusSnapshot $service) {
    $mask = umask(0077);
    try {
        $this->line($service->backup());
    } finally {
        umask($mask);
    }
})->purpose('Back up the local CampusCare MySQL database and private report photos');

Artisan::command('campus:restore {snapshot} {target} {--confirm=}', function (CampusSnapshot $service) {
    $mask = umask(0077);
    try {
        $path = $service->restore($this->argument('snapshot'), $this->argument('target'), (string) $this->option('confirm'));
        $this->info("Verified table counts and report photos. Restored uploads in $path");
    } finally {
        umask($mask);
    }
})->purpose('Recover a trusted snapshot into an empty, separate local MySQL database');
