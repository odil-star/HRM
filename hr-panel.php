<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/assets/icons.php';
require_once __DIR__ . '/includes/layout.php';

require_hr();

$db         = get_db();
$flash      = '';
$flash_type = 'ok';
$open_modal = '';

// ── POST handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // ── Добавить аккаунт ──────────────────────────────────────────────────
    if ($action === 'add') {
        $username = trim($_POST['username'] ?? '');
        $name     = trim($_POST['name']     ?? '');
        $password = $_POST['password']      ?? '';
        $role     = in_array($_POST['role'] ?? '', ['employee','hr'], true) ? $_POST['role'] : 'employee';
        $dept     = trim($_POST['department'] ?? '') ?: 'Общий отдел';
        $pos      = trim($_POST['position']   ?? '');

        if ($username === '' || $name === '' || $password === '') {
            $flash = 'Заполните все обязательные поля.';
            $flash_type = 'err';
            $open_modal = 'add-modal';
        } elseif (strlen($password) < 6) {
            $flash = 'Пароль должен содержать не менее 6 символов.';
            $flash_type = 'err';
            $open_modal = 'add-modal';
        } else {
            $chk = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
            $chk->execute([$username]);
            if ((int)$chk->fetchColumn() > 0) {
                $flash = 'Логин «' . h($username) . '» уже занят.';
                $flash_type = 'err';
                $open_modal = 'add-modal';
            } else {
                $employee_id = null;
                if ($role === 'employee') {
                    $db->prepare(
                        "INSERT INTO employees (name, department, position) VALUES (?, ?, ?)"
                    )->execute([$name, $dept, $pos]);
                    $employee_id = (int)$db->lastInsertId();
                }
                $db->prepare(
                    "INSERT INTO users (username, password_hash, role, employee_id, name) VALUES (?,?,?,?,?)"
                )->execute([
                    $username,
                    password_hash($password, PASSWORD_DEFAULT),
                    $role,
                    $employee_id,
                    $name,
                ]);
                header('Location: hr-panel.php?msg=added');
                exit;
            }
        }
    }

    // ── Редактировать аккаунт ─────────────────────────────────────────────
    elseif ($action === 'edit') {
        $uid      = (int)($_POST['user_id']    ?? 0);
        $name     = trim($_POST['name']        ?? '');
        $username = trim($_POST['username']     ?? '');
        $role     = in_array($_POST['role'] ?? '', ['employee','hr'], true) ? $_POST['role'] : 'employee';
        $dept     = trim($_POST['department']  ?? '') ?: 'Общий отдел';
        $pos      = trim($_POST['position']    ?? '');
        $mgr_id   = (int)($_POST['manager_id'] ?? 0) ?: null;

        if ($uid <= 0 || $name === '' || $username === '') {
            $flash = 'Неверные данные формы.';
            $flash_type = 'err';
        } else {
            $cur_s = $db->prepare("SELECT * FROM users WHERE id = ?");
            $cur_s->execute([$uid]);
            $cur   = $cur_s->fetch();

            if (!$cur || in_array($cur['role'], ['manager','admin'], true)) {
                $flash = 'Нет прав для редактирования этого пользователя.';
                $flash_type = 'err';
            } else {
                $dup = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id != ?");
                $dup->execute([$username, $uid]);
                if ((int)$dup->fetchColumn() > 0) {
                    $flash = 'Логин «' . h($username) . '» уже занят.';
                    $flash_type = 'err';
                } else {
                    $db->prepare("UPDATE users SET name = ?, username = ?, role = ? WHERE id = ?")
                       ->execute([$name, $username, $role, $uid]);

                    if ($cur['employee_id']) {
                        $db->prepare(
                            "UPDATE employees SET name = ?, department = ?, position = ?, manager_id = ? WHERE id = ?"
                        )->execute([$name, $dept, $pos, $mgr_id, $cur['employee_id']]);
                    } elseif ($role === 'employee') {
                        $db->prepare(
                            "INSERT INTO employees (name, department, position, manager_id) VALUES (?,?,?,?)"
                        )->execute([$name, $dept, $pos, $mgr_id]);
                        $newEmp = (int)$db->lastInsertId();
                        $db->prepare("UPDATE users SET employee_id = ? WHERE id = ?")
                           ->execute([$newEmp, $uid]);
                    }
                    header('Location: hr-panel.php?msg=edited');
                    exit;
                }
            }
        }
    }

    // ── Сброс пароля ──────────────────────────────────────────────────────
    elseif ($action === 'reset_password') {
        $uid = (int)($_POST['user_id']      ?? 0);
        $pwd = $_POST['new_password']        ?? '';

        if ($uid <= 0 || strlen($pwd) < 6) {
            $flash = 'Пароль должен содержать не менее 6 символов.';
            $flash_type = 'err';
        } else {
            $cur_s = $db->prepare("SELECT role FROM users WHERE id = ?");
            $cur_s->execute([$uid]);
            $cur   = $cur_s->fetch();
            if (!$cur || $cur['role'] === 'admin') {
                $flash = 'Нет прав для сброса пароля этого пользователя.';
                $flash_type = 'err';
            } else {
                $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
                   ->execute([password_hash($pwd, PASSWORD_DEFAULT), $uid]);
                header('Location: hr-panel.php?msg=pwd');
                exit;
            }
        }
    }

    // ── Активировать / деактивировать ────────────────────────────────────
    elseif ($action === 'toggle_active') {
        $uid = (int)($_POST['user_id'] ?? 0);
        if ($uid > 0) {
            $cur_s = $db->prepare("SELECT role, is_active FROM users WHERE id = ?");
            $cur_s->execute([$uid]);
            $cur   = $cur_s->fetch();
            if ($cur && $cur['role'] !== 'admin') {
                $db->prepare("UPDATE users SET is_active = ? WHERE id = ?")
                   ->execute([$cur['is_active'] ? 0 : 1, $uid]);
            }
        }
        header('Location: hr-panel.php');
        exit;
    }
}

