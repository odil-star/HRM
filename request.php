<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/assets/icons.php';
require_once __DIR__ . '/includes/layout.php';

require_login(); // оба роля могут подать заявку

$db      = get_db();
$user    = current_user();
$emp_role = is_employee();

// Для сотрудника employee_id берётся из сессии, для руководителя — из формы
$session_emp_id = (int)($user['employee_id'] ?? 0);

$employees = $db->query("SELECT id, name, department, position FROM employees WHERE is_active=1 ORDER BY name")->fetchAll();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $employee_id = $emp_role ? $session_emp_id : (int)($_POST['employee_id'] ?? 0);
    $type        = $_POST['type']      ?? '';
    $date_from   = $_POST['date_from'] ?? '';
    $date_to     = $_POST['date_to']   ?? '';
    $reason      = trim($_POST['reason']  ?? '');
    $comment     = trim($_POST['comment'] ?? '');

    $valid_types = ['sick', 'vacation', 'remote', 'day_off', 'absence', 'other'];

    if ($employee_id <= 0) {
        $error = $emp_role
            ? 'Ваш аккаунт не привязан к сотруднику. Обратитесь к администратору.'
            : 'Выберите сотрудника.';
    } elseif (!in_array($type, $valid_types, true)) {
        $error = 'Выберите тип заявки.';
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
        $error = 'Укажите корректные даты.';
    } elseif ($date_to < $date_from) {
        $error = 'Дата окончания не может быть раньше даты начала.';
    } else {
        // reason = причина, comment — в reason тоже, объединим если оба заполнены
        $full_reason = $reason;
        if ($comment !== '') {
            $full_reason = $full_reason !== '' ? $full_reason . "\n" . $comment : $comment;
        }

        $db->prepare(
            "INSERT INTO requests (employee_id, type, date_from, date_to, reason) VALUES (?, ?, ?, ?, ?)"
        )->execute([$employee_id, $type, $date_from, $date_to, $full_reason]);

        // Сотрудник → к своим заявкам; руководитель → к общему списку
        $redirect = $emp_role ? 'my-requests.php?submitted=1' : 'requests.php?submitted=1';
        header('Location: ' . $redirect);
        exit;
    }
}

// Типы заявок (расширенный список)
$type_opts = [
    'remote'   => ['label' => 'Удалённая работа', 'icon' => 'monitor',  'color' => 'c-indigo'],
    'vacation' => ['label' => 'Отпуск',            'icon' => 'beach',    'color' => 'c-cyan'],
    'sick'     => ['label' => 'Больничный',        'icon' => 'hospital', 'color' => 'c-blue'],
    'day_off'  => ['label' => 'Отгул',             'icon' => 'clock',    'color' => 'c-yellow'],
    'absence'  => ['label' => 'Отсутствие',        'icon' => 'x-circle', 'color' => 'c-red'],
    'other'    => ['label' => 'Другое',            'icon' => 'file-text','color' => 'c-indigo'],
];

// Для блока предпросмотра: имя сотрудника
$preview_emp_name = '';
if ($emp_role && $session_emp_id > 0) {
    $stmt = $db->prepare("SELECT name FROM employees WHERE id = ?");
    $stmt->execute([$session_emp_id]);
    $row = $stmt->fetch();
    $preview_emp_name = $row['name'] ?? '';
}

page_start('Подать заявку', 'request');
?>

