<?php
// Docker exports development values to both PHP server and environment arrays.
// Override both before Laravel boots, so RefreshDatabase only sees in-memory SQLite.
unset($_SERVER["DB_URL"], $_ENV["DB_URL"]);
putenv("DB_URL");
require dirname(__DIR__).'/vendor/autoload.php';
foreach ([
    'APP_ENV'=>'testing',
    'DB_CONNECTION'=>'sqlite',
    'DB_DATABASE'=>':memory:',
    'SESSION_DRIVER'=>'array',
    'CACHE_STORE'=>'array',
    'QUEUE_CONNECTION'=>'sync',
    'BROADCAST_CONNECTION'=>'null',
] as $key=>$value) {
    $_SERVER[$key] = $_ENV[$key] = $value;
    putenv($key.'='.$value);
}
