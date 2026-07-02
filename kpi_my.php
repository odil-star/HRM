<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/assets/icons.php';
require_once __DIR__ . '/includes/layout.php';

require_login();

// Manager / admin — redirect to full KPI page
if (is_manager() || is_admin()) {
    header('Location: kpi.php');
    exit;
}

$db = get_db();
$me = current_user();
$emp_id = (int)($me['employee_id'] ?? 0);
if ($emp_id <= 0) { header('Location: my-requests.php'); exit; }

// Periods to show
$periods = [
    date('Y-m-01'),
    date('Y-m-01', strtotime('first day of -1 month')),
    date('Y-m-01', strtotime('first day of -2 months')),
];
$period_labels = [
    'week' => 'Неделя', 'month' => 'Месяц', 'quarter' => 'Квартал', 'year' => 'Год',
];

// Load KPIs
$stmt = $db->prepare(
    "SELECT * FROM kpis WHERE employee_id=? ORDER BY period_start DESC, weight DESC"
);
$stmt->execute([$emp_id]);
$all_kpis = $stmt->fetchAll();

// Group by period_start
$by_period = [];
foreach ($all_kpis as $k) {
    $by_period[$k['period_start']][] = $k;
}
krsort($by_period);

// Load change history
$hist_stmt = $db->prepare(
    "SELECT h.*, k.name AS kpi_name, u.name AS changer_name
     FROM kpi_history h
     JOIN kpis k ON k.id=h.kpi_id
     LEFT JOIN users u ON u.id=h.changed_by
     WHERE k.employee_id=?
     ORDER BY h.changed_at DESC LIMIT 50"
);
$hist_stmt->execute([$emp_id]);
$history = $hist_stmt->fetchAll();

page_start('Мои KPI', 'kpi_my');
?>

<?php if (empty($all_kpis)): ?>
<div class="card fade-in" style="text-align:center;padding:48px">
  <?= svg('target',40) ?>
  <p style="margin-top:12px;color:var(--muted)">KPI ещё не назначены</p>
  <p style="font-size:.8rem;color:var(--muted)">Обратитесь к руководителю</p>
</div>
<?php else: ?>

<?php foreach ($by_period as $period_start => $kpis):
    $summary = employee_kpi_summary($emp_id, $period_start, $db);
    $si      = kpi_status_info($summary['total_pct']);
    $month_lbl = date('F Y', strtotime($period_start));
?>
<div class="card fade-in" style="margin-bottom:16px">
  <div class="card-header">
    <span class="card-title"><?= svg('calendar',16) ?> <?= h($month_lbl) ?></span>
    <?php if ($summary['count'] > 0): ?>
    <div class="flex-center gap-8">
      <span class="kpi-status-badge <?= $si['css'] ?>"><?= h($si['label']) ?></span>
      <span class="kpi-pct" style="color:<?= $si['color'] ?>"><?= $summary['total_pct'] ?>%</span>
    </div>
    <?php endif; ?>
  </div>

  <!-- Total KPI card -->
  <?php if ($summary['count'] > 0): ?>
  <div class="kpi-total-card">
    <div class="kpi-total-pct" style="color:<?= $si['color'] ?>"><?= $summary['total_pct'] ?>%</div>
    <div style="font-size:.75rem;color:var(--muted);margin-top:6px">Общий KPI за период</div>
    <div style="margin-top:10px">
      <div class="kpi-bar-wrap" style="height:8px">
        <div class="kpi-bar-fill"
             style="width:<?= $summary['total_pct'] ?>%;background:<?= $si['color'] ?>"></div>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <?php foreach ($kpis as $k):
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
      <span><?= h($period_labels[$k['period']] ?? $k['period']) ?></span>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endforeach; ?>

<!-- History -->
<?php if (!empty($history)): ?>
<div class="card fade-in" style="margin-top:8px;animation-delay:80ms">
  <div class="card-header">
    <span class="card-title"><?= svg('clock',18) ?> История изменений</span>
  </div>
  <?php foreach ($history as $h):
    $field_labels = [
        'name'         => 'Название',
        'target_value' => 'Плановое значение',
        'actual_value' => 'Фактическое значение',
        'weight'       => 'Вес (%)',
    ];
  ?>
  <div class="history-item">
    <div class="history-dot" style="background:var(--accent)"></div>
    <div style="flex:1;min-width:0">
      <div style="font-size:.8rem">
        <strong><?= h($h['kpi_name']) ?></strong> —
        <?= h($field_labels[$h['field_name']] ?? $h['field_name']) ?>:
        <span style="color:var(--danger)">«<?= h((string)$h['old_value']) ?>»</span>
        → <span style="color:#6ee7b7">«<?= h((string)$h['new_value']) ?>»</span>
      </div>
      <?php if ($h['changer_name']): ?>
      <div class="history-date">Изменил: <?= h($h['changer_name']) ?></div>
      <?php endif; ?>
    </div>
    <div class="history-date"><?= h(substr($h['changed_at'],0,16)) ?></div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php endif; ?>

<?php page_end(); ?>
