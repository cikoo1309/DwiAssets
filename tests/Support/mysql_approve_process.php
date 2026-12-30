<?php

$gatePath = getenv('DWIA_RACE_GATE_PATH');
$readyPath = getenv('DWIA_RACE_READY_PATH');
$deadline = microtime(true) + 10;

try {
    $connection = new PDO(
        'mysql:host='.getenv('DB_HOST').';port='.getenv('DB_PORT').';dbname='.getenv('DB_DATABASE').';charset=utf8mb4',
        getenv('DB_USERNAME'),
        getenv('DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );

    file_put_contents($readyPath, (string) $connection->query('SELECT CONNECTION_ID()')->fetchColumn(), LOCK_EX);

    while (! file_exists($gatePath) && microtime(true) < $deadline) {
        usleep(10_000);
    }

    if (! file_exists($gatePath)) {
        echo json_encode(['success' => false, 'mysql_code' => 0], JSON_THROW_ON_ERROR);
        exit(2);
    }

    $statement = $connection->prepare('CALL sp_setujui_peminjaman(?, ?, ?, ?)');
    $statement->execute([
        getenv('DWIA_RACE_LOAN_ID'),
        getenv('DWIA_RACE_STAFF_ID'),
        json_encode([getenv('DWIA_RACE_QR_TOKEN')], JSON_THROW_ON_ERROR),
        getenv('DWIA_RACE_NOW'),
    ]);

    echo json_encode(['success' => true, 'mysql_code' => 0], JSON_THROW_ON_ERROR);
} catch (PDOException $exception) {
    $errorInfo = $exception->errorInfo ?? [];

    echo json_encode([
        'success' => false,
        'mysql_code' => (int) ($errorInfo[1] ?? 0),
        'sqlstate' => (string) ($errorInfo[0] ?? $exception->getCode()),
    ], JSON_THROW_ON_ERROR);
}
