<?php

function getDatabaseConnection(): PDO
{
    $envPath = __DIR__ . '/env.php';

    if (!file_exists($envPath)) {
        $envPath = __DIR__ . '/env.example.php';
    }

    $config = require $envPath;

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        $config['dbHost'],
        $config['dbName'],
        $config['dbCharset']
    );

    return new PDO(
        $dsn,
        $config['dbUser'],
        $config['dbPassword'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
}

function getAppConfig(): array
{
    $envPath = __DIR__ . '/env.php';

    if (!file_exists($envPath)) {
        $envPath = __DIR__ . '/env.example.php';
    }

    return require $envPath;
}
