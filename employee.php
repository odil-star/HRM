<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/assets/icons.php';
require_once __DIR__ . '/includes/layout.php';

require_login();

$db = get_db();
$me = current_user();
$is_mgr_or_hr = is_manager() || is_admin() || is_hr();

// Determine which employee to show
$emp_id = (int)($_GET['id'] ?? 0);
if ($emp_id <= 0) {
    $emp_id = (int)($me['employee_id'] ?? 0);
    if ($emp_id <= 0) { header('Location: my-requests.php'); exit; }
}

// Employees can only view their own profile
if (!$is_mgr_or_hr && (int)($me['employee_id'] ?? 0) !== $emp_id) {
    header('Location: my-requests.php'); exit;
}

// Fetch employee with manager name
$stmt = $db->prepare(
    "SELECT e.*, m.name AS manager_name FROM employees e
     LEFT JOIN employees m ON m.id = e.manager_id
     WHERE e.id = ?"
);
$stmt->execute([$emp_id]);
$emp = $stmt->fetch();
if (!$emp) { header('Location: employees.php'); exit; }

// Fetch linked user account
$usr_stmt = $db->prepare("SELECT username, role, is_active FROM users WHERE employee_id = ? LIMIT 1");
$usr_stmt->execute([$emp_id]);
$usr = $usr_stmt->fetch();

// ── Statistics ────────────────────────────────────────────────────────────
$year  = (int)date('Y');
$month = (int)date('m');
$today = date('Y-m-d');
$prefix = sprintf('%04d-%02d', $year, $month);

// Month attendance stats
$att_rows = $db->prepare(
    "SELECT date, status, arrival_time, departure_time, note FROM attendance
     WHERE employee_id=? AND date LIKE ? ORDER BY date"
)->execute([$emp_id, $prefix . '-%']) ? null : null; // placeholder

$att_stmt = $db->prepare(
    "SELECT date, status, arrival_time, departure_time, note
     FROM attendance WHERE employee_id=? AND date LIKE ? ORDER BY date DESC"
);
$att_stmt->execute([$emp_id, $prefix . '-%']);
$month_att = $att_stmt->fetchAll();

// Annual stats
$year_stmt = $db->prepare(
    "SELECT status, COUNT(*) as cnt FROM attendance
     WHERE employee_id=? AND date LIKE ? GROUP BY status"
);
$year_stmt->execute([$emp_id, $year . '-%']);
$year_stats = [];
foreach ($year_stmt->fetchAll() as $r) $year_stats[$r['status']] = (int)$r['cnt'];

$remote_days   = $year_stats['remote']   ?? 0;
$vacation_days = $year_stats['vacation'] ?? 0;
$sick_days     = $year_stats['sick']     ?? 0;
$absent_days   = $year_stats['absent']   ?? 0;

// Lateness / overtime for current month
$late_count = 0;
$late_total_min = 0;
$ot_total_min   = 0;
foreach ($month_att as $row) {
    if ($row['arrival_time'] && $emp['work_start_time']) {
        $lm = lateness_min($row['arrival_time'], $emp['work_start_time']);
        if ($lm > 0) { $late_count++; $late_total_min += $lm; }
    }
    if ($row['arrival_time'] && $row['departure_time']) {
        $ot = overtime_min($row['arrival_time'], $row['departure_time'], (float)($emp['work_norm_hours'] ?? 8));
        if ($ot > 0) $ot_total_min += $ot;
    }
}

// Attendance percent this month
$monthly_pct = attendance_percent($emp_id, $year, $month);

// Vacation days used this year
$vac_used = $vacation_days + ($year_stats['day_off'] ?? 0);
$vac_total = (int)($emp['vacation_days_total'] ?? 28);
$vac_left  = max(0, $vac_total - $vac_used);

// Requests history
$req_stmt = $db->prepare(
    "SELECT * FROM requests WHERE employee_id=? ORDER BY created_at DESC LIMIT 30"
);
$req_stmt->execute([$emp_id]);
$requests = $req_stmt->fetchAll();

// Recent attendance history (last 60 records)
$hist_stmt = $db->prepare(
    "SELECT date, status, note, arrival_time, departure_time, marked_at
     FROM attendance WHERE employee_id=? ORDER BY date DESC LIMIT 60"
);
$hist_stmt->execute([$emp_id]);
$att_history = $hist_stmt->fetchAll();

