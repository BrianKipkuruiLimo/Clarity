<?php

declare(strict_types=1);

// Backs up the database and the private file store (D-040). Pure PHP, so it also works in the
// Docker image, which has no mysqldump. Restore steps: docs/BACKUP.md.
//
// Usage: php bin/backup.php [--dir=/path/to/backups]
//   Default folder: BACKUP_PATH, or backups/ in the project. Never inside public/.
// Output: clarity-<UTC time>-database.sql.gz, clarity-<UTC time>-files.tar.gz and a .sha256 list.

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

$options = getopt('', ['dir:']);
$dir = rtrim((string) ($options['dir'] ?? env('BACKUP_PATH', APP_ROOT . '/backups')), '/');
$absolute = str_starts_with($dir, '/') ? $dir : getcwd() . '/' . $dir;
// Check before creating anything: resolve the nearest existing parent, then compare.
$probe = $absolute;
while (!file_exists($probe) && dirname($probe) !== $probe) {
    $probe = dirname($probe);
}
$public = (string) realpath(APP_ROOT . '/public');
$isInside = static fn (string $path): bool => $path === $public || str_starts_with($path . '/', $public . '/');
if ($isInside((string) realpath($probe) . substr($absolute, strlen($probe)))) {
    fwrite(STDERR, "Refusing to write backups inside public/, where they could be downloaded.\n");
    exit(1);
}
if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
    fwrite(STDERR, "Cannot create the backup folder.\n");
    exit(1);
}
$realDir = (string) realpath($dir);
if ($isInside($realDir)) {
    fwrite(STDERR, "Refusing to write backups inside public/, where they could be downloaded.\n");
    exit(1);
}
umask(0077);
$stamp = gmdate('Ymd-His');
$sqlPath = $realDir . '/clarity-' . $stamp . '-database.sql.gz';
$filesPath = $realDir . '/clarity-' . $stamp . '-files.tar';

$pdo = Database::connection();
// Every table is read from one consistent snapshot, so the dump never mixes before/after rows.
$pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

$tables = array_column(Database::fetchAll("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"), null);
$tables = array_map(static fn (array $row): string => (string) array_values($row)[0], $tables);
$plan = [];
foreach ($tables as $table) {
    $create = Database::fetchOne('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`');
    // Generated columns are rebuilt by MySQL and cannot be inserted.
    $columns = Database::fetchAll(
        "SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND EXTRA NOT LIKE '%GENERATED%' ORDER BY ORDINAL_POSITION",
        ['table' => $table]
    );
    $plan[$table] = ['create' => (string) array_values($create)[1], 'columns' => $columns];
}

$out = gzopen($sqlPath, 'wb6');
if ($out === false) {
    fwrite(STDERR, "Cannot write the database backup.\n");
    exit(1);
}
gzwrite($out, "-- Clarity Media Place database backup, " . gmdate('c') . "\n"
    . "SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\nSET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';\n\n");
$binaryTypes = ['binary', 'varbinary', 'blob', 'tinyblob', 'mediumblob', 'longblob'];
$rowCount = 0;
// Stream rows instead of loading whole tables into memory.
$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
foreach ($plan as $table => $info) {
    $quotedTable = '`' . str_replace('`', '``', $table) . '`';
    gzwrite($out, "DROP TABLE IF EXISTS $quotedTable;\n" . $info['create'] . ";\n");
    $names = array_map(static fn (array $c): string => '`' . str_replace('`', '``', $c['COLUMN_NAME']) . '`', $info['columns']);
    $isBinary = array_map(static fn (array $c): bool => in_array(strtolower($c['DATA_TYPE']), $binaryTypes, true), $info['columns']);
    $statement = $pdo->query('SELECT ' . implode(', ', $names) . " FROM $quotedTable");
    $batch = [];
    $flush = static function () use (&$batch, $out, $quotedTable, $names): void {
        if ($batch !== []) {
            gzwrite($out, "INSERT INTO $quotedTable (" . implode(', ', $names) . ") VALUES\n" . implode(",\n", $batch) . ";\n");
            $batch = [];
        }
    };
    while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
        $values = [];
        foreach ($row as $index => $value) {
            $values[] = match (true) {
                $value === null => 'NULL',
                $isBinary[$index] => "0x" . bin2hex((string) $value),
                default => $pdo->quote((string) $value),
            };
        }
        $batch[] = '(' . implode(', ', $values) . ')';
        $rowCount++;
        if (count($batch) >= 200) {
            $flush();
        }
    }
    $statement->closeCursor();
    $flush();
    gzwrite($out, "\n");
}
$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
$pdo->exec('COMMIT');
gzwrite($out, "SET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n");
gzclose($out);

$storage = (string) Config::get('files.storage_root');
$fileCount = 0;
$archive = new PharData($filesPath);
if (is_dir($storage)) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($storage, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->isFile() && !$file->isLink()) {
            $archive->addFile($file->getPathname(), substr($file->getPathname(), strlen(rtrim($storage, '/')) + 1));
            $fileCount++;
        }
    }
}
if ($fileCount === 0) {
    $archive->addFromString('.empty', "The private file store was empty when this backup was made.\n");
}
$archive->compress(Phar::GZ);
unset($archive);
unlink($filesPath);
$filesPath .= '.gz';

$manifest = '';
foreach ([$sqlPath, $filesPath] as $path) {
    $manifest .= hash_file('sha256', $path) . '  ' . basename($path) . "\n";
}
file_put_contents($realDir . '/clarity-' . $stamp . '.sha256', $manifest);

printf("Database: %s (%d tables, %d rows, %s)\nFiles:    %s (%d files, %s)\nChecksums: %s\n",
    $sqlPath, count($plan), $rowCount, format_bytes((int) filesize($sqlPath)),
    $filesPath, $fileCount, format_bytes((int) filesize($filesPath)), 'clarity-' . $stamp . '.sha256');
