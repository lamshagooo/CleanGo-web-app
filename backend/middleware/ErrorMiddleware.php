<?php

require_once __DIR__ . '/../utils/Logger.php';

// One place that turns exceptions into JSON error responses.
// It is registered in index.php with Flight::map('error', ...).
class ErrorMiddleware {
    public static function handle($error) {
        if ($error instanceof InvalidArgumentException) {
            self::send(400, $error->getMessage());
        }
        if ($error instanceof OutOfBoundsException) {
            self::send(404, $error->getMessage());
        }
        if ($error instanceof DomainException) {
            self::send(409, $error->getMessage());
        }
        if ($error instanceof PDOException) {
            self::database($error);
        }
        // Services throw RuntimeException with an HTTP status as the code,
        // for example 401 (wrong login), 403 (not your record) or 502 (external API).
        if ($error instanceof RuntimeException && in_array($error->getCode(), [401, 403, 429, 502, 504], true)) {
            if ($error->getCode() === 403) {
                Logger::error('Forbidden: ' . Logger::currentUser() . ' - ' . $error->getMessage());
            }
            if ($error->getCode() === 429) {
                Flight::response()->header('Retry-After', '1');
            }
            self::send($error->getCode(), $error->getMessage());
        }

        Logger::error('Server error: ' . get_class($error) . ' - ' . $error->getMessage() .
            ' in ' . basename($error->getFile()) . ':' . $error->getLine());
        self::send(500, 'Unexpected server error.');
    }

    private static function database($error) {
        $code = $error->errorInfo[1] ?? null;
        Logger::error('Database error: ' . $error->getMessage());

        if ($code === 1062) {
            self::send(409, 'A record with these unique values already exists.');
        }
        if ($code === 1451 || $code === 1452) {
            self::send(409, 'This change conflicts with a related record.');
        }
        self::send(500, 'Database operation failed.');
    }

    private static function send($status, $message) {
        Flight::jsonHalt(['error' => $message], $status);
    }
}
