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
        int $limit = 5000,
        ?string $userClassId = null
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

        $normalizedRole = strtolower(trim((string) $role));
        $isAdmin = $normalizedRole === 'admin';
        $isKetuaKelas = $normalizedRole === 'ketua kelas';

        if ($isKetuaKelas && ($userClassId === null || trim($userClassId) === '') && $userId !== null) {
            $clsStmt = $this->conn->prepare("SELECT student_class_id::text FROM users WHERE id = :id::uuid LIMIT 1");
            $clsStmt->execute([':id' => $userId]);
            $fetchedClassId = $clsStmt->fetchColumn();
            $userClassId = $fetchedClassId !== false ? (string) $fetchedClassId : null;
        }
        $userClassId = ($isKetuaKelas && $userClassId !== null && trim($userClassId) !== '')
            ? trim($userClassId)
            : null;

        $sql = "
            WITH date_bounds AS (
                SELECT :from_date::date AS d_from, :to_date::date AS d_to
            ),
            all_logs AS (
                -- 1. Riwayat dari vw_occupancy_logs (non-booking agar baris peminjaman tidak ganda)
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
                    END AS status_label,
                    NULL::text AS active_log_id,
                    FALSE AS has_checked_in,
                    NULL::text AS booking_status,
                    NULL::text AS schedule_id,
                    NULL::uuid AS student_class_id
                FROM vw_occupancy_logs o
                WHERE o.source <> 'booking'

                UNION ALL

                -- 2. Riwayat seluruh bookings (di-join ke log okupansi jika sudah check-in)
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
                    COALESCE(ol.end_time, (b.date + b.end_time)::timestamp) AS end_time,
                    b.date AS usage_date,
                    (ol.id IS NOT NULL AND ol.end_time IS NULL) AS is_ongoing,
                    CASE
                        WHEN ol.id IS NOT NULL AND ol.end_time IS NULL THEN 'Sedang Digunakan'
                        WHEN b.status = 'confirmed' THEN 'Terkonfirmasi'
                        WHEN b.status = 'cancelled' THEN 'Dibatalkan'
                        WHEN b.status = 'completed' THEN 'Selesai'
                        WHEN b.status = 'no_show'   THEN 'Tidak Hadir'
                        ELSE 'Terkonfirmasi'
                    END AS status_label,
                    CASE
                        WHEN ol.id IS NOT NULL AND ol.end_time IS NULL THEN ol.id::text
                        ELSE NULL
                    END AS active_log_id,
                    (ol.id IS NOT NULL) AS has_checked_in,
                    b.status::text AS booking_status,
                    NULL::text AS schedule_id,
                    NULL::uuid AS student_class_id
                FROM bookings b
                JOIN rooms rm ON rm.id = b.room_id
                JOIN users u ON u.id = b.user_id
                JOIN roles r ON r.id = u.role_id
                LEFT JOIN student_class sc ON sc.id = u.student_class_id
                LEFT JOIN LATERAL (
                    SELECT ol.id, ol.start_time, ol.end_time
                    FROM occupancy_logs ol
                    WHERE ol.booking_id = b.id
                    ORDER BY ol.start_time DESC
                    LIMIT 1
                ) ol ON TRUE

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
                    'Selesai' AS status_label,
                    NULL::text AS active_log_id,
                    FALSE AS has_checked_in,
                    NULL::text AS booking_status,
                    NULL::text AS schedule_id,
                    NULL::uuid AS student_class_id
                FROM vw_reports vr

                UNION ALL

                -- 4. Jadwal kuliah aktif yang sudah mulai/berlalu dan belum diisi jurnal (Belum Diisi)
                SELECT
                    ('unreported:' || s.id::text || ':' || d.dt::text) AS id,
                    ku.id::uuid AS user_id,
                    s.room_id::text AS room_id,
                    rm.name AS room,
                    rm.building,
                    COALESCE(ku.name, 'Ketua Kelas ' || sc.name) AS user_name,
                    COALESCE(ku.role_name, 'Ketua Kelas') AS user_role,
                    'report' AS source,
                    co.name AS course,
                    sc.name AS classroom,
                    l.name AS lecturer,
                    NULL::text AS purpose,
                    (d.dt + s.start_time)::timestamp AS start_time,
                    (d.dt + s.end_time)::timestamp AS end_time,
                    d.dt AS usage_date,
                    FALSE AS is_ongoing,
                    'Belum Diisi' AS status_label,
                    NULL::text AS active_log_id,
                    FALSE AS has_checked_in,
                    NULL::text AS booking_status,
                    s.id::text AS schedule_id,
                    s.student_class_id::uuid AS student_class_id
                FROM date_bounds db
                CROSS JOIN LATERAL generate_series(
                    db.d_from,
                    LEAST(db.d_to, fn_now_wib()::date),
                    interval '1 day'
                ) AS gs(dt_ts)
                CROSS JOIN LATERAL (SELECT gs.dt_ts::date AS dt) d
                JOIN schedules s ON s.day_of_week = EXTRACT(ISODOW FROM d.dt)::int
                JOIN student_class sc ON sc.id = s.student_class_id
                JOIN academic_years ay ON ay.id = sc.academic_year_id AND ay.is_active = TRUE
                JOIN rooms rm ON rm.id = s.room_id
                JOIN courses co ON co.id = s.course_id
                JOIN lecturers l ON l.id = s.lecturer_id
                LEFT JOIN LATERAL (
                    SELECT u.id, u.name, r.name AS role_name
                    FROM users u
                    JOIN roles r ON r.id = u.role_id
                    WHERE u.student_class_id = s.student_class_id
                      AND LOWER(r.name) = 'ketua kelas'
                    ORDER BY u.name ASC
                    LIMIT 1
                ) ku ON TRUE
                WHERE (s.semester IS NULL OR LOWER(s.semester::text) = fn_semester_of_date(d.dt))
                  AND (d.dt + s.start_time) <= fn_now_wib()
                  AND NOT EXISTS (
                      SELECT 1
                      FROM schedule_exceptions se
                      WHERE se.schedule_id = s.id
                        AND se.date = d.dt
                        AND se.type::text IN ('cancelled', 'rescheduled')
                  )
                  AND NOT EXISTS (
                      SELECT 1
                      FROM reports rp
                      WHERE rp.schedule_id = s.id
                        AND rp.report_date = d.dt
                  )
            )
            SELECT al.*
            FROM all_logs al
            CROSS JOIN date_bounds db
            WHERE al.usage_date BETWEEN db.d_from AND db.d_to
        ";

        if (!$isAdmin && $userId !== null) {
            if ($userClassId !== null) {
                $sql .= " AND (user_id = :user_id::uuid OR (status_label = 'Belum Diisi' AND student_class_id = :user_class_id::uuid))";
            } else {
                $sql .= " AND user_id = :user_id::uuid";
            }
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
            if ($userClassId !== null) {
                $stmt->bindValue(':user_class_id', $userClassId);
            }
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