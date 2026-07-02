<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/json');

// Только руководитель/администратор может менять статусы посещаемости
if (!is_logged_in() || (!is_manager() && !is_admin())) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Forbidden']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

verify_csrf();

$employee_id   = (int)($_POST['employee_id'] ?? 0);
$date          = trim($_POST['date'] ?? '');
$status        = trim($_POST['status'] ?? '');
$note          = mb_substr(trim($_POST['note'] ?? ''), 0, 255);
$arrival_raw   = trim($_POST['arrival_time'] ?? '');
$departure_raw = trim($_POST['departure_time'] ?? '');

$valid_statuses = ['present', 'absent', 'sick', 'vacation', 'late', 'remote',
                   'business_trip', 'day_off', ''];

// Validate TIME format (HH:MM or HH:MM:SS) or empty
function parse_time(string $t): ?string {
    if ($t === '') return null;
    if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $t)) return $t;
    return null;
}

$arrival_time   = parse_time($arrival_raw);
$departure_time = parse_time($departure_raw);

if ($employee_id <= 0
    || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
    || !in_array($status, $valid_statuses, true)) {
    echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
    exit;
}

try {
    $db = get_db();

    // Verify employee exists, and load active schedule for the target date
    $emp_stmt = $db->prepare(
        "SELECT e.id, e.work_start_time, e.work_norm_hours,
                ws.start_time AS sched_start, ws.norm_hours AS sched_norm
         FROM employees e
         LEFT JOIN work_schedules ws ON ws.id = (
             SELECT id FROM work_schedules ws2
             WHERE ws2.employee_id = e.id
               AND ws2.effective_from <= ?
               AND (ws2.effective_to IS NULL OR ws2.effective_to >= ?)
             ORDER BY ws2.effective_from DESC LIMIT 1
         )
         WHERE e.id=? AND e.is_active=1"
    );
    $emp_stmt->execute([$date, $date, $employee_id]);
    $emp = $emp_stmt->fetch();
    if (!$emp) {
        echo json_encode(['success' => false, 'error' => 'Employee not found']);
        exit;
    }
    // Use schedule values when available, fall back to employee defaults
    $emp['work_start_time'] = $emp['sched_start'] ?? $emp['work_start_time'];
    $emp['work_norm_hours'] = $emp['sched_norm']  ?? $emp['work_norm_hours'];

    if ($status === '') {
        $db->prepare("DELETE FROM attendance WHERE employee_id=? AND date=?")
           ->execute([$employee_id, $date]);
    } else {
        $db->prepare(
            "INSERT INTO attendance (employee_id, date, status, note, arrival_time, departure_time, marked_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
               status         = VALUES(status),
               note           = VALUES(note),
               arrival_time   = VALUES(arrival_time),
               departure_time = VALUES(departure_time),
               marked_at      = NOW()"
        )->execute([$employee_id, $date, $status, $note, $arrival_time, $departure_time]);
    }

    $info = status_info($status);

    // Calculate lateness / overtime
    $late_min = null;
    $ot_min   = null;

    if ($arrival_time && $emp['work_start_time']) {
        $lm = lateness_min($arrival_time, $emp['work_start_time']);
        if ($lm > 0) $late_min = $lm;
    }
    if ($arrival_time && $departure_time) {
        $ot = overtime_min($arrival_time, $departure_time, (float)($emp['work_norm_hours'] ?? 8));
        if ($ot > 0) $ot_min = $ot;
    }

    echo json_encode([
        'success'       => true,
        'status'        => $status,
        'label'         => $info['label'],
        'short'         => $info['short'],
        'css'           => $info['css'],
        'icon'          => $info['icon'],
        'arrival_time'  => $arrival_time,
        'departure_time'=> $departure_time,
        'late_min'      => $late_min,
        'overtime_min'  => $ot_min,
        'late_fmt'      => $late_min !== null ? fmt_duration($late_min) : null,
        'ot_fmt'        => $ot_min  !== null ? fmt_duration($ot_min)  : null,
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'DB error']);
}
