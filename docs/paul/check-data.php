<?php

// Read-only database checks used by verify.sh.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $e): never {
    fwrite(STDERR, $e->getMessage().PHP_EOL);
    exit(1);
});

function verify(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$driver = DB::getDriverName();
verify($app->environment('local') && !$app->configurationIsCached()
    && $driver === getenv('DB_CONNECTION') && DB::getDatabaseName() === getenv('DB_DATABASE')
    && storage_path() === getenv('LARAVEL_STORAGE_PATH'), 'Unexpected environment, database or storage.');
$mysql = $driver === 'mysql';
$tables = $mysql ? DB::select('SHOW TABLES')
    : DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
switch ($argv[1] ?? '') {
    case 'empty':
        verify(!$tables, 'Expected an empty disposable database.');
        if ($mysql) {
            $server = DB::selectOne('SELECT VERSION() AS version, DATABASE() AS db, CURRENT_USER() AS actor');
            verify(str_starts_with($server->version, '8.4.') && $server->db === 'campuscarehandoff'
                && str_starts_with($server->actor, 'cc_handoff@'), 'Unexpected MySQL server or account.');
            echo "MySQL {$server->version}, non-root, empty schema. ";
        } else {
            verify($driver === 'sqlite', 'Unexpected database driver.');
            echo 'SQLite, empty database. ';
        }
        echo 'PHP '.PHP_VERSION.' / Laravel '.$app->version().PHP_EOL;
        break;
    case 'seeded':
        verify(count($tables) === 14, 'Expected 14 database tables.');
        foreach (['migrations'=>6, 'users'=>5, 'departments'=>2, 'categories'=>7, 'issues'=>7, 'issue_history'=>27] as $table=>$n) {
            verify(DB::table($table)->count() === $n, "Expected $n rows in $table.");
        }
        echo "Verified 14 tables, 6 migrations, 5 users, 2 departments, 7 categories, 7 issues, 27 history entries.\n";
        break;
    case 'after':
        $deleted = DB::table('issues')->whereNotNull('deleted_at')->sole();
        $review = DB::table('feedback')->where('issue_id', $deleted->id)->sole();
        verify($review->user_id === $deleted->reporter_id && $review->rating === 1
            && $review->comment === 'The repair took several visits.', 'Unexpected feedback after retry.');
        echo "Verified the reporter owns one unchanged rating after retry and soft deletion.\n";
        $edits = DB::table('audit_logs')->where('action', 'issue.updated')->orderBy('id')->get();
        verify($edits->count() === 2, 'Expected two edits and no duplicate or rejected edits.');
        foreach (['title', 'location_room'] as $index=>$field) {
            $record = $edits[$index];
            $details = json_decode($record->details, true, 512, JSON_THROW_ON_ERROR);
            verify($record->user_id === $deleted->reporter_id && $details['issue_id'] === $deleted->id
                && $details['status'] === 'submitted' && $details['fields'] === [$field]
                && count($details) === 3, 'Unexpected edit audit data.');
        }
        verify(DB::table('issues')->whereNull('deleted_at')->count() === 7
            && DB::table('personal_access_tokens')->count() === 0, 'Unexpected final issues or tokens.');
        echo "Verified both edit audits, no retry or rejected edit logged, one soft deletion and zero active tokens.\n";
        break;
    default:
        throw new InvalidArgumentException('Expected empty, seeded or after.');
}
