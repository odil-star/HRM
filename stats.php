<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/assets/icons.php';
require_once __DIR__ . '/includes/layout.php';

require_manager();

$db    = get_db();
$today = new DateTimeImmutable();

// ── Heatmap data: last 3 months ───────────────────────────────────────────
$hm_start = $today->modify('first day of -2 months');
$hm_end   = $today;

// Total active employees
$total_emp = (int)$db->query("SELECT COUNT(*) FROM employees WHERE is_active=1")->fetchColumn();

// Daily presence counts
$stmt = $db->prepare(
    "SELECT date, COUNT(*) as n FROM attendance
     WHERE date BETWEEN ? AND ? AND status IN ('present','late','remote')
     GROUP BY date"
);
$stmt->execute([$hm_start->format('Y-m-d'), $hm_end->format('Y-m-d')]);
$daily_counts = [];
foreach ($stmt->fetchAll() as $r) {
    $daily_counts[$r['date']] = (int)$r['n'];
}

// ── Top-5 employees by attendance (current month) ─────────────────────────
$cur_prefix = $today->format('Y-m');
$stmt = $db->prepare(
    "SELECT e.id, e.name, e.department, e.avatar_color,
            COUNT(a.id) as present_days
     FROM employees e
     LEFT JOIN attendance a ON a.employee_id=e.id
       AND a.date LIKE ? AND a.status IN ('present','late','remote')
     WHERE e.is_active=1
     GROUP BY e.id
     ORDER BY present_days DESC
     LIMIT 5"
);
$stmt->execute([$cur_prefix . '-%']);
$top5 = $stmt->fetchAll();

// Working days passed this month
$wd_passed = 0;
for ($d = 1; $d <= (int)$today->format('j'); $d++) {
    $date = $today->format('Y-m') . sprintf('-%02d', $d);
    if ((int)(new DateTimeImmutable($date))->format('N') < 6) $wd_passed++;
}
$max_present = max(1, $wd_passed);

// ── Department stats ──────────────────────────────────────────────────────
$dept_stmt = $db->prepare(
    "SELECT e.department,
            COUNT(DISTINCT e.id) as emp_count,
            COUNT(a.id) as present_days
     FROM employees e
     LEFT JOIN attendance a ON a.employee_id=e.id
       AND a.date LIKE ? AND a.status IN ('present','late','remote')
     WHERE e.is_active=1
     GROUP BY e.department
     ORDER BY present_days DESC"
);
$dept_stmt->execute([$cur_prefix . '-%']);
$dept_rows = $dept_stmt->fetchAll();
$dept_colors = ['#6366f1','#10b981','#f59e0b','#22d3ee','#8b5cf6','#ef4444'];

// ── Overall KPI this month ────────────────────────────────────────────────
$kpi = kpi_today();
$stmt2 = $db->prepare(
    "SELECT COUNT(*) FROM attendance WHERE date LIKE ? AND status IN ('present','late','remote')"
);
$stmt2->execute([$cur_prefix . '-%']);
$month_present_total = (int)$stmt2->fetchColumn();
$total_possible      = max(1, $total_emp * $max_present);
$month_pct           = round($month_present_total / $total_possible * 100, 1);

// ── Lateness analytics (current month, schedule-aware) ────────────────────
// Uses active work_schedule if assigned, else falls back to employees.work_start_time
$late_stmt = $db->prepare(
    "SELECT e.id, e.name, e.department, e.avatar_color,
            COUNT(a.id) as late_count,
            SUM(TIMESTAMPDIFF(MINUTE,
                COALESCE(ws.start_time, e.work_start_time),
                a.arrival_time)) as total_late_min
     FROM employees e
     JOIN attendance a ON a.employee_id=e.id AND a.date LIKE ?
     LEFT JOIN work_schedules ws ON ws.id = (
         SELECT id FROM work_schedules ws2
         WHERE ws2.employee_id = e.id
           AND ws2.effective_from <= a.date
           AND (ws2.effective_to IS NULL OR ws2.effective_to >= a.date)
         ORDER BY ws2.effective_from DESC LIMIT 1
     )
     WHERE e.is_active=1
       AND a.arrival_time IS NOT NULL
       AND COALESCE(ws.start_time, e.work_start_time) IS NOT NULL
       AND a.arrival_time > COALESCE(ws.start_time, e.work_start_time)
     GROUP BY e.id
     ORDER BY late_count DESC, total_late_min DESC"
);
$late_stmt->execute([$cur_prefix . '-%']);
$late_rows = $late_stmt->fetchAll();

