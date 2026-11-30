<?php

function app_log(string $level, string $message, array $context = []): void
{
    $sensitive = ['password', 'token', 'secret', 'email', 'name', 'address', 'sql'];

    foreach ($context as $key => $value) {
        foreach ($sensitive as $word) {
            if (stripos((string)$key, $word) !== false) {
                unset($context[$key]);
                continue 2;
            }
        }

        if (!is_scalar($value) && $value !== null) {
            unset($context[$key]);
        }
    }

    $entry = [
        'date' => date('c'),
        'level' => strtoupper($level),
        'message' => $message,
        'context' => $context
    ];

    $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    $file = __DIR__ . '/../storage/logs/app.log';

    if (@file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
        error_log($line);
    }
}
