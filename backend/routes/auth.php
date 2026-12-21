<?php

require_once __DIR__ . '/../services/AuthService.php';

// Public: create an account (customer or cleaner) and get a token.
Flight::route('POST /auth/register', function () {
    $result = (new AuthService())->register(jsonBody());
    Logger::info("Registration: user={$result['user']['id']} role={$result['user']['role']}");
    Flight::json($result, 201);
});

// Public: log in with email and password and get a token.
Flight::route('POST /auth/login', function () {
    $data = jsonBody();
    try {
        $result = (new AuthService())->login($data);
    } catch (RuntimeException $error) {
        // 401 = wrong email or password. Only the email is logged, never the password.
        if ($error->getCode() === 401) {
            $email = is_string($data['email'] ?? null) ? $data['email'] : '';
            Logger::error('Failed login for email: ' . $email);
        }
        throw $error;
    }
    Flight::set('user', $result['user']);
    Logger::info("Successful login: user={$result['user']['id']} role={$result['user']['role']}");
    Flight::json($result);
});

// Logged in: return the user saved in the token.
Flight::route('GET /auth/me', function () {
    Flight::json(Flight::get('user'));
})->addMiddleware(new AuthMiddleware());
