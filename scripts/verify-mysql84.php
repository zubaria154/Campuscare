<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

const TEST_DATABASE = 'campuscare_integration_test';

function check(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}

function runCommand(string $name, array $options = []): void
{
    $exitCode = Artisan::call($name, $options + ['--no-interaction' => true]);
    check($exitCode === 0, $name.' failed. '.Artisan::output());
}

// Require an explicit opt-in outside .env, then verify the effective Laravel connection.
check(
    PHP_SAPI === 'cli' && getenv('APP_ENV') === 'testing' && getenv('DB_CONNECTION') === 'mysql'
    && getenv('DB_DATABASE') === TEST_DATABASE && ! getenv('DB_URL')
    && getenv('DB_HOST') === '127.0.0.1' && getenv('DB_USERNAME') === 'cc_integration'
    && ctype_digit((string) getenv('DB_PORT')) && ! getenv('DB_SOCKET'),
    'Use bash scripts/test-mysql84.sh to start a disposable MySQL 8.4 instance.'
);

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
check(! $app->configurationIsCached(), 'Clear cached configuration before testing.');
$app->make(Kernel::class)->bootstrap();
// Standalone scripts do not get Artisan's non-zero exit code when Laravel reports an exception.
set_exception_handler(static function (Throwable $error): never {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
});

$config = config('database.connections.mysql');
check(
    $app->environment('testing') && config('database.default') === 'mysql'
    && $config['driver'] === 'mysql' && $config['database'] === TEST_DATABASE
    && $config['host'] === '127.0.0.1' && (string) $config['port'] === getenv('DB_PORT')
    && $config['username'] === 'cc_integration' && ! $config['url'] && ! $config['unix_socket'],
    'Use a scoped non-root account and a local MySQL test database over TCP.'
);
$server = DB::selectOne('SELECT VERSION() AS version, DATABASE() AS db, @@foreign_key_checks AS fk');
check(
    str_starts_with($server->version, '8.4.') && $server->db === TEST_DATABASE
    && (int) $server->fk === 1 && DB::select('SHOW TABLES') === [],
    'Expected an empty MySQL 8.4 test database with foreign key checks enabled.'
);
echo "MySQL {$server->version} / PHP ".PHP_VERSION." / Laravel {$app->version()}\n";

// Upgrade a populated two-migration database before testing a clean install.
runCommand('migrate', ['--path' => [
    'database/migrations/2026_12_26_000001_create_reporting_tables.php',
    'database/migrations/2026_12_26_000002_complete_campus_schema.php',
]]);
$reporter = DB::table('users')->insertGetId([
    'name' => 'Probe', 'email' => 'probe@example.invalid', 'password' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
]);
$department = DB::table('departments')->insertGetId(['name' => 'Probe', 'slas_hours' => 27]);
$probe = [
    'title' => 'Broken fixture', 'description' => 'Replace the lamp.', 'priority' => 'low',
    'category_id' => DB::table('categories')->value('id'), 'reporter_id' => $reporter,
    'location_building' => 'B', 'location_floor' => '2', 'location_room' => '201',
];
DB::table('issues')->insert([
    $probe + ['status' => 'assigned', 'department_id' => $department],
    $probe + ['status' => 'submitted', 'department_id' => null],
]);
runCommand('migrate', ['--path' => [
    'database/migrations/2026_12_26_000003_snapshot_service_targets.php',
    'database/migrations/2026_12_26_000004_add_session_version.php',
]]);
DB::table('departments')->where('id', $department)->update(['slas_hours' => 54]);
check(DB::table('issues')->orderBy('id')->pluck('target_hours')->all() === [27, null]
    && DB::table('users')->value('session_version') === 0, 'Invalid target or session backfill.');
// PR #22 ends at the fourth migration. Verify both adding and removing just the new indexes.
$reports = fn () => DB::table('issues')->orderBy('id')->get()->toJson();
$beforeIndexes = $reports();
runCommand('migrate');
check(DB::table('migrations')->count() === 6 && $reports() === $beforeIndexes, 'Index upgrade changed reports.');
runCommand('migrate:rollback');
check(DB::table('migrations')->count() === 4 && $reports() === $beforeIndexes, 'Index rollback changed reports.');
runCommand('migrate:reset');
echo "Verified service target and session backfill. Both index migrations preserved the PR #22 reports in both directions.\n";