$late_today_stmt = $db->prepare(
    "SELECT COUNT(*) FROM attendance a
     JOIN employees e ON e.id=a.employee_id
     LEFT JOIN work_schedules ws ON ws.id = (
         SELECT id FROM work_schedules ws2
         WHERE ws2.employee_id = e.id
           AND ws2.effective_from <= a.date
           AND (ws2.effective_to IS NULL OR ws2.effective_to >= a.date)
         ORDER BY ws2.effective_from DESC LIMIT 1
     )
     WHERE a.date=? AND a.arrival_time IS NOT NULL
       AND COALESCE(ws.start_time, e.work_start_time) IS NOT NULL
       AND a.arrival_time > COALESCE(ws.start_time, e.work_start_time)"
);
$late_today_stmt->execute([$today->format('Y-m-d')]);
$late_today_count = (int)$late_today_stmt->fetchColumn();

// ── Overtime analytics (current month, schedule-aware) ────────────────────
$ot_stmt = $db->prepare(
    "SELECT e.id, e.name, e.department, e.avatar_color,
            COUNT(a.id) as ot_count,
            SUM(TIMESTAMPDIFF(MINUTE, a.arrival_time, a.departure_time)
                - ROUND(COALESCE(ws.norm_hours, e.work_norm_hours) * 60)) as total_ot_min
     FROM employees e
     JOIN attendance a ON a.employee_id=e.id AND a.date LIKE ?
     LEFT JOIN work_schedules ws ON ws.id = (
         SELECT id FROM work_schedules ws2
         WHERE ws2.employee_id = e.id
           AND ws2.effective_from <= a.date
           AND (ws2.effective_to IS NULL OR ws2.effective_to >= a.date)
         ORDER BY ws2.effective_from DESC LIMIT 1
     )
     WHERE e.is_active=1
       AND a.arrival_time IS NOT NULL AND a.departure_time IS NOT NULL
       AND COALESCE(ws.norm_hours, e.work_norm_hours) IS NOT NULL
       AND TIMESTAMPDIFF(MINUTE, a.arrival_time, a.departure_time)
           > ROUND(COALESCE(ws.norm_hours, e.work_norm_hours) * 60)
     GROUP BY e.id
     ORDER BY total_ot_min DESC"
);
$ot_stmt->execute([$cur_prefix . '-%']);
$ot_rows = $ot_stmt->fetchAll();

$ot_today_stmt = $db->prepare(
    "SELECT COUNT(*) FROM attendance a
     JOIN employees e ON e.id=a.employee_id
     LEFT JOIN work_schedules ws ON ws.id = (
         SELECT id FROM work_schedules ws2
         WHERE ws2.employee_id = e.id
           AND ws2.effective_from <= a.date
           AND (ws2.effective_to IS NULL OR ws2.effective_to >= a.date)
         ORDER BY ws2.effective_from DESC LIMIT 1
     )
     WHERE a.date=? AND a.arrival_time IS NOT NULL AND a.departure_time IS NOT NULL
       AND COALESCE(ws.norm_hours, e.work_norm_hours) IS NOT NULL
       AND TIMESTAMPDIFF(MINUTE, a.arrival_time, a.departure_time)
           > ROUND(COALESCE(ws.norm_hours, e.work_norm_hours) * 60)"
);
$ot_today_stmt->execute([$today->format('Y-m-d')]);
$ot_today_count = (int)$ot_today_stmt->fetchColumn();

page_start('Аналитика', 'stats');
?>

<!-- Summary KPIs -->
<div class="kpi-grid fade-in" style="grid-template-columns:repeat(3,1fr);margin-bottom:24px">
  <div class="kpi-card">
    <div class="kpi-icon c-indigo"><?= svg('users',22) ?></div>
    <div class="kpi-body">
      <div class="kpi-label">Активных сотрудников</div>
      <div class="kpi-value"><?= $total_emp ?></div>
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-icon c-green"><?= svg('trending-up',22) ?></div>
    <div class="kpi-body">
      <div class="kpi-label">Посещаемость за месяц</div>
      <div class="kpi-value"><?= $month_pct ?>%</div>
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-icon c-yellow"><?= svg('bell',22) ?></div>
    <div class="kpi-body">
      <div class="kpi-label">Ожидают рассмотрения</div>
      <div class="kpi-value"><?= pending_count() ?></div>
    </div>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">

