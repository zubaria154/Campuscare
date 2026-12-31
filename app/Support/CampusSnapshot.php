<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

/** Local MySQL recovery drill. Use a trusted snapshot and a dedicated empty destination. */
final class CampusSnapshot
{
    private const FILES = ['database.sql.gz', 'uploads.tar.gz', 'inventory.json'];
    private const TABLES = [
        'users', 'issues', 'issue_history', 'comments', 'attachments', 'feedback', 'bookmarks',
        'notifications', 'audit_logs', 'categories', 'departments', 'settings',
        'personal_access_tokens', 'migrations',
    ];

    public function backup(): string
    {
        $config = $this->sourceConfig();
        $source = DB::connection();
        $this->checkServer($source, $config['database']);
        $name = 'snapshot-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(6));
        $dir = storage_path("backups/$name");
        $uploads = config('filesystems.disks.local.root');
        $inventory = $this->inventory($source, $uploads);

        mkdir($dir, 0700, true);
        try {
            $this->client('mysqldump', $config, [
                '--single-transaction', '--quick', '--hex-blob', '--no-tablespaces', '--set-gtid-purged=OFF',
                '--skip-lock-tables', '--skip-add-locks', '--skip-add-drop-table', '--skip-disable-keys',
                '--skip-comments', "--result-file=$dir/database.sql",
            ]);
            $this->run(['gzip', "$dir/database.sql"]);
            $paths = array_keys($inventory['uploads']);
            $this->run(
                ['tar', '-czf', "$dir/uploads.tar.gz", '-C', $paths ? $uploads : $dir, '-T', '-'],
                $paths ? implode("\n", $paths)."\n" : ''
            );
            $this->run(['gzip', '-t', "$dir/database.sql.gz", "$dir/uploads.tar.gz"]);
            file_put_contents("$dir/inventory.json", json_encode($inventory, JSON_THROW_ON_ERROR));
            // A partial directory must never look like a finished snapshot.
            file_put_contents("$dir/SHA256SUMS", $this->checksums($dir));
        } catch (\Throwable $error) {
            File::deleteDirectory($dir);
            throw $error;
        }

        return $name;
    }

    public function restore(string $name, string $target, string $confirmation): string
    {
        $config = $this->sourceConfig();
        if (! preg_match('/^snapshot-\d{8}T\d{6}Z-[a-f0-9]{12}$/D', $name) || $confirmation !== $name) {
            throw new RuntimeException('Select a snapshot ID and repeat it in --confirm.');
        }
        if (! preg_match('/^campuscare_restore_[a-z0-9_]{1,40}$/D', $target)
            || strcasecmp($target, $config['database']) === 0) {
            throw new RuntimeException('Use a separate campuscare_restore_* test database.');
        }
        $dir = storage_path("backups/$name");
        $manifest = "$dir/SHA256SUMS";
        if (is_link($dir) || ! is_file($manifest) || is_link($manifest)
            || ! hash_equals($this->checksums($dir), file_get_contents($manifest))) {
            throw new RuntimeException('Snapshot is incomplete or its checksums do not match.');
        }

        $user = getenv('CAMPUSCARE_RESTORE_USERNAME');
        $password = getenv('CAMPUSCARE_RESTORE_PASSWORD');
        if (! $user || ! $password || strcasecmp($user, 'root') === 0 || $user === $config['username']) {
            throw new RuntimeException('Provide a separate non-root account restricted to the restore database.');
        }
        $config['database'] = $target;
        $config['username'] = $user;
        $config['password'] = $password;
        $db = DB::build($config);
        $this->checkServer($db, $target);
        $out = storage_path("backups/restored-$target");
        if ($db->select('SHOW FULL TABLES') || file_exists($out) || is_link($out)) {
            throw new RuntimeException('Restore requires an empty database and a new uploads directory.');
        }

        $expected = json_decode(file_get_contents("$dir/inventory.json"), true, flags: JSON_THROW_ON_ERROR);
        $this->run(['gzip', '-t', "$dir/database.sql.gz", "$dir/uploads.tar.gz"]);
        // Read only named report files. Never unpack arbitrary archive paths into live storage.
        mkdir("$out/reports", 0700, true);
        foreach ($expected['uploads'] as $path => $digest) {
            $this->checkPath($path);
            $bytes = $this->run(['tar', '-xOzf', "$dir/uploads.tar.gz", '--', $path]);
            if (! hash_equals($digest, hash('sha256', $bytes))) {
                throw new RuntimeException('Attachment checksum mismatch.');
            }
            file_put_contents("$out/$path", $bytes);
        }
        $this->client('mysql', $config, ['--binary-mode', '--local-infile=0'], $this->sql("$dir/database.sql.gz"));
        if ($this->inventory($db, $out) !== $expected) {
            throw new RuntimeException('Restored counts or private uploads differ from the snapshot.');
        }

        return $out;
    }