runCommand('migrate');
$columns = [
    'users' => 13, 'categories' => 9, 'issues' => 17, 'issue_history' => 7, 'departments' => 7,
    'comments' => 8, 'attachments' => 8, 'bookmarks' => 4, 'notifications' => 8, 'feedback' => 6,
    'settings' => 6, 'audit_logs' => 7, 'personal_access_tokens' => 10,
];
$tables = array_column(Schema::getTables(TEST_DATABASE), 'engine', 'name');
check(count($tables) === count($columns) + 1 && DB::table('migrations')->count() === 6, 'Unexpected tables or migrations.');
$keys = $indexes = [];
foreach ($columns as $table => $count) {
    check(($tables[$table] ?? '') === 'InnoDB' && count(Schema::getColumnListing($table)) === $count, "Check $table structure.");
    foreach (Schema::getForeignKeys($table) as $fk) {
        check($fk['foreign_schema'] === TEST_DATABASE && $fk['foreign_columns'] === ['id'], "Invalid $table target.");
        $keys[$table.'.'.implode(',', $fk['columns'])] = $fk['foreign_table'].' '.$fk['on_delete'];
    }
    foreach (Schema::getIndexes($table) as $index) {
        $indexes[$table.'.'.implode(',', $index['columns'])] = $index['unique'] ? 'unique' : $index['type'];
    }
}
$expectedKeys = [
    'users.department_id' => 'departments set null', 'departments.head_user_id' => 'users set null',
    'issues.category_id' => 'categories restrict', 'issues.department_id' => 'departments set null',
    'issues.reporter_id' => 'users restrict', 'issues.assigned_to' => 'users set null',
    'issue_history.issue_id' => 'issues cascade', 'issue_history.changed_by' => 'users restrict',
    'comments.issue_id' => 'issues cascade', 'comments.user_id' => 'users restrict',
    'comments.parent_id' => 'comments set null', 'attachments.issue_id' => 'issues cascade',
    'attachments.uploaded_by' => 'users restrict', 'bookmarks.user_id' => 'users cascade',
    'bookmarks.issue_id' => 'issues cascade', 'feedback.issue_id' => 'issues cascade',
    'feedback.user_id' => 'users restrict', 'audit_logs.user_id' => 'users set null',
];
check($keys == $expectedKeys, 'Foreign keys or delete actions differ from the ERD.');
$expectedIndexes = [
    'users.email' => 'unique', 'categories.name' => 'unique', 'departments.name' => 'unique',
    'issues.status' => 'btree', 'issues.created_at' => 'btree', 'issues.title,description' => 'fulltext',
    'issues.deleted_at,reporter_id,created_at,id' => 'btree',
    'issues.deleted_at,assigned_to,created_at,id' => 'btree',
    'comments.issue_id' => 'btree', 'attachments.filepath' => 'unique', 'bookmarks.user_id,issue_id' => 'unique',
    'notifications.notifiable_type,notifiable_id' => 'btree', 'notifications.notifiable_type,notifiable_id,read_at' => 'btree',
    'feedback.issue_id,user_id' => 'unique', 'settings.key' => 'unique', 'personal_access_tokens.token' => 'unique',
    'personal_access_tokens.tokenable_type,tokenable_id' => 'btree',
];
$missing = array_diff_assoc($expectedIndexes, $indexes);
check(! $missing, 'Missing or incorrect indexes on '.implode(', ', array_keys($missing)));
echo "6 migrations, 12 core InnoDB tables (100 columns), Sanctum (10 columns), 18 foreign keys and 17 expected indexes verified.\n";

$rows = [
    'users' => 3, 'categories' => 7, 'issues' => 6, 'issue_history' => 21, 'departments' => 1,
    'comments' => 3, 'attachments' => 0, 'bookmarks' => 1, 'notifications' => 0, 'feedback' => 1,
    'settings' => 0, 'audit_logs' => 0, 'personal_access_tokens' => 0,
];
foreach ([1, 2] as $pass) {
    runCommand('db:seed');
    foreach ($rows as $table => $expected) {
        check(DB::table($table)->count() === $expected, "Unexpected $table count on seed pass $pass.");
    }
}
echo 'Both seed passes produced '.array_sum($rows)." rows.\n";

// An unrelated committed row gives the common word "cooling" a non-zero inverse document frequency.
$probe['reporter_id'] = DB::table('issues')->value('reporter_id');
$probe['category_id'] = DB::table('categories')->value('id');
DB::table('issues')->insert($probe + ['status' => 'submitted']);
$matches = fn (string $term) => DB::table('issues')->whereFullText(['title', 'description'], $term)->count();
check($matches('cooling') === 6 && $matches('lamp') === 1 && $matches('volcano') === 0, 'Full-text search failed.');
echo "Full-text search matched titles and description, excluding unrelated results.\n";

function cleanTestSchema(): void
{
    runCommand('migrate:rollback');
    check(
        Schema::getTableListing(TEST_DATABASE, false) === ['migrations'] && DB::table('migrations')->count() === 0,
        'Rollback did not leave just an empty migration ledger.'
    );
    Schema::drop('migrations');
    check(DB::select('SHOW TABLES') === [], 'Test database is no longer empty.');
}

(require __DIR__.'/check-queue-plans.php')();
cleanTestSchema();
echo "All six migrations rolled back. Running PHPUnit on the same empty MySQL database.\n";

// The standard phpunit.xml and tests/bootstrap.php deliberately force SQLite.
// Keep the checked connection and pass credentials through the child environment.
$tests = new Process([
    PHP_BINARY, 'vendor/bin/phpunit', '--no-configuration', '--do-not-cache-result', '--fail-on-skipped', '--fail-on-empty-test-suite',
    '--bootstrap', 'vendor/autoload.php', 'tests',
], base_path(), [
    'APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => TEST_DATABASE, 'DB_URL' => '', 'DB_SOCKET' => '',
    'DB_HOST' => $config['host'], 'DB_PORT' => (string) $config['port'],
    'DB_USERNAME' => $config['username'], 'DB_PASSWORD' => $config['password'],
    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
]);
$tests->setTimeout(180);
$tests->mustRun(static function ($type, $data) {
    echo $data;
});
check(DB::table('migrations')->count() === 6, 'PHPUnit did not migrate the expected MySQL database.');
cleanTestSchema();
echo "PHPUnit used MySQL. The test database is empty.\n";
