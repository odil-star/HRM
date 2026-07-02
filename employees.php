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
$error = '';

$avatar_colors = [
    '#6366f1','#10b981','#f59e0b','#ef4444',
    '#22d3ee','#8b5cf6','#ec4899','#06b6d4',
    '#84cc16','#f97316',
];

// ── POST handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name   = trim($_POST['name'] ?? '');
        $dept   = trim($_POST['department'] ?? '');
        $pos    = trim($_POST['position'] ?? '');
        $color  = $_POST['avatar_color'] ?? $avatar_colors[0];
        $phone  = trim($_POST['phone'] ?? '');
        $email  = trim($_POST['email'] ?? '');
        $bd     = trim($_POST['birth_date'] ?? '');
        $hired  = trim($_POST['hired_at'] ?? '');
        $empnum = trim($_POST['employee_number'] ?? '');
        $wstart = trim($_POST['work_start_time'] ?? '09:00');
        $wnorm  = min(24.0, max(1.0, (float)($_POST['work_norm_hours'] ?? 8)));
        $vac    = max(0, (int)($_POST['vacation_days_total'] ?? 28));
        if (!in_array($color, $avatar_colors, true)) $color = $avatar_colors[0];

        if ($name === '') {
            $error = 'Введите имя сотрудника.';
        } else {
            $db->prepare(
                "INSERT INTO employees (name, department, position, avatar_color, phone, email,
                 birth_date, hired_at, employee_number, work_start_time, work_norm_hours, vacation_days_total)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?)"
            )->execute([
                $name, $dept ?: 'Общий отдел', $pos, $color,
                $phone, $email,
                $bd   ?: null,
                $hired ?: null,
                $empnum, $wstart ?: '09:00:00', $wnorm, $vac,
            ]);
            header('Location: employees.php?added=1');
            exit;
        }
    }

    if ($action === 'update') {
        $id     = (int)($_POST['emp_id'] ?? 0);
        $name   = trim($_POST['name'] ?? '');
        $dept   = trim($_POST['department'] ?? '');
        $pos    = trim($_POST['position'] ?? '');
        $color  = $_POST['avatar_color'] ?? $avatar_colors[0];
        $phone  = trim($_POST['phone'] ?? '');
        $email  = trim($_POST['email'] ?? '');
        $bd     = trim($_POST['birth_date'] ?? '');
        $hired  = trim($_POST['hired_at'] ?? '');
        $empnum = trim($_POST['employee_number'] ?? '');
        $wstart = trim($_POST['work_start_time'] ?? '09:00');
        $wnorm  = min(24.0, max(1.0, (float)($_POST['work_norm_hours'] ?? 8)));
        $vac    = max(0, (int)($_POST['vacation_days_total'] ?? 28));
        $mgr    = (int)($_POST['manager_id'] ?? 0);
        if (!in_array($color, $avatar_colors, true)) $color = $avatar_colors[0];

        if ($name === '' || $id <= 0) {
            $error = 'Некорректные данные.';
        } else {
            $db->prepare(
                "UPDATE employees SET name=?, department=?, position=?, avatar_color=?,
                 phone=?, email=?, birth_date=?, hired_at=?, employee_number=?,
                 work_start_time=?, work_norm_hours=?, vacation_days_total=?, manager_id=?
                 WHERE id=?"
            )->execute([
                $name, $dept ?: 'Общий отдел', $pos, $color,
                $phone, $email,
                $bd    ?: null,
                $hired ?: null,
                $empnum, $wstart ?: '09:00:00', $wnorm, $vac,
                $mgr > 0 ? $mgr : null,
                $id,
            ]);
            header('Location: employees.php?updated=1');
            exit;
        }
    }

    if ($action === 'archive') {
        $id = (int)($_POST['emp_id'] ?? 0);
        if ($id > 0) $db->prepare("UPDATE employees SET is_active=0 WHERE id=?")->execute([$id]);
        header('Location: employees.php'); exit;
    }

    if ($action === 'restore') {
        $id = (int)($_POST['emp_id'] ?? 0);
        if ($id > 0) $db->prepare("UPDATE employees SET is_active=1 WHERE id=?")->execute([$id]);
        header('Location: employees.php'); exit;
    }
}

