<?php
/**
 * db.php — PDO connection for PortfolioHub
 * Compatible with PHP 7.1+
 *
 * Change $host, $db, $user, $pass to match your environment.
 */

$host    = '127.0.0.1';
$db      = 'portfoliohub';
$user    = 'root';
$pass    = '';          // set your MySQL password here
$charset = 'utf8mb4';

$dsn = "mysql:host={$host};dbname={$db};charset={$charset}";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database connection failed: ' . $e->getMessage()]);
    exit;
}
