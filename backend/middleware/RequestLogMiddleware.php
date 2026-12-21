<?php

require_once __DIR__ . '/../utils/Logger.php';

// Writes one info line for every response: method, path, status code, user and role.
// It is registered in index.php with Flight::onEvent('flight.response.sent', ...),
// so it also logs responses that stopped early (401, 403, 404 and errors).
class RequestLogMiddleware {
    private static $logged = false;

    public static function logResponse($response) {
        // FlightPHP can send the same response twice when it halts, so log it only once.
        if (self::$logged) {
            return;
        }
        self::$logged = true;

        $request = Flight::request();
        $path = strtok($request->url, '?');
        Logger::info("{$request->method} $path {$response->status()} " . Logger::currentUser());
    }
}
