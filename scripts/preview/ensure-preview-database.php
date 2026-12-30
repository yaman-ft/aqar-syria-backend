<?php

declare(strict_types=1);

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '5432';
$database = getenv('DB_DATABASE') ?: 'aqar_preview_demo';
$username = getenv('DB_USERNAME') ?: 'postgres';
$password = getenv('DB_PASSWORD') ?: '';

if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $database)) {
    throw new RuntimeException('Unsafe preview database name.');
}

$pdo = new PDO("pgsql:host={$host};port={$port};dbname=postgres", $username, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$statement = $pdo->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
$statement->execute([$database]);

if (! $statement->fetchColumn()) {
    $pdo->exec('CREATE DATABASE "'.$database.'"');
    fwrite(STDOUT, "Created isolated preview database {$database}.\n");
} else {
    fwrite(STDOUT, "Using isolated preview database {$database}.\n");
}