// Active work schedule
$active_schedule = get_active_schedule($emp_id, $today, $db);
// Use schedule for lateness/overtime if available
$work_start_time = $active_schedule ? (string)$active_schedule['start_time'] : (string)($emp['work_start_time'] ?? '09:00:00');
$work_norm_hours = $active_schedule ? (float)$active_schedule['norm_hours'] : (float)($emp['work_norm_hours'] ?? 8.0);

// Recalculate lateness / overtime using schedule values
$late_count = 0;
$late_total_min = 0;
$ot_total_min   = 0;
foreach ($month_att as $row) {
    if ($row['arrival_time'] && $work_start_time) {
        $lm = lateness_min($row['arrival_time'], $work_start_time);
        if ($lm > 0) { $late_count++; $late_total_min += $lm; }
    }
    if ($row['arrival_time'] && $row['departure_time']) {
        $ot = overtime_min($row['arrival_time'], $row['departure_time'], $work_norm_hours);
        if ($ot > 0) $ot_total_min += $ot;
    }
}

// KPI for current month
$kpi_period_start = date('Y-m-01');
$emp_kpi_summary  = employee_kpi_summary($emp_id, $kpi_period_start, $db);
$_kpi_stmt = $db->prepare(
    "SELECT * FROM kpis WHERE employee_id=? AND period_start=? ORDER BY weight DESC"
);
$_kpi_stmt->execute([$emp_id, $kpi_period_start]);
$emp_kpis = $_kpi_stmt->fetchAll();

// Age
$age = 0;
if (!empty($emp['birth_date'])) {
    $age = age_turning((string)$emp['birth_date']);
}

// Role label
$role_labels = [
    'employee' => 'Сотрудник',
    'manager'  => 'Руководитель',
    'hr'       => 'HR специалист',
    'admin'    => 'Администратор',
];
$role_lbl = $role_labels[$usr['role'] ?? 'employee'] ?? 'Сотрудник';

// Current status (today's attendance)
$today_stmt = $db->prepare("SELECT status FROM attendance WHERE employee_id=? AND date=?");
$today_stmt->execute([$emp_id, $today]);
$today_status = $today_stmt->fetchColumn() ?: '';
$today_inf    = status_info($today_status);

page_start(h($emp['name']), 'employees');
?>

<!-- Profile hero -->
<div class="profile-hero fade-in">
  <?= render_avatar($emp['name'], $emp['avatar_color'] ?? '#6366f1', 72) ?>
  <div class="profile-hero-info">
    <div class="profile-hero-name"><?= h($emp['name']) ?></div>
    <div class="profile-hero-sub">
      <?= h($emp['position'] ?: '—') ?> · <?= h($emp['department'] ?? '—') ?>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <?php if ($today_status): ?>
      <span class="badge-pill bp-<?= $today_status ?>"><?= h($today_inf['label']) ?></span>
      <?php endif; ?>
      <?php if ($emp['is_active']): ?>
      <span class="badge-pill" style="background:rgba(16,185,129,.15);color:#6ee7b7">Активен</span>
      <?php else: ?>
      <span class="badge-pill" style="background:rgba(239,68,68,.15);color:#fca5a5">Архив</span>
      <?php endif; ?>
    </div>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap;margin-left:auto">
    <?= svg_arc($monthly_pct, 64, $monthly_pct >= 80 ? '#10b981' : ($monthly_pct >= 50 ? '#f59e0b' : '#ef4444')) ?>
    <?php if ($is_mgr_or_hr): ?>
    <a href="employees.php" class="btn btn-ghost btn-sm" style="align-self:flex-start">
      <?= svg('arrow-left',14) ?> Назад
    </a>
    <?php endif; ?>
  </div>
</div>

<!-- Tabs -->
<div class="profile-tabs-nav fade-in" style="animation-delay:60ms">
  <button class="profile-tab-btn active" onclick="switchTab('info',this)">Основная информация</button>
  <button class="profile-tab-btn" onclick="switchTab('work',this)">Рабочая информация</button>
  <button class="profile-tab-btn" onclick="switchTab('stats',this)">Статистика</button>
  <button class="profile-tab-btn" onclick="switchTab('history',this)">История</button>
  <button class="profile-tab-btn" onclick="switchTab('kpi',this)"><?= svg('target',13) ?> KPI</button>
</div>