<!-- ── Heatmap ── -->
<div class="card fade-in" style="animation-delay:60ms;grid-column:1/-1">
  <div class="card-header">
    <span class="card-title"><?= svg('calendar',18) ?> Тепловая карта посещаемости</span>
    <span class="text-muted" style="font-size:.75rem">последние 3 месяца</span>
  </div>
  <?php echo render_heatmap($hm_start, $hm_end, $daily_counts, $total_emp); ?>
</div>

<!-- ── Top-5 ── -->
<div class="card fade-in" style="animation-delay:120ms">
  <div class="card-header">
    <span class="card-title"><?= svg('bar-chart',18) ?> Топ-5 по посещаемости</span>
    <span class="text-muted" style="font-size:.72rem"><?= h(month_label((int)$today->format('Y'),(int)$today->format('m'))) ?></span>
  </div>
  <?php foreach ($top5 as $i => $emp):
    $pct  = $max_present > 0 ? round($emp['present_days'] / $max_present * 100) : 0;
    $pct  = min(100, $pct);
    $colors = ['#6366f1','#10b981','#f59e0b','#22d3ee','#8b5cf6'];
    $col  = $colors[$i % count($colors)];
  ?>
  <div class="top5-row">
    <div class="flex-center gap-8 top5-name">
      <span style="color:var(--muted);font-family:'JetBrains Mono',monospace;font-size:.7rem;width:14px"><?= $i+1 ?></span>
      <?= render_avatar($emp['name'], $emp['avatar_color'], 24) ?>
      <span style="font-size:.82rem;font-weight:500"><?= h(explode(' ',$emp['name'])[0]) ?></span>
    </div>
    <div class="top5-bar-wrap">
      <div class="top5-bar-fill" style="width:<?= $pct ?>%;background:<?= $col ?>;transition:width .8s ease <?= $i*100 ?>ms"></div>
    </div>
    <span class="top5-pct"><?= $pct ?>%</span>
  </div>
  <?php endforeach; ?>
</div>

<!-- ── Department stats ── -->
<div class="card fade-in" style="animation-delay:180ms">
  <div class="card-header">
    <span class="card-title"><?= svg('briefcase',18) ?> По отделам</span>
  </div>
  <?php foreach ($dept_rows as $i => $dept):
    $dept_wd  = $dept['emp_count'] * $max_present;
    $dept_pct = $dept_wd > 0 ? round($dept['present_days'] / $dept_wd * 100, 1) : 0;
    $col      = $dept_colors[$i % count($dept_colors)];
  ?>
  <div class="dept-row">
    <div class="dept-row-header">
      <span style="font-weight:600;font-size:.82rem"><?= h($dept['department']) ?></span>
      <span class="mono" style="font-size:.75rem;color:<?= $col ?>"><?= $dept_pct ?>%</span>
    </div>
    <div class="dept-row-bar">
      <div class="dept-row-fill" style="width:<?= $dept_pct ?>%;background:<?= $col ?>;transition:width .8s ease <?= $i*100 ?>ms"></div>
    </div>
    <div style="font-size:.7rem;color:var(--muted);margin-top:3px"><?= $dept['emp_count'] ?> чел. · <?= $dept['present_days'] ?> явок</div>
  </div>
  <?php endforeach; ?>
</div>

</div>

<!-- ── Lateness & Overtime ── -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:20px">

