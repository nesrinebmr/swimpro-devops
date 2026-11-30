<?php
header('Content-Type: application/json; charset=utf-8');

try {
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $name = getenv('DB_NAME') ?: 'swimpro';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS') ?: '';

    $pdo = new PDO(
        "mysql:host=$host;dbname=$name;charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 3
        ]
    );

    $pdo->query('SELECT 1');

    http_response_code(200);

    echo json_encode([
        'status' => 'ok',
        'application' => 'SwimPro',
        'database' => 'connected'
    ]);

} catch (Throwable $e) {
    http_response_code(503);

    echo json_encode([
        'status' => 'error',
        'application' => 'SwimPro',
        'database' => 'unavailable'
    ]);
}
