<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/*
 * Runs the real backup and restore scripts against a synthetic SQLite file.
 */
beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/sqlite-backup-'.bin2hex(random_bytes(6));
    File::makeDirectory($this->dir.'/storage/media', recursive: true);
    File::put($this->dir.'/storage/media/zdjęcie.txt', 'synthetic');

    $pdo = new PDO('sqlite:'.$this->dir.'/app.sqlite');
    $pdo->exec('create table posts (id integer primary key, title text)');
    $pdo->exec("insert into posts (title) values ('Zażółć'), ('Gęślą')");
    $pdo->exec('create table empty_table (id integer primary key)');
    unset($pdo);

    $this->env = [
        'BACKUP_DB_ENGINE' => 'sqlite',
        'SQLITE_DATABASE' => $this->dir.'/app.sqlite',
        'BACKUP_DIR' => $this->dir.'/backups',
        'BACKUP_STORAGE_PATH' => $this->dir.'/storage',
        'BACKUP_PING_URL' => '',
    ];
});

afterEach(fn () => File::deleteDirectory($this->dir));

it('backs up a SQLite database and passes the restore drill', function () {
    $backup = Process::env($this->env)->run(['bash', base_path('scripts/backup/backup.sh')]);
    expect($backup->exitCode())->toBe(0, $backup->errorOutput());

    $drill = Process::env($this->env)->run(['bash', base_path('scripts/backup/restore.sh'), '--drill']);
    expect($drill->exitCode())->toBe(0, $drill->errorOutput());

    $result = json_decode($drill->output(), true);
    expect($result['status'])->toBe('passed')
        ->and($result['engine'])->toBe('sqlite')
        ->and($result['rows_restored'])->toBe(2)
        ->and($result['storage_files_restored'])->toBe(1)
        ->and(File::exists($this->dir.'/backups/last-success'))->toBeTrue();
});

it('restores into a new file and refuses to overwrite one', function () {
    Process::env($this->env)->run(['bash', base_path('scripts/backup/backup.sh')])->throw();
    $name = basename(File::directories($this->dir.'/backups')[0]);
    $restore = fn (string $target) => Process::env($this->env)->run([
        'bash', base_path('scripts/backup/restore.sh'), '--restore', $this->dir.'/backups/'.$name,
        '--target-db', $target, '--storage-target', $this->dir.'/restored-storage',
    ]);

    expect($restore($this->dir.'/app.sqlite')->exitCode())->not->toBe(0);
    expect($restore($this->dir.'/restored.sqlite')->exitCode())->toBe(0);

    $pdo = new PDO('sqlite:'.$this->dir.'/restored.sqlite');
    expect((int) $pdo->query('select count(*) from posts')->fetchColumn())->toBe(2);
});

it('fails the drill when the backup file was changed', function () {
    Process::env($this->env)->run(['bash', base_path('scripts/backup/backup.sh')])->throw();
    $name = File::directories($this->dir.'/backups')[0];
    File::append($name.'/db.sqlite.gz', 'x');

    $drill = Process::env($this->env)->run(['bash', base_path('scripts/backup/restore.sh'), '--drill']);

    expect($drill->exitCode())->not->toBe(0)->and($drill->errorOutput())->toContain('checksum');
});

it('never runs a command hidden in a table name of a forged backup', function () {
    Process::env($this->env)->run(['bash', base_path('scripts/backup/backup.sh')])->throw();
    $backup = File::directories($this->dir.'/backups')[0];

    // The database is replaced and the manifest checksum follows, as whoever can write the backup could do.
    $pdo = new PDO('sqlite:'.$this->dir.'/forged.sqlite');
    $pdo->exec('create table "t:z[$(>injected)]" (id integer primary key)');
    unset($pdo);
    $before = hash_file('sha256', $backup.'/db.sqlite.gz');
    File::put($backup.'/db.sqlite.gz', gzencode(File::get($this->dir.'/forged.sqlite')));
    File::replaceInFile($before, hash_file('sha256', $backup.'/db.sqlite.gz'), $backup.'/manifest.json');

    $drill = Process::path($this->dir)->env($this->env)->run(['bash', base_path('scripts/backup/restore.sh'), '--drill']);

    expect(File::exists($this->dir.'/injected'))->toBeFalse()
        ->and($drill->exitCode())->not->toBe(0)
        ->and($drill->errorOutput())->toContain('unsupported table name');
});

it('records a failed backup and leaves no half backup behind', function () {
    $backup = Process::env([...$this->env, 'SQLITE_DATABASE' => $this->dir.'/missing.sqlite'])
        ->run(['bash', base_path('scripts/backup/backup.sh')]);

    expect($backup->exitCode())->not->toBe(0)
        ->and(File::exists($this->dir.'/backups/last-failure'))->toBeTrue()
        ->and(File::glob($this->dir.'/backups/starter-*'))->toBe([]);
});
