<?php

foreach (['User', 'CleanerProfile', 'Service', 'CleanerService', 'Booking', 'Review'] as $entity) {
    require_once __DIR__ . '/../services/' . $entity . 'Service.php';
}

function jsonBody() {
    $body = json_decode(Flight::request()->getBody());
    if (!is_object($body)) {
        throw new InvalidArgumentException('Send a valid JSON object.');
    }
    return (array) $body;
}

// The logged-in user saved by AuthMiddleware.
function currentUser() {
    return Flight::get('user');
}

function deleted() {
    Flight::response()->status(204)->send();
}

// Middleware lists used below.
$loggedIn = [new AuthMiddleware()];
$adminOnly = [new AuthMiddleware(), new RoleMiddleware(['admin'])];

// ---------------------------------------------------------------
// 1. PUBLIC routes (no token): anyone can browse cleaners and services.
// ---------------------------------------------------------------
Flight::route('GET /services', fn () => Flight::json((new ServiceService())->getAll()));
Flight::route('GET /services/@id', fn ($id) => Flight::json((new ServiceService())->getById($id)));
Flight::route('GET /cleaner-profiles', fn () => Flight::json((new CleanerProfileService())->getAll()));
Flight::route('GET /cleaner-profiles/@id', fn ($id) => Flight::json((new CleanerProfileService())->getById($id)));
Flight::route('GET /cleaner-profiles/@id/reviews', fn ($id) => Flight::json((new CleanerProfileService())->getReviews($id)));
Flight::route('GET /cleaner-services', fn () => Flight::json((new CleanerServiceService())->getAll()));
Flight::route('GET /cleaner-services/@cleanerId/@serviceId', function ($cleanerId, $serviceId) {
    Flight::json((new CleanerServiceService())->getByIds($cleanerId, $serviceId));
});

// ---------------------------------------------------------------
// 2. LOGGED-IN routes: the service checks who owns the record.
// ---------------------------------------------------------------
Flight::group('', function () {
    // Bookings: customers book and cancel, cleaners confirm and complete.
    Flight::route('GET /bookings', fn () => Flight::json((new BookingService())->getAllFor(currentUser())));
    Flight::route('GET /bookings/@id', fn ($id) => Flight::json((new BookingService())->getByIdFor($id, currentUser())));
    Flight::route('PATCH /bookings/@id', fn ($id) => Flight::json((new BookingService())->updateFor($id, jsonBody(), currentUser())));
    Flight::route('POST /bookings', function () {
        Flight::json((new BookingService())->createFor(jsonBody(), currentUser()), 201);
    })->addMiddleware(new RoleMiddleware(['customer', 'admin']));

    // Reviews: a customer reviews their own completed booking.
    Flight::route('POST /reviews', function () {
        Flight::json((new ReviewService())->createFor(jsonBody(), currentUser()), 201);
    })->addMiddleware(new RoleMiddleware(['customer', 'admin']));

    // Cleaner profiles: a cleaner creates and edits their own profile.
    Flight::route('POST /cleaner-profiles', function () {
        Flight::json((new CleanerProfileService())->createFor(jsonBody(), currentUser()), 201);
    })->addMiddleware(new RoleMiddleware(['cleaner', 'admin']));
    Flight::route('PATCH /cleaner-profiles/@id', function ($id) {
        Flight::json((new CleanerProfileService())->updateFor($id, jsonBody(), currentUser()));
    })->addMiddleware(new RoleMiddleware(['cleaner', 'admin']));

    // Cleaner services: a cleaner chooses which services they offer.
    Flight::route('POST /cleaner-services', function () {
        $data = jsonBody();
        $service = new CleanerServiceService();
        $service->checkOwner($data['cleaner_id'] ?? 0, currentUser());
        Flight::json($service->create($data), 201);
    })->addMiddleware(new RoleMiddleware(['cleaner', 'admin']));
    Flight::route('PATCH /cleaner-services/@cleanerId/@serviceId', function ($cleanerId, $serviceId) {
        $service = new CleanerServiceService();
        $service->checkOwner($cleanerId, currentUser());
        Flight::json($service->updatePair($cleanerId, $serviceId, jsonBody()));
    })->addMiddleware(new RoleMiddleware(['cleaner', 'admin']));
    Flight::route('DELETE /cleaner-services/@cleanerId/@serviceId', function ($cleanerId, $serviceId) {
        $service = new CleanerServiceService();
        $service->checkOwner($cleanerId, currentUser());
        $service->deletePair($cleanerId, $serviceId);
        deleted();
    })->addMiddleware(new RoleMiddleware(['cleaner', 'admin']));
}, $loggedIn);

// ---------------------------------------------------------------
// 3. ADMIN routes: full CRUD for all entities.
// ---------------------------------------------------------------
Flight::group('', function () {
    // Users
    Flight::route('GET /users', fn () => Flight::json((new UserService())->getAll()));
    Flight::route('GET /users/@id', fn ($id) => Flight::json((new UserService())->getById($id)));
    Flight::route('POST /users', fn () => Flight::json((new UserService())->create(jsonBody()), 201));
    Flight::route('PATCH /users/@id', fn ($id) => Flight::json((new UserService())->update($id, jsonBody())));
    Flight::route('DELETE /users/@id', function ($id) {
        (new UserService())->delete($id);
        deleted();
    });

    // Services (reading is public, see above)
    Flight::route('POST /services', fn () => Flight::json((new ServiceService())->create(jsonBody()), 201));
    Flight::route('PATCH /services/@id', fn ($id) => Flight::json((new ServiceService())->update($id, jsonBody())));
    Flight::route('DELETE /services/@id', function ($id) {
        (new ServiceService())->delete($id);
        deleted();
    });

    // Cleaner profiles
    Flight::route('DELETE /cleaner-profiles/@id', function ($id) {
        (new CleanerProfileService())->delete($id);
        deleted();
    });

    // Bookings
    Flight::route('DELETE /bookings/@id', function ($id) {
        (new BookingService())->delete($id);
        deleted();
    });

    // Reviews
    Flight::route('GET /reviews', fn () => Flight::json((new ReviewService())->getAll()));
    Flight::route('GET /reviews/@id', fn ($id) => Flight::json((new ReviewService())->getById($id)));
    Flight::route('PATCH /reviews/@id', fn ($id) => Flight::json((new ReviewService())->update($id, jsonBody())));
    Flight::route('DELETE /reviews/@id', function ($id) {
        (new ReviewService())->delete($id);
        deleted();
    });
}, $adminOnly);
