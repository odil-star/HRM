<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/assets/icons.php';
require_once __DIR__ . '/includes/layout.php';

require_manager();

$db     = get_db();
$me     = current_user();
$error  = '';
$ok     = '';

// ── POST handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id            = (int)($_POST['id'] ?? 0);
        $employee_id   = (int)($_POST['employee_id'] ?? 0);
        $schedule_type = $_POST['schedule_type'] ?? '5/2';
        $start_time    = trim($_POST['start_time'] ?? '09:00');
        $end_time      = trim($_POST['end_time']   ?? '18:00');
        $lunch_minutes = max(0, (int)($_POST['lunch_minutes'] ?? 60));
        $norm_hours    = round(max(0.5, min(24.0, (float)($_POST['norm_hours'] ?? 8))), 2);
        $effective_from = trim($_POST['effective_from'] ?? '');
        $effective_to   = trim($_POST['effective_to'] ?? '') ?: null;

        // Workdays bitmask from checkboxes
        $workdays = 0;
        for ($i = 0; $i < 7; $i++) {
            if (!empty($_POST['day_' . $i])) $workdays |= (1 << $i);
        }
        if ($workdays === 0) $workdays = 31; // fallback to Mon-Fri

        $valid_types = ['5/2', '6/1', '2/2', 'shift', 'individual'];

        if ($employee_id <= 0) {
            $error = 'Выберите сотрудника.';
        } elseif (!in_array($schedule_type, $valid_types, true)) {
            $error = 'Неверный тип графика.';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effective_from)) {
            $error = 'Укажите дату начала действия графика.';
        } elseif ($effective_to && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $effective_to)) {
            $error = 'Неверная дата окончания.';
        } else {
            if ($id > 0) {
                $db->prepare(
                    "UPDATE work_schedules SET schedule_type=?, workdays=?, start_time=?, end_time=?,
                     lunch_minutes=?, norm_hours=?, effective_from=?, effective_to=?
                     WHERE id=?"
                )->execute([$schedule_type, $workdays, $start_time, $end_time,
                             $lunch_minutes, $norm_hours, $effective_from, $effective_to, $id]);
                log_schedule_change($id, $employee_id, 'updated', (int)($me['id'] ?? 0), $db);
                $ok = 'График обновлён.';
            } else {
                $db->prepare(
                    "INSERT INTO work_schedules
                     (employee_id, schedule_type, workdays, start_time, end_time, lunch_minutes, norm_hours,
                      effective_from, effective_to, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?,?)"
                )->execute([$employee_id, $schedule_type, $workdays, $start_time, $end_time,
                             $lunch_minutes, $norm_hours, $effective_from, $effective_to,
                             $me['id'] ?? null]);
                $new_id = (int)$db->lastInsertId();
                log_schedule_change($new_id, $employee_id, 'created', (int)($me['id'] ?? 0), $db);
                $ok = 'График назначен.';
            }
            header('Location: schedules.php?ok=' . urlencode($ok));
            exit;
        }
    }

    if ($action === 'end') {
        $id       = (int)($_POST['id'] ?? 0);
        $end_date = trim($_POST['end_date'] ?? date('Y-m-d'));
        if ($id > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
            $row = $db->prepare("SELECT employee_id FROM work_schedules WHERE id=?")->execute([$id])
                 ? $db->query("SELECT employee_id FROM work_schedules WHERE id=$id")->fetch() : null;
            $db->prepare("UPDATE work_schedules SET effective_to=? WHERE id=?")->execute([$end_date, $id]);
            if ($row) log_schedule_change($id, (int)$row['employee_id'], 'ended', (int)($me['id'] ?? 0), $db);
        }
        header('Location: schedules.php?ok=' . urlencode('График завершён.'));
        exit;
    }
}

if (isset($_GET['ok'])) $ok = urldecode($_GET['ok']);

function log_schedule_change(int $schedule_id, int $emp_id, string $action, int $by, PDO $db): void {
    $db->prepare(
        "INSERT INTO work_schedule_logs (schedule_id, employee_id, action, changed_by) VALUES (?,?,?,?)"
    )->execute([$schedule_id, $emp_id, $action, $by ?: null]);
}

// ── Data ──────────────────────────────────────────────────────────────────
$employees = $db->query(
    "SELECT id, name, department, position, avatar_color FROM employees WHERE is_active=1 ORDER BY name"
)->fetchAll();

// Load all schedules with employee info
$schedules = $db->query(
    "SELECT ws.*, e.name AS emp_name, e.department, e.avatar_color
     FROM work_schedules ws
     JOIN employees e ON e.id=ws.employee_id
     ORDER BY ws.effective_from DESC, e.name"
)->fetchAll();