// Flash из редиректа
if (isset($_GET['msg']) && $flash === '') {
    $flash = match($_GET['msg']) {
        'added'  => 'Аккаунт успешно создан.',
        'edited' => 'Данные сотрудника обновлены.',
        'pwd'    => 'Пароль успешно сброшен.',
        default  => '',
    };
    $flash_type = 'ok';
}

// ── Данные ────────────────────────────────────────────────────────────────
$search = trim($_GET['search'] ?? '');
$dept_f = trim($_GET['dept']   ?? '');

$where_parts = ["u.role != 'admin'"];
$params      = [];
if ($search !== '') {
    $where_parts[] = "(u.name LIKE ? OR u.username LIKE ?)";
    $params[]      = "%{$search}%";
    $params[]      = "%{$search}%";
}
if ($dept_f !== '') {
    $where_parts[] = "e.department = ?";
    $params[]      = $dept_f;
}
$where_sql = implode(' AND ', $where_parts);

$stmt = $db->prepare("
    SELECT u.id, u.username, u.name, u.role, u.is_active, u.employee_id, u.created_at,
           e.department, e.position, e.avatar_color, e.manager_id
    FROM users u
    LEFT JOIN employees e ON e.id = u.employee_id
    WHERE {$where_sql}
    ORDER BY u.name
");
$stmt->execute($params);
$users = $stmt->fetchAll();

// Отделы для фильтра
$departments = $db->query(
    "SELECT DISTINCT department FROM employees WHERE is_active = 1 ORDER BY department"
)->fetchAll(PDO::FETCH_COLUMN);

// Сотрудники для поля «руководитель» в форме редактирования
$emp_list = $db->query(
    "SELECT id, name, department FROM employees WHERE is_active = 1 ORDER BY name"
)->fetchAll();

// Статистика
$total_u    = (int)$db->query("SELECT COUNT(*) FROM users WHERE role != 'admin'")->fetchColumn();
$active_u   = (int)$db->query("SELECT COUNT(*) FROM users WHERE role != 'admin' AND is_active = 1")->fetchColumn();
$inactive_u = $total_u - $active_u;

function hr_role_badge(string $role): string {
    return match($role) {
        'manager' => '<span class="badge-pill" style="background:rgba(99,102,241,.15);color:#a5b4fc">Руководитель</span>',
        'hr'      => '<span class="badge-pill" style="background:rgba(139,92,246,.15);color:#c4b5fd">HR</span>',
        default   => '<span class="badge-pill" style="background:rgba(16,185,129,.15);color:#6ee7b7">Сотрудник</span>',
    };
}

page_start('HR Панель', 'hr-panel');
?>

<?php if ($flash): ?>
<div class="alert <?= $flash_type === 'ok' ? 'alert-success' : 'alert-error' ?> fade-in">
  <?= svg($flash_type === 'ok' ? 'check-circle' : 'x-circle', 16) ?> <?= h($flash) ?>
</div>
<?php endif; ?>

<!-- ── Заголовок + поиск ─────────────────────────────────────────────────── -->
<div class="flex-center gap-12 mb-24 fade-in" style="flex-wrap:wrap">
  <form method="GET" action="hr-panel.php" style="display:flex;gap:8px;flex-wrap:wrap;flex:1">
    <div class="search-wrap">
      <?= svg('search', 15) ?>
      <input type="text" name="search" class="search-input" placeholder="Поиск по имени или логину"
             value="<?= h($search) ?>">
    </div>
    <select name="dept" class="form-control" style="width:auto;padding:7px 12px" onchange="this.form.submit()">
      <option value="">Все отделы</option>
      <?php foreach ($departments as $d): ?>
      <option value="<?= h($d) ?>" <?= $dept_f === $d ? 'selected' : '' ?>><?= h($d) ?></option>
      <?php endforeach; ?>
    </select>
    <?php if ($search !== '' || $dept_f !== ''): ?>
    <a href="hr-panel.php" class="btn btn-ghost btn-sm"><?= svg('x', 14) ?> Сбросить</a>
    <?php endif; ?>
  </form>
  <button class="btn btn-primary btn-sm" onclick="document.getElementById('add-modal').classList.add('open')">
    <?= svg('plus', 15) ?> Добавить аккаунт
  </button>
</div>

<!-- ── KPI ──────────────────────────────────────────────────────────────── -->
<div class="kpi-grid fade-in" style="grid-template-columns:repeat(3,1fr);margin-bottom:24px;animation-delay:40ms">
  <div class="kpi-card">
    <div class="kpi-icon c-indigo"><?= svg('users', 22) ?></div>
    <div class="kpi-body">
      <div class="kpi-label">Всего аккаунтов</div>
      <div class="kpi-value"><?= $total_u ?></div>
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-icon c-green"><?= svg('check-circle', 22) ?></div>
    <div class="kpi-body">
      <div class="kpi-label">Активных</div>
      <div class="kpi-value"><?= $active_u ?></div>
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-icon c-red"><?= svg('x-circle', 22) ?></div>
    <div class="kpi-body">
      <div class="kpi-label">Деактивированных</div>
      <div class="kpi-value"><?= $inactive_u ?></div>
    </div>
  </div>
</div>

<!-- ── Таблица пользователей ─────────────────────────────────────────────── -->
<div class="card fade-in" style="animation-delay:80ms">
  <div class="card-header">
    <span class="card-title"><?= svg('users', 18) ?> Аккаунты сотрудников</span>
    <span class="text-muted" style="font-size:.75rem"><?= count($users) ?> записей</span>
  </div>

  <?php if (empty($users)): ?>
  <div style="text-align:center;padding:48px;color:var(--muted)">
    <?= svg('users', 40) ?>
    <p style="margin-top:12px">Аккаунты не найдены</p>
  </div>
  <?php else: ?>
  <div class="table-outer">
    <table class="data-table" id="hr-table">
      <thead>
        <tr>
          <th>Сотрудник</th>
          <th>Логин</th>
          <th>Роль</th>
          <th>Отдел</th>
          <th>Должность</th>
          <th>Статус</th>
          <th style="text-align:right">Действия</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u):
            $color     = $u['avatar_color'] ?: '#6366f1';
            $can_edit  = !in_array($u['role'], ['manager','admin'], true);
        ?>
        <tr data-name="<?= h(strtolower($u['name'] . ' ' . $u['username'])) ?>">
          <td>
            <div style="display:flex;align-items:center;gap:10px">
              <?= render_avatar($u['name'], $color, 32) ?>
              <span style="font-weight:600;font-size:.875rem"><?= h($u['name']) ?></span>
            </div>
          </td>
          <td><code style="font-size:.8rem;color:var(--accent2)"><?= h($u['username']) ?></code></td>
          <td><?= hr_role_badge($u['role']) ?></td>
          <td><?= h($u['department'] ?? '—') ?></td>
          <td style="color:var(--muted);font-size:.82rem"><?= h($u['position'] ?? '—') ?></td>
          <td>
            <?php if ($u['is_active']): ?>
              <span class="badge-pill" style="background:rgba(16,185,129,.12);color:#6ee7b7">Активен</span>
            <?php else: ?>
              <span class="badge-pill" style="background:rgba(239,68,68,.12);color:#fca5a5">Неактивен</span>
            <?php endif; ?>
          </td>
          <td>
            <div style="display:flex;gap:6px;justify-content:flex-end;flex-wrap:wrap">
              <?php if ($can_edit): ?>
              <button class="btn btn-ghost btn-xs"
                data-uid="<?= $u['id'] ?>"
                data-name="<?= h($u['name']) ?>"
                data-username="<?= h($u['username']) ?>"
                data-role="<?= h($u['role']) ?>"
                data-dept="<?= h($u['department'] ?? '') ?>"
                data-pos="<?= h($u['position'] ?? '') ?>"
                data-mgrid="<?= (int)($u['manager_id'] ?? 0) ?>"
                data-hasempid="<?= $u['employee_id'] ? '1' : '0' ?>"
                onclick="openEditModal(this)">
                <?= svg('settings', 13) ?> Изменить
              </button>
              <button class="btn btn-ghost btn-xs"
                data-uid="<?= $u['id'] ?>"
                data-name="<?= h($u['name']) ?>"
                onclick="openPwdModal(this)">
                <?= svg('eye', 13) ?> Пароль
              </button>
              <form method="POST" style="display:inline"
                onsubmit="return confirm('<?= $u['is_active'] ? 'Деактивировать' : 'Активировать' ?> аккаунт «<?= h($u['name']) ?>»?')">
                <?= csrf_field() ?>
                <input type="hidden" name="action"  value="toggle_active">
                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                <button type="submit" class="btn btn-xs <?= $u['is_active'] ? 'btn-ghost' : 'btn-success' ?>"
                  style="<?= $u['is_active'] ? 'color:var(--danger)' : '' ?>">
                  <?= svg($u['is_active'] ? 'x-circle' : 'check-circle', 13) ?>
                  <?= $u['is_active'] ? 'Деактив.' : 'Активир.' ?>
                </button>
              </form>
              <?php else: ?>
              <span style="color:var(--muted);font-size:.75rem">нет прав</span>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- ── Модал: Добавить аккаунт ───────────────────────────────────────────── -->
