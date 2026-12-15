<?php
header('Content-Type: application/json');

$host = getenv('DB_HOST') ?: 'db';
$db   = getenv('DB_NAME') ?: 'app_db';
$user = getenv('DB_USER') ?: 'app_user';
$pass = getenv('DB_PASS') ?: '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $pdo->query('SELECT 1');

    echo json_encode([
        'status' => 'ok',
        'php_version' => PHP_VERSION,
        'upload_progress' => (bool) ini_get('session.upload_progress.enabled'),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['status' => 'db_error']);
}