// Group active schedules by employee
$active_map = [];
foreach ($schedules as $s) {
    $eid = (int)$s['employee_id'];
    if (!isset($active_map[$eid]) && ($s['effective_to'] === null || $s['effective_to'] >= date('Y-m-d'))) {
        $active_map[$eid] = $s;
    }
}

// Recent log
$logs = $db->query(
    "SELECT l.*, e.name AS emp_name, u.name AS changer_name
     FROM work_schedule_logs l
     JOIN employees e ON e.id=l.employee_id
     LEFT JOIN users u ON u.id=l.changed_by
     ORDER BY l.changed_at DESC LIMIT 30"
)->fetchAll();

$day_names_short = WEEKDAY_NAMES;
$type_labels     = SCHEDULE_TYPE_LABELS;

page_start('График работы', 'schedules');
?>

<?php if ($ok): ?>
<div class="alert alert-success fade-in"><?= svg('check-circle',16) ?> <?= h($ok) ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-error fade-in"><?= svg('x-circle',16) ?> <?= h($error) ?></div>
<?php endif; ?>

<!-- Header -->
<div class="flex-center gap-12 mb-24 fade-in">
  <div>
    <div style="font-size:.85rem;color:var(--muted)">
      <?= count($active_map) ?> сотрудников с активным графиком
    </div>
  </div>
  <button class="btn btn-primary btn-sm" style="margin-left:auto"
          onclick="openScheduleModal()">
    <?= svg('plus',15) ?> Назначить график
  </button>
</div>

<!-- Employee schedule cards -->
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:16px">
<?php foreach ($employees as $emp):
    $eid  = (int)$emp['id'];
    $sched = $active_map[$eid] ?? null;
?>
<div class="schedule-card fade-in">
  <div class="schedule-card-head">
    <?= render_avatar($emp['name'], $emp['avatar_color'], 36) ?>
    <div style="flex:1;min-width:0">
      <div style="font-weight:600;font-size:.88rem"><?= h($emp['name']) ?></div>
      <div style="font-size:.72rem;color:var(--muted)"><?= h($emp['position'] ?: $emp['department']) ?></div>
    </div>
    <?php if ($sched): ?>
    <span class="sched-type-badge"><?= h($type_labels[$sched['schedule_type']] ?? $sched['schedule_type']) ?></span>
    <?php else: ?>
    <span class="sched-type-badge" style="background:rgba(239,68,68,.12);color:#fca5a5">Нет графика</span>
    <?php endif; ?>
  </div>

  <?php if ($sched): ?>
  <!-- Workday chips -->
  <div class="flex gap-4" style="margin-bottom:10px">
    <?php for ($i = 0; $i < 7; $i++):
      $on = (bool)($sched['workdays'] & (1 << $i));
    ?>
    <span class="sched-day-chip <?= $on ? '' : 'off' ?>"><?= $day_names_short[$i] ?></span>
    <?php endfor; ?>
  </div>
  <!-- Times -->
  <div class="flex gap-16" style="font-size:.78rem;color:var(--text);margin-bottom:10px">
    <span><?= svg('clock',12) ?> <?= h(substr($sched['start_time'],0,5)) ?> – <?= h(substr($sched['end_time'],0,5)) ?></span>
    <span><?= svg('coffee',12) ?> <?= $sched['lunch_minutes'] ?>м</span>
    <span><?= svg('star',12) ?> <?= h((string)$sched['norm_hours']) ?>ч/день</span>
  </div>
  <!-- Effective dates -->
  <div style="font-size:.7rem;color:var(--muted);margin-bottom:12px">
    С <?= h($sched['effective_from']) ?>
    <?= $sched['effective_to'] ? '— до ' . h($sched['effective_to']) : '(бессрочно)' ?>
  </div>
  <div class="flex gap-8">
    <button class="btn btn-ghost btn-xs"
            onclick="openScheduleModal(<?= h(json_encode([
                'id'            => $sched['id'],
                'employee_id'   => $sched['employee_id'],
                'schedule_type' => $sched['schedule_type'],
                'workdays'      => $sched['workdays'],
                'start_time'    => substr($sched['start_time'],0,5),
                'end_time'      => substr($sched['end_time'],0,5),
                'lunch_minutes' => $sched['lunch_minutes'],
                'norm_hours'    => $sched['norm_hours'],
                'effective_from'=> $sched['effective_from'],
                'effective_to'  => $sched['effective_to'],
            ])) ?>)">
      <?= svg('edit-2',12) ?> Изменить
    </button>
    <form method="POST" onsubmit="return confirm('Завершить действие графика?')">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="end">
      <input type="hidden" name="id" value="<?= $sched['id'] ?>">
      <input type="hidden" name="end_date" value="<?= date('Y-m-d') ?>">
      <button type="submit" class="btn btn-ghost btn-xs" style="color:var(--warning)">
        <?= svg('toggle-right',12) ?> Завершить
      </button>
    </form>
  </div>
  <?php else: ?>
  <div style="font-size:.78rem;color:var(--muted);margin-bottom:12px">График не назначен</div>
  <button class="btn btn-ghost btn-xs"
          onclick="openScheduleModal(<?= h(json_encode(['employee_id' => $eid])) ?>)">
    <?= svg('plus',12) ?> Назначить
  </button>
  <?php endif; ?>