<!-- ── Tab: Info ── -->
<div class="profile-tab-panel active fade-in" id="tab-info" style="animation-delay:80ms">
  <div class="pf-grid">
    <div class="pf-field">
      <div class="pf-label"><?= svg('hash',12) ?> Табельный номер</div>
      <div class="pf-value mono"><?= $emp['employee_number'] !== '' ? h($emp['employee_number']) : '—' ?></div>
    </div>
    <div class="pf-field">
      <div class="pf-label"><?= svg('briefcase',12) ?> Должность</div>
      <div class="pf-value"><?= h($emp['position'] ?: '—') ?></div>
    </div>
    <div class="pf-field">
      <div class="pf-label"><?= svg('users',12) ?> Отдел</div>
      <div class="pf-value"><?= h($emp['department'] ?? '—') ?></div>
    </div>
    <div class="pf-field">
      <div class="pf-label"><?= svg('user',12) ?> Руководитель</div>
      <div class="pf-value"><?= $emp['manager_name'] ? h($emp['manager_name']) : 'Администратор' ?></div>
    </div>
    <div class="pf-field">
      <div class="pf-label"><?= svg('star',12) ?> Роль в системе</div>
      <div class="pf-value"><?= $usr ? h($role_lbl) : 'Нет аккаунта' ?></div>
    </div>
    <div class="pf-field">
      <div class="pf-label"><?= svg('phone',12) ?> Телефон</div>
      <div class="pf-value"><?= $emp['phone'] !== '' ? h($emp['phone']) : '—' ?></div>
    </div>
    <div class="pf-field">
      <div class="pf-label"><?= svg('mail',12) ?> Email</div>
      <div class="pf-value"><?= $emp['email'] !== '' ? h($emp['email']) : '—' ?></div>
    </div>
    <div class="pf-field">
      <div class="pf-label"><?= svg('cake',12) ?> Дата рождения</div>
      <div class="pf-value">
        <?php if ($emp['birth_date']): ?>
          <?= date('d.m.Y', strtotime($emp['birth_date'])) ?>
          <?php if ($age > 0): ?><span style="color:var(--muted);font-size:.8em"> (<?= $age ?> лет)</span><?php endif; ?>
        <?php else: ?>—<?php endif; ?>
      </div>
    </div>
    <div class="pf-field">
      <div class="pf-label"><?= svg('calendar',12) ?> Дата приёма</div>
      <div class="pf-value">
        <?= $emp['hired_at'] ? date('d.m.Y', strtotime($emp['hired_at'])) : '—' ?>
      </div>
    </div>
    <div class="pf-field">
      <div class="pf-label"><?= svg('check-circle',12) ?> Статус аккаунта</div>
      <div class="pf-value">
        <?php if (!$usr): ?>
        <span style="color:var(--muted)">Нет аккаунта</span>
        <?php elseif ($usr['is_active']): ?>
        <span style="color:var(--success)">Активен</span>
        <?php else: ?>
        <span style="color:var(--danger)">Деактивирован</span>
        <?php endif; ?>
      </div>
    </div>
    <?php if ($usr): ?>
    <div class="pf-field">
      <div class="pf-label"><?= svg('user',12) ?> Логин</div>
      <div class="pf-value mono"><?= h($usr['username']) ?></div>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- ── Tab: Work ── -->