    private function sourceConfig(): array
    {
        $config = config('database.connections.mysql');
        if (! app()->environment('local', 'testing') || config('database.default') !== 'mysql'
            || $config['url'] || $config['unix_socket'] || isset($config['read']) || isset($config['write'])
            || ! in_array($config['host'], ['127.0.0.1', 'db'], true)
            || ! preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $config['database'])
            || ! $config['username'] || strcasecmp($config['username'], 'root') === 0
            || is_link(storage_path('backups'))) {
            throw new RuntimeException('Use a local or testing MySQL connection over TCP with a non-root account.');
        }

        return $config;
    }

    private function checkServer(Connection $db, string $database): void
    {
        $actual = $db->selectOne('SELECT DATABASE() AS db, VERSION() AS version');
        if ($actual->db !== $database || ! str_starts_with($actual->version, '8.4.')) {
            throw new RuntimeException('Expected the selected database on MySQL 8.4.');
        }
    }

    private function checkPath(string $path): void
    {
        if (! preg_match('~^reports/[a-zA-Z0-9][a-zA-Z0-9_.-]*$~D', $path)) {
            throw new RuntimeException('Invalid report attachment path.');
        }
    }

    private function inventory(Connection $db, string $root): array
    {
        $counts = $uploads = [];
        foreach (self::TABLES as $table) {
            $counts[$table] = $db->table($table)->count();
        }
        foreach ($db->table('attachments')->orderBy('id')->cursor() as $file) {
            $this->checkPath($file->filepath);
            $path = $root.'/'.$file->filepath;
            if (! is_file($path) || is_link($path) || is_link("$root/reports") || filesize($path) !== (int) $file->file_size) {
                throw new RuntimeException('Missing, linked or incorrectly sized report attachment.');
            }
            $uploads[$file->filepath] = hash_file('sha256', $path);
        }

        return ['tables' => $counts, 'uploads' => $uploads];
    }

    private function checksums(string $dir): string
    {
        $lines = '';
        foreach (self::FILES as $name) {
            if (! is_file("$dir/$name") || is_link("$dir/$name")) {
                throw new RuntimeException('Missing snapshot file.');
            }
            $lines .= hash_file('sha256', "$dir/$name")."  $name\n";
        }

        return $lines;
    }

    private function sql(string $path): \Generator
    {
        $stream = gzopen($path, 'rb');
        try {
            while (! gzeof($stream)) {
                $chunk = gzread($stream, 65536);
                if ($chunk === false) {
                    throw new RuntimeException('Cannot read database dump.');
                }
                yield $chunk;
            }
        } finally {
            gzclose($stream);
        }
    }

    private function client(string $binary, array $config, array $options, ?\Generator $sql = null): void
    {
        // tempnam creates a private file. Keep passwords out of process arguments.
        $file = tempnam(sys_get_temp_dir(), 'campus-');
        try {
            $secret = addcslashes((string) $config['password'], "\\\"\n\r\t");
            file_put_contents($file, "[client]\npassword=\"$secret\"\n");
            $this->run([
                $binary, "--defaults-file=$file", '--protocol=TCP', '--host='.$config['host'],
                '--port='.$config['port'], '--user='.$config['username'], '--default-character-set=utf8mb4',
                ...$options, $config['database'],
            ], $sql);
        } finally {
            unlink($file);
        }
    }

    private function run(array $argv, mixed $input = null): string
    {
        $process = new Process($argv, base_path(), ['MYSQL_PWD' => false, 'MYSQL_TEST_LOGIN_FILE' => '/dev/null'], $input, 300);
        if ($process->run() !== 0) {
            // Client diagnostics may include SQL or private report data.
            throw new RuntimeException($argv[0].' failed. Check the client installation and database permissions.');
        }

        return $process->getOutput();
    }
}
