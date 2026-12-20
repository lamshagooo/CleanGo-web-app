<?php

require_once __DIR__ . '/../utils/Logger.php';

// Reusable role check. Use it after AuthMiddleware, for example:
// new RoleMiddleware(['admin']) or new RoleMiddleware(['customer', 'admin']).
class RoleMiddleware {
    private $roles;

    public function __construct($roles) {
        $this->roles = $roles;
    }

    public function before($params) {
        $user = Flight::get('user');

        if (!in_array($user['role'], $this->roles, true)) {
            $request = Flight::request();
            Logger::error('Forbidden: ' . Logger::currentUser() . " tried {$request->method} " . strtok($request->url, '?'));
            Flight::jsonHalt(['error' => 'You do not have permission to do this.'], 403);
        }
    }
}