<div class="profile-tab-panel" id="tab-work">

  <?php if ($active_schedule): ?>
  <!-- Active schedule card -->
  <div class="schedule-card" style="margin-bottom:20px">
    <div class="schedule-card-head">
      <?= svg('sliders',16) ?>
      <div style="flex:1">
        <div style="font-weight:600;font-size:.88rem">Текущий график</div>
        <div style="font-size:.7rem;color:var(--muted)">
          С <?= h($active_schedule['effective_from']) ?>
          <?= $active_schedule['effective_to'] ? '— до ' . h($active_schedule['effective_to']) : '(бессрочно)' ?>
        </div>
      </div>
      <span class="sched-type-badge">
        <?= h(SCHEDULE_TYPE_LABELS[$active_schedule['schedule_type']] ?? $active_schedule['schedule_type']) ?>
      </span>
    </div>
    <!-- Workday chips -->
    <div class="flex gap-4" style="margin-bottom:12px">
      <?php for ($i = 0; $i < 7; $i++):
        $on = (bool)($active_schedule['workdays'] & (1 << $i));
      ?>
      <span class="sched-day-chip <?= $on ? '' : 'off' ?>"><?= WEEKDAY_NAMES[$i] ?></span>
      <?php endfor; ?>
    </div>
    <div class="pf-grid" style="margin-bottom:0">
      <div class="pf-field">
        <div class="pf-label"><?= svg('clock',12) ?> Начало</div>
        <div class="pf-value mono"><?= h(substr((string)$active_schedule['start_time'],0,5)) ?></div>
      </div>
      <div class="pf-field">
        <div class="pf-label"><?= svg('clock',12) ?> Конец</div>
        <div class="pf-value mono"><?= h(substr((string)$active_schedule['end_time'],0,5)) ?></div>
      </div>
      <div class="pf-field">
        <div class="pf-label"><?= svg('coffee',12) ?> Обед</div>
        <div class="pf-value"><?= $active_schedule['lunch_minutes'] ?> мин.</div>
      </div>
      <div class="pf-field">
        <div class="pf-label"><?= svg('star',12) ?> Норма</div>
        <div class="pf-value mono"><?= h((string)$active_schedule['norm_hours']) ?> ч/день</div>
      </div>
    </div>
    <?php if ($is_mgr_or_hr): ?>
    <div style="margin-top:12px">
      <a href="schedules.php" class="btn btn-ghost btn-xs"><?= svg('sliders',12) ?> Управление графиками</a>
    </div>
    <?php endif; ?>
  </div>
  <?php else: ?>
  <div style="background:rgba(245,158,11,.08);border:1px solid rgba(245,158,11,.15);border-radius:10px;padding:14px 16px;margin-bottom:20px;font-size:.82rem;color:#fcd34d">
    <?= svg('alert-triangle',14) ?> График работы не назначен — используются значения по умолчанию
    <?php if ($is_mgr_or_hr): ?>
    · <a href="schedules.php" style="color:inherit;text-decoration:underline">Назначить</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="pf-grid">
    <div class="pf-field">
      <div class="pf-label"><?= svg('clock',12) ?> Начало рабочего дня</div>
      <div class="pf-value mono"><?= h(substr($work_start_time, 0, 5)) ?></div>
    </div>
    <div class="pf-field">
      <div class="pf-label"><?= svg('timer',12) ?> Норма часов</div>
      <div class="pf-value mono"><?= h((string)$work_norm_hours) ?> ч</div>
    </div>
    <div class="pf-field">
      <div class="pf-label"><?= svg('beach',12) ?> Дней отпуска (всего)</div>
      <div class="pf-value"><?= $vac_total ?></div>
    </div>
    <div class="pf-field">
      <div class="pf-label"><?= svg('check-circle',12) ?> Использовано отпуска</div>
      <div class="pf-value"><?= $vac_used ?></div>
    </div>
    <div class="pf-field">
      <div class="pf-label"><?= svg('star',12) ?> Остаток отпуска</div>
      <div class="pf-value" style="color:<?= $vac_left > 0 ? 'var(--success)' : 'var(--danger)' ?>"><?= $vac_left ?> дн.</div>
    </div>
    <div class="pf-field">
      <div class="pf-label"><?= svg('check-circle',12) ?> Текущий статус</div>
      <div class="pf-value">
        <span class="badge-pill bp-<?= $today_status ?: 'none' ?>"><?= $today_status ? h($today_inf['label']) : 'Не отмечен' ?></span>
      </div>
    </div>
  </div>
</div>

<!-- ── Tab: Stats ── -->
<div class="profile-tab-panel" id="tab-stats">
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
    <div class="card" style="padding:20px">
      <div class="card-title" style="margin-bottom:16px"><?= svg('bar-chart',16) ?> Этот месяц</div>
      <div class="stat-row">
        <span class="stat-row-label">Посещаемость</span>
        <span class="stat-row-val"><?= $monthly_pct ?>%</span>
      </div>
      <div class="stat-row">
        <span class="stat-row-label">Опозданий</span>
        <span class="stat-row-val" style="<?= $late_count > 0 ? 'color:var(--warning)' : '' ?>">
          <?= $late_count ?>
          <?php if ($late_count > 0): ?>
          <span style="font-size:.72rem;color:var(--muted)">(+<?= fmt_duration($late_total_min) ?>)</span>
          <?php endif; ?>
        </span>
      </div>
      <div class="stat-row">
        <span class="stat-row-label">Переработок</span>
        <span class="stat-row-val" style="<?= $ot_total_min > 0 ? 'color:var(--success)' : '' ?>">
          <?= $ot_total_min > 0 ? fmt_duration($ot_total_min) : '—' ?>
        </span>
      </div>
    </div>
    <div class="card" style="padding:20px">
      <div class="card-title" style="margin-bottom:16px"><?= svg('trending-up',16) ?> За <?= $year ?> год</div>
      <div class="stat-row">
        <span class="stat-row-label">Удалённых дней</span>
        <span class="stat-row-val"><?= $remote_days ?></span>
      </div>
      <div class="stat-row">
        <span class="stat-row-label">Отпуск</span>
        <span class="stat-row-val"><?= $vacation_days ?></span>
      </div>
      <div class="stat-row">
        <span class="stat-row-label">Больничных</span>
        <span class="stat-row-val"><?= $sick_days ?></span>
      </div>
      <div class="stat-row">
        <span class="stat-row-label">Прогулов</span>
        <span class="stat-row-val" style="<?= $absent_days > 0 ? 'color:var(--danger)' : '' ?>">
          <?= $absent_days ?>
        </span>
      </div>
    </div>
  </div>

  <!-- Sparkline -->
  <?php $spark = employee_sparkline_data($emp_id, 30); ?>
  <div class="card" style="padding:20px;margin-top:16px">
    <div class="card-title" style="margin-bottom:12px"><?= svg('trending-up',16) ?> Тренд за 30 дней</div>
    <?= svg_sparkline($spark, min(800, 700), 40) ?>
  </div>
