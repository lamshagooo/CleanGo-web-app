<?php

require_once __DIR__ . '/BaseDao.php';

class ReviewDao extends BaseDao {

    protected $allowedColumns = [
        'booking_id',
        'rating',
        'comment'
    ];

    public function __construct() {
        parent::__construct("reviews");
    }

    public function getByBookingId($bookingId) {

        $stmt = $this->connection->prepare(
            "SELECT * FROM reviews WHERE booking_id = :booking_id"
        );

        $stmt->execute(['booking_id' => $bookingId]);

        return $stmt->fetch();
    }

    // Reviews for one cleaner, with the customer and service names.
    public function getByCleanerId($cleanerId) {

        $stmt = $this->connection->prepare(
            "SELECT r.*, u.name AS customer_name, s.name AS service_name
             FROM reviews r
             JOIN bookings b ON b.id = r.booking_id
             JOIN users u ON u.id = b.user_id
             JOIN services s ON s.id = b.service_id
             WHERE b.cleaner_id = :cleaner_id
             ORDER BY r.id DESC"
        );

        $stmt->execute(['cleaner_id' => $cleanerId]);

        return $stmt->fetchAll();
    }
}