$show_archived = isset($_GET['archived']);
$employees = $db->query(
    "SELECT e.*,
            COUNT(DISTINCT CASE WHEN a.status IN ('present','late','remote') THEN a.date END) AS present_days,
            COUNT(DISTINCT a.date) AS total_marked
     FROM employees e
     LEFT JOIN attendance a ON a.employee_id = e.id AND a.date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
     WHERE e.is_active = " . ($show_archived ? '0' : '1') . "
     GROUP BY e.id
     ORDER BY e.name"
)->fetchAll();

// All active employees for manager_id picker
$all_active = $db->query("SELECT id, name FROM employees WHERE is_active=1 ORDER BY name")->fetchAll();

$total_active   = (int)$db->query("SELECT COUNT(*) FROM employees WHERE is_active=1")->fetchColumn();
$total_archived = (int)$db->query("SELECT COUNT(*) FROM employees WHERE is_active=0")->fetchColumn();

$added   = isset($_GET['added']);
$updated = isset($_GET['updated']);

$cur_month = date('Y-m');
$year  = (int)date('Y');
$month = (int)date('m');

page_start('Сотрудники', 'employees');
?>

<?php if ($added):   ?><div class="alert alert-success fade-in"><?= svg('check-circle',16) ?> Сотрудник добавлен!</div><?php endif; ?>
<?php if ($updated): ?><div class="alert alert-success fade-in"><?= svg('check-circle',16) ?> Данные сохранены.</div><?php endif; ?>
<?php if ($error):   ?><div class="alert alert-error fade-in"><?= svg('x-circle',16) ?> <?= h($error) ?></div><?php endif; ?>

<!-- Header row -->
<div class="flex-center gap-12 mb-24 fade-in" style="flex-wrap:wrap">
  <div class="tabs">
    <a href="employees.php" class="tab-btn <?= !$show_archived ? 'active' : '' ?>">
      Активные (<?= $total_active ?>)
    </a>
    <a href="employees.php?archived=1" class="tab-btn <?= $show_archived ? 'active' : '' ?>">
      Архив (<?= $total_archived ?>)
    </a>
  </div>
  <button class="btn btn-primary btn-sm" onclick="document.getElementById('add-modal').classList.add('open')" style="margin-left:auto">
    <?= svg('plus',15) ?> Добавить сотрудника
  </button>
</div>

<!-- Employee cards -->
<div class="emp-grid fade-in" style="animation-delay:60ms">
<?php if (empty($employees)): ?>
  <div class="card" style="text-align:center;padding:40px;color:var(--muted);grid-column:1/-1">
    <?= svg('users',40) ?>
    <p style="margin-top:12px">Нет сотрудников</p>
  </div>
<?php endif; ?>
<?php foreach ($employees as $emp):
    $monthly_pct = attendance_percent((int)$emp['id'], $year, $month);
    $today_bday  = !empty($emp['birth_date']) && date('m-d') === date('m-d', strtotime($emp['birth_date']));
