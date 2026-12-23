# shellcheck shell=bash
# SQLite helpers of backup.sh and restore.sh. PHP (PDO) does the work, so a
# host that runs the application needs no extra package.

# Consistent copy of a live database into a file that does not exist yet.
sqlite_copy() {
    php -r '$pdo = new PDO("sqlite:".$argv[1]); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $pdo->exec("VACUUM INTO ".$pdo->quote($argv[2]));' -- "$1" "$2"
}

# {"table": rows, ...}. Names are limited as in mysql.sh: restore.sh reads this
# text in Bash, and the database may come from a tampered backup.
sqlite_table_counts() {
    php -r '$pdo = new PDO("sqlite:".$argv[1]); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $counts = [];
foreach ($pdo->query("select name from sqlite_master where type = \x27table\x27 and name not like \x27sqlite_%\x27 order by name")->fetchAll(PDO::FETCH_COLUMN) as $table) { if (preg_match("/[^A-Za-z0-9_]/", $table) === 1) { fwrite(STDERR, "unsupported table name in the database\n"); exit(1); } $counts[$table] = (int) $pdo->query("select count(*) from \"".str_replace("\"", "\"\"", $table)."\"")->fetchColumn(); }
echo json_encode((object) $counts);' -- "$1"
}

sqlite_version() {
    php -r 'echo (new PDO("sqlite::memory:"))->query("select sqlite_version()")->fetchColumn();'
}

sqlite_check() {
    php -r '$pdo = new PDO("sqlite:".$argv[1]); exit($pdo->query("pragma integrity_check")->fetchColumn() === "ok" ? 0 : 1);' -- "$1"
}

# "key|value" lines of the manifest object "files" (SHA-256) or "tables".
sqlite_manifest_pairs() {
    php -r 'foreach (json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR)[$argv[2]] as $key => $value) { echo $key, "|", is_array($value) ? $value["sha256"] : $value, PHP_EOL; }' -- "$1" "$2"
}

sqlite_manifest_value() {
    php -r 'echo json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR)[$argv[2]], PHP_EOL;' -- "$1" "$2"
}
