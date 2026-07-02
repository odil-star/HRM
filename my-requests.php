<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/assets/icons.php';
require_once __DIR__ . '/includes/layout.php';

require_login();

// Руководитель в этом кабинете не нужен — он видит все заявки в requests.php
if (is_manager()) {
    header('Location: requests.php');
    exit;
}

$user = current_user();
$emp_id = (int)($user['employee_id'] ?? 0);

if ($emp_id === 0) {
    // Аккаунт не привязан к сотруднику
    page_start('Мои заявки', 'my-requests');
    echo '<div class="alert alert-error">' . svg('x-circle', 16) . ' Ваш аккаунт не привязан к сотруднику. Обратитесь к администратору.</div>';
    page_end();
    exit;
}

$db = get_db();

// Загрузить данные о сотруднике
$emp = $db->prepare("SELECT * FROM employees WHERE id = ?")->execute([$emp_id])
    ? null : null;
$stmt = $db->prepare("SELECT * FROM employees WHERE id = ?");
$stmt->execute([$emp_id]);
$emp = $stmt->fetch();

// Фильтр по статусу
$filter = $_GET['status'] ?? 'all';
if (!in_array($filter, ['all', 'pending', 'approved', 'rejected'], true)) $filter = 'all';

$where = $filter !== 'all' ? "AND r.status = " . $db->quote($filter) : '';

$stmt = $db->prepare(
    "SELECT r.* FROM requests r
     WHERE r.employee_id = ? $where
     ORDER BY r.created_at DESC"
);
$stmt->execute([$emp_id]);
$my_requests = $stmt->fetchAll();

