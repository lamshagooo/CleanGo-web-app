<?php

require_once __DIR__ . '/BaseDao.php';

class CleanerProfileDao extends BaseDao {

    protected $allowedColumns = [
        'user_id',
        'bio',
        'hourly_rate',
        'location',
        'experience_years'
    ];

    public function __construct() {
        parent::__construct("cleaner_profiles");
    }

    public function getByUserId($userId) {

        $stmt = $this->connection->prepare(
            "SELECT * FROM cleaner_profiles WHERE user_id = :user_id"
        );

        $stmt->execute(['user_id' => $userId]);

        return $stmt->fetch();
    }

    // Cleaner profiles with the cleaner's name and average review rating.
    // Pass an ID to get one profile, or nothing to get all profiles.
    public function getDetails($id = null) {
        $sql = "SELECT cp.*, u.name, ROUND(AVG(r.rating), 1) AS rating, COUNT(r.id) AS review_count
                FROM cleaner_profiles cp
                JOIN users u ON u.id = cp.user_id
                LEFT JOIN bookings b ON b.cleaner_id = cp.id
                LEFT JOIN reviews r ON r.booking_id = b.id";

        if ($id !== null) {
            $sql .= " WHERE cp.id = :id";
        }
        $sql .= " GROUP BY cp.id, u.name ORDER BY cp.id";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute($id !== null ? ['id' => $id] : []);

        return $id !== null ? $stmt->fetch() : $stmt->fetchAll();
    }
}