?>
<div class="emp-card <?= $show_archived ? 'archived' : '' ?> fade-in" style="position:relative">
  <?php if ($today_bday): ?>
  <div style="position:absolute;top:8px;right:8px;color:#fbbf24" title="День рождения сегодня!"><?= svg('cake',16) ?></div>
  <?php endif; ?>
  <?= render_avatar($emp['name'], $emp['avatar_color'], 56) ?>
  <div class="emp-card-name"><?= h($emp['name']) ?></div>
  <?php if ($emp['position']): ?><div class="emp-card-pos"><?= h($emp['position']) ?></div><?php endif; ?>
  <span class="emp-card-dept"><?= h($emp['department']) ?></span>

  <?php if (!empty($emp['birth_date'])): ?>
  <div style="font-size:.68rem;color:var(--muted);margin-top:4px">
    <?= svg('cake',11) ?> <?= date('d.m.Y', strtotime($emp['birth_date'])) ?>
  </div>
  <?php endif; ?>

  <div class="emp-card-stats">
    <div class="emp-stat">
      <strong><?= $emp['present_days'] ?></strong>
      явок за 30 дн.
    </div>
    <div class="emp-stat">
      <?= svg_arc($monthly_pct, 46, $monthly_pct >= 80 ? '#10b981' : ($monthly_pct >= 50 ? '#f59e0b' : '#ef4444')) ?>
      <div style="font-size:.65rem;margin-top:2px">этот месяц</div>
    </div>
  </div>

  <div style="display:flex;gap:6px;margin-top:4px;flex-wrap:wrap">
    <a href="employee.php?id=<?= $emp['id'] ?>" class="btn btn-ghost btn-xs">
      <?= svg('user',12) ?> Профиль
    </a>
    <button class="btn btn-ghost btn-xs" onclick="openEditModal(<?= h(json_encode([
        'id'                  => $emp['id'],
        'name'                => $emp['name'],
        'department'          => $emp['department'],
        'position'            => $emp['position'],
        'avatar_color'        => $emp['avatar_color'],
        'phone'               => $emp['phone'] ?? '',
        'email'               => $emp['email'] ?? '',
        'birth_date'          => $emp['birth_date'] ?? '',
        'hired_at'            => $emp['hired_at'] ?? '',
        'employee_number'     => $emp['employee_number'] ?? '',
        'work_start_time'     => substr((string)($emp['work_start_time'] ?? '09:00:00'),0,5),
        'work_norm_hours'     => $emp['work_norm_hours'] ?? 8,
        'vacation_days_total' => $emp['vacation_days_total'] ?? 28,
        'manager_id'          => $emp['manager_id'] ?? '',
    ])) ?>)">
      <?= svg('edit-2',12) ?> Изменить
    </button>
    <?php if (!$show_archived): ?>
    <form method="POST" onsubmit="return confirm('Архивировать сотрудника?')">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="archive">
      <input type="hidden" name="emp_id" value="<?= $emp['id'] ?>">
      <button type="submit" class="btn btn-ghost btn-xs" style="color:var(--danger)">
        <?= svg('archive',12) ?>
      </button>
    </form>
    <?php else: ?>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="restore">
      <input type="hidden" name="emp_id" value="<?= $emp['id'] ?>">
      <button type="submit" class="btn btn-ghost btn-xs" style="color:var(--success)">
        <?= svg('check-circle',12) ?> Восстановить
      </button>
    </form>
    <?php endif; ?>
  </div>
</div>
<?php endforeach; ?>
</div>

