<?php

require_once __DIR__ . '/BaseService.php';
require_once __DIR__ . '/../dao/BookingDao.php';
require_once __DIR__ . '/../dao/CleanerServiceDao.php';
require_once __DIR__ . '/../dao/UserDao.php';
require_once __DIR__ . '/../dao/ReviewDao.php';
require_once __DIR__ . '/../dao/CleanerProfileDao.php';

class BookingService extends BaseService {
    public function __construct() {
        $this->dao = new BookingDao();
    }

    protected function validate($data, $current = []) {
        $required = ['user_id', 'cleaner_id', 'service_id', 'booking_date', 'booking_time', 'duration'];
        $this->fields($data, $required, ['status', 'address'], $current);

        foreach (['user_id', 'cleaner_id', 'service_id', 'duration'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $this->integer($data[$field], $field);
            }
        }
        if (isset($data['user_id'])) {
            $user = (new UserDao())->getById($data['user_id']);
            if (!$user || $user['role'] !== 'customer') {
                throw new InvalidArgumentException('user_id must belong to a customer.');
            }
        }
        if (isset($data['cleaner_id']) || isset($data['service_id'])) {
            $booking = array_replace($current, $data);
            if (!(new CleanerServiceDao())->getByIds($booking['cleaner_id'], $booking['service_id'])) {
                throw new InvalidArgumentException('This cleaner does not offer the selected service.');
            }
        }
        if (array_key_exists('booking_date', $data) && !$this->matchesFormat($data['booking_date'], 'Y-m-d')) {
            throw new InvalidArgumentException('booking_date must be a real date in YYYY-MM-DD format.');
        }
        if (array_key_exists('booking_time', $data) &&
            !$this->matchesFormat($data['booking_time'], 'H:i') &&
            !$this->matchesFormat($data['booking_time'], 'H:i:s')) {
            throw new InvalidArgumentException('booking_time must use HH:MM or HH:MM:SS format.');
        }
        if (array_key_exists('status', $data)) {
            if (!in_array($data['status'], ['pending', 'confirmed', 'completed', 'cancelled'], true)) {
                throw new InvalidArgumentException('Invalid booking status.');
            }
            if (($current['status'] ?? '') === 'completed' && $data['status'] !== 'completed' &&
                (new ReviewDao())->getByBookingId($current['id'])) {
                throw new DomainException('A reviewed booking must stay completed.');
            }
        }
        if (array_key_exists('address', $data)) {
            $data['address'] = $this->text($data['address'], 'address', 255, true);
        }
        return $data;
    }

    // ---- Ownership rules used by the routes (Milestone 4) ----

    // Admin sees all bookings, a customer sees own bookings,
    // a cleaner sees bookings for own cleaner profile.
    public function getAllFor($user) {
        if ($this->isAdmin($user)) {
            return $this->dao->getDetails();
        }
        if ($user['role'] === 'customer') {
            return $this->dao->getDetails('user_id', $user['id']);
        }
        $profile = (new CleanerProfileDao())->getByUserId($user['id']);
        return $profile ? $this->dao->getDetails('cleaner_id', $profile['id']) : [];
    }

    public function getByIdFor($id, $user) {
        $booking = $this->getById($id);
        $this->checkOwner($booking, $user);
        return $booking;
    }

    public function createFor($data, $user) {
        if ($user['role'] === 'customer') {
            // Customers always book for themselves.
            $data['user_id'] = $user['id'];
            unset($data['status']);
        }
        return $this->create($data);
    }

    // Admin can change everything. Customers can only cancel their booking.
    // Cleaners can only confirm, complete or cancel their bookings.
    public function updateFor($id, $data, $user) {
        $booking = $this->getById($id);
        $this->checkOwner($booking, $user);

        if (!$this->isAdmin($user)) {
            $allowed = $user['role'] === 'customer' ? ['cancelled'] : ['confirmed', 'completed', 'cancelled'];
            if (array_keys($data) !== ['status'] || !in_array($data['status'], $allowed, true)) {
                $this->forbid('You can only change the status to: ' . implode(', ', $allowed) . '.');
            }
        }
        return $this->update($id, $data);
    }

    private function checkOwner($booking, $user) {
        if ($this->isAdmin($user)) {
            return;
        }
        if ($user['role'] === 'customer' && (int) $booking['user_id'] === (int) $user['id']) {
            return;
        }
        if ($user['role'] === 'cleaner') {
            $profile = (new CleanerProfileDao())->getByUserId($user['id']);
            if ($profile && (int) $profile['id'] === (int) $booking['cleaner_id']) {
                return;
            }
        }
        $this->forbid('This booking does not belong to you.');
    }

    private function matchesFormat($value, $format) {
        if (!is_string($value)) {
            return false;
        }
        $parsed = DateTime::createFromFormat($format, $value);
        return $parsed && $parsed->format($format) === $value;
    }
}