<div class="modal-backdrop" id="add-modal" onclick="if(event.target===this)this.classList.remove('open')">
  <div class="modal" style="max-width:520px;width:95%">
    <h3><?= svg('plus', 18) ?> Добавить аккаунт</h3>

    <form method="POST" action="hr-panel.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">

      <div class="input-group">
        <div class="form-group">
          <label class="form-label">Имя и фамилия *</label>
          <input type="text" name="name" class="form-control" required placeholder="Иван Иванов"
                 value="<?= h($_POST['name'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Логин *</label>
          <input type="text" name="username" class="form-control" required placeholder="ivanov"
                 value="<?= h($_POST['username'] ?? '') ?>">
        </div>
      </div>

      <div class="input-group">
        <div class="form-group">
          <label class="form-label">Пароль *</label>
          <input type="password" name="password" class="form-control" required placeholder="Минимум 6 символов">
        </div>
        <div class="form-group">
          <label class="form-label">Роль</label>
          <select name="role" class="form-control" id="add-role-select" onchange="toggleDeptFields('add')">
            <option value="employee" <?= (($_POST['role'] ?? '') !== 'hr') ? 'selected' : '' ?>>Сотрудник</option>
            <option value="hr"       <?= (($_POST['role'] ?? '') === 'hr') ? 'selected' : '' ?>>HR специалист</option>
          </select>
        </div>
      </div>

      <div id="add-dept-fields">
        <div class="input-group">
          <div class="form-group">
            <label class="form-label">Отдел</label>
            <input type="text" name="department" class="form-control" placeholder="Разработка"
                   value="<?= h($_POST['department'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Должность</label>
            <input type="text" name="position" class="form-control" placeholder="Developer"
                   value="<?= h($_POST['position'] ?? '') ?>">
          </div>
        </div>
      </div>

      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" onclick="document.getElementById('add-modal').classList.remove('open')">Отмена</button>
        <button type="submit" class="btn btn-primary"><?= svg('check-circle', 16) ?> Создать аккаунт</button>
      </div>
    </form>
  </div>