</div>

<!-- ── Tab: History ── -->
<div class="profile-tab-panel" id="tab-history">
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">

    <!-- Attendance history -->
    <div class="card" style="padding:20px">
      <div class="card-title" style="margin-bottom:16px"><?= svg('calendar',16) ?> Журнал посещаемости</div>
      <?php if (empty($att_history)): ?>
      <div style="text-align:center;color:var(--muted);padding:20px">Нет записей</div>
      <?php else: ?>
      <?php foreach ($att_history as $ar):
        $inf = status_info((string)($ar['status'] ?? ''));
        $lm  = 0;
        if ($ar['arrival_time'] && $emp['work_start_time']) {
            $lm = lateness_min($ar['arrival_time'], $emp['work_start_time']);
        }
      ?>
      <div class="history-item">
        <div class="history-dot" style="background:<?= h($inf['color']) ?>"></div>
        <div style="flex:1;min-width:0">
          <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
            <span class="badge-pill bp-<?= h($ar['status'] ?? '') ?>" style="font-size:.68rem"><?= h($inf['label']) ?></span>
            <?php if ($ar['arrival_time']): ?>
            <span class="time-chip <?= $lm > 0 ? 'late' : '' ?>">
              ↑<?= h(substr((string)$ar['arrival_time'],0,5)) ?>
              <?php if ($lm > 0): ?> +<?= fmt_duration($lm) ?><?php endif; ?>
            </span>
            <?php endif; ?>
            <?php if ($ar['departure_time']): ?>
            <span class="time-chip">↓<?= h(substr((string)$ar['departure_time'],0,5)) ?></span>
            <?php endif; ?>
          </div>
          <?php if ($ar['note']): ?>
          <div style="font-size:.72rem;color:var(--muted);margin-top:2px"><?= h($ar['note']) ?></div>
          <?php endif; ?>
          <div class="history-date"><?= h((string)($ar['date'] ?? '')) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <!-- Requests history -->
    <div class="card" style="padding:20px">
      <div class="card-title" style="margin-bottom:16px"><?= svg('file-text',16) ?> Заявки</div>
      <?php if (empty($requests)): ?>
      <div style="text-align:center;color:var(--muted);padding:20px">Нет заявок</div>
      <?php else: ?>
      <?php
      $req_type_labels = [
          'sick'=>'Больничный','vacation'=>'Отпуск','remote'=>'Удалёнка',
          'other'=>'Прочее','day_off'=>'Отгул','absence'=>'Отсутствие',
      ];
      $req_status_css = ['pending'=>'bp-pending','approved'=>'bp-approved','rejected'=>'bp-rejected'];
      $req_status_lbl = ['pending'=>'Ожидает','approved'=>'Одобрена','rejected'=>'Отклонена'];
      foreach ($requests as $req):
      ?>
      <div class="history-item">
        <div class="history-dot" style="background:<?= $req['status']==='approved' ? '#10b981' : ($req['status']==='rejected' ? '#ef4444' : '#f59e0b') ?>"></div>
        <div style="flex:1;min-width:0">
          <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
            <span style="font-size:.82rem;font-weight:600"><?= h($req_type_labels[$req['type']] ?? $req['type']) ?></span>
            <span class="badge-pill <?= $req_status_css[$req['status']] ?? '' ?>" style="font-size:.68rem">
              <?= $req_status_lbl[$req['status']] ?? $req['status'] ?>
            </span>
          </div>
          <div style="font-size:.72rem;color:var(--muted);margin-top:2px">
            <?= h($req['date_from']) ?> — <?= h($req['date_to']) ?>
          </div>
          <?php if ($req['manager_comment']): ?>
          <div style="font-size:.72rem;color:var(--muted);font-style:italic;margin-top:2px">
            «<?= h($req['manager_comment']) ?>»
          </div>
          <?php endif; ?>
          <div class="history-date"><?= h(substr($req['created_at'],0,10)) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ── Tab: KPI ── -->
