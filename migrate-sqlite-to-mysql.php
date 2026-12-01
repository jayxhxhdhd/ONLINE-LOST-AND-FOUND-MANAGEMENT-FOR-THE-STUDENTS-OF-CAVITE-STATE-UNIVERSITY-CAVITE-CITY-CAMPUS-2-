<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$baseDirectory = getenv('LOCALAPPDATA') ?: (getenv('HOME') ?: sys_get_temp_dir());
$defaultSource = $baseDirectory . DIRECTORY_SEPARATOR . 'CampusFinds' . DIRECTORY_SEPARATOR . 'campus-finds.sqlite';
$sourcePath = getenv('CAMPUS_FINDS_SQLITE_PATH') ?: $defaultSource;

if (!is_file($sourcePath)) {
    fwrite(STDERR, "SQLite database not found: {$sourcePath}\nSet CAMPUS_FINDS_SQLITE_PATH if it is stored elsewhere.\n");
    exit(1);
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app.php';

$source = new PDO('sqlite:' . $sourcePath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$target = campus_db();
$tables = ['users', 'items', 'item_images', 'claims'];

foreach ($tables as $table) {
    $count = (int) $target->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    if ($count !== 0) {
        fwrite(STDERR, "MySQL table '{$table}' is not empty. No data was imported. Back up the MySQL database and clear it before retrying.\n");
        exit(1);
    }
}

$target->beginTransaction();
try {
    foreach ($tables as $table) {
        $rows = $source->query("SELECT * FROM `{$table}`")->fetchAll();
        if (!$rows) {
            continue;
        }

        $columns = array_keys($rows[0]);
        $quotedColumns = implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', $columns));
        $placeholders = implode(', ', array_map(static fn (string $column): string => ':' . $column, $columns));
        $insert = $target->prepare("INSERT INTO `{$table}` ({$quotedColumns}) VALUES ({$placeholders})");
        foreach ($rows as $row) {
            foreach ($row as $column => $value) {
                $type = $column === 'image_data' ? PDO::PARAM_LOB : ($value === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
                $insert->bindValue(':' . $column, $value, $type);
            }
            $insert->execute();
        }
        fwrite(STDOUT, "Imported " . count($rows) . " rows from {$table}.\n");
    }
    $target->commit();
} catch (Throwable $error) {
    if ($target->inTransaction()) {
        $target->rollBack();
    }
    throw $error;
}

fwrite(STDOUT, "Migration complete. The original SQLite file was left unchanged.\n");
