<?php

require_once __DIR__ . '/../services/AuthService.php';
require_once __DIR__ . '/../utils/Logger.php';

// Checks the "Authorization: Bearer <token>" header.
// If the token is valid, the user is saved with Flight::set('user', ...).
// Otherwise the request stops with 401 Unauthorized.
class AuthMiddleware {
    public function before($params) {
        $header = Flight::request()->getHeader('Authorization');

        if (!$header || !str_starts_with($header, 'Bearer ')) {
            $this->deny('Missing token');
        }

        $token = substr($header, 7);
        try {
            $user = (new AuthService())->verifyToken($token);
        } catch (UnexpectedValueException | DomainException $error) {
            // php-jwt throws these for expired, changed or badly formed tokens.
            // The token itself is never logged.
            $this->deny('Invalid or expired token');
        }

        Flight::set('user', $user);
    }

    private function deny($reason) {
        $request = Flight::request();
        Logger::error("Unauthorized: $reason - {$request->method} {$this->path()}");
        Flight::jsonHalt(['error' => 'Please log in to continue.'], 401);
    }

    private function path() {
        return strtok(Flight::request()->url, '?');
    }
}
