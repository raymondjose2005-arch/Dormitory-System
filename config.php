<?php
declare(strict_types=1);

return [
    'app' => [
        'name' => 'Dormitory Management System',
        'timezone' => 'Asia/Manila',
        'currency_code' => 'PHP',
    ],
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'dms',
        'user' => 'root',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
    'security' => [
        'session_name' => 'dms_session',
    ],
];
