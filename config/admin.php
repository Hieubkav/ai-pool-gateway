<?php

$accounts = [];
$rawEnv = array_merge($_SERVER, $_ENV);

foreach ($rawEnv as $key => $value) {
    if (! is_string($key) || ! is_string($value)) {
        continue;
    }

    if (! preg_match('/^ADMIN(\d+)$/i', $key, $matches)) {
        continue;
    }

    $index = $matches[1];
    $email = strtolower(trim($value));
    $password = $rawEnv["ADMIN{$index}_PASSWORD"] ?? null;

    if ($email !== '' && is_string($password) && $password !== '') {
        $accounts[$email] = [
            'email' => $email,
            'password' => $password,
        ];
    }
}

$fallbackEmail = strtolower(trim((string) env('ADMIN_EMAIL', '')));
$fallbackPassword = (string) env('ADMIN_PASSWORD', '');
if ($fallbackEmail !== '' && $fallbackPassword !== '' && ! isset($accounts[$fallbackEmail])) {
    $accounts[$fallbackEmail] = [
        'email' => $fallbackEmail,
        'password' => $fallbackPassword,
    ];
}

return [
    'accounts' => $accounts,
];