<div style="max-width:680px;margin:0 auto">
<div class="card fade-in">
  <div class="card-header">
    <span class="card-title flex gap-8"><?= svg('plus', 18) ?> Подать заявку</span>
    <a href="<?= $emp_role ? 'my-requests.php' : 'requests.php' ?>" class="btn btn-ghost btn-sm">
      <?= svg('x', 14) ?> Отмена
    </a>
  </div>

  <?php if ($error): ?>
  <div class="alert alert-error"><?= svg('x-circle', 16) ?> <?= h($error) ?></div>
  <?php endif; ?>

  <form method="POST" action="request.php" id="req-form">
    <?= csrf_field() ?>

    <!-- Сотрудник: для руководителя — выпадающий список, для сотрудника — информационная строка -->
    <?php if (!$emp_role): ?>
    <div class="form-group">
      <label class="form-label">Сотрудник</label>
      <select name="employee_id" id="sel-emp" class="form-control" required>
        <option value="">— выберите —</option>
        <?php foreach ($employees as $e): ?>
        <option value="<?= $e['id'] ?>"
          <?= (isset($_POST['employee_id']) && (int)$_POST['employee_id'] === $e['id']) ? 'selected' : '' ?>>
          <?= h($e['name']) ?> · <?= h($e['department']) ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php else: ?>
    <!-- Сотрудник фиксирован — берём из сессии -->
    <div class="form-group">
      <label class="form-label">Сотрудник</label>
      <div style="display:flex;align-items:center;gap:10px;padding:10px 14px;background:var(--surface2);border:1.5px solid var(--border);border-radius:var(--radius-sm)">
        <?php if (!empty($user['name'])): ?>
          <?php $empRow = null;
                foreach ($employees as $e) { if ($e['id'] === $session_emp_id) { $empRow = $e; break; } }
          ?>
          <?php if ($empRow): ?>
            <?= render_avatar($empRow['name'], '#6366f1', 28) ?>
          <?php endif; ?>
          <div>
            <div style="font-weight:600;font-size:.875rem"><?= h($user['name']) ?></div>
            <?php if ($empRow): ?>
            <div style="font-size:.72rem;color:var(--muted)"><?= h($empRow['department']) ?></div>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Тип заявки -->
    <div class="form-group">
      <label class="form-label">Тип заявки</label>
      <div id="type-grid" style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px">
        <?php foreach ($type_opts as $val => $opt): ?>
        <label class="type-card <?= (($_POST['type'] ?? '') === $val) ? 'selected' : '' ?>" data-val="<?= $val ?>">
          <input type="radio" name="type" value="<?= $val ?>" style="display:none"
            <?= (($_POST['type'] ?? '') === $val) ? 'checked' : '' ?> required>
          <span class="kpi-icon <?= $opt['color'] ?>" style="width:32px;height:32px;border-radius:8px">
            <?= svg($opt['icon'], 16) ?>
          </span>
          <span style="font-weight:600;font-size:.8rem"><?= $opt['label'] ?></span>
        </label>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Даты -->
    <div class="input-group">
      <div class="form-group">
        <label class="form-label">Дата с</label>
        <input type="date" name="date_from" id="date-from" class="form-control" required
               value="<?= h($_POST['date_from'] ?? date('Y-m-d')) ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Дата по</label>
        <input type="date" name="date_to" id="date-to" class="form-control" required
               value="<?= h($_POST['date_to'] ?? date('Y-m-d')) ?>">
      </div>
    </div>

    <!-- Причина -->
    <div class="form-group">
      <label class="form-label">Причина <span style="color:var(--danger)">*</span></label>
      <input type="text" name="reason" class="form-control" id="inp-reason"
             placeholder="Укажите причину..."
             value="<?= h($_POST['reason'] ?? '') ?>" required>
    </div>

    <div class="form-group">
      <label class="form-label">Комментарий</label>
      <textarea name="comment" class="form-control" id="inp-comment"
                placeholder="Дополнительная информация..."><?= h($_POST['comment'] ?? '') ?></textarea>
    </div>

    <!-- Предпросмотр -->
    <div class="preview-card" id="preview">
      <div style="font-size:.72rem;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:10px">Предпросмотр заявки</div>
      <?php if (!$emp_role): ?>
      <div class="preview-row"><span>Сотрудник</span><span id="pv-emp">—</span></div>
      <?php else: ?>
      <div class="preview-row"><span>Сотрудник</span><span><?= h($preview_emp_name) ?></span></div>
      <?php endif; ?>
      <div class="preview-row"><span>Тип</span><span id="pv-type">—</span></div>
      <div class="preview-row"><span>Период</span><span id="pv-dates">—</span></div>
      <div class="preview-row"><span>Рабочих дней</span><span id="pv-days" class="mono text-accent">—</span></div>
      <div class="preview-row" id="pv-reason-row" style="display:none"><span>Причина</span><span id="pv-reason">—</span></div>
    </div>

    <div style="display:flex;gap:12px;justify-content:flex-end;margin-top:24px">
      <a href="<?= $emp_role ? 'my-requests.php' : 'requests.php' ?>" class="btn btn-ghost">Отмена</a>
      <button type="submit" class="btn btn-primary"><?= svg('check-circle', 16) ?> Подать заявку</button>
    </div>
  </form>