</div>
<?php endforeach; ?>
</div>

<!-- Schedule history log -->
<?php if (!empty($logs)): ?>
<div class="card fade-in" style="margin-top:24px;animation-delay:100ms">
  <div class="card-header">
    <span class="card-title"><?= svg('clock',18) ?> Журнал изменений</span>
  </div>
  <?php foreach ($logs as $log):
    $action_lbl = match($log['action']) {
        'created' => ['label' => 'Назначен', 'color' => '#10b981'],
        'updated' => ['label' => 'Изменён',  'color' => '#6366f1'],
        'ended'   => ['label' => 'Завершён', 'color' => '#f59e0b'],
        default   => ['label' => $log['action'], 'color' => '#64748b'],
    };
  ?>
  <div class="sched-log-item">
    <div style="width:6px;height:6px;border-radius:50%;background:<?= $action_lbl['color'] ?>;margin-top:5px;flex-shrink:0"></div>
    <div style="flex:1;min-width:0">
      <span style="font-weight:600"><?= h($log['emp_name']) ?></span>
      — <?= $action_lbl['label'] ?>
      <?php if ($log['changer_name']): ?>
        · <span style="color:var(--muted)">by <?= h($log['changer_name']) ?></span>
      <?php endif; ?>
    </div>
    <div style="font-size:.68rem;color:var(--muted);white-space:nowrap">
      <?= h(substr($log['changed_at'],0,16)) ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ── Schedule modal ────────────────────────────────────────────────────── -->
