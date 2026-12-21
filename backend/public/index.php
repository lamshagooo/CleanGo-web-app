<?php

ini_set('display_errors', '0');
$autoload = __DIR__ . '/../../vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Run composer install to install FlightPHP and php-jwt.']);
    return;
}

// The frontend runs on another port, so the browser needs CORS headers.
// We use a Bearer token (not cookies), so allowing any origin is safe here.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    return;
}

require $autoload;
require_once __DIR__ . '/../utils/Logger.php';
require_once __DIR__ . '/../middleware/AuthMiddleware.php';
require_once __DIR__ . '/../middleware/RoleMiddleware.php';
require_once __DIR__ . '/../middleware/RequestLogMiddleware.php';
require_once __DIR__ . '/../middleware/ErrorMiddleware.php';

// Register the global middleware with FlightPHP.
Flight::onEvent('flight.response.sent', [RequestLogMiddleware::class, 'logResponse']);
Flight::map('error', [ErrorMiddleware::class, 'handle']);
Flight::map('notFound', function () {
    Flight::jsonHalt(['error' => 'Route not found.'], 404);
});

require __DIR__ . '/../routes/crud.php';
require __DIR__ . '/../routes/auth.php';
require __DIR__ . '/../routes/locations.php';
require __DIR__ . '/../routes/docs.php';
Flight::start();