</div>
</div>

<style>
.type-card {
  display:flex; align-items:center; gap:10px;
  padding:12px 14px;
  background: var(--surface2); border:1.5px solid var(--border);
  border-radius: var(--radius); cursor:pointer;
  transition: border-color .15s, background .15s;
}
.type-card:hover    { border-color: var(--accent); background: var(--surface3); }
.type-card.selected { border-color: var(--accent); background: rgba(99,102,241,.1); }
</style>

<script>
const IS_EMPLOYEE = <?= json_encode($emp_role) ?>;
const typeLabels = {
  sick:'Больничный', vacation:'Отпуск', remote:'Удалённая работа',
  day_off:'Отгул', absence:'Отсутствие', other:'Другое'
};

function updatePreview() {
  const typeSel = document.querySelector('input[name=type]:checked');
  const df      = document.getElementById('date-from').value;
  const dt      = document.getElementById('date-to').value;
  const reason  = document.getElementById('inp-reason')?.value?.trim() ?? '';
  const preview = document.getElementById('preview');

  const empOk = IS_EMPLOYEE || (document.getElementById('sel-emp')?.value ?? '');
  if (!empOk || !typeSel || !df || !dt) {
    preview.classList.remove('visible');
    return;
  }
  preview.classList.add('visible');

  if (!IS_EMPLOYEE) {
    const sel = document.getElementById('sel-emp');
    document.getElementById('pv-emp').textContent = sel ? sel.options[sel.selectedIndex].text : '—';
  }
  document.getElementById('pv-type').textContent  = typeLabels[typeSel.value] ?? typeSel.value;
  document.getElementById('pv-dates').textContent = df === dt ? df : `${df} — ${dt}`;

  let days = 0;
  let cur = new Date(df);
  const end = new Date(dt);
  while (cur <= end) { if (cur.getDay() % 6 !== 0) days++; cur.setDate(cur.getDate() + 1); }
  document.getElementById('pv-days').textContent = days + ' дн.';

  const reasonRow = document.getElementById('pv-reason-row');
  if (reason) {
    reasonRow.style.display = '';
    document.getElementById('pv-reason').textContent = reason;
  } else {
    reasonRow.style.display = 'none';
  }
}

document.querySelectorAll('.type-card').forEach(card => {
  card.addEventListener('click', () => {
    document.querySelectorAll('.type-card').forEach(c => c.classList.remove('selected'));
    card.classList.add('selected');
    card.querySelector('input[type=radio]').checked = true;
    updatePreview();
  });
});

['sel-emp', 'date-from', 'date-to', 'inp-reason'].forEach(id => {
  document.getElementById(id)?.addEventListener('input',  updatePreview);
  document.getElementById(id)?.addEventListener('change', updatePreview);
});

document.getElementById('date-to').addEventListener('change', function() {
  const df = document.getElementById('date-from').value;
  if (df && this.value < df) {
    this.value = df;
    showToast('Дата окончания скорректирована', 'warn');
  }
  updatePreview();
});

updatePreview();
</script>

<?php page_end(); ?>
