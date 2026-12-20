<?php

require_once __DIR__ . '/UserService.php';
require_once __DIR__ . '/../dao/UserDao.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class AuthService {
    // A token is valid for one day.
    const TOKEN_LIFETIME = 86400;

    public function register($data) {
        // Admin accounts cannot be created through public registration.
        $role = $data['role'] ?? 'customer';
        if (!in_array($role, ['customer', 'cleaner'], true)) {
            throw new InvalidArgumentException('You can register as a customer or a cleaner.');
        }
        $data['role'] = $role;

        // UserService validates the fields and hashes the password.
        $user = (new UserService())->create($data);
        return ['token' => $this->createToken($user), 'user' => $user];
    }

    public function login($data) {
        $email = $data['email'] ?? '';
        $password = $data['password'] ?? '';
        if (!is_string($email) || !is_string($password) || $email === '' || $password === '') {
            throw new InvalidArgumentException('Email and password are required.');
        }

        $user = (new UserDao())->getByEmail($email);
        if (!$user || !password_verify($password, $user['password'])) {
            // 401 is used for wrong login details. The password is never logged.
            throw new RuntimeException('Wrong email or password.', 401);
        }

        unset($user['password']);
        return ['token' => $this->createToken($user), 'user' => $user];
    }

    public function createToken($user) {
        $payload = [
            'iat' => time(),
            'exp' => time() + self::TOKEN_LIFETIME,
            'user' => [
                'id' => (int) $user['id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'role' => $user['role']
            ]
        ];
        return JWT::encode($payload, self::secret(), 'HS256');
    }

    // Returns the user array from a valid token. Throws an exception if the
    // token is wrong, changed or expired.
    public function verifyToken($token) {
        $decoded = JWT::decode($token, new Key(self::secret(), 'HS256'));
        return (array) $decoded->user;
    }

    private static function secret() {
        $config = require __DIR__ . '/../config/config.php';
        $secret = $config['jwt_secret'] ?? '';
        if (strlen($secret) < 32) {
            throw new LogicException('Set jwt_secret (at least 32 characters) in backend/config/config.php.');
        }
        return $secret;
    }
}