</div>

<!-- ── Модал: Изменить данные ─────────────────────────────────────────────── -->
<div class="modal-backdrop" id="edit-modal" onclick="if(event.target===this)this.classList.remove('open')">
  <div class="modal" style="max-width:520px;width:95%">
    <h3><?= svg('settings', 18) ?> Изменить данные</h3>

    <form method="POST" action="hr-panel.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action"  value="edit">
      <input type="hidden" name="user_id" id="edit-uid">

      <div class="input-group">
        <div class="form-group">
          <label class="form-label">Имя и фамилия *</label>
          <input type="text" name="name" id="edit-name" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">Логин *</label>
          <input type="text" name="username" id="edit-username" class="form-control" required>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Роль</label>
        <select name="role" id="edit-role" class="form-control" onchange="toggleDeptFields('edit')">
          <option value="employee">Сотрудник</option>
          <option value="hr">HR специалист</option>
        </select>
      </div>

      <div id="edit-dept-fields">
        <div class="input-group">
          <div class="form-group">
            <label class="form-label">Отдел</label>
            <input type="text" name="department" id="edit-dept" class="form-control" placeholder="Разработка">
          </div>
          <div class="form-group">
            <label class="form-label">Должность</label>
            <input type="text" name="position" id="edit-pos" class="form-control" placeholder="Developer">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Руководитель</label>
          <select name="manager_id" id="edit-mgrid" class="form-control">
            <option value="">— Не назначен —</option>
            <?php foreach ($emp_list as $e): ?>
            <option value="<?= $e['id'] ?>"><?= h($e['name']) ?> (<?= h($e['department']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" onclick="document.getElementById('edit-modal').classList.remove('open')">Отмена</button>
        <button type="submit" class="btn btn-primary"><?= svg('check-circle', 16) ?> Сохранить</button>
      </div>
    </form>
  </div>
</div>

<!-- ── Модал: Сброс пароля ────────────────────────────────────────────────── -->
<div class="modal-backdrop" id="pwd-modal" onclick="if(event.target===this)this.classList.remove('open')">
  <div class="modal" style="max-width:380px;width:95%">
    <h3><?= svg('eye', 18) ?> Сброс пароля</h3>
    <p id="pwd-modal-desc" style="color:var(--muted);font-size:.875rem;margin-bottom:20px"></p>

    <form method="POST" action="hr-panel.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action"  value="reset_password">
      <input type="hidden" name="user_id" id="pwd-uid">

      <div class="form-group">
        <label class="form-label">Новый пароль *</label>
        <input type="password" name="new_password" class="form-control" required placeholder="Минимум 6 символов">
      </div>

      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" onclick="document.getElementById('pwd-modal').classList.remove('open')">Отмена</button>
        <button type="submit" class="btn btn-danger"><?= svg('check-circle', 16) ?> Сменить пароль</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEditModal(btn) {
  document.getElementById('edit-uid').value      = btn.dataset.uid;
  document.getElementById('edit-name').value     = btn.dataset.name;
  document.getElementById('edit-username').value = btn.dataset.username;
  document.getElementById('edit-dept').value     = btn.dataset.dept;
  document.getElementById('edit-pos').value      = btn.dataset.pos;

  const roleEl = document.getElementById('edit-role');
  roleEl.value = btn.dataset.role;

  const mgrEl = document.getElementById('edit-mgrid');
  mgrEl.value = btn.dataset.mgrid || '';

  toggleDeptFields('edit');
  document.getElementById('edit-modal').classList.add('open');
}

function openPwdModal(btn) {
  document.getElementById('pwd-uid').value = btn.dataset.uid;
  document.getElementById('pwd-modal-desc').textContent =
    'Установить новый пароль для «' + btn.dataset.name + '».';
  document.getElementById('pwd-modal').classList.add('open');
}

function toggleDeptFields(prefix) {
  const role   = document.getElementById(prefix + '-role').value;
  const fields = document.getElementById(prefix + '-dept-fields');
  fields.style.display = role === 'hr' ? 'none' : '';
}

// Init states on page load
toggleDeptFields('add');
toggleDeptFields('edit');

<?php if ($open_modal): ?>
document.getElementById('<?= $open_modal ?>').classList.add('open');
<?php endif; ?>

// Live search filter
const searchInput = document.querySelector('input[name=search]');
if (searchInput) {
  searchInput.addEventListener('input', function() {
    const q = this.value.toLowerCase();
    document.querySelectorAll('#hr-table tbody tr').forEach(row => {
      row.style.display = row.dataset.name.includes(q) ? '' : 'none';
    });
  });
}
</script>

<?php page_end(); ?>