<div class="modal-backdrop" id="sched-modal-backdrop">
  <div class="modal" style="max-width:520px;max-height:94vh;overflow-y:auto">
    <h3 id="sched-modal-title">Назначить график</h3>

    <form method="POST" action="schedules.php" id="sched-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="sched-id" value="">

      <div class="form-group">
        <label class="form-label">Сотрудник *</label>
        <select name="employee_id" id="sched-emp" class="form-control" required>
          <option value="">— Выберите сотрудника</option>
          <?php foreach ($employees as $emp): ?>
          <option value="<?= $emp['id'] ?>"><?= h($emp['name']) ?> · <?= h($emp['department']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label class="form-label">Тип графика</label>
        <select name="schedule_type" id="sched-type" class="form-control" onchange="applyPreset()">
          <?php foreach ($type_labels as $val => $lbl): ?>
          <option value="<?= $val ?>"><?= h($lbl) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label class="form-label">Рабочие дни</label>
        <div class="flex gap-8" style="flex-wrap:wrap;margin-top:4px" id="sched-days">
          <?php foreach (WEEKDAY_NAMES as $i => $dn): ?>
          <label style="cursor:pointer;display:flex;flex-direction:column;align-items:center;gap:4px">
            <input type="checkbox" name="day_<?= $i ?>" id="sched-day-<?= $i ?>" value="1"
                   onchange="syncType()" style="width:16px;height:16px">
            <span style="font-size:.72rem"><?= $dn ?></span>
          </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="input-group">
        <div class="form-group">
          <label class="form-label"><?= svg('clock',12) ?> Начало рабочего дня</label>
          <input type="time" name="start_time" id="sched-start" class="form-control"
                 value="09:00" oninput="calcNorm()">
        </div>
        <div class="form-group">
          <label class="form-label"><?= svg('clock',12) ?> Конец рабочего дня</label>
          <input type="time" name="end_time" id="sched-end" class="form-control"
                 value="18:00" oninput="calcNorm()">
        </div>
      </div>

      <div class="input-group">
        <div class="form-group">
          <label class="form-label"><?= svg('coffee',12) ?> Обед (мин.)</label>
          <input type="number" name="lunch_minutes" id="sched-lunch" class="form-control"
                 value="60" min="0" max="480" oninput="calcNorm()">
        </div>
        <div class="form-group">
          <label class="form-label"><?= svg('star',12) ?> Норма (ч/день)</label>
          <input type="number" name="norm_hours" id="sched-norm" class="form-control"
                 value="8" min="0.5" max="24" step="0.5">
        </div>
      </div>

      <div class="input-group">
        <div class="form-group">
          <label class="form-label">Начало действия *</label>
          <input type="date" name="effective_from" id="sched-from" class="form-control"
                 value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">Конец действия</label>
          <input type="date" name="effective_to" id="sched-to" class="form-control">
        </div>
      </div>

      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" onclick="closeSchedModal()">Отмена</button>
        <button type="submit" class="btn btn-primary" id="sched-submit">Сохранить</button>
      </div>
    </form>
  </div>
</div>

<script>
const SCHED_PRESETS = {
  '5/2':        { days: [1,1,1,1,1,0,0] },
  '6/1':        { days: [1,1,1,1,1,1,0] },
  '2/2':        { days: [1,1,0,0,1,1,0] },
  'shift':      { days: [1,1,1,1,1,1,1] },
  'individual': { days: null },
};

function applyPreset() {
  const type   = document.getElementById('sched-type').value;
  const preset = SCHED_PRESETS[type];
  if (!preset || !preset.days) return;
  for (let i = 0; i < 7; i++) {
    document.getElementById('sched-day-' + i).checked = !!preset.days[i];
  }
}

function syncType() {
  document.getElementById('sched-type').value = 'individual';
}

function calcNorm() {
  const s = document.getElementById('sched-start').value;
  const e = document.getElementById('sched-end').value;
  const l = parseInt(document.getElementById('sched-lunch').value) || 0;
  if (!s || !e) return;
  const sm = parseInt(s.split(':')[0])*60 + parseInt(s.split(':')[1]);
  const em = parseInt(e.split(':')[0])*60 + parseInt(e.split(':')[1]);
  const norm = Math.max(0, (em - sm - l) / 60);
  document.getElementById('sched-norm').value = Math.round(norm * 2) / 2;
}

function openScheduleModal(data) {
  document.getElementById('sched-modal-title').textContent =
    (data && data.id) ? 'Изменить график' : 'Назначить график';
  document.getElementById('sched-submit').textContent =
    (data && data.id) ? 'Сохранить' : 'Назначить';
  document.getElementById('sched-id').value = data?.id ?? '';

  if (data?.employee_id) {
    document.getElementById('sched-emp').value = data.employee_id;
  }
  if (data?.schedule_type) {
    document.getElementById('sched-type').value = data.schedule_type;
  }
  const workdays = parseInt(data?.workdays ?? 31);
  for (let i = 0; i < 7; i++) {
    document.getElementById('sched-day-' + i).checked = !!(workdays & (1 << i));
  }
  document.getElementById('sched-start').value  = data?.start_time   ?? '09:00';
  document.getElementById('sched-end').value    = data?.end_time     ?? '18:00';
  document.getElementById('sched-lunch').value  = data?.lunch_minutes ?? 60;
  document.getElementById('sched-norm').value   = data?.norm_hours    ?? 8;
  document.getElementById('sched-from').value   = data?.effective_from ?? <?= json_encode(date('Y-m-d')) ?>;
  document.getElementById('sched-to').value     = data?.effective_to  ?? '';

  document.getElementById('sched-modal-backdrop').classList.add('open');
}

function closeSchedModal() {
  document.getElementById('sched-modal-backdrop').classList.remove('open');
}

document.getElementById('sched-modal-backdrop').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeSchedModal();
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') closeSchedModal();
});

<?php if ($error): ?>
openScheduleModal(<?= json_encode([
    'id'             => $_POST['id'] ?? '',
    'employee_id'    => $_POST['employee_id'] ?? '',
    'schedule_type'  => $_POST['schedule_type'] ?? '5/2',
    'workdays'       => array_reduce(range(0,6), fn($c,$i) => $c | (!empty($_POST['day_'.$i]) ? (1<<$i) : 0), 0),
    'start_time'     => $_POST['start_time'] ?? '09:00',
    'end_time'       => $_POST['end_time'] ?? '18:00',
    'lunch_minutes'  => $_POST['lunch_minutes'] ?? 60,
    'norm_hours'     => $_POST['norm_hours'] ?? 8,
    'effective_from' => $_POST['effective_from'] ?? date('Y-m-d'),
    'effective_to'   => $_POST['effective_to'] ?? '',
]) ?>);
<?php endif; ?>
</script>

<?php page_end(); ?>