<div class="profile-tab-panel" id="tab-kpi">
  <?php if (empty($emp_kpis)): ?>
  <div class="card" style="text-align:center;padding:48px">
    <?= svg('target',36) ?>
    <p style="margin-top:12px;color:var(--muted)">KPI не назначены на этот месяц</p>
    <?php if ($is_mgr_or_hr): ?>
    <a href="kpi.php?emp=<?= $emp_id ?>" class="btn btn-primary btn-sm" style="margin-top:12px">
      <?= svg('plus',14) ?> Назначить KPI
    </a>
    <?php endif; ?>
  </div>
  <?php else:
    $kpi_si = kpi_status_info($emp_kpi_summary['total_pct']);
  ?>
  <!-- Total summary card -->
  <div class="kpi-total-card" style="margin-bottom:16px">
    <div class="kpi-total-pct" style="color:<?= $kpi_si['color'] ?>"><?= $emp_kpi_summary['total_pct'] ?>%</div>
    <div style="font-size:.78rem;color:var(--muted);margin-top:6px">
      Общий KPI · <?= date('F Y', strtotime($kpi_period_start)) ?>
    </div>
    <div style="margin-top:12px">
      <div class="kpi-bar-wrap" style="height:8px">
        <div class="kpi-bar-fill" style="width:<?= $emp_kpi_summary['total_pct'] ?>%;background:<?= $kpi_si['color'] ?>"></div>
      </div>
    </div>
    <span class="kpi-status-badge <?= $kpi_si['css'] ?>" style="margin-top:8px"><?= h($kpi_si['label']) ?></span>
  </div>

  <?php foreach ($emp_kpis as $k):
    $pct = kpi_completion((float)$k['target_value'], (float)$k['actual_value']);
    $si2 = kpi_status_info($pct);
  ?>
  <div class="kpi-item">
    <div class="kpi-item-head">
      <div class="kpi-item-name"><?= h($k['name']) ?></div>
      <span class="kpi-status-badge <?= $si2['css'] ?>"><?= h($si2['label']) ?></span>
      <span class="kpi-pct" style="color:<?= $si2['color'] ?>"><?= $pct ?>%</span>
    </div>
    <?php if ($k['description']): ?>
    <div style="font-size:.75rem;color:var(--muted);margin-bottom:6px"><?= h($k['description']) ?></div>
    <?php endif; ?>
    <div class="kpi-bar-wrap">
      <div class="kpi-bar-fill" style="width:<?= $pct ?>%;background:<?= $si2['color'] ?>"></div>
    </div>
    <div class="kpi-meta">
      <span>План: <strong><?= number_format((float)$k['target_value'],2) ?> <?= h($k['unit']) ?></strong></span>
      <span>Факт: <strong><?= number_format((float)$k['actual_value'],2) ?> <?= h($k['unit']) ?></strong></span>
      <span>Вес: <strong><?= $k['weight'] ?>%</strong></span>
    </div>
  </div>
  <?php endforeach; ?>

  <?php if ($is_mgr_or_hr): ?>
  <div style="margin-top:12px;text-align:right">
    <a href="kpi.php?emp=<?= $emp_id ?>" class="btn btn-ghost btn-sm">
      <?= svg('external-link',14) ?> Управление KPI
    </a>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>

<script>
function switchTab(id, btn) {
  document.querySelectorAll('.profile-tab-panel').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.profile-tab-btn').forEach(b => b.classList.remove('active'));
  document.getElementById('tab-' + id).classList.add('active');
  btn.classList.add('active');
}

// Auto-activate tab from URL hash
const hash = location.hash.replace('#','');
if (hash) {
  const btn = document.querySelector('.profile-tab-btn[onclick*="' + hash + '"]');
  if (btn) btn.click();
}
</script>

<?php page_end(); ?>
