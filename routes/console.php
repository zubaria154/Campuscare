<?php

use Illuminate\Support\Facades\Artisan;
use App\Models\User;
use App\Support\CampusSnapshot;

Artisan::command('campus:student {email} {--from-stdin}', function () {
    if (!app()->environment('local') || !filter_var($this->argument('email'), FILTER_VALIDATE_EMAIL)) {
        return 1;
    }
    $password = $this->option('from-stdin') ? trim(fgets(STDIN)) : $this->secret('Choose a local password (12+ characters)');
    if (strlen((string)$password) < 12) {
        return 1;
    }
    $user = new User(['email' => $this->argument('email'),'name' => 'Demo Student','password' => $password]);
    $user->status = 'active';
    $user->save();
    $this->info('Local student created.');
});

Artisan::command('campus:demo-admin {--from-stdin} {--staff}', function () {
    if (!app()->environment('local')) {
        return 1;
    }
    $password = $this->option('from-stdin') ? trim(fgets(STDIN)) : $this->secret('Local demo admin password (12+ characters)');
    if (strlen((string) $password) < 12 || strlen($password) > 72) {
        return 1;
    }
    $role = $this->option('staff') ? 'staff' : 'admin';
    $admin = User::where('email', $role.'@example.invalid')->where('role', $role)->firstOrFail();
    $admin->password = $password;
    $admin->save();
    $this->info('Local demo account configured.');
});

Artisan::command('campus:first-admin {email}', function () {
    $email = strtolower(trim($this->argument('email')));
    if (!app()->environment('staging') || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        $this->error('This command requires staging and a valid email address.');
        return 1;
    }
    if (User::where('role', 'admin')->exists() || User::where('email', $email)->exists()) {
        $this->error('An administrator or this email already exists.');
        return 1;
    }
    $password = (string) $this->secret('Enter a unique password (16–72 bytes)');
    if (strlen($password) < 16 || strlen($password) > 72 || $password !== $this->secret('Confirm password')) {
        return 1;
    }
    return Illuminate\Support\Facades\DB::transaction(function () use ($email, $password) {
        if (User::where('role', 'admin')->lockForUpdate()->first()) {
            return 1;
        }
        $admin = new User(['name' => 'Campus administrator', 'email' => $email, 'password' => $password]);
        $admin->role = 'admin';
        $admin->status = 'active';
        $admin->save();
        $this->info('Staging administrator created.');
        return 0;
    });
});

Artisan::command('campus:rehearsal {--from-stdin}', function () {
    if (!app()->environment('staging') || User::query()->exists()) {
        $this->error('Use a fresh staging database with no existing users.');
        return 1;
    }
    $passwords = [];
    foreach (['student', 'staff', 'admin'] as $role) {
        $password = $this->option('from-stdin')
            ? rtrim((string) fgets(STDIN), "\r\n")
            : (string) $this->secret("Choose a unique $role password (16–72 bytes)");
        if (strlen($password) < 16 || strlen($password) > 72 || in_array($password, $passwords, true)) {
            $this->error('Use three distinct passwords of 16–72 bytes. No accounts were created.');
            return 1;
        }
        $passwords[$role] = $password;
    }

    return Illuminate\Support\Facades\DB::transaction(function () use ($passwords) {
        if (User::lockForUpdate()->first()) {
            return 1;
        }
        $team = App\Models\Department::where('name', 'Electrical Services')->first();
        if (!$team) {
            $team = new App\Models\Department();
            $team->name = 'Electrical Services';
            $team->save();
        }
        foreach ($passwords as $role => $password) {
            $account = new User([
                'email' => $role.'@example.invalid',
                'name' => 'Demo '.ucfirst($role),
                'password' => $password,
            ]);
            $account->role = $role;
            $account->status = 'active';
            $account->department_id = $role === 'staff' ? $team->id : null;
            $account->save();
        }
        $this->info('Three staging accounts created. Keep passwords out of the repository.');
        return 0;
    });
});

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
