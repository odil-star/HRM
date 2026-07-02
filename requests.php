<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/assets/icons.php';
require_once __DIR__ . '/includes/layout.php';

require_manager(); // только руководитель

$db = get_db();

// ── POST: approve / reject ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id             = (int)($_POST['request_id'] ?? 0);
    $action         = $_POST['action'] ?? '';
    $manager_comment = trim($_POST['manager_comment'] ?? '');

    if ($id > 0 && in_array($action, ['approve', 'reject'], true)) {
        $new_status = $action === 'approve' ? 'approved' : 'rejected';
        $db->prepare(
            "UPDATE requests SET status=?, reviewed_at=NOW(), manager_comment=? WHERE id=?"
        )->execute([$new_status, $manager_comment ?: null, $id]);

        // При одобрении — заполнить таблицу посещаемости
        if ($new_status === 'approved') {
            $stmt = $db->prepare("SELECT * FROM requests WHERE id=?");
            $stmt->execute([$id]);
            $req = $stmt->fetch();

            if ($req && in_array($req['type'], ['sick', 'vacation', 'remote', 'day_off', 'absence'], true)) {
                $att_status = match($req['type']) {
                    'remote'   => 'remote',
                    'sick'     => 'sick',
                    'vacation' => 'vacation',
                    'day_off'  => 'absent',
                    'absence'  => 'absent',
                    default    => 'absent',
                };
                $d   = new DateTimeImmutable($req['date_from']);
                $end = new DateTimeImmutable($req['date_to']);
                $ins = $db->prepare(
                    "INSERT INTO attendance (employee_id, date, status, marked_at)
                     VALUES (?, ?, ?, NOW())
                     ON DUPLICATE KEY UPDATE status=VALUES(status), marked_at=NOW()"
                );
                while ($d <= $end) {
                    if ((int)$d->format('N') < 6) {
                        $ins->execute([$req['employee_id'], $d->format('Y-m-d'), $att_status]);
                    }
                    $d = $d->modify('+1 day');
                }
            }
        }
    }
    header('Location: requests.php');
    exit;
}

// ── GET ───────────────────────────────────────────────────────────────────
$filter = $_GET['status'] ?? 'all';
if (!in_array($filter, ['all', 'pending', 'approved', 'rejected'], true)) $filter = 'all';

$where = $filter !== 'all' ? "AND r.status = " . $db->quote($filter) : '';
$requests = $db->query(
    "SELECT r.*, e.name AS emp_name, e.department, e.position, e.avatar_color
     FROM requests r
     JOIN employees e ON e.id = r.employee_id
     WHERE 1=1 $where
     ORDER BY r.created_at DESC"
)->fetchAll();

$submitted = isset($_GET['submitted']);
$csrf      = csrf_token();

$type_labels = [
    'sick'     => ['label' => 'Больничный',       'icon' => 'hospital',  'css' => 'bp-sick'],
    'vacation' => ['label' => 'Отпуск',            'icon' => 'beach',     'css' => 'bp-vacation'],
    'remote'   => ['label' => 'Удалённая работа',  'icon' => 'monitor',   'css' => 'bp-remote'],
    'day_off'  => ['label' => 'Отгул',             'icon' => 'clock',     'css' => 'bp-late'],
    'absence'  => ['label' => 'Отсутствие',        'icon' => 'x-circle',  'css' => 'bp-absent'],
    'other'    => ['label' => 'Другое',            'icon' => 'file-text', 'css' => 'bp-absent'],
];
$status_labels = [
    'pending'  => ['label' => 'Ожидает',   'css' => 'bp-pending'],
    'approved' => ['label' => 'Одобрено',  'css' => 'bp-approved'],
    'rejected' => ['label' => 'Отклонено', 'css' => 'bp-rejected'],
];