<!-- ── Add Employee Modal ─────────────────────────────────────────────────── -->
<div class="modal-backdrop" id="add-modal" onclick="if(event.target===this)this.classList.remove('open')">
  <div class="modal" style="max-width:560px;width:95%;max-height:90vh;overflow-y:auto">
    <h3><?= svg('plus',18) ?> Добавить сотрудника</h3>

    <?php if ($error && ($_POST['action'] ?? '') === 'add'): ?>
    <div class="alert alert-error" style="margin-bottom:16px"><?= svg('x-circle',15) ?> <?= h($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="employees.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <?= emp_form_fields($avatar_colors, $all_active, []) ?>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" onclick="document.getElementById('add-modal').classList.remove('open')">Отмена</button>
        <button type="submit" class="btn btn-primary"><?= svg('check-circle',16) ?> Добавить</button>
      </div>
    </form>
  </div>
</div>

<!-- ── Edit Employee Modal ────────────────────────────────────────────────── -->
<div class="modal-backdrop" id="edit-modal" onclick="if(event.target===this)this.classList.remove('open')">
  <div class="modal" style="max-width:560px;width:95%;max-height:90vh;overflow-y:auto">
    <h3><?= svg('edit-2',18) ?> Изменить данные сотрудника</h3>
    <form method="POST" action="employees.php" id="edit-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="emp_id" id="edit-emp-id" value="">
      <div id="edit-form-fields"></div>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" onclick="document.getElementById('edit-modal').classList.remove('open')">Отмена</button>
        <button type="submit" class="btn btn-primary"><?= svg('check-circle',16) ?> Сохранить</button>
      </div>
    </form>
  </div>
</div>

<style>
input[type=radio]:checked + .color-dot { border-color: #fff !important; box-shadow: 0 0 0 2px currentColor; }
</style>

<script>
const COLORS = <?= json_encode($avatar_colors) ?>;
const ALL_EMP = <?= json_encode(array_map(fn($e) => ['id'=>$e['id'],'name'=>$e['name']], $all_active)) ?>;

function getInitials(name) {
  return name.trim().split(/\s+/).slice(0,2).map(w=>w[0]?.toUpperCase()||'').join('');
}
function shadeColor(hex, amt) {
  hex = hex.replace('#','');
  if (hex.length===3) hex = hex[0]+hex[0]+hex[1]+hex[1]+hex[2]+hex[2];
  const r = Math.max(0,Math.min(255,parseInt(hex.slice(0,2),16)+amt));
  const g = Math.max(0,Math.min(255,parseInt(hex.slice(2,4),16)+amt));
  const b = Math.max(0,Math.min(255,parseInt(hex.slice(4,6),16)+amt));
  return '#'+[r,g,b].map(v=>v.toString(16).padStart(2,'0')).join('');
}
function renderSVGAvatar(name, color, size=42) {
  const id   = 'pg'+Math.random().toString(36).slice(2);
  const init = getInitials(name) || '??';
  const dark = shadeColor(color,-40);
  const h    = size/2, fs = Math.floor(size*0.38);
  return `<svg width="${size}" height="${size}" viewBox="0 0 ${size} ${size}" xmlns="http://www.w3.org/2000/svg">
    <defs><linearGradient id="${id}" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="${color}"/><stop offset="100%" stop-color="${dark}"/>
    </linearGradient></defs>
    <circle cx="${h}" cy="${h}" r="${h}" fill="url(#${id})"/>
    <text x="50%" y="50%" text-anchor="middle" dominant-baseline="central"
      font-family="Inter,system-ui" font-weight="700" font-size="${fs}" fill="#fff">${init}</text></svg>`;
}

function buildColorPicker(selectedColor, prefix) {
  return COLORS.map(c => {
    const checked = c === selectedColor ? 'checked' : '';
    const border  = c === selectedColor ? 'border-color:#fff;box-shadow:0 0 0 2px ' + c : '';
    return `<label style="cursor:pointer">
      <input type="radio" name="avatar_color" value="${c}" ${checked} style="display:none"
             onchange="updatePreview('${prefix}')">
      <span class="color-dot" style="background:${c};width:28px;height:28px;border-radius:50%;display:block;border:2px solid transparent;${border};transition:border-color .15s"></span>
    </label>`;
  }).join('');
}

function buildManagerSelect(selectedId) {
  let opts = '<option value="">— Не назначен —</option>';
  ALL_EMP.forEach(e => {
    opts += `<option value="${e.id}" ${String(e.id) === String(selectedId) ? 'selected' : ''}>${e.name}</option>`;
  });
  return opts;
}

function buildFormFields(d, prefix) {
  return `
  <div class="form-group">
    <label class="form-label">Имя и фамилия *</label>
    <input type="text" name="name" id="${prefix}-name" class="form-control" required
           placeholder="Иван Иванов" value="${esc(d.name||'')}" oninput="updatePreview('${prefix}')">
  </div>
  <div class="input-group">
    <div class="form-group">
      <label class="form-label">Отдел</label>
      <input type="text" name="department" id="${prefix}-dept" class="form-control"
             placeholder="Разработка" value="${esc(d.department||'')}" oninput="updatePreview('${prefix}')">
    </div>
    <div class="form-group">
      <label class="form-label">Должность</label>
      <input type="text" name="position" class="form-control"
             placeholder="Developer" value="${esc(d.position||'')}">
    </div>
  </div>
  <div class="input-group">
    <div class="form-group">
      <label class="form-label">Телефон</label>
      <input type="text" name="phone" class="form-control" placeholder="+998 90 000 00 00" value="${esc(d.phone||'')}">
    </div>
    <div class="form-group">
      <label class="form-label">Email</label>
      <input type="email" name="email" class="form-control" placeholder="ivan@example.com" value="${esc(d.email||'')}">
    </div>
  </div>
  <div class="input-group">
    <div class="form-group">
      <label class="form-label">Дата рождения</label>
      <input type="date" name="birth_date" class="form-control" value="${esc(d.birth_date||'')}">
    </div>
    <div class="form-group">
      <label class="form-label">Дата приёма</label>
      <input type="date" name="hired_at" class="form-control" value="${esc(d.hired_at||'')}">
    </div>
  </div>
  <div class="input-group">
    <div class="form-group">
      <label class="form-label">Табельный номер</label>
      <input type="text" name="employee_number" class="form-control" placeholder="001" value="${esc(d.employee_number||'')}">
    </div>
    <div class="form-group">
      <label class="form-label">Дней отпуска</label>
      <input type="number" name="vacation_days_total" class="form-control" min="0" max="365" value="${d.vacation_days_total||28}">
    </div>
  </div>
  <div class="input-group">
    <div class="form-group">
      <label class="form-label">Начало рабочего дня</label>
      <input type="time" name="work_start_time" class="form-control" value="${esc(d.work_start_time||'09:00')}">
    </div>
    <div class="form-group">
      <label class="form-label">Норма часов</label>
      <input type="number" name="work_norm_hours" class="form-control" min="1" max="24" step="0.5" value="${d.work_norm_hours||8}">
    </div>
  </div>
  <div class="form-group">
    <label class="form-label">Руководитель</label>
    <select name="manager_id" class="form-control">${buildManagerSelect(d.manager_id||'')}</select>
  </div>
  <div class="form-group">
    <label class="form-label">Цвет аватара</label>
    <div style="display:flex;gap:8px;flex-wrap:wrap" id="${prefix}-color-picker">${buildColorPicker(d.avatar_color||COLORS[0], prefix)}</div>
  </div>
  <div style="display:flex;align-items:center;gap:12px;margin:12px 0;padding:12px;background:var(--surface2);border-radius:8px">
    <div id="${prefix}-preview-svg"></div>
    <div>
      <div style="font-weight:600;font-size:.875rem" id="${prefix}-preview-name">${esc(d.name||'Имя')}</div>
      <div style="font-size:.72rem;color:var(--muted)" id="${prefix}-preview-dept">${esc(d.department||'Отдел')}</div>
    </div>
  </div>`;
}

function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;'); }

function updatePreview(prefix) {
  const name  = document.getElementById(prefix+'-name')?.value  || 'Иван Иванов';
  const dept  = document.getElementById(prefix+'-dept')?.value  || 'Отдел';
  const color = document.querySelector(`#${prefix}-color-picker [name=avatar_color]:checked`)?.value || COLORS[0];
  const svgEl = document.getElementById(prefix+'-preview-svg');
  if (svgEl) svgEl.innerHTML = renderSVGAvatar(name, color, 42);
  const nm = document.getElementById(prefix+'-preview-name');
  const dp = document.getElementById(prefix+'-preview-dept');
  if (nm) nm.textContent = name;
  if (dp) dp.textContent = dept;
}

// ── Add modal ──────────────────────────────────────────────────────────────
(function() {
  const flds = document.querySelector('#add-modal form div:first-child');
  // Fields are rendered server-side via emp_form_fields() — just wire up preview
  const addModal = document.getElementById('add-modal');
  addModal.addEventListener('change', () => updatePreview('add'));
  addModal.addEventListener('input', () => updatePreview('add'));
  // Init preview
  setTimeout(() => updatePreview('add'), 50);
})();

// ── Edit modal ─────────────────────────────────────────────────────────────
function openEditModal(data) {
  document.getElementById('edit-emp-id').value = data.id;
  document.getElementById('edit-form-fields').innerHTML = buildFormFields(data, 'edit');
  document.getElementById('edit-modal').classList.add('open');
  setTimeout(() => updatePreview('edit'), 50);
  // Wire color picker
  document.getElementById('edit-modal').addEventListener('change', () => updatePreview('edit'));
  document.getElementById('edit-modal').addEventListener('input',  () => updatePreview('edit'));
}

document.addEventListener('keydown', e => {
  if (e.key === 'Escape') {
    document.getElementById('add-modal').classList.remove('open');
    document.getElementById('edit-modal').classList.remove('open');
  }
});

<?php if ($error && ($_POST['action'] ?? '') === 'add'): ?>
document.getElementById('add-modal').classList.add('open');
<?php endif; ?>
</script>

<?php
// Helper: render shared form fields (server-side, for the Add modal)
function emp_form_fields(array $colors, array $all_active, array $defaults): void {
    $v = fn(string $k) => h($defaults[$k] ?? '');
    ?>
    <div class="form-group">
      <label class="form-label">Имя и фамилия *</label>
      <input type="text" name="name" id="add-name" class="form-control" required
             placeholder="Иван Иванов" value="<?= $v('name') ?>" oninput="updatePreview('add')">
    </div>
    <div class="input-group">
      <div class="form-group">
        <label class="form-label">Отдел</label>
        <input type="text" name="department" id="add-dept" class="form-control"
               placeholder="Разработка" value="<?= $v('department') ?>" oninput="updatePreview('add')">
      </div>
      <div class="form-group">
        <label class="form-label">Должность</label>
        <input type="text" name="position" class="form-control"
               placeholder="Developer" value="<?= $v('position') ?>">
      </div>
    </div>
    <div class="input-group">
      <div class="form-group">
        <label class="form-label">Телефон</label>
        <input type="text" name="phone" class="form-control" placeholder="+998 90 000 00 00" value="<?= $v('phone') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Email</label>
        <input type="email" name="email" class="form-control" placeholder="ivan@example.com" value="<?= $v('email') ?>">
      </div>
    </div>
    <div class="input-group">
      <div class="form-group">
        <label class="form-label">Дата рождения</label>
        <input type="date" name="birth_date" class="form-control" value="<?= $v('birth_date') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Дата приёма</label>
        <input type="date" name="hired_at" class="form-control" value="<?= $v('hired_at') ?>">
      </div>
    </div>
    <div class="input-group">
      <div class="form-group">
        <label class="form-label">Табельный номер</label>
        <input type="text" name="employee_number" class="form-control" placeholder="001" value="<?= $v('employee_number') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Дней отпуска</label>
        <input type="number" name="vacation_days_total" class="form-control" min="0" max="365" value="<?= h($defaults['vacation_days_total'] ?? '28') ?>">
      </div>
    </div>
    <div class="input-group">
      <div class="form-group">
        <label class="form-label">Начало рабочего дня</label>
        <input type="time" name="work_start_time" class="form-control" value="<?= h($defaults['work_start_time'] ?? '09:00') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Норма часов</label>
        <input type="number" name="work_norm_hours" class="form-control" min="1" max="24" step="0.5" value="<?= h($defaults['work_norm_hours'] ?? '8') ?>">
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Руководитель</label>
      <select name="manager_id" class="form-control">
        <option value="">— Не назначен —</option>
        <?php foreach ($all_active as $ae): ?>
        <option value="<?= $ae['id'] ?>"><?= h($ae['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">Цвет аватара</label>
      <div style="display:flex;gap:8px;flex-wrap:wrap" id="add-color-picker">
        <?php foreach ($colors as $c): ?>
        <label style="cursor:pointer">
          <input type="radio" name="avatar_color" value="<?= $c ?>" style="display:none"
                 <?= ($c === $colors[0]) ? 'checked' : '' ?> onchange="updatePreview('add')">
          <span class="color-dot" style="background:<?= $c ?>;width:28px;height:28px;border-radius:50%;display:block;border:2px solid transparent;transition:border-color .15s"></span>
        </label>
        <?php endforeach; ?>
      </div>
    </div>
    <div id="avatar-preview" style="display:flex;align-items:center;gap:12px;margin:12px 0;padding:12px;background:var(--surface2);border-radius:8px">
      <div id="add-preview-svg"></div>
      <div>
        <div style="font-weight:600;font-size:.875rem" id="add-preview-name">Иван Иванов</div>
        <div style="font-size:.72rem;color:var(--muted)" id="add-preview-dept">Отдел</div>
      </div>
    </div>
    <?php
}
page_end();
?>
