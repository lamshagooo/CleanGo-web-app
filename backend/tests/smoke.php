<?php

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8083', '/');
$mode = $argv[2] ?? 'crud';
$cleanup = [];
$token = null; // JWT sent with every request when it is set
$demoPassword = 'Password123!';

function request($method, $path, $expected, $data = null) {
    global $base, $token;
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20
    ]);
    $headers = [];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($data !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($curl, CURLOPT_POSTFIELDS, is_array($data) ? json_encode($data) : $data);
    }
    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    check($status === $expected, "$method $path expected $expected, got $status. $body");
    if ($status === 204) {
        check($body === '', '204 must have an empty response.');
        return;
    }
    return $path === '/docs' ? $body : json_decode($body, true, 512, JSON_THROW_ON_ERROR);
}

function check($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function createRecord($path, $data) {
    global $cleanup;
    request('GET', $path, 200);
    $record = request('POST', $path, 201, $data);
    $item = isset($record['id'])
        ? "$path/" . $record['id']
        : "$path/" . $record['cleaner_id'] . '/' . $record['service_id'];
    $cleanup[$path] = $item;
    check(request('GET', $item, 200) === $record, "Read after create failed for $item.");
    return $record;
}

function updateRecord($path, $data, $newPath = null) {
    global $cleanup;
    $record = request('PATCH', $cleanup[$path], 200, $data);
    if ($newPath !== null) {
        $cleanup[$path] = $newPath;
    }
    foreach ($data as $field => $value) {
        check(($record[$field] ?? null) == $value, "$field did not update.");
    }
}

// Fails if a response contains a password field or a password hash.
function checkNoPassword($response, $where) {
    $json = json_encode($response);
    check(strpos($json, '"password"') === false && strpos($json, '$2y$') === false,
        "$where returned a password or password hash.");
}

function testSecurity() {
    global $token, $demoPassword;
    $admin = $token;

    // Admin routes are protected on the backend: 401 without a token.
    $token = null;
    foreach ([['GET', '/users'], ['POST', '/services'], ['DELETE', '/services/1'], ['GET', '/reviews'],
              ['DELETE', '/bookings/1'], ['PATCH', '/users/1'], ['DELETE', '/cleaner-profiles/1']] as $route) {
        request($route[0], $route[1], 401, $route[0] === 'GET' || $route[0] === 'DELETE' ? null : ['x' => 1]);
    }

    // Nobody can become admin through registration (also not with extra fields).
    $email = 'sec-' . uniqid() . '@example.com';
    request('POST', '/auth/register', 400, ['name' => 'X', 'email' => $email, 'password' => $demoPassword, 'role' => 'admin']);
    request('POST', '/auth/register', 400, ['name' => 'X', 'email' => $email, 'password' => $demoPassword, 'is_admin' => true]);
    $registered = request('POST', '/auth/register', 201, ['name' => 'Sec User', 'email' => $email, 'password' => $demoPassword]);
    checkNoPassword($registered, 'Register');
    $customer = $registered['token'];
    $customerId = $registered['user']['id'];

    // A customer cannot change their own role or other users, and cannot use admin routes.
    $token = $customer;
    checkNoPassword(request('GET', '/auth/me', 200), '/auth/me');
    request('PATCH', "/users/$customerId", 403, ['role' => 'admin']);
    request('DELETE', '/services/1', 403);
    request('DELETE', '/bookings/1', 403);
    request('POST', '/cleaner-profiles', 403, ['hourly_rate' => 10]);

    // Protected booking fields: status is ignored on create, only "cancelled" is allowed on update.
    $booking = request('POST', '/bookings', 201, [
        'cleaner_id' => 1, 'service_id' => 1, 'booking_date' => '2030-02-02',
        'booking_time' => '11:00', 'duration' => 2, 'status' => 'completed'
    ]);
    check($booking['status'] === 'pending', 'Customer could create a completed booking.');
    request('PATCH', '/bookings/' . $booking['id'], 403, ['user_id' => 3]);
    request('PATCH', '/bookings/' . $booking['id'], 403, ['status' => 'cancelled', 'cleaner_id' => 2]);
    checkNoPassword(request('GET', '/bookings', 200), 'GET /bookings');

    // A cleaner cannot edit another cleaner's profile and cannot move a booking.
    $token = login('sara@example.com', $demoPassword);
    request('PATCH', '/cleaner-profiles/1', 403, ['hourly_rate' => 1]);
    request('PATCH', '/bookings/' . $booking['id'], 403, ['status' => 'confirmed']); // not Sara's booking
    $sara = request('PATCH', '/cleaner-profiles/2', 200, ['user_id' => 1, 'location' => 'Sarajevo']);
    check((int) $sara['user_id'] === 2, 'A cleaner could move their profile to another user.');
    request('DELETE', '/cleaner-services/1/1', 403);

    $token = login('amila@example.com', $demoPassword);
    request('PATCH', '/bookings/' . $booking['id'], 403, ['cleaner_id' => 2, 'service_id' => 1]);

    // Public and admin lists never contain password hashes.
    $token = null;
    checkNoPassword(request('GET', '/cleaner-profiles', 200), 'GET /cleaner-profiles');
    checkNoPassword(request('GET', '/cleaner-profiles/1/reviews', 200), 'GET reviews');
    $token = $admin;
    checkNoPassword(request('GET', '/users', 200), 'GET /users');
    checkNoPassword(request('GET', "/users/$customerId", 200), 'GET /users/{id}');

    request('DELETE', '/bookings/' . $booking['id'], 204);
    request('DELETE', "/users/$customerId", 204);
}

// The logs must never contain the demo password, password hashes, tokens or the JWT secret.
function testLogs() {
    $config = require __DIR__ . '/../config/config.php';
    $logs = '';
    foreach (glob(__DIR__ . '/../logs/*.log') as $file) {
        $logs .= file_get_contents($file);
    }
    check($logs !== '', 'No log files were written.');
    foreach (['Password123!', 'fixture-password', '$2y$', 'eyJ', $config['jwt_secret']] as $secret) {
        check(strpos($logs, $secret) === false, 'A log file contains a secret value.');
    }
}

function testCrud() {
    global $cleanup;
    $suffix = uniqid();
    $cleaner = createRecord('/users', [
        'name' => 'Smoke Cleaner', 'email' => "cleaner-$suffix@example.com",
        'password' => 'fixture-password', 'role' => 'cleaner'
    ]);
    check(!array_key_exists('password', $cleaner), 'Create exposed a password.');
    updateRecord('/users', ['name' => 'Updated Cleaner']);
    request('POST', '/users', 409, [
        'name' => 'Duplicate', 'email' => $cleaner['email'],
        'password' => 'fixture-password', 'role' => 'cleaner'
    ]);
    $cleanup['cleaner-user'] = $cleanup['/users'];

    $customer = createRecord('/users', [
        'name' => 'Smoke Customer', 'email' => "customer-$suffix@example.com",
        'password' => 'fixture-password', 'role' => 'customer'
    ]);
    foreach (request('GET', '/users', 200) as $user) {
        check(!array_key_exists('password', $user), 'List exposed a password.');
    }

    request('POST', '/cleaner-profiles', 400, ['user_id' => $customer['id'], 'hourly_rate' => 20]);
    $cleanerProfile = createRecord('/cleaner-profiles', ['user_id' => $cleaner['id'], 'hourly_rate' => 20]);
    updateRecord('/cleaner-profiles', ['experience_years' => 2]);
    request('POST', '/services', 400, ['name' => 'Invalid', 'base_price' => -1]);
    $service = createRecord('/services', ['name' => 'Smoke Service', 'base_price' => 30]);
    updateRecord('/services', ['name' => 'Updated Service']);
    $cleanup['first-service'] = $cleanup['/services'];
    $secondService = createRecord('/services', ['name' => 'Second Smoke Service', 'base_price' => 35]);

    $pair = ['cleaner_id' => $cleanerProfile['id'], 'service_id' => $service['id']];
    createRecord('/cleaner-services', $pair);
    request('POST', '/cleaner-services', 409, $pair);
    updateRecord('/cleaner-services', ['service_id' => $secondService['id']],
        '/cleaner-services/' . $cleanerProfile['id'] . '/' . $secondService['id']);
    request('GET', '/cleaner-services/' . $cleanerProfile['id'] . '/' . $service['id'], 404);

    $data = [
        'user_id' => $customer['id'], 'cleaner_id' => $cleanerProfile['id'],
        'service_id' => $secondService['id'], 'booking_date' => '2030-06-01',
        'booking_time' => '09:00', 'duration' => 2
    ];
    request('POST', '/bookings', 400, array_replace($data, ['booking_date' => '2030-02-30']));
    request('POST', '/bookings', 400, array_replace($data, ['service_id' => $service['id']]));
    $booking = createRecord('/bookings', $data);
    check($booking['status'] === 'pending', 'New booking should default to pending.');
    request('POST', '/reviews', 400, ['booking_id' => $booking['id'], 'rating' => 5]);
    updateRecord('/bookings', ['status' => 'completed']);

    request('POST', '/reviews', 400, ['booking_id' => $booking['id'], 'rating' => 6]);
    createRecord('/reviews', ['booking_id' => $booking['id'], 'rating' => 5]);
    updateRecord('/reviews', ['comment' => 'Great work!']);
    request('POST', '/reviews', 409, ['booking_id' => $booking['id'], 'rating' => 4]);
    request('DELETE', $cleanup['/bookings'], 409);
    request('DELETE', $cleanup['/cleaner-services'], 409);
    request('POST', '/reviews', 400, '{');
    request('GET', '/users/invalid', 400);
}

function testDocumentation() {
    check(str_contains(request('GET', '/docs', 200), 'SwaggerUIBundle'), 'Swagger page missing.');
    $spec = request('GET', '/openapi.json', 200);
    foreach (['users', 'cleaner-profiles', 'services', 'cleaner-services', 'bookings', 'reviews'] as $entity) {
        $list = $spec['paths']["/$entity"];
        $itemPath = $entity === 'cleaner-services' ? "/$entity/{cleanerId}/{serviceId}" : "/$entity/{id}";
        $item = $spec['paths'][$itemPath];
        check(isset($list['get'], $list['post'], $item['get'], $item['patch'], $item['delete']),
            "OpenAPI operations missing for $entity.");
    }
    check(isset($spec['paths']['/locations/search']['get']), 'OpenAPI location search missing.');
    check(isset($spec['paths']['/auth/login']['post'], $spec['paths']['/auth/register']['post']), 'OpenAPI auth missing.');
    request('GET', '/missing-route', 404);
    request('GET', '/locations/search', 400);
}

// Logs in and returns the token.
function login($email, $password) {
    global $token;
    $token = null;
    $result = request('POST', '/auth/login', 200, ['email' => $email, 'password' => $password]);
    check(!isset($result['user']['password']), 'Login exposed a password.');
    return $result['token'];
}

function testAuth() {
    global $token, $demoPassword;
    $admin = $token;

    // 401: no token, wrong token, changed token, wrong password
    $token = null;
    request('GET', '/users', 401);
    request('GET', '/bookings', 401);
    request('GET', '/locations/search?address=Sarajevo', 401);
    $token = 'not-a-real-token';
    request('GET', '/users', 401);
    $token = 'expired.token.value';
    request('GET', '/users', 401);
    $token = substr($admin, 0, -3) . 'abc';
    request('GET', '/users', 401);
    $token = null;
    request('POST', '/auth/login', 401, ['email' => 'ema@example.com', 'password' => 'Wrong123!']);

    // Registration: admin role is not allowed, customer works and can log in.
    $email = 'auth-' . uniqid() . '@example.com';
    request('POST', '/auth/register', 400, ['name' => 'Hacker', 'email' => $email, 'password' => $demoPassword, 'role' => 'admin']);
    $registered = request('POST', '/auth/register', 201, ['name' => 'New Customer', 'email' => $email, 'password' => $demoPassword]);
    check($registered['user']['role'] === 'customer' && !isset($registered['user']['password']), 'Register response is wrong.');
    $newCustomer = login($email, $demoPassword);
    $token = $newCustomer;
    check(request('GET', '/auth/me', 200)['email'] === $email, '/auth/me returned the wrong user.');

    // 403: a customer cannot use admin routes or other people's bookings.
    request('GET', '/users', 403);
    request('POST', '/services', 403, ['name' => 'X', 'base_price' => 1]);
    request('GET', '/reviews', 403);
    request('GET', '/bookings/1', 403);
    check(request('GET', '/bookings', 200) === [], 'A new customer must see no bookings.');

    // A customer books for themselves, even if another user_id is sent.
    $booking = request('POST', '/bookings', 201, [
        'user_id' => 3, 'cleaner_id' => 1, 'service_id' => 1, 'booking_date' => '2030-01-10',
        'booking_time' => '10:00', 'duration' => 2, 'address' => 'Vijecnica, Sarajevo'
    ]);
    check((int) $booking['user_id'] === (int) $registered['user']['id'], 'Booking was not saved for the logged-in customer.');
    request('PATCH', '/bookings/' . $booking['id'], 403, ['status' => 'confirmed']);
    request('POST', '/reviews', 400, ['booking_id' => $booking['id'], 'rating' => 5]);

    // The cleaner (Amila, profile 1) sees and confirms the booking, but cannot book or edit Sara's services.
    $token = login('amila@example.com', $demoPassword);
    $cleanerBookings = request('GET', '/bookings', 200);
    foreach ($cleanerBookings as $item) {
        check((int) $item['cleaner_id'] === 1, 'Cleaner saw a booking of another cleaner.');
    }
    check(request('PATCH', '/bookings/' . $booking['id'], 200, ['status' => 'completed'])['status'] === 'completed', 'Cleaner could not complete.');
    request('POST', '/bookings', 403, ['cleaner_id' => 1, 'service_id' => 1]);
    request('POST', '/cleaner-services', 403, ['cleaner_id' => 2, 'service_id' => 1]);
    request('PATCH', '/cleaner-profiles/2', 403, ['bio' => 'Not mine']);
    request('GET', '/users', 403);

    // The customer reviews their completed booking; another customer cannot.
    $token = login('ema@example.com', $demoPassword);
    request('POST', '/reviews', 403, ['booking_id' => $booking['id'], 'rating' => 5]);
    request('GET', '/bookings/' . $booking['id'], 403);
    $token = $newCustomer;
    $review = request('POST', '/reviews', 201, ['booking_id' => $booking['id'], 'rating' => 4, 'comment' => 'Good']);
    request('PATCH', '/bookings/' . $booking['id'], 403, ['status' => 'cancelled', 'duration' => 1]);
    check(request('GET', '/cleaner-profiles/1/reviews', 200)[0]['id'] === $review['id'], 'Public reviews missing.');

    // Admin cleans up.
    $token = $admin;
    request('DELETE', '/reviews/' . $review['id'], 204);
    request('DELETE', '/bookings/' . $booking['id'], 204);
    request('DELETE', '/users/' . $registered['user']['id'], 204);
}

function testLocations() {
    $url = '/locations/search?address=';
    $response = request('GET', $url . urlencode('Vijecnica, Sarajevo'), 200);
    check($response['matches'][0]['address'] === 'Sarajevo City Hall', 'Expected the fixture location.');
    check($response['matches'][0]['latitude'] === 43.859, 'Expected a numeric latitude.');
    request('GET', $url . 'empty', 429);
    sleep(1);
    check(request('GET', $url . 'empty', 200)['matches'] === [], 'Expected an empty match list.');
    sleep(1);
    request('GET', $url . 'invalid', 502);
    sleep(1);
    request('GET', $url . 'upstream-error', 502);
    sleep(1);
    request('GET', $url . 'timeout', 504);
}

$failed = false;
try {
    $token = login('admin@example.com', $demoPassword);
    testDocumentation();
    if ($mode === 'crud') {
        testAuth();
        testSecurity();
        testCrud();
    } elseif ($mode === 'locations') {
        testLocations();
    } else {
        throw new InvalidArgumentException('Choose crud or locations.');
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    $failed = true;
} finally {
    foreach (array_reverse($cleanup) as $item) {
        try {
            request('DELETE', $item, 204);
            request('GET', $item, 404);
        } catch (Throwable $error) {
            fwrite(STDERR, "Cleanup: " . $error->getMessage() . PHP_EOL);
            $failed = true;
        }
    }
}
if (!$failed) {
    try {
        testLogs();
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage() . PHP_EOL);
        $failed = true;
    }
}
if ($failed) {
    exit(1);
}
echo "Passed: authentication, security, $mode, documentation and log checks." . PHP_EOL;
