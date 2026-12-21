<?php

// Writes one line per event to backend/logs/info.log or backend/logs/error.log.
// Never pass passwords or JWT tokens to these functions.
class Logger {
    public static function info($message) {
        self::write('info.log', 'INFO', $message);
    }

    public static function error($message) {
        self::write('error.log', 'ERROR', $message);
    }

    private static function write($file, $level, $message) {
        $line = date('Y-m-d H:i:s') . " [$level] " . $message . PHP_EOL;
        file_put_contents(__DIR__ . '/../logs/' . $file, $line, FILE_APPEND | LOCK_EX);
    }

    // Returns "user=5 role=customer" for the logged-in user, or "user=guest".
    public static function currentUser() {
        $user = Flight::has('user') ? Flight::get('user') : null;
        if (!$user) {
            return 'user=guest';
        }
        return 'user=' . $user['id'] . ' role=' . $user['role'];
    }
}
