<?php
declare(strict_types=1);

$configPath = __DIR__ . '/../config/database.php';
if (!is_file($configPath)) {
    die('Database configuration file is missing.');
}

$config = require $configPath;

$dsn = sprintf(
    'mysql:host=%s;dbname=%s;charset=%s;port=%d',
    $config['host'] ?? 'localhost',
    $config['database'] ?? '',
    $config['charset'] ?? 'utf8mb4',
    $config['port'] ?? 3306
);

try {
    $pdo = new PDO(
        $dsn,
        $config['username'] ?? '',
        $config['password'] ?? '',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (Throwable $e) {
    die('Database connection failed.');
}

return $pdo;