$counts = ['all' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
$all_rows = $db->query("SELECT status, COUNT(*) as n FROM requests GROUP BY status")->fetchAll();
foreach ($all_rows as $r) { $counts[$r['status']] = (int)$r['n']; $counts['all'] += (int)$r['n']; }

$months_ru = month_names_ru();

page_start('Заявки сотрудников', 'requests');
?>

<?php if ($submitted): ?>
<div class="alert alert-success fade-in"><?= svg('check-circle', 16) ?> Заявка успешно подана!</div>
<?php endif; ?>

<!-- Tabs + action -->
<div class="flex-center gap-12 mb-24 fade-in" style="flex-wrap:wrap">
  <div class="tabs">
    <?php foreach (['all' => 'Все', 'pending' => 'Ожидают', 'approved' => 'Одобрены', 'rejected' => 'Отклонены'] as $val => $lbl): ?>
    <a href="?status=<?= $val ?>" class="tab-btn <?= $filter === $val ? 'active' : '' ?>">
      <?= $lbl ?> <span class="text-muted">(<?= $counts[$val] ?>)</span>
    </a>
    <?php endforeach; ?>
  </div>
  <a href="request.php" class="btn btn-primary btn-sm" style="margin-left:auto">
    <?= svg('plus', 15) ?> Новая заявка
  </a>
</div>

<!-- Cards -->
<div class="req-grid fade-in" style="animation-delay:60ms">
<?php if (empty($requests)): ?>
  <div class="card" style="text-align:center;padding:48px;color:var(--muted)">
    <?= svg('file-text', 40) ?>
    <p style="margin-top:12px">Заявок нет</p>
  </div>
<?php endif; ?>

<?php foreach ($requests as $r):
    $tl    = $type_labels[$r['type']]     ?? ['label' => $r['type'],    'icon' => 'file-text', 'css' => ''];
    $sl    = $status_labels[$r['status']] ?? ['label' => $r['status'],  'css' => ''];
    $wdays = working_days_in_range($r['date_from'], $r['date_to']);
    $dFrom = new DateTimeImmutable($r['date_from']);
    $dTo   = new DateTimeImmutable($r['date_to']);
    $dateStr = $dFrom->format('d') . ' ' . $months_ru[(int)$dFrom->format('n')] . ' ' . $dFrom->format('Y');
    if ($r['date_from'] !== $r['date_to']) {
        $dateStr .= ' — ' . $dTo->format('d') . ' ' . $months_ru[(int)$dTo->format('n')] . ' ' . $dTo->format('Y');
    }
?>
<div class="req-card req-<?= $r['status'] ?> fade-in">
  <div style="flex-shrink:0">
    <?= render_avatar($r['emp_name'], $r['avatar_color'], 42) ?>
  </div>

  <div class="req-body">
    <div class="req-top">
      <span class="req-name"><?= h($r['emp_name']) ?></span>
      <span style="font-size:.75rem;color:var(--muted)"><?= h($r['department']) ?></span>
      <span class="badge-pill <?= $tl['css'] ?>"><?= svg($tl['icon'], 13) ?> <?= $tl['label'] ?></span>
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

    <?php if (!empty($r['manager_comment'])): ?>
    <div style="margin-top:6px;font-size:.78rem;color:var(--accent2)">
      <?= svg('user', 12) ?> <em><?= h($r['manager_comment']) ?></em>
    </div>
    <?php endif; ?>

    <div style="font-size:.7rem;color:var(--muted);margin-top:6px">
      Подано: <?= h(substr($r['created_at'], 0, 16)) ?>
      <?php if ($r['reviewed_at']): ?>
        · Рассмотрено: <?= h(substr($r['reviewed_at'], 0, 16)) ?>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($r['status'] === 'pending'): ?>
  <div class="req-actions">
    <button type="button" class="btn btn-success btn-sm"
            onclick="openDecision(<?= $r['id'] ?>, 'approve', '<?= h(addslashes($r['emp_name'])) ?>')">
      <?= svg('check-circle', 14) ?> Одобрить
    </button>
    <button type="button" class="btn btn-danger btn-sm"
            onclick="openDecision(<?= $r['id'] ?>, 'reject', '<?= h(addslashes($r['emp_name'])) ?>')">
      <?= svg('x-circle', 14) ?> Отклонить
    </button>
  </div>
  <?php endif; ?>
</div>
<?php endforeach; ?>
</div>

<!-- ── Modal принятия решения ── -->
<div class="modal-backdrop" id="decision-modal" onclick="if(event.target===this)closeModal()">
  <div class="modal" style="max-width:460px;width:95%">
    <h3 id="modal-title">Одобрить заявку</h3>
    <p id="modal-body" style="margin-bottom:16px">Сотрудник: <strong id="modal-emp"></strong></p>

    <form method="POST" action="requests.php" id="decision-form">
      <?= csrf_field() ?>
      <input type="hidden" name="request_id" id="modal-req-id" value="">
      <input type="hidden" name="action"      id="modal-action"  value="">

      <div class="form-group">
        <label class="form-label">Комментарий</label>
        <textarea name="manager_comment" id="modal-comment" class="form-control"
                  rows="3" placeholder="Оставьте комментарий для сотрудника..."></textarea>
      </div>

      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" onclick="closeModal()">Отмена</button>
        <button type="submit" class="btn" id="modal-submit-btn">Подтвердить</button>
      </div>
    </form>
  </div>
</div>

<script>
function openDecision(reqId, action, empName) {
  const modal  = document.getElementById('decision-modal');
  const title  = document.getElementById('modal-title');
  const body   = document.getElementById('modal-body');
  const empEl  = document.getElementById('modal-emp');
  const btn    = document.getElementById('modal-submit-btn');

  document.getElementById('modal-req-id').value = reqId;
  document.getElementById('modal-action').value  = action;
  document.getElementById('modal-comment').value = '';
  empEl.textContent = empName;

  if (action === 'approve') {
    title.textContent = 'Одобрить заявку';
    body.innerHTML    = 'Сотрудник: <strong>' + empName + '</strong>. Статусы посещаемости обновятся автоматически.';
    btn.className     = 'btn btn-success';
    btn.textContent   = 'Одобрить';
  } else {
    title.textContent = 'Отклонить заявку';
    body.innerHTML    = 'Сотрудник: <strong>' + empName + '</strong>.';
    btn.className     = 'btn btn-danger';
    btn.textContent   = 'Отклонить';
  }

  modal.classList.add('open');
}

function closeModal() {
  document.getElementById('decision-modal').classList.remove('open');
}

<?php if ($submitted): ?>
showToast('Заявка успешно подана!', 'ok');
<?php endif; ?>
</script>

<?php page_end(); ?>
