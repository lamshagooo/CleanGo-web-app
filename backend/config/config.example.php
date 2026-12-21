<?php

// Copy this file to config.php and change the values for your computer.
// config.php is ignored by Git, so your real secret stays private.
return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => '3307',
        'dbname' => 'cleango_db',
        'username' => 'root',
        'password' => ''
    ],
    // Secret key used to sign JWT tokens. Use a long random value (at least 32 characters).
    // You can create one with: php -r "echo bin2hex(random_bytes(32));"
    'jwt_secret' => 'change-me-to-a-long-random-secret-value'
];
