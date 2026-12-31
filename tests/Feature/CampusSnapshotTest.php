<?php

namespace Tests\Feature;

use App\Support\CampusSnapshot;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class CampusSnapshotTest extends TestCase
{
    private const ID = 'snapshot-20261230T010000Z-123456789abc';

    public function test_backup_rejects_production_before_opening_a_connection(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('local or testing');
        (new CampusSnapshot())->backup();
    }

    public static function unsafeTargets(): array
    {
        return [
            'non-test name' => [self::ID, 'campuscare', self::ID, 'separate'],
            'source database' => [self::ID, 'campuscare_restore_source', self::ID, 'separate'],
            'missing confirmation' => [self::ID, 'campuscare_restore_test', '', 'repeat'],
            'wrong confirmation' => [self::ID, 'campuscare_restore_test', 'another', 'repeat'],
            'invalid path' => ['../backup', 'campuscare_restore_test', '../backup', 'snapshot ID'],
            'incomplete backup' => [self::ID, 'campuscare_restore_test', self::ID, 'incomplete'],
        ];
    }

    #[DataProvider('unsafeTargets')]
    public function test_restore_refuses_unsafe_requests_without_connecting(string $id, string $target, string $confirm, string $message): void
    {
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => 1,
            'database.connections.mysql.database' => 'campuscare_restore_source',
            'database.connections.mysql.username' => 'local_test',
            'database.connections.mysql.url' => null,
            'database.connections.mysql.unix_socket' => '',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        Artisan::call('campus:restore', ['snapshot' => $id, 'target' => $target, '--confirm' => $confirm]);
    }
}