<!-- Lateness card -->
<div class="card fade-in" style="animation-delay:240ms">
  <div class="card-header">
    <span class="card-title"><?= svg('timer',18) ?> Опоздания</span>
    <span class="text-muted" style="font-size:.72rem"><?= h(month_label((int)$today->format('Y'),(int)$today->format('m'))) ?></span>
  </div>

  <div class="flex gap-16" style="margin-bottom:16px">
    <div style="text-align:center;flex:1;padding:12px 0;background:var(--surface2);border-radius:10px">
      <div style="font-size:1.6rem;font-weight:700;font-family:'JetBrains Mono',monospace;color:var(--warning)"><?= $late_today_count ?></div>
      <div style="font-size:.7rem;color:var(--muted);margin-top:2px">Сегодня</div>
    </div>
    <div style="text-align:center;flex:1;padding:12px 0;background:var(--surface2);border-radius:10px">
      <div style="font-size:1.6rem;font-weight:700;font-family:'JetBrains Mono',monospace;color:var(--warning)"><?= array_sum(array_column($late_rows, 'late_count')) ?></div>
      <div style="font-size:.7rem;color:var(--muted);margin-top:2px">За месяц</div>
    </div>
  </div>

  <?php if (empty($late_rows)): ?>
  <div style="text-align:center;padding:20px;color:var(--muted);font-size:.82rem">
    <?= svg('check-circle',20) ?><br>Опозданий в этом месяце нет
  </div>
  <?php else: ?>
  <?php foreach ($late_rows as $i => $row):
    $lm = (int)($row['total_late_min'] ?? 0);
  ?>
  <div class="top5-row" style="margin-bottom:10px">
    <div class="flex-center gap-8 top5-name">
      <span style="color:var(--muted);font-family:'JetBrains Mono',monospace;font-size:.7rem;width:14px"><?= $i+1 ?></span>
      <?= render_avatar($row['name'], $row['avatar_color'], 24) ?>
      <div>
        <div style="font-size:.8rem;font-weight:500"><?= h(explode(' ',$row['name'])[0]) ?></div>
        <div style="font-size:.7rem;color:var(--muted)"><?= $row['late_count'] ?> раз · <?= h(fmt_duration($lm)) ?></div>
      </div>
    </div>
    <span class="time-chip late" style="font-size:.7rem">+<?= h(fmt_duration($lm)) ?></span>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<!-- Overtime card -->
<div class="card fade-in" style="animation-delay:300ms">
  <div class="card-header">
    <span class="card-title"><?= svg('star',18) ?> Переработки</span>
    <span class="text-muted" style="font-size:.72rem"><?= h(month_label((int)$today->format('Y'),(int)$today->format('m'))) ?></span>
  </div>

  <div class="flex gap-16" style="margin-bottom:16px">
    <div style="text-align:center;flex:1;padding:12px 0;background:var(--surface2);border-radius:10px">
      <div style="font-size:1.6rem;font-weight:700;font-family:'JetBrains Mono',monospace;color:var(--accent)"><?= $ot_today_count ?></div>
      <div style="font-size:.7rem;color:var(--muted);margin-top:2px">Сегодня</div>
    </div>
    <div style="text-align:center;flex:1;padding:12px 0;background:var(--surface2);border-radius:10px">
      <?php $total_ot = (int)array_sum(array_column($ot_rows, 'total_ot_min')); ?>
      <div style="font-size:1.6rem;font-weight:700;font-family:'JetBrains Mono',monospace;color:var(--accent)"><?= h(fmt_duration($total_ot)) ?></div>
      <div style="font-size:.7rem;color:var(--muted);margin-top:2px">За месяц</div>
    </div>
  </div>

  <?php if (empty($ot_rows)): ?>
  <div style="text-align:center;padding:20px;color:var(--muted);font-size:.82rem">
    <?= svg('star',20) ?><br>Переработок в этом месяце нет
  </div>
  <?php else: ?>
  <?php foreach ($ot_rows as $i => $row):
    $om = (int)($row['total_ot_min'] ?? 0);
  ?>
  <div class="top5-row" style="margin-bottom:10px">
    <div class="flex-center gap-8 top5-name">
      <span style="color:var(--muted);font-family:'JetBrains Mono',monospace;font-size:.7rem;width:14px"><?= $i+1 ?></span>
      <?= render_avatar($row['name'], $row['avatar_color'], 24) ?>
      <div>
        <div style="font-size:.8rem;font-weight:500"><?= h(explode(' ',$row['name'])[0]) ?></div>
        <div style="font-size:.7rem;color:var(--muted)"><?= $row['ot_count'] ?> дней</div>
      </div>
    </div>
    <span class="time-chip overtime" style="font-size:.7rem">+<?= h(fmt_duration($om)) ?></span>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

</div>

<?php
page_end();