// Счётчики по статусам
$counts_stmt = $db->prepare("SELECT status, COUNT(*) as n FROM requests WHERE employee_id = ? GROUP BY status");
$counts_stmt->execute([$emp_id]);
$counts = ['all' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach ($counts_stmt->fetchAll() as $r) {
    $counts[$r['status']] = (int)$r['n'];
    $counts['all'] += (int)$r['n'];
}

// KPI для сотрудника — посещаемость текущего месяца
$year  = (int)date('Y');
$month = (int)date('m');
$my_pct = attendance_percent($emp_id, $year, $month);

$type_labels = [
    'sick'     => ['label' => 'Больничный',       'icon' => 'hospital',   'css' => 'bp-sick'],
    'vacation' => ['label' => 'Отпуск',            'icon' => 'beach',      'css' => 'bp-vacation'],
    'remote'   => ['label' => 'Удалённая работа',  'icon' => 'monitor',    'css' => 'bp-remote'],
    'day_off'  => ['label' => 'Отгул',             'icon' => 'clock',      'css' => 'bp-late'],
    'absence'  => ['label' => 'Отсутствие',        'icon' => 'x-circle',   'css' => 'bp-absent'],
    'other'    => ['label' => 'Другое',            'icon' => 'file-text',  'css' => 'bp-absent'],
];
$status_labels = [
    'pending'  => ['label' => 'Ожидает',   'css' => 'bp-pending'],
    'approved' => ['label' => 'Одобрено',  'css' => 'bp-approved'],
    'rejected' => ['label' => 'Отклонено', 'css' => 'bp-rejected'],
];

$months_ru   = month_names_ru();
$submitted   = isset($_GET['submitted']);

page_start('Мои заявки', 'my-requests');
?>

<?php if ($submitted): ?>
<div class="alert alert-success fade-in"><?= svg('check-circle', 16) ?> Заявка успешно подана! Ожидайте рассмотрения руководителем.</div>
<?php endif; ?>

<!-- Профиль сотрудника + KPI -->
<?php if ($emp): ?>
<div class="card fade-in" style="margin-bottom:20px">
  <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap">
    <?= render_avatar($emp['name'], $emp['avatar_color'], 52) ?>
    <div style="flex:1">
      <div style="font-size:1.1rem;font-weight:700"><?= h($emp['name']) ?></div>
      <div style="color:var(--muted);font-size:.85rem"><?= h($emp['position'] ?: $emp['department']) ?> · <?= h($emp['department']) ?></div>
    </div>
    <div style="display:flex;gap:20px;flex-wrap:wrap">
      <div style="text-align:center">
        <?= svg_arc($my_pct, 56, $my_pct >= 80 ? '#10b981' : ($my_pct >= 50 ? '#f59e0b' : '#ef4444')) ?>
        <div style="font-size:.7rem;color:var(--muted);margin-top:2px">Посещаемость<br><?= h(month_label($year, $month)) ?></div>
      </div>
      <div style="text-align:center;padding:8px 0">
        <div style="font-size:2rem;font-weight:700;font-family:'JetBrains Mono',monospace;color:var(--warning)"><?= $counts['pending'] ?></div>
        <div style="font-size:.72rem;color:var(--muted)">Ожидают<br>рассмотрения</div>
      </div>
      <div style="text-align:center;padding:8px 0">
        <div style="font-size:2rem;font-weight:700;font-family:'JetBrains Mono',monospace;color:var(--success)"><?= $counts['approved'] ?></div>
        <div style="font-size:.72rem;color:var(--muted)">Одобрено<br>заявок</div>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Фильтр-табы + кнопка новой заявки -->
<div class="flex-center gap-12 mb-24 fade-in" style="flex-wrap:wrap;animation-delay:60ms">
  <div class="tabs">
    <?php foreach (['all' => 'Все', 'pending' => 'Ожидают', 'approved' => 'Одобрены', 'rejected' => 'Отклонены'] as $val => $lbl): ?>
    <a href="?status=<?= $val ?>" class="tab-btn <?= $filter === $val ? 'active' : '' ?>">
      <?= $lbl ?> <span class="text-muted">(<?= $counts[$val] ?>)</span>
    </a>
    <?php endforeach; ?>
  </div>
  <a href="request.php" class="btn btn-primary btn-sm" style="margin-left:auto">
    <?= svg('plus', 15) ?> Подать заявку
  </a>
</div>

<!-- Список заявок -->
<div class="req-grid fade-in" style="animation-delay:80ms">
<?php if (empty($my_requests)): ?>
  <div class="card" style="text-align:center;padding:48px;color:var(--muted)">
    <?= svg('file-text', 40) ?>
    <p style="margin-top:12px;margin-bottom:16px">
      <?= $filter !== 'all' ? 'Заявок с таким статусом нет' : 'У вас пока нет заявок' ?>
    </p>
    <a href="request.php" class="btn btn-primary btn-sm"><?= svg('plus', 15) ?> Подать первую заявку</a>
  </div>
<?php endif; ?>

<?php foreach ($my_requests as $r):
    $tl = $type_labels[$r['type']]    ?? ['label' => $r['type'],    'icon' => 'file-text', 'css' => ''];
    $sl = $status_labels[$r['status']] ?? ['label' => $r['status'],  'css' => ''];
    $wdays  = working_days_in_range($r['date_from'], $r['date_to']);
    $dFrom  = new DateTimeImmutable($r['date_from']);
    $dTo    = new DateTimeImmutable($r['date_to']);
    $dateStr = $dFrom->format('d') . ' ' . $months_ru[(int)$dFrom->format('n')] . ' ' . $dFrom->format('Y');
    if ($r['date_from'] !== $r['date_to']) {
        $dateStr .= ' — ' . $dTo->format('d') . ' ' . $months_ru[(int)$dTo->format('n')] . ' ' . $dTo->format('Y');
    }
?>
<div class="req-card req-<?= $r['status'] ?> fade-in">
  <!-- Иконка типа вместо аватара -->
  <div style="flex-shrink:0;width:42px;height:42px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:var(--surface3);color:var(--accent)">
    <?= svg($tl['icon'], 20) ?>
  </div>

  <div class="req-body">
    <div class="req-top">
      <span style="font-weight:700;font-size:.9rem"><?= h($tl['label']) ?></span>
      <span class="badge-pill <?= $sl['css'] ?>">
        <?php if ($r['status'] === 'pending'): ?>
          <?= svg_pulse('#f59e0b', 10) ?>
        <?php endif; ?>
        <?= $sl['label'] ?>
      </span>
      <span class="req-days-badge"><?= $wdays ?> дн.</span>
    </div>

    <div class="req-dates"><?= svg('calendar', 13) ?> <?= h($dateStr) ?></div>

    <?php if ($r['reason']): ?>
    <div class="req-reason"><?= svg('file-text', 13) ?> <?= h($r['reason']) ?></div>
    <?php endif; ?>

    <!-- Комментарий руководителя -->
    <?php if (!empty($r['manager_comment'])): ?>
    <div style="margin-top:8px;padding:8px 12px;background:var(--surface3);border-radius:8px;border-left:2px solid var(--accent);font-size:.8rem">
      <span style="font-size:.68rem;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:4px">
        <?= svg('user', 11) ?> Комментарий руководителя
      </span>
      <?= h($r['manager_comment']) ?>
    </div>
    <?php endif; ?>

    <div style="font-size:.7rem;color:var(--muted);margin-top:6px">
      Подано: <?= h(substr($r['created_at'], 0, 16)) ?>
      <?php if ($r['reviewed_at']): ?>
        · Рассмотрено: <?= h(substr($r['reviewed_at'], 0, 16)) ?>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endforeach; ?>
</div>

<?php page_end(); ?>
