<?php
declare(strict_types=1);

/**
 * Mengembalikan koneksi PDO tunggal untuk aplikasi.
 *
 * @throws RuntimeException ketika konfigurasi tidak ditemukan atau koneksi gagal.
 */
function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = load_database_config();

    $host = $config['host'] ?? '127.0.0.1';
    $db = $config['database'] ?? '';
    $charset = $config['charset'] ?? 'utf8mb4';
    $username = $config['username'] ?? '';
    $password = $config['password'] ?? '';
    $port = isset($config['port']) ? (int) $config['port'] : null;
    $socket = $config['socket'] ?? null;

    if ($db === '') {
        throw new RuntimeException('Nama database belum dikonfigurasi.');
    }

    $dsnCandidates = [];

    if (!empty($socket)) {
        $dsnCandidates[] = sprintf('mysql:unix_socket=%s;dbname=%s;charset=%s', $socket, $db, $charset);
    }

    $hostDsn = sprintf(
        'mysql:host=%s;%sdbname=%s;charset=%s',
        $host,
        $port ? 'port=' . $port . ';' : '',
        $db,
        $charset
    );
    $dsnCandidates[] = $hostDsn;

    if (in_array($host, ['localhost', '127.0.0.1'], true)) {
        $dsnCandidates[] = sprintf(
            'mysql:host=%s;%sdbname=%s;charset=%s',
            $host === 'localhost' ? '127.0.0.1' : 'localhost',
            $port ? 'port=' . $port . ';' : '',
            $db,
            $charset
        );
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$charset}",
    ];
    if (!empty($config['options']) && is_array($config['options'])) {
        $options = $config['options'] + $options;
    }

    $lastException = null;
    foreach ($dsnCandidates as $dsn) {
        try {
            $pdo = new PDO($dsn, $username, $password, $options);
            return $pdo;
        } catch (PDOException $exception) {
            $lastException = $exception;
        }
    }

    throw new RuntimeException(
        'Gagal tersambung ke database: ' . ($lastException ? $lastException->getMessage() : 'kredensial tidak valid.'),
        (int) ($lastException?->getCode() ?? 0),
        $lastException
    );
}

/**
 * Membaca konfigurasi database dari berkas config/database.php.
 *
 * @throws RuntimeException ketika berkas konfigurasi tidak ditemukan.
 */
function load_database_config(): array
{
    static $config = null;

    if ($config !== null) {
        return $config;
    }

    $configPath = __DIR__ . '/../config/database.php';
    if (!is_file($configPath)) {
        throw new RuntimeException('Berkas konfigurasi database tidak ditemukan.');
    }

    $config = require $configPath;
    if (!is_array($config)) {
        throw new RuntimeException('Format konfigurasi database tidak valid.');
    }

    return $config;
}
