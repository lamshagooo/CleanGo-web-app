<?php

require_once __DIR__ . '/BaseDao.php';

class BookingDao extends BaseDao {

    protected $allowedColumns = [
        'user_id',
        'cleaner_id',
        'service_id',
        'booking_date',
        'booking_time',
        'duration',
        'status',
        'address'
    ];

    public function __construct() {
        parent::__construct("bookings");
    }

    public function getByUserId($userId) {

        $stmt = $this->connection->prepare(
            "SELECT * FROM bookings WHERE user_id = :user_id"
        );

        $stmt->execute(['user_id' => $userId]);

        return $stmt->fetchAll();
    }

    public function getByCleanerId($cleanerId) {

        $stmt = $this->connection->prepare(
            "SELECT * FROM bookings WHERE cleaner_id = :cleaner_id"
        );

        $stmt->execute(['cleaner_id' => $cleanerId]);

        return $stmt->fetchAll();
    }

    // Bookings with customer, cleaner and service names for the frontend.
    // $column can only be null, 'user_id' or 'cleaner_id'.
    public function getDetails($column = null, $value = null) {
        $sql = "SELECT b.*, customer.name AS customer_name, cleaner.name AS cleaner_name,
                       s.name AS service_name, cp.hourly_rate, r.id AS review_id
                FROM bookings b
                JOIN users customer ON customer.id = b.user_id
                JOIN cleaner_profiles cp ON cp.id = b.cleaner_id
                JOIN users cleaner ON cleaner.id = cp.user_id
                JOIN services s ON s.id = b.service_id
                LEFT JOIN reviews r ON r.booking_id = b.id";

        if ($column === 'user_id' || $column === 'cleaner_id') {
            $sql .= " WHERE b.$column = :value";
        }
        $sql .= " ORDER BY b.booking_date DESC, b.booking_time DESC";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute($column ? ['value' => $value] : []);

        return $stmt->fetchAll();
    }
}
