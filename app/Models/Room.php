<?php
class Room
{
    private $conn;
    private $table = "rooms";
    private $viewStatus = "vw_room_status";
    private $todaySchedules;

    public function __construct($db)
    {
        $this->conn = $db;

        $now = "(NOW() AT TIME ZONE 'Asia/Jakarta')";
        $today = "{$now}::date";
        $time = "{$now}::time";

        // Jadwal kuliah hari ini yang benar-benar berlangsung, diambil dari vw_today_schedules
        $this->todaySchedules = "
        SELECT t.room_id, t.course, t.kode_mk, t.lecturer,
               t.classroom AS class_name, t.start_time, t.end_time
        FROM vw_today_schedules t
        WHERE t.academic_year_active = TRUE
          AND t.exception_type IS NULL
          AND t.day_of_week = EXTRACT(ISODOW FROM {$now})::int
          AND t.semester::text = CASE
                WHEN EXTRACT(MONTH FROM {$now}) BETWEEN 1 AND 6 THEN 'Genap'
                ELSE 'Ganjil' END
          AND NOT EXISTS (
    SELECT 1 FROM occupancy_logs ol
    WHERE (
        ol.schedule_id = t.id
        OR (
            ol.room_id = t.room_id
            AND ol.schedule_id IS NOT NULL
            AND ol.start_time = ({$today} + t.start_time)
        )
    )
      AND ol.start_time >= {$today}
      AND ol.start_time <  {$today} + 1
      AND ol.end_time IS NOT NULL
      AND ol.end_time <= {$now}
)
    ";

        $this->viewStatus = "(
    SELECT r.*,
           cur.course        AS current_course,
           cur.lecturer      AS current_lecturer,
           cur.class_name    AS current_class,
           cur.start_time    AS current_start,
           cur.end_time      AS current_end,
           bk.purpose        AS current_purpose,
           bk.booking_class  AS booking_class,
           bk.booking_user   AS booking_user,
           bk.booking_start  AS booking_start,
           bk.booking_end    AS booking_end,
           prv.free_from     AS free_from,
           nxt.free_until    AS free_until,
           nxt.next_type     AS next_event_type,
           CASE WHEN cur.room_id IS NOT NULL OR bk.room_id IS NOT NULL
                THEN 'terpakai' ELSE 'kosong' END AS status
    FROM rooms r
    LEFT JOIN LATERAL (
        SELECT ts.*
        FROM ({$this->todaySchedules}) ts
        WHERE ts.room_id = r.id
          AND {$time} >= ts.start_time AND {$time} < ts.end_time
        ORDER BY ts.start_time
        LIMIT 1
    ) cur ON TRUE
    LEFT JOIN LATERAL (
        SELECT b.room_id,
               b.purpose,
               b.start_time AS booking_start,
               b.end_time   AS booking_end,
               u.name       AS booking_user,
               bsc.name     AS booking_class
        FROM bookings b
        LEFT JOIN users u ON u.id = b.user_id
        LEFT JOIN student_class bsc ON bsc.id = u.student_class_id
        WHERE b.room_id = r.id
          AND b.status::text = 'confirmed'
          AND (
              (b.date = {$today} AND {$time} >= b.start_time AND {$time} < b.end_time)
              OR EXISTS (
                  SELECT 1 FROM occupancy_logs ol
                  WHERE ol.booking_id = b.id AND ol.end_time IS NULL
              )
          )
        ORDER BY b.start_time
        LIMIT 1
    ) bk ON TRUE
    LEFT JOIN LATERAL (
        SELECT MAX(x.end_time) AS free_from
        FROM (
            SELECT ts.end_time FROM ({$this->todaySchedules}) ts
            WHERE ts.room_id = r.id AND ts.end_time <= {$time}
            UNION ALL
            SELECT b.end_time FROM bookings b
            WHERE b.room_id = r.id AND b.date = {$today}
              AND b.status::text = 'confirmed' AND b.end_time <= {$time}
            UNION ALL
            SELECT ol.end_time::time AS end_time FROM occupancy_logs ol
            WHERE ol.room_id = r.id
              AND ol.start_time >= {$today}
              AND ol.start_time <  {$today} + 1
              AND ol.end_time IS NOT NULL
              AND ol.end_time <= {$now}
        ) x
    ) prv ON TRUE
    LEFT JOIN LATERAL (
        SELECT y.start_time AS free_until, y.next_type
        FROM (
            SELECT ts.start_time, 'schedule'::text AS next_type
            FROM ({$this->todaySchedules}) ts
            WHERE ts.room_id = r.id AND ts.start_time > {$time}
            UNION ALL
            SELECT b.start_time, 'booking'::text AS next_type
            FROM bookings b
            WHERE b.room_id = r.id AND b.date = {$today}
              AND b.status::text = 'confirmed' AND b.start_time > {$time}
        ) y
        ORDER BY y.start_time ASC, CASE WHEN y.next_type = 'schedule' THEN 0 ELSE 1 END
        LIMIT 1
    ) nxt ON TRUE
)";
    }

    public function getAll()
    {
        $query = "
            SELECT * 
            FROM {$this->viewStatus} AS rs
            WHERE is_active = true 
            ORDER BY building, floor, name
        ";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function search($keyword)
    {
        $query = "
            SELECT * 
            FROM {$this->viewStatus} AS rs
            WHERE is_active = true 
              AND (name ILIKE :kw OR building ILIKE :kw OR facilities ILIKE :kw)
            ORDER BY building, floor, name
        ";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':kw', '%' . trim($keyword) . '%');
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getStats()
    {
        $query = "
            SELECT 
                COUNT(*) AS total,
                COUNT(*) FILTER (WHERE status = 'kosong') AS kosong,
                COUNT(*) FILTER (WHERE status = 'terpakai') AS terpakai,
                COUNT(DISTINCT building) AS gedung
            FROM {$this->viewStatus}
            WHERE is_active = true
        ";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total' => (int) ($row['total'] ?? 0),
            'kosong' => (int) ($row['kosong'] ?? 0),
            'terpakai' => (int) ($row['terpakai'] ?? 0),
            'gedung' => (int) ($row['gedung'] ?? 1)
        ];
    }

    public function getPreview($limit = 3)
    {
        $query = "
            SELECT 
                r.id,
                r.name,
                UPPER(r.status) AS status,
                r.capacity,
                COALESCE(ts.course, '') AS subject,
                CASE 
                    WHEN ts.start_time IS NOT NULL 
                    THEN TO_CHAR(ts.start_time, 'HH24:MI') || ' - ' || TO_CHAR(ts.end_time, 'HH24:MI')
                    ELSE ''
                END AS time
            FROM {$this->viewStatus} r
            LEFT JOIN ({$this->todaySchedules}) ts 
                   ON ts.room_id = r.id 
                  AND (NOW() AT TIME ZONE 'Asia/Jakarta')::time BETWEEN ts.start_time AND ts.end_time
            WHERE r.is_active = true
            ORDER BY 
                CASE WHEN r.status = 'terpakai' THEN 1 ELSE 2 END,
                r.floor ASC, 
                r.name ASC
            LIMIT :limit
        ";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':limit', (int) $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getById($id)
    {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->viewStatus} WHERE id = :id LIMIT 1");
        $stmt->bindValue(":id", $id);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    private function params(array $d)
    {
        return [
            ':name' => $d['name'],
            ':building' => $d['building'],
            ':floor' => (int) $d['floor'],
            ':capacity' => (int) $d['capacity'],
            ':chairs' => (int) $d['chairs'],
            ':tables' => (int) $d['tables'],
            ':facilities' => $d['facilities'] !== '' ? $d['facilities'] : null,
            ':is_active' => $d['is_active'] ? 'true' : 'false',
            ':image_path' => $d['image_path'] ?? null,
        ];
    }

    public function create(array $d)
    {
        $stmt = $this->conn->prepare(
            "INSERT INTO " . $this->table . "
                (name, building, floor, capacity, chairs, tables, facilities, is_active, image_path)
             VALUES
                (:name, :building, :floor, :capacity, :chairs, :tables, :facilities, :is_active, :image_path)
             RETURNING id"
        );
        $stmt->execute($this->params($d));
        return $stmt->fetchColumn();
    }

    public function update($id, array $d)
    {
        $stmt = $this->conn->prepare(
            "UPDATE " . $this->table . "
             SET name = :name, building = :building, floor = :floor,
                 capacity = :capacity, chairs = :chairs, tables = :tables,
                 facilities = :facilities, is_active = :is_active, image_path = :image_path
             WHERE id = :id"
        );
        $stmt->execute($this->params($d) + [':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    public function delete($id)
    {
        $stmt = $this->conn->prepare("DELETE FROM " . $this->table . " WHERE id = :id");
        $stmt->bindValue(":id", $id);
        $stmt->execute();
        return $stmt->rowCount() > 0;
    }

    /**
     * Impor banyak ruangan sekaligus dari array baris yang sudah divalidasi.
     * Baris yang namanya sudah ada di DB (name + building sama) akan dilewati (skip).
     *
     * @param  array[] $rows  Array of assoc: name, building, floor, capacity, chairs, tables, facilities, is_active
     * @return array{inserted:int, skipped:int, errors:array}
     */
    public function bulkImport(array $rows): array
    {
        $inserted = 0;
        $skipped = 0;
        $errors = [];

        $checkStmt = $this->conn->prepare(
            "SELECT 1 FROM " . $this->table . "
             WHERE LOWER(TRIM(name)) = LOWER(TRIM(:name))
               AND LOWER(TRIM(building)) = LOWER(TRIM(:building))
             LIMIT 1"
        );

        $insertStmt = $this->conn->prepare(
            "INSERT INTO " . $this->table . "
                (name, building, floor, capacity, chairs, tables, facilities, is_active)
             VALUES
                (:name, :building, :floor, :capacity, :chairs, :tables, :facilities, :is_active)"
        );

        foreach ($rows as $i => $d) {
            $lineNo = $i + 2; // baris 1 = header, data mulai baris 2

            // Cek duplikat
            $checkStmt->execute([':name' => $d['name'], ':building' => $d['building']]);
            if ($checkStmt->fetchColumn()) {
                $skipped++;
                continue;
            }

            try {
                $insertStmt->execute([
                    ':name' => $d['name'],
                    ':building' => $d['building'],
                    ':floor' => (int) $d['floor'],
                    ':capacity' => (int) $d['capacity'],
                    ':chairs' => (int) $d['chairs'],
                    ':tables' => (int) $d['tables'],
                    ':facilities' => ($d['facilities'] !== '') ? $d['facilities'] : null,
                    ':is_active' => $d['is_active'] ? 'true' : 'false',
                ]);
                $inserted++;
            } catch (PDOException $e) {
                $errors[] = "Baris {$lineNo}: Gagal disimpan (" . $e->getMessage() . ").";
            }
        }

        return ['inserted' => $inserted, 'skipped' => $skipped, 'errors' => $errors];
    }


    public function getWeeklySchedules()
    {
        $stmt = $this->conn->prepare(
            "SELECT s.room_id,
                s.day_of_week,
                to_char(s.start_time, 'HH24:MI') AS start_time,
                to_char(s.end_time,   'HH24:MI') AS end_time,
                co.name    AS course,
                co.kode_mk AS code,
                l.name     AS lecturer,
                sc.name    AS classroom,
                NOT EXISTS (
                    SELECT 1 FROM reports rp
                    WHERE rp.schedule_id = s.id
                      AND rp.report_date = (NOW() AT TIME ZONE 'Asia/Jakarta')::date
                ) AS is_reported
         FROM schedules s
         JOIN courses co       ON co.id = s.course_id
         JOIN lecturers l      ON l.id  = s.lecturer_id
         JOIN student_class sc ON sc.id = s.student_class_id
         JOIN academic_years ay ON ay.id = sc.academic_year_id
         WHERE ay.is_active = TRUE
        AND s.semester::text = CASE
        WHEN EXTRACT(MONTH FROM (NOW() AT TIME ZONE 'Asia/Jakarta')) BETWEEN 1 AND 6
        THEN 'Genap' ELSE 'Ganjil' END
         ORDER BY s.day_of_week ASC, s.start_time ASC"
        );
        $stmt->execute();

        $byRoom = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $byRoom[$row['room_id']][] = [
                'day' => (int) $row['day_of_week'],
                'start' => $row['start_time'],
                'end' => $row['end_time'],
                'course' => $row['course'],
                'code' => $row['code'],
                'lecturer' => $row['lecturer'],
                'classroom' => $row['classroom'],
                'is_reported' => in_array($row['is_reported'], [true, 't', 'true', 1, '1'], true)
            ];
        }
        return $byRoom;
    }

    public static function isValidDate(string $date): bool
    {
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }

    public function getActiveClasses(): array
    {
        $stmt = $this->conn->prepare(
            "SELECT DISTINCT sc.name
             FROM student_class sc
             JOIN academic_years ay ON ay.id = sc.academic_year_id
             WHERE ay.is_active = TRUE"
        );
        $stmt->execute();
        $classes = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'name');
        natsort($classes);
        return array_values($classes);
    }

    public function getByDate(string $date, string $keyword = ''): array
    {
        if (!self::isValidDate($date)) {
            return $keyword !== '' ? $this->search($keyword) : $this->getAll();
        }

        $roomSql = "SELECT * FROM {$this->table} WHERE is_active = true";
        $roomParams = [];
        if (trim($keyword) !== '') {
            $roomSql .= " AND (name ILIKE :kw OR building ILIKE :kw OR facilities ILIKE :kw)";
            $roomParams[':kw'] = '%' . trim($keyword) . '%';
        }
        $roomSql .= " ORDER BY building, floor, name";

        $stmtRooms = $this->conn->prepare($roomSql);
        $stmtRooms->execute($roomParams);
        $rooms = $stmtRooms->fetchAll(PDO::FETCH_ASSOC);

        if (!$rooms) {
            return [];
        }

        $stmtSch = $this->conn->prepare(
            "WITH target AS (
                 SELECT CAST(:date1 AS date) AS d,
                        EXTRACT(ISODOW FROM CAST(:date2 AS date))::int AS dow,
                        fn_semester_of_date(CAST(:date3 AS date)) AS sem,
                        fn_now_wib() AS now_wib
             )
             SELECT s.room_id,
                    co.name    AS course,
                    co.kode_mk AS code,
                    l.name     AS lecturer,
                    sc.name    AS classroom,
                    to_char(s.start_time, 'HH24:MI') AS start_time,
                    to_char(
                        CASE
                            WHEN ol.end_time IS NOT NULL
                            THEN GREATEST(s.start_time, LEAST(s.end_time, ol.end_time::time))
                            ELSE s.end_time
                        END,
                        'HH24:MI'
                    ) AS end_time,
                    (ol.end_time IS NOT NULL) AS is_done
             FROM schedules s
             CROSS JOIN target t
             JOIN courses co        ON co.id = s.course_id
             JOIN lecturers l       ON l.id  = s.lecturer_id
             JOIN student_class sc  ON sc.id = s.student_class_id
             JOIN academic_years ay ON ay.id = sc.academic_year_id
             LEFT JOIN LATERAL (
                 SELECT o.end_time
                 FROM occupancy_logs o
                 WHERE o.schedule_id = s.id
                   AND o.start_time >= t.d::timestamp
                   AND o.start_time < (t.d + 1)::timestamp
                   AND o.end_time IS NOT NULL
                   AND o.end_time <= t.now_wib
                 ORDER BY o.end_time DESC
                 LIMIT 1
             ) ol ON TRUE
             WHERE ay.is_active = TRUE
               AND s.day_of_week = t.dow
               AND LOWER(s.semester::text) = t.sem
               AND NOT EXISTS (
                   SELECT 1 FROM schedule_exceptions se
                   WHERE se.schedule_id = s.id
                     AND se.date = t.d
                     AND se.type IN ('cancelled', 'rescheduled')
               )
             ORDER BY s.start_time ASC"
        );
        $stmtSch->execute([':date1' => $date, ':date2' => $date, ':date3' => $date]);

        $isTrue = static fn($v): bool => in_array($v, [true, 't', 'true', 1, '1'], true);
        $sessionsByRoom = [];
        foreach ($stmtSch->fetchAll(PDO::FETCH_ASSOC) as $s) {
            $sessionsByRoom[$s['room_id']][] = [
                'type' => 'schedule',
                'start' => $s['start_time'],
                'end' => $s['end_time'],
                'course' => $s['course'],
                'code' => $s['code'],
                'lecturer' => $s['lecturer'],
                'classroom' => $s['classroom'],
                'purpose' => null,
                'is_done' => $isTrue($s['is_done'] ?? false),
            ];
        }

        $stmtBk = $this->conn->prepare(
            "SELECT b.room_id,
                    b.purpose,
                    u.name  AS user_name,
                    sc.name AS classroom,
                    to_char(b.start_time, 'HH24:MI') AS start_time,
                    to_char(b.end_time,   'HH24:MI') AS end_time
             FROM bookings b
             LEFT JOIN users u         ON u.id = b.user_id
             LEFT JOIN student_class sc ON sc.id = u.student_class_id
             WHERE b.date = CAST(:date1 AS date)
               AND b.status::text = 'confirmed'
             ORDER BY b.start_time ASC"
        );
        $stmtBk->execute([':date1' => $date]);

        foreach ($stmtBk->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $purpose = trim((string) ($b['purpose'] ?? ''));
            $sessionsByRoom[$b['room_id']][] = [
                'type' => 'booking',
                'start' => $b['start_time'],
                'end' => $b['end_time'],
                'course' => 'Dipinjam: ' . ($purpose !== '' ? $purpose : 'Peminjaman Ruang'),
                'code' => 'BOOKING',
                'lecturer' => $b['user_name'] ?: '-',
                'classroom' => $b['classroom'] ?: '',
                'purpose' => $purpose !== '' ? $purpose : 'Peminjaman Ruang',
                'is_done' => false,
            ];
        }

        $stmtSlots = $this->conn->prepare(
            "WITH target AS (
                 SELECT CAST(:date1 AS date) AS d,
                        EXTRACT(ISODOW FROM CAST(:date2 AS date))::int AS dow,
                        fn_semester_of_date(CAST(:date3 AS date)) AS sem,
                        fn_now_wib() AS now_wib
             ),
             busy_schedules AS (
                 SELECT s.room_id, s.start_time, s.end_time, ol.end_time AS log_end_time
                 FROM schedules s
                 CROSS JOIN target t
                 JOIN student_class sc ON sc.id = s.student_class_id
                 JOIN academic_years ay ON ay.id = sc.academic_year_id
                 LEFT JOIN LATERAL (
                     SELECT o.end_time
                     FROM occupancy_logs o
                     WHERE o.schedule_id = s.id
                       AND o.start_time >= t.d::timestamp
                       AND o.start_time < (t.d + 1)::timestamp
                       AND o.end_time IS NOT NULL
                       AND o.end_time <= t.now_wib
                     ORDER BY o.end_time DESC
                     LIMIT 1
                 ) ol ON TRUE
                 WHERE ay.is_active = TRUE
                   AND s.day_of_week = t.dow
                   AND LOWER(s.semester::text) = t.sem
                   AND NOT EXISTS (
                       SELECT 1 FROM schedule_exceptions e
                       WHERE e.schedule_id = s.id
                         AND e.date = t.d
                         AND e.type IN ('cancelled', 'rescheduled')
                   )
             ),
             busy_bookings AS (
                 SELECT b.room_id, b.start_time, b.end_time
                 FROM bookings b
                 CROSS JOIN target t
                 WHERE b.date = t.d
                   AND b.status = 'confirmed'
             )
             SELECT r.id AS room_id,
                    ts.slot_no,
                    to_char(ts.start_time, 'HH24:MI') AS start_time,
                    to_char(ts.end_time,   'HH24:MI') AS end_time,
                    (
                        NOT EXISTS (
                            SELECT 1 FROM busy_bookings bb
                            WHERE bb.room_id = r.id
                              AND bb.start_time < ts.end_time
                              AND bb.end_time > ts.start_time
                        )
                        AND NOT EXISTS (
                            SELECT 1 FROM busy_schedules bs
                            WHERE bs.room_id = r.id
                              AND bs.start_time < ts.end_time
                              AND bs.end_time > ts.start_time
                              AND (bs.log_end_time IS NULL OR bs.log_end_time > (t.d + ts.start_time))
                        )
                    ) AS is_free,
                    ((t.d + ts.start_time + interval '10 minutes') < t.now_wib) AS is_past
             FROM rooms r
             CROSS JOIN time_slots ts
             CROSS JOIN target t
             WHERE r.is_active = TRUE
             ORDER BY r.id, ts.slot_no"
        );
        $stmtSlots->execute([':date1' => $date, ':date2' => $date, ':date3' => $date]);

        $slotSummaryByRoom = [];
        foreach ($stmtSlots->fetchAll(PDO::FETCH_ASSOC) as $sl) {
            $rid = $sl['room_id'];
            if (!isset($slotSummaryByRoom[$rid])) {
                $slotSummaryByRoom[$rid] = [
                    'total' => 0,
                    'free' => 0,
                    'bookable' => 0,
                    'ranges' => [],
                    '_open_last_slot' => null,
                ];
            }
            $slotSummaryByRoom[$rid]['total']++;
            $isFree = $isTrue($sl['is_free']);
            $isPast = $isTrue($sl['is_past']);
            if ($isFree) {
                $slotSummaryByRoom[$rid]['free']++;
            }
            if ($isFree && !$isPast) {
                $slotSummaryByRoom[$rid]['bookable']++;
                $slotNo = (int) $sl['slot_no'];
                $ranges = &$slotSummaryByRoom[$rid]['ranges'];
                $lastIdx = count($ranges) - 1;
                if ($lastIdx >= 0 && $slotSummaryByRoom[$rid]['_open_last_slot'] === $slotNo - 1) {
                    $ranges[$lastIdx]['end'] = $sl['end_time'];
                    $ranges[$lastIdx]['slots']++;
                } else {
                    $ranges[] = ['start' => $sl['start_time'], 'end' => $sl['end_time'], 'slots' => 1];
                }
                $slotSummaryByRoom[$rid]['_open_last_slot'] = $slotNo;
                unset($ranges);
            } else {
                $slotSummaryByRoom[$rid]['_open_last_slot'] = null;
            }
        }

        foreach ($rooms as &$r) {
            $sessions = $sessionsByRoom[$r['id']] ?? [];
            usort($sessions, fn($a, $b) => strcmp($a['start'], $b['start']));

            $classes = array_values(array_unique(array_filter(array_column($sessions, 'classroom'))));
            $firstSchedule = null;
            $firstBooking = null;
            foreach ($sessions as $sess) {
                if ($firstSchedule === null && $sess['type'] === 'schedule') {
                    $firstSchedule = $sess;
                }
                if ($firstBooking === null && $sess['type'] === 'booking') {
                    $firstBooking = $sess;
                }
            }
            $primary = $firstSchedule ?? $firstBooking;

            $slotInfo = $slotSummaryByRoom[$r['id']] ?? ['total' => 12, 'free' => 0, 'bookable' => 0, 'ranges' => []];
            $totalSlots = (int) $slotInfo['total'];
            $freeSlots = (int) $slotInfo['free'];
            $bookableSlots = (int) $slotInfo['bookable'];
            $freeRanges = $slotInfo['ranges'];

            if ($freeSlots === $totalSlots && $bookableSlots > 0) {
                $roomStatus = 'kosong';
            } elseif ($bookableSlots > 0 && $freeSlots < $totalSlots) {
                $roomStatus = 'sebagian';
            } else {
                $roomStatus = 'terpakai';
            }

            $r['status'] = $roomStatus;
            $r['classes'] = $classes;
            $r['date_sessions'] = $sessions;
            $r['filter_date'] = $date;
            $r['total_slots'] = $totalSlots;
            $r['free_slots'] = $freeSlots;
            $r['bookable_slots'] = $bookableSlots;
            $r['free_ranges'] = $freeRanges;
            $r['current_course'] = $firstSchedule ? $firstSchedule['course'] : null;
            $r['current_lecturer'] = $firstSchedule ? $firstSchedule['lecturer'] : null;
            $r['current_class'] = $firstSchedule ? $firstSchedule['classroom'] : null;
            $r['current_start'] = $primary ? $primary['start'] : null;
            $r['current_end'] = $primary ? $primary['end'] : null;
            $r['current_purpose'] = $firstBooking ? $firstBooking['purpose'] : null;
            $r['booking_class'] = $firstBooking ? ($firstBooking['classroom'] ?: null) : null;
            $r['free_from'] = count($freeRanges) > 0 ? $freeRanges[0]['start'] : ($roomStatus === 'kosong' ? '07:00' : null);
            $r['free_until'] = count($freeRanges) > 0 ? $freeRanges[0]['end'] : ($roomStatus === 'kosong' ? '18:00' : null);
        }
        unset($r);

        return $rooms;
    }

    public function getStatsByDate(string $date, ?array $rooms = null): array
    {
        $rooms = $rooms ?? $this->getByDate($date);
        $total = count($rooms);
        $kosongPenuh = 0;
        $sebagian = 0;
        $terpakai = 0;
        foreach ($rooms as $r) {
            $st = strtolower((string) ($r['status'] ?? 'terpakai'));
            if ($st === 'kosong') {
                $kosongPenuh++;
            } elseif ($st === 'sebagian') {
                $sebagian++;
            } else {
                $terpakai++;
            }
        }
        return [
            'total' => $total,
            'kosong' => $kosongPenuh + $sebagian,
            'kosong_penuh' => $kosongPenuh,
            'sebagian' => $sebagian,
            'terpakai' => $terpakai,
            'gedung' => count(array_unique(array_column($rooms, 'building'))),
        ];
    }
}