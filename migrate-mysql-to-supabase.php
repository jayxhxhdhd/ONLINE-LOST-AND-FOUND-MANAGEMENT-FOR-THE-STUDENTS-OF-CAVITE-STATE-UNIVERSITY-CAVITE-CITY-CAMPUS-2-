<?php
declare(strict_types=1);

/**
 * Copy the existing Campus Finds MySQL database into an empty Supabase project.
 *
 * Set the CAMPUS_FINDS_DB_* variables for Supabase and the
 * CAMPUS_FINDS_SOURCE_DB_* variables for the local MySQL database before running:
 *
 *   php migrate-mysql-to-supabase.php
 *
 * This script never deletes source data and refuses to import into a non-empty
 * Supabase table. Create a backup of the local database before starting.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This migration must be run from the command line.\n");
    exit(1);
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app.php';

if (campus_db_driver() !== 'pgsql') {
    throw new RuntimeException('Set CAMPUS_FINDS_DB_DRIVER=pgsql before running this migration.');
}

$sourceHost = getenv('CAMPUS_FINDS_SOURCE_DB_HOST') ?: '127.0.0.1';
$sourcePort = getenv('CAMPUS_FINDS_SOURCE_DB_PORT') ?: '3306';
$sourceName = getenv('CAMPUS_FINDS_SOURCE_DB_NAME') ?: 'campus_finds';
$sourceUser = getenv('CAMPUS_FINDS_SOURCE_DB_USER') ?: 'root';
$sourcePassword = getenv('CAMPUS_FINDS_SOURCE_DB_PASSWORD');
$sourcePassword = $sourcePassword === false ? '' : $sourcePassword;

$tables = [
    'users' => ['id', 'first_name', 'last_name', 'student_number', 'program', 'email', 'password_hash', 'role', 'created_at'],
    'items' => ['id', 'reporter_id', 'item_type', 'title', 'category', 'description', 'location', 'incident_date', 'incident_time', 'status', 'created_at', 'updated_at'],
    'item_images' => ['item_id', 'mime_type', 'image_data'],
    'claims' => ['id', 'item_id', 'claimant_id', 'details', 'status', 'created_at', 'updated_at'],
    'claim_images' => ['claim_id', 'mime_type', 'image_data'],
    'claim_history' => ['id', 'claim_id', 'actor_id', 'status', 'details', 'created_at'],
    'login_history' => ['id', 'user_id', 'logged_at'],
    'password_reset_codes' => ['user_id', 'code_hash', 'expires_at', 'requested_at', 'attempts'],
    'pending_registrations' => ['email', 'first_name', 'last_name', 'student_number', 'program', 'password_hash', 'code_hash', 'expires_at', 'requested_at', 'attempts'],
    'item_history' => ['id', 'item_id', 'actor_id', 'event_type', 'details', 'created_at'],
];

$idTables = ['users', 'items', 'claims', 'claim_history', 'login_history', 'item_history'];
$integerColumns = [
    'id', 'reporter_id', 'item_id', 'claimant_id', 'claim_id', 'actor_id', 'user_id', 'attempts',
];
$lobColumns = ['image_data'];

$source = new PDO(
    "mysql:host={$sourceHost};port={$sourcePort};dbname={$sourceName};charset=utf8mb4",
    $sourceUser,
    $sourcePassword,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => true,
    ]
);
$target = campus_db();

foreach ($tables as $table => $_columns) {
    $targetCount = (int) $target->query("SELECT COUNT(*) FROM public.\"{$table}\"")->fetchColumn();
    if ($targetCount > 0) {
        throw new RuntimeException("Supabase table '{$table}' is not empty. No data was imported.");
    }
}

$target->beginTransaction();
try {
    foreach ($tables as $table => $expectedColumns) {
        $sourceColumns = $source->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN, 0);
        $columns = array_values(array_intersect($expectedColumns, $sourceColumns));
        if ($columns === []) {
            throw new RuntimeException("MySQL table '{$table}' has no compatible columns.");
        }

        $quotedSourceColumns = implode(', ', array_map(static fn (string $column): string => "`{$column}`", $columns));
        $quotedTargetColumns = implode(', ', array_map(static fn (string $column): string => "\"{$column}\"", $columns));
        $placeholders = implode(', ', array_map(static fn (string $column): string => ":{$column}", $columns));
        $rows = $source->query("SELECT {$quotedSourceColumns} FROM `{$table}`");
        $insert = $target->prepare(
            "INSERT INTO public.\"{$table}\" ({$quotedTargetColumns}) VALUES ({$placeholders})"
        );
        $count = 0;

        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            foreach ($columns as $column) {
                $value = $row[$column] ?? null;
                $parameter = ":{$column}";
                if ($value === null) {
                    $insert->bindValue($parameter, null, PDO::PARAM_NULL);
                } elseif (in_array($column, $lobColumns, true)) {
                    $insert->bindValue($parameter, $value, PDO::PARAM_LOB);
                } elseif (in_array($column, $integerColumns, true)) {
                    $insert->bindValue($parameter, (int) $value, PDO::PARAM_INT);
                } else {
                    $insert->bindValue($parameter, (string) $value, PDO::PARAM_STR);
                }
            }
            $insert->execute();
            $count++;
        }

        fwrite(STDOUT, "Imported {$count} row(s) into {$table}.\n");
    }

    foreach ($idTables as $table) {
        $sequence = $target->query(
            "SELECT pg_get_serial_sequence('public.\"{$table}\"', 'id')"
        )->fetchColumn();
        if (is_string($sequence) && $sequence !== '') {
            $quotedSequence = str_replace("'", "''", $sequence);
            $target->exec(
                "SELECT setval('{$quotedSequence}', GREATEST(COALESCE((SELECT MAX(id) FROM public.\"{$table}\"), 0) + 1, 1), false)"
            );
        }
    }

    $target->commit();
} catch (Throwable $error) {
    if ($target->inTransaction()) {
        $target->rollBack();
    }
    throw $error;
}

fwrite(STDOUT, "Migration complete. The MySQL source was left unchanged.\n");
