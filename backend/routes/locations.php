<?php

require_once __DIR__ . '/../services/LocationService.php';

// Logged in: search an address with OpenStreetMap Nominatim.
// Errors (400, 429, 502, 504) are turned into JSON by ErrorMiddleware.
Flight::route('GET /locations/search', function () {
    Flight::json((new LocationService())->search(Flight::request()->query->address));
})->addMiddleware(new AuthMiddleware());