// ── Heatmap renderer ──────────────────────────────────────────────────────
function render_heatmap(
    DateTimeImmutable $start,
    DateTimeImmutable $end,
    array $daily,
    int $total_emp
): string {
    // Align start to Monday
    $dow_start = (int)$start->format('N'); // 1=Mon
    $pad_days  = $dow_start - 1;
    $cur       = $start->modify("-{$pad_days} days");

    $cell   = 14; // cell size
    $gap    = 3;
    $step   = $cell + $gap;
    $rows   = 7;  // Mon-Sun

    // Collect weeks
    $weeks  = [];
    $week   = [];
    $day    = clone $cur;

    while ($day <= $end) {
        if (count($week) === 7) { $weeks[] = $week; $week = []; }
        $dateStr = $day->format('Y-m-d');
        $week[] = [
            'date'   => $dateStr,
            'count'  => $daily[$dateStr] ?? -1, // -1 = padding
            'padded' => $day < $start || $day > $end,
        ];
        $day = $day->modify('+1 day');
    }
    if (!empty($week)) {
        while (count($week) < 7) {
            $week[] = ['date' => '', 'count' => -1, 'padded' => true];
        }
        $weeks[] = $week;
    }

    $num_weeks = count($weeks);
    $svg_w = $num_weeks * $step + 32; // +32 for day labels
    $svg_h = $rows * $step + 40;      // +40 for month labels

    $out  = '<div class="heatmap-wrap"><svg class="heatmap-svg" width="' . $svg_w . '" height="' . $svg_h . '" viewBox="0 0 ' . $svg_w . ' ' . $svg_h . '">';

    // Day labels (Mon, Wed, Fri)
    $day_abbr = ['Пн','Вт','Ср','Чт','Пт','Сб','Вс'];
    foreach ([0, 2, 4] as $r) {
        $y = 30 + $r * $step + $cell / 2 + 1;
        $out .= '<text x="0" y="' . $y . '" font-size="9" fill="#64748b" font-family="Inter,sans-serif">' . $day_abbr[$r] . '</text>';
    }

    // Month labels
    $last_month = '';
    foreach ($weeks as $wi => $week) {
        $first_valid = null;
        foreach ($week as $cell_data) {
            if (!$cell_data['padded'] && $cell_data['date']) { $first_valid = $cell_data['date']; break; }
        }
        if ($first_valid) {
            $m = substr($first_valid, 5, 2);
            $months_abbr = ['','Янв','Фев','Мар','Апр','Май','Июн','Июл','Авг','Сен','Окт','Ноя','Дек'];
            if ($m !== $last_month) {
                $x = 32 + $wi * $step;
                $out .= '<text x="' . $x . '" y="14" font-size="10" fill="#94a3b8" font-family="Inter,sans-serif">' . $months_abbr[(int)$m] . '</text>';
                $last_month = $m;
            }
        }
    }

    // Cells
    foreach ($weeks as $wi => $week) {
        foreach ($week as $ri => $cell_data) {
            $x = 32 + $wi * $step;
            $y = 20 + $ri * $step;
            if ($cell_data['padded'] || !$cell_data['date']) {
                $out .= '<rect x="' . $x . '" y="' . $y . '" width="' . $cell . '" height="' . $cell . '" rx="2" fill="#1a1d27"/>';
                continue;
            }

            $cnt = $cell_data['count'];
            $dow = (int)(new DateTimeImmutable($cell_data['date']))->format('N');
            if ($dow >= 6) {
                // Weekend
                $out .= '<rect x="' . $x . '" y="' . $y . '" width="' . $cell . '" height="' . $cell . '" rx="2" fill="#15182400" opacity="0.3"/>';
                continue;
            }

            $pct   = $total_emp > 0 ? $cnt / $total_emp : 0;
            $color = heatmap_color($pct);
            $tip   = $cell_data['date'] . ': ' . ($cnt < 0 ? '—' : $cnt . '/' . $total_emp);

            $out .= '<rect x="' . $x . '" y="' . $y . '" width="' . $cell . '" height="' . $cell . '" rx="2" fill="' . $color . '">';
            $out .= '<title>' . htmlspecialchars($tip) . '</title>';
            $out .= '</rect>';
        }
    }

    $out .= '</svg>';

    // Legend
    $out .= '<div style="display:flex;align-items:center;gap:6px;margin-top:10px;font-size:.72rem;color:#64748b">';
    $out .= '<span>Меньше</span>';
    foreach ([0, 0.25, 0.5, 0.75, 1.0] as $v) {
        $out .= '<svg width="14" height="14"><rect width="14" height="14" rx="2" fill="' . heatmap_color($v) . '"/></svg>';
    }
    $out .= '<span>Больше</span></div>';
    $out .= '</div>';
    return $out;
}

function heatmap_color(float $pct): string {
    if ($pct <= 0)    return '#1e293b';
    if ($pct < 0.25)  return '#1e3a5f';
    if ($pct < 0.5)   return '#1d4ed8';
    if ($pct < 0.75)  return '#2563eb';
    return '#6366f1';
}
