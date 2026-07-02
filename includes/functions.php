<?php
declare(strict_types=1);

// ── Status meta ──────────────────────────────────────────────────────────────

function status_info(string $status): array {
    return match ($status) {
        'present'  => ['label' => 'Пришёл',    'short' => 'П',  'icon' => 'check-circle', 'css' => 'st-present',  'color' => '#10b981'],
        'late'     => ['label' => 'Опоздал',   'short' => 'O',  'icon' => 'clock',        'css' => 'st-late',     'color' => '#f59e0b'],
        'absent'   => ['label' => 'Прогул',    'short' => 'Пр', 'icon' => 'x-circle',     'css' => 'st-absent',   'color' => '#ef4444'],
        'sick'     => ['label' => 'Больничный','short' => 'Б',  'icon' => 'hospital',     'css' => 'st-sick',     'color' => '#3b82f6'],
        'vacation' => ['label' => 'Отпуск',    'short' => 'От', 'icon' => 'beach',        'css' => 'st-vacation', 'color' => '#22d3ee'],
        'remote'        => ['label' => 'Удалёнка',    'short' => 'У',   'icon' => 'monitor',   'css' => 'st-remote',        'color' => '#8b5cf6'],
        'business_trip' => ['label' => 'Командировка','short' => 'Км',  'icon' => 'briefcase', 'css' => 'st-business_trip', 'color' => '#f97316'],
        'day_off'       => ['label' => 'Отгул',       'short' => 'Отг', 'icon' => 'coffee',    'css' => 'st-day_off',       'color' => '#06b6d4'],
        default         => ['label' => 'Не отмечено', 'short' => '—',   'icon' => '',          'css' => 'st-none',          'color' => '#334155'],
    };
}

function next_status(string $current): string {
    $cycle = ['present', 'late', 'absent', 'sick', 'vacation', 'remote', 'business_trip', 'day_off'];
    $idx   = array_search($current, $cycle, true);
    if ($idx === false) return 'present';
    $next = ($idx + 1) % count($cycle);
    return $cycle[$next];
}

// ── Avatar ───────────────────────────────────────────────────────────────────

function avatar_initials(string $name): string {
    $parts = array_filter(explode(' ', $name));
    $init  = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $init .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $init ?: '??';
}

// ── Date helpers ─────────────────────────────────────────────────────────────

function parse_month(string $param = ''): array {
    if (preg_match('/^(\d{4})-(\d{2})$/', $param, $m)) {
        return [(int)$m[1], (int)$m[2]];
    }
    return [(int)date('Y'), (int)date('m')];
}

function month_label(int $year, int $month): string {
    $names = ['','Январь','Февраль','Март','Апрель','Май','Июнь',
              'Июль','Август','Сентябрь','Октябрь','Ноябрь','Декабрь'];
    return ($names[$month] ?? '') . ' ' . $year;
}

function day_name_short(int $dow): string { // 1=Mon..7=Sun
    return ['','Пн','Вт','Ср','Чт','Пт','Сб','Вс'][$dow] ?? '';
}

function month_names_ru(): array {
    return ['','января','февраля','марта','апреля','мая','июня',
            'июля','августа','сентября','октября','ноября','декабря'];
}

function working_days_in_range(string $from, string $to): int {
    $d   = new DateTimeImmutable($from);
    $end = new DateTimeImmutable($to);
    $n   = 0;
    while ($d <= $end) {
        if ((int)$d->format('N') < 6) $n++;
        $d = $d->modify('+1 day');
    }
    return $n;
}

// ── Stats helpers ─────────────────────────────────────────────────────────────

function pending_count(): int {
    return (int)get_db()->query("SELECT COUNT(*) FROM requests WHERE status='pending'")->fetchColumn();
}

function kpi_today(): array {
    $db    = get_db();
    $today = date('Y-m-d');

    $total   = (int)$db->query("SELECT COUNT(*) FROM employees WHERE is_active=1")->fetchColumn();
    $present = (int)$db->prepare("SELECT COUNT(*) FROM attendance WHERE date=? AND status IN ('present','late','remote')")->execute([$today]) ? 0 : 0;

    $stmt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE date=? AND status IN ('present','late','remote')");
    $stmt->execute([$today]);
    $present = (int)$stmt->fetchColumn();

    $stmt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE date=? AND status='sick'");
    $stmt->execute([$today]);
    $sick = (int)$stmt->fetchColumn();

    $stmt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE date=? AND status='vacation'");
    $stmt->execute([$today]);
    $vacation = (int)$stmt->fetchColumn();

    $stmt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE date=? AND status='absent'");
    $stmt->execute([$today]);
    $absent = (int)$stmt->fetchColumn();

    return compact('total', 'present', 'sick', 'vacation', 'absent');
}

// Returns last $days statuses for an employee as array of status strings (oldest first)
function employee_sparkline_data(int $empId, int $days = 30): array {
    $db   = get_db();
    $from = date('Y-m-d', strtotime("-{$days} days"));
    $stmt = $db->prepare(
        "SELECT date, status FROM attendance
         WHERE employee_id = ? AND date >= ?
         ORDER BY date ASC"
    );
    $stmt->execute([$empId, $from]);
    $rows = $stmt->fetchAll();
    $map  = [];
    foreach ($rows as $r) $map[$r['date']] = $r['status'];

    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-{$i} days"));
        $out[] = $map[$date] ?? '';
    }
    return $out;
}

function attendance_percent(int $empId, int $year, int $month): float {
    $db      = get_db();
    $prefix  = sprintf('%04d-%02d', $year, $month);
    $today   = date('Y-m-d');
    $days_in = (int)date('t', mktime(0, 0, 0, $month, 1, $year));

    $workdays = 0;
    $present  = 0;
    for ($d = 1; $d <= $days_in; $d++) {
        $date = sprintf('%s-%02d', $prefix, $d);
        if ($date > $today) break;
        if ((int)(new DateTimeImmutable($date))->format('N') >= 6) continue;
        $workdays++;
    }
    if ($workdays === 0) return 0.0;

    $stmt = $db->prepare(
        "SELECT COUNT(*) FROM attendance
         WHERE employee_id=? AND date LIKE ? AND status IN ('present','late','remote')"
    );
    $stmt->execute([$empId, $prefix . '-%']);
    $present = (int)$stmt->fetchColumn();

    return round(min($present / $workdays, 1) * 100, 1);
}

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ── Birthday helpers ──────────────────────────────────────────────────────

function birthdays_today(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $md   = date('m-d');
    $stmt = get_db()->prepare(
        "SELECT * FROM employees WHERE is_active=1 AND birth_date IS NOT NULL
         AND DATE_FORMAT(birth_date,'%m-%d')=? ORDER BY name"
    );
    $stmt->execute([$md]);
    $cache = $stmt->fetchAll();
    return $cache;
}

function age_turning(string $birth_date): int {
    return (int)date('Y') - (int)substr($birth_date, 0, 4);
}

// ── Holiday helpers ───────────────────────────────────────────────────────

function get_holidays_for_month(int $year, int $month, PDO $db): array {
    $mStr = sprintf('%02d', $month);
    $rows = $db->query("SELECT name, is_annual, month_day, date FROM holidays")->fetchAll();
    $out  = [];
    foreach ($rows as $h) {
        if ($h['is_annual']) {
            if (substr((string)$h['month_day'], 0, 2) === $mStr) {
                $out[sprintf('%04d-%s', $year, $h['month_day'])] = $h['name'];
            }
        } else {
            $d = (string)$h['date'];
            if (substr($d, 0, 7) === sprintf('%04d-%02d', $year, $month)) {
                $out[$d] = $h['name'];
            }
        }
    }
    return $out; // [date => holiday_name]
}

function get_all_holidays_for_year(int $year, PDO $db): array {
    $rows = $db->query("SELECT name, is_annual, month_day, date FROM holidays")->fetchAll();
    $out  = [];
    foreach ($rows as $h) {
        if ($h['is_annual']) {
            $out[sprintf('%04d-%s', $year, $h['month_day'])] = $h['name'];
        } else {
            $out[(string)$h['date']] = $h['name'];
        }
    }
    return $out;
}

// ── Time / lateness helpers ───────────────────────────────────────────────

function lateness_min(string $arrival, string $work_start): int {
    $arr = strtotime('1970-01-01 ' . $arrival);
    $ws  = strtotime('1970-01-01 ' . $work_start);
    return (int)round(($arr - $ws) / 60);
}

function overtime_min(string $arrival, string $departure, float $norm_hours): int {
    $arr    = strtotime('1970-01-01 ' . $arrival);
    $dep    = strtotime('1970-01-01 ' . $departure);
    $worked = (int)round(($dep - $arr) / 60);
    return $worked - (int)round($norm_hours * 60);
}

function fmt_duration(int $minutes): string {
    if ($minutes < 0) $minutes = -$minutes;
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    if ($h > 0 && $m > 0) return "{$h}ч {$m}м";
    if ($h > 0) return "{$h}ч";
    return "{$m}м";
}

// ── Work schedule helpers ─────────────────────────────────────────────────

function get_active_schedule(int $emp_id, string $date, PDO $db): ?array {
    $stmt = $db->prepare(
        "SELECT * FROM work_schedules
         WHERE employee_id=? AND effective_from<=?
           AND (effective_to IS NULL OR effective_to>=?)
         ORDER BY effective_from DESC LIMIT 1"
    );
    $stmt->execute([$emp_id, $date, $date]);
    return $stmt->fetch() ?: null;
}

function get_active_schedules_batch(array $emp_ids, string $date, PDO $db): array {
    if (empty($emp_ids)) return [];
    $ph     = implode(',', array_fill(0, count($emp_ids), '?'));
    $params = $emp_ids;
    $params[] = $date;
    $params[] = $date;
    $stmt = $db->prepare(
        "SELECT * FROM work_schedules ws
         WHERE ws.employee_id IN ($ph)
           AND ws.effective_from <= ?
           AND (ws.effective_to IS NULL OR ws.effective_to >= ?)
         ORDER BY ws.employee_id, ws.effective_from DESC"
    );
    $stmt->execute($params);
    $result = [];
    foreach ($stmt->fetchAll() as $row) {
        $eid = (int)$row['employee_id'];
        if (!isset($result[$eid])) $result[$eid] = $row; // first = latest per employee
    }
    return $result;
}

const WEEKDAY_NAMES = ['Пн','Вт','Ср','Чт','Пт','Сб','Вс'];
const SCHEDULE_TYPE_LABELS = [
    '5/2'        => '5/2 (Пн–Пт)',
    '6/1'        => '6/1 (Пн–Сб)',
    '2/2'        => '2/2 (посменно)',
    'shift'      => 'Сменный',
    'individual' => 'Индивидуальный',
];

function workdays_label(int $mask): string {
    $days = [];
    for ($i = 0; $i < 7; $i++) {
        if ($mask & (1 << $i)) $days[] = WEEKDAY_NAMES[$i];
    }
    return implode(', ', $days) ?: '—';
}

function workdays_count(int $mask): int {
    return substr_count(decbin($mask), '1');
}

function is_workday_by_schedule(int $mask, string $date): bool {
    $dow = (int)(new DateTimeImmutable($date))->format('N') - 1; // 0=Mon..6=Sun
    return (bool)($mask & (1 << $dow));
}

// ── KPI helpers ───────────────────────────────────────────────────────────

function kpi_completion(float $target, float $actual): float {
    if ($target <= 0) return 0.0;
    return min(100.0, round($actual / $target * 100, 1));
}

function kpi_status_info(float $pct): array {
    if ($pct >= 100) return ['label' => 'Отлично',            'css' => 'kpi-excellent', 'color' => '#10b981'];
    if ($pct >= 80)  return ['label' => 'Хорошо',             'css' => 'kpi-good',      'color' => '#6366f1'];
    if ($pct >= 50)  return ['label' => 'Удовлетворительно',  'css' => 'kpi-ok',        'color' => '#f59e0b'];
    return                  ['label' => 'Требует внимания',   'css' => 'kpi-bad',       'color' => '#ef4444'];
}

function employee_kpi_summary(int $emp_id, string $period_start, PDO $db): array {
    $stmt = $db->prepare(
        "SELECT target_value, actual_value, weight FROM kpis
         WHERE employee_id=? AND period_start=?"
    );
    $stmt->execute([$emp_id, $period_start]);
    $rows = $stmt->fetchAll();
    if (empty($rows)) return ['total_pct' => 0.0, 'count' => 0, 'weight_sum' => 0.0];
    $weighted   = 0.0;
    $weight_sum = 0.0;
    foreach ($rows as $r) {
        $pct         = kpi_completion((float)$r['target_value'], (float)$r['actual_value']);
        $weighted   += $pct * (float)$r['weight'];
        $weight_sum += (float)$r['weight'];
    }
    $total = $weight_sum > 0 ? $weighted / $weight_sum : 0.0;
    return ['total_pct' => round($total, 1), 'count' => count($rows), 'weight_sum' => round($weight_sum, 2)];
}

function kpi_period_start(string $period, ?string $ref_date = null): string {
    $ref = $ref_date ? new DateTimeImmutable($ref_date) : new DateTimeImmutable();
    return match ($period) {
        'week'    => $ref->modify('monday this week')->format('Y-m-d'),
        'month'   => $ref->format('Y-m-01'),
        'quarter' => $ref->format('Y-') . sprintf('%02d', (int)(ceil((int)$ref->format('m') / 3) - 1) * 3 + 1) . '-01',
        'year'    => $ref->format('Y-01-01'),
        default   => $ref->format('Y-m-01'),
    };
}
