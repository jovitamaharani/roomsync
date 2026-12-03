<?php

class OccupancyLog
{
    private $conn;

    public function __construct($db)
    {
        $this->conn = $db;
    }

    public function getHistory(
        string $from,
        string $to,
        ?string $source = null,
        $userIdOrLimit = null,
        ?string $role = null,
        int $limit = 5000
    ): array {
        $this->conn->exec("CALL sp_sync_expired_bookings()");

        $userId = null;
        if (is_int($userIdOrLimit) || (is_string($userIdOrLimit) && ctype_digit(trim($userIdOrLimit)))) {
            $limit = (int) $userIdOrLimit;
            if ($role === null) {
                $role = 'admin';
            }
        } elseif ($userIdOrLimit !== null && trim((string) $userIdOrLimit) !== '') {
            $userId = trim((string) $userIdOrLimit);
        }

        $sql = "
            WITH all_logs AS (
                -- 1. Riwayat dari vw_occupancy_logs (schedule memakai jam jadwal, booking memakai jam log)
                SELECT
                    o.id::text AS id,
                    o.user_id::uuid AS user_id,
                    o.room_id::text AS room_id,
                    o.room,
                    o.building,
                    o.user_name,
                    o.user_role,
                    o.source,
                    o.course,
                    o.classroom,
                    o.lecturer,
                    o.purpose,
                    o.start_time,
                    o.end_time,
                    o.usage_date,
                    o.is_ongoing,
                    CASE
                        WHEN o.is_ongoing THEN 'Berlangsung'
                        ELSE 'Selesai'
                    END AS status_label
                FROM vw_occupancy_logs o

                UNION ALL

                -- 2. Riwayat dari bookings yang belum check-in
                SELECT
                    b.id::text AS id,
                    b.user_id::uuid AS user_id,
                    b.room_id::text AS room_id,
                    rm.name AS room,
                    rm.building,
                    u.name AS user_name,
                    r.name AS user_role,
                    'booking' AS source,
                    NULL AS course,
                    sc.name AS classroom,
                    NULL AS lecturer,
                    b.purpose,
                    (b.date + b.start_time)::timestamp AS start_time,
                    (b.date + b.end_time)::timestamp AS end_time,
                    b.date AS usage_date,
                    FALSE AS is_ongoing,
                    CASE
                        WHEN b.status = 'confirmed' THEN 'Terkonfirmasi'
                        WHEN b.status = 'cancelled' THEN 'Dibatalkan'
                        WHEN b.status = 'completed' THEN 'Selesai'
                        WHEN b.status = 'no_show'   THEN 'Tidak Hadir'
                        ELSE 'Terkonfirmasi'
                    END AS status_label
                FROM bookings b
                JOIN rooms rm ON rm.id = b.room_id
                JOIN users u ON u.id = b.user_id
                JOIN roles r ON r.id = u.role_id
                LEFT JOIN student_class sc ON sc.id = u.student_class_id
                WHERE NOT EXISTS (
                    SELECT 1 FROM occupancy_logs ol WHERE ol.booking_id = b.id
                )

                UNION ALL

                -- 3. Riwayat laporan perkuliahan / activity control dari vw_reports
                SELECT
                    vr.id::text AS id,
                    vr.user_id::uuid AS user_id,
                    vr.room_id::text AS room_id,
                    vr.room,
                    NULL::text AS building,
                    vr.reported_by AS user_name,
                    vr.user_role,
                    'report' AS source,
                    vr.course,
                    vr.classroom,
                    vr.lecturer,
                    COALESCE(
                        NULLIF(
                            TRIM(
                                CONCAT_WS(
                                    ' - ',
                                    NULLIF(TRIM(vr.activity_type), ''),
                                    NULLIF(TRIM(vr.description), '')
                                )
                            ),
                            ''
                        ),
                        vr.activity_type
                    ) AS purpose,
                    vr.actual_start_time AS start_time,
                    vr.actual_end_time AS end_time,
                    vr.report_date AS usage_date,
                    FALSE AS is_ongoing,
                    'Selesai' AS status_label
                FROM vw_reports vr
            )
            SELECT *
            FROM all_logs
            WHERE usage_date BETWEEN :from_date::date AND :to_date::date
        ";

        $isAdmin = strtolower(trim((string) $role)) === 'admin';
        if (!$isAdmin && $userId !== null) {
            $sql .= " AND user_id = :user_id::uuid";
        }

        if ($source !== null && trim($source) !== '') {
            $sql .= " AND LOWER(TRIM(source)) = :source";
        }

        $sql .= " ORDER BY start_time DESC LIMIT :row_limit";

        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(':from_date', $from);
        $stmt->bindValue(':to_date', $to);
        $stmt->bindValue(':row_limit', $limit, PDO::PARAM_INT);

        if (!$isAdmin && $userId !== null) {
            $stmt->bindValue(':user_id', $userId);
        }
        if ($source !== null && trim($source) !== '') {
            $stmt->bindValue(':source', strtolower(trim($source)));
        }

        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getRoomNames(): array
    {
        $stmt = $this->conn->query("SELECT name FROM rooms");
        $names = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'name');
        natcasesort($names);

        return array_values($names);
    }
}