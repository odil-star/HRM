<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/assets/icons.php';
require_once __DIR__ . '/includes/layout.php';

require_manager();

$db   = get_db();
$me   = current_user();
$ok   = '';
$error = '';

// ── POST handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id           = (int)($_POST['id'] ?? 0);
        $employee_id  = (int)($_POST['employee_id'] ?? 0);
        $name         = mb_substr(trim($_POST['name'] ?? ''), 0, 150);
        $description  = mb_substr(trim($_POST['description'] ?? ''), 0, 1000);
        $target_value = round((float)($_POST['target_value'] ?? 0), 2);
        $actual_value = round((float)($_POST['actual_value'] ?? 0), 2);
        $unit         = mb_substr(trim($_POST['unit'] ?? 'шт.'), 0, 50);
        $weight       = min(100.0, max(0.0, round((float)($_POST['weight'] ?? 0), 2)));
        $period       = $_POST['period'] ?? 'month';
        $period_start = trim($_POST['period_start'] ?? date('Y-m-01'));

        $valid_periods = ['week','month','quarter','year'];

        if ($employee_id <= 0) {
            $error = 'Выберите сотрудника.';
        } elseif ($name === '') {
            $error = 'Введите название KPI.';
        } elseif (!in_array($period, $valid_periods, true)) {
            $error = 'Неверный период.';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $period_start)) {
            $error = 'Неверная дата начала периода.';
        } else {
            if ($id > 0) {
                // Record history for changed fields
                $old = $db->prepare("SELECT * FROM kpis WHERE id=?")->execute([$id])
                    ? $db->query("SELECT * FROM kpis WHERE id=$id")->fetch() : null;
                if ($old) {
                    $track = ['name','target_value','actual_value','weight'];
                    foreach ($track as $f) {
                        $nv = $$f;
                        if ((string)$old[$f] !== (string)$nv) {
                            $db->prepare(
                                "INSERT INTO kpi_history (kpi_id, field_name, old_value, new_value, changed_by)
                                 VALUES (?,?,?,?,?)"
                            )->execute([$id, $f, $old[$f], (string)$nv, $me['id'] ?? null]);
                        }
                    }
                }
                $db->prepare(
                    "UPDATE kpis SET name=?, description=?, target_value=?, actual_value=?,
                     unit=?, weight=?, period=?, period_start=? WHERE id=?"
                )->execute([$name, $description, $target_value, $actual_value,
                             $unit, $weight, $period, $period_start, $id]);
                $ok = 'KPI обновлён.';
            } else {
                $db->prepare(
                    "INSERT INTO kpis (employee_id, name, description, target_value, actual_value,
                     unit, weight, period, period_start, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?,?)"
                )->execute([$employee_id, $name, $description, $target_value, $actual_value,
                             $unit, $weight, $period, $period_start, $me['id'] ?? null]);
                $ok = 'KPI добавлен.';
            }
            header('Location: kpi.php?ok=' . urlencode($ok) . '&emp=' . $employee_id);
            exit;
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $emp_id = (int)($_POST['employee_id'] ?? 0);
        if ($id > 0) {
            $db->prepare("DELETE FROM kpis WHERE id=?")->execute([$id]);
        }
        header('Location: kpi.php?ok=' . urlencode('KPI удалён.') . '&emp=' . $emp_id);
        exit;
    }
}

if (isset($_GET['ok'])) $ok = urldecode($_GET['ok']);

// ── Data ──────────────────────────────────────────────────────────────────
$employees = $db->query(
    "SELECT id, name, department, position, avatar_color FROM employees WHERE is_active=1 ORDER BY name"
)->fetchAll();

$filter_emp = (int)($_GET['emp'] ?? 0);
$filter_period = trim($_GET['period'] ?? '');

// Build KPI query
$kpi_where = ['1=1'];
$kpi_params = [];
if ($filter_emp > 0) {
    $kpi_where[] = 'k.employee_id=?';
    $kpi_params[] = $filter_emp;
}
if ($filter_period !== '') {
    $kpi_where[] = 'k.period_start=?';
    $kpi_params[] = $filter_period;
}
$where_sql = implode(' AND ', $kpi_where);

$kpi_stmt = $db->prepare(
    "SELECT k.*, e.name AS emp_name, e.department, e.avatar_color
     FROM kpis k JOIN employees e ON e.id=k.employee_id
     WHERE $where_sql
     ORDER BY e.name, k.period_start DESC, k.weight DESC"
);
$kpi_stmt->execute($kpi_params);
$all_kpis = $kpi_stmt->fetchAll();

// Group KPIs by employee
$by_emp = [];
foreach ($all_kpis as $k) {
    $eid = (int)$k['employee_id'];
    $by_emp[$eid]['info']   = ['name' => $k['emp_name'], 'dept' => $k['department'], 'color' => $k['avatar_color']];
    $by_emp[$eid]['kpis'][] = $k;
}

// Overall KPI rating (current month)
$cur_period = date('Y-m-01');
$rating_stmt = $db->query(
    "SELECT e.id, e.name, e.avatar_color,
            SUM(k.target_value * k.weight) as tw_target,
            SUM(k.actual_value * k.weight) as tw_actual,
            SUM(k.weight) as weight_sum
     FROM employees e
     JOIN kpis k ON k.employee_id=e.id AND k.period_start='$cur_period'
     WHERE e.is_active=1
     GROUP BY e.id HAVING weight_sum > 0
     ORDER BY (SUM(k.actual_value * k.weight)/NULLIF(SUM(k.target_value * k.weight),0)) DESC"
);
$rating_rows = $rating_stmt->fetchAll();

$period_labels = [
    'week'    => 'Неделя',
    'month'   => 'Месяц',
    'quarter' => 'Квартал',
    'year'    => 'Год',
];

page_start('KPI сотрудников', 'kpi');
?>

<?php if ($ok): ?>
<div class="alert alert-success fade-in"><?= svg('check-circle',16) ?> <?= h($ok) ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-error fade-in"><?= svg('x-circle',16) ?> <?= h($error) ?></div>
<?php endif; ?>

<!-- Filters + add button -->
<div class="flex-center gap-12 mb-24 fade-in" style="flex-wrap:wrap">
  <form method="GET" class="flex gap-8" style="flex-wrap:wrap">
    <select name="emp" class="form-control" style="width:200px;padding:6px 10px"
            onchange="this.form.submit()">
      <option value="">Все сотрудники</option>
      <?php foreach ($employees as $emp): ?>
      <option value="<?= $emp['id'] ?>" <?= $filter_emp === (int)$emp['id'] ? 'selected' : '' ?>>
        <?= h($emp['name']) ?>
      </option>
      <?php endforeach; ?>
    </select>
    <input type="month" name="period" class="form-control" style="width:160px;padding:6px 10px"
           value="<?= h(substr($filter_period,0,7) ?: date('Y-m')) ?>"
           onchange="this.form.submit()">
  </form>
  <button class="btn btn-primary btn-sm" style="margin-left:auto"
          onclick="openKpiModal()">
    <?= svg('plus',15) ?> Добавить KPI
  </button>
</div>

<div style="display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start">

<!-- KPI list -->
<div>
<?php if (empty($by_emp)): ?>
<div class="card fade-in" style="text-align:center;padding:48px">
  <?= svg('target',40) ?>
  <p style="margin-top:12px;color:var(--muted)">KPI не найдены для выбранных фильтров</p>
  <button class="btn btn-primary btn-sm" style="margin-top:12px" onclick="openKpiModal()">
    <?= svg('plus',14) ?> Добавить первый KPI
  </button>
</div>
<?php else: ?>
<?php foreach ($by_emp as $eid => $data):
    $summary = employee_kpi_summary($eid, $filter_period ?: $cur_period, $db);
    $si      = kpi_status_info($summary['total_pct']);
    $w_ok    = abs($summary['weight_sum'] - 100.0) < 0.01;
?>
<div class="card fade-in" style="margin-bottom:16px">
  <div class="card-header">
    <div class="flex-center gap-10">
      <?= render_avatar($data['info']['name'], $data['info']['color'], 32) ?>
      <div>
        <div style="font-weight:600;font-size:.88rem"><?= h($data['info']['name']) ?></div>
        <div style="font-size:.7rem;color:var(--muted)"><?= h($data['info']['dept']) ?></div>
      </div>
    </div>
    <div class="flex-center gap-8">
      <?php if ($summary['count'] > 0): ?>
      <span class="kpi-status-badge <?= $si['css'] ?>"><?= h($si['label']) ?></span>
      <span class="kpi-pct" style="color:<?= $si['color'] ?>"><?= $summary['total_pct'] ?>%</span>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!$w_ok && $summary['count'] > 0): ?>
  <div class="kpi-weight-warn">
    <?= svg('alert-triangle',14) ?>
    Сумма весов: <?= $summary['weight_sum'] ?>% — должна быть 100%
  </div>
  <?php endif; ?>

  <?php foreach ($data['kpis'] as $k):
    $pct = kpi_completion((float)$k['target_value'], (float)$k['actual_value']);
    $si2 = kpi_status_info($pct);
  ?>
  <div class="kpi-item">
    <div class="kpi-item-head">
      <div class="kpi-item-name"><?= h($k['name']) ?></div>
      <span class="kpi-status-badge kpi-status-badge <?= $si2['css'] ?>"><?= h($si2['label']) ?></span>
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
      <span><?= h($period_labels[$k['period']] ?? $k['period']) ?> · <?= h(substr($k['period_start'],0,7)) ?></span>
    </div>
    <div class="flex gap-8" style="margin-top:10px">
      <button class="btn btn-ghost btn-xs"
              onclick="openKpiModal(<?= h(json_encode($k)) ?>)">
        <?= svg('edit-2',12) ?> Изменить
      </button>
      <form method="POST" onsubmit="return confirm('Удалить KPI «<?= h(addslashes($k['name'])) ?>»?')">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" value="<?= $k['id'] ?>">
        <input type="hidden" name="employee_id" value="<?= $k['employee_id'] ?>">
        <button type="submit" class="btn btn-ghost btn-xs" style="color:var(--danger)">
          <?= svg('trash',12) ?>
        </button>
      </form>
    </div>
  </div>
  <?php endforeach; ?>

  <div style="text-align:right;margin-top:8px">
    <button class="btn btn-ghost btn-xs"
            onclick="openKpiModal({employee_id:<?= $eid ?>})">
      <?= svg('plus',12) ?> Добавить KPI для <?= h(explode(' ',$data['info']['name'])[0]) ?>
    </button>
  </div>
</div>
<?php endforeach; ?>
<?php endif; ?>
</div>

<!-- Rating sidebar -->
<div>
  <div class="card fade-in" style="animation-delay:80ms">
    <div class="card-header">
      <span class="card-title"><?= svg('award',18) ?> Рейтинг KPI</span>
      <span class="text-muted" style="font-size:.7rem"><?= date('m/Y') ?></span>
    </div>
    <?php if (empty($rating_rows)): ?>
    <div style="text-align:center;padding:20px;color:var(--muted);font-size:.82rem">Нет данных</div>
    <?php else: ?>
    <?php foreach ($rating_rows as $i => $row):
      $tw_t = (float)$row['tw_target'];
      $tw_a = (float)$row['tw_actual'];
      $ws   = (float)$row['weight_sum'];
      $pct  = $ws > 0 && $tw_t > 0 ? min(100, round($tw_a / $tw_t * 100, 1)) : 0.0;
      $si   = kpi_status_info($pct);
    ?>
    <div class="kpi-rating-row">
      <span style="color:var(--muted);font-family:'JetBrains Mono',monospace;font-size:.7rem;width:16px"><?= $i+1 ?></span>
      <?= render_avatar($row['name'], $row['avatar_color'], 26) ?>
      <div style="flex:1;min-width:0">
        <div style="font-size:.8rem;font-weight:500;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= h(explode(' ',$row['name'])[0]) ?></div>
        <div class="kpi-bar-wrap" style="margin:4px 0 0">
          <div class="kpi-bar-fill" style="width:<?= $pct ?>%;background:<?= $si['color'] ?>"></div>
        </div>
      </div>
      <span class="kpi-pct" style="color:<?= $si['color'] ?>;font-size:.85rem"><?= $pct ?>%</span>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

</div>

<!-- ── KPI modal ─────────────────────────────────────────────────────────── -->
<div class="modal-backdrop" id="kpi-modal-backdrop">
  <div class="modal" style="max-width:480px;max-height:94vh;overflow-y:auto">
    <h3 id="kpi-modal-title">Добавить KPI</h3>

    <form method="POST" action="kpi.php" id="kpi-form">
      <?= csrf_field() ?>
      <?php if ($filter_period): ?>
      <input type="hidden" name="period_filter" value="<?= h($filter_period) ?>">
      <?php endif; ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="kpi-id" value="">

      <div class="form-group">
        <label class="form-label">Сотрудник *</label>
        <select name="employee_id" id="kpi-emp" class="form-control" required>
          <option value="">— Выберите сотрудника</option>
          <?php foreach ($employees as $emp): ?>
          <option value="<?= $emp['id'] ?>"><?= h($emp['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label class="form-label">Название KPI *</label>
        <input type="text" name="name" id="kpi-name" class="form-control"
               placeholder="Продажи, Закрытые задачи, Посещаемость..." maxlength="150" required>
      </div>

      <div class="form-group">
        <label class="form-label">Описание</label>
        <textarea name="description" id="kpi-desc" class="form-control"
                  rows="2" maxlength="1000"
                  style="resize:vertical;font-family:inherit"></textarea>
      </div>

      <div class="input-group">
        <div class="form-group">
          <label class="form-label">Плановое значение *</label>
          <input type="number" name="target_value" id="kpi-target" class="form-control"
                 value="0" min="0" step="0.01" oninput="calcKpiPct()" required>
        </div>
        <div class="form-group">
          <label class="form-label">Фактическое значение</label>
          <input type="number" name="actual_value" id="kpi-actual" class="form-control"
                 value="0" min="0" step="0.01" oninput="calcKpiPct()">
        </div>
      </div>

      <div id="kpi-pct-preview" style="margin-bottom:12px;display:none">
        <div class="kpi-bar-wrap">
          <div class="kpi-bar-fill" id="kpi-preview-bar" style="width:0%;background:#10b981"></div>
        </div>
        <div style="font-size:.72rem;color:var(--muted);margin-top:4px" id="kpi-pct-label"></div>
      </div>

      <div class="input-group">
        <div class="form-group">
          <label class="form-label">Единица измерения</label>
          <input type="text" name="unit" id="kpi-unit" class="form-control"
                 value="шт." maxlength="50">
        </div>
        <div class="form-group">
          <label class="form-label">Вес (%) <span style="font-size:.7rem;color:var(--muted)" id="kpi-weight-hint"></span></label>
          <input type="number" name="weight" id="kpi-weight" class="form-control"
                 value="0" min="0" max="100" step="0.01">
        </div>
      </div>

      <div class="input-group">
        <div class="form-group">
          <label class="form-label">Период</label>
          <select name="period" id="kpi-period" class="form-control" onchange="autoSetPeriodStart()">
            <option value="week">Неделя</option>
            <option value="month" selected>Месяц</option>
            <option value="quarter">Квартал</option>
            <option value="year">Год</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Начало периода</label>
          <input type="date" name="period_start" id="kpi-period-start" class="form-control"
                 value="<?= date('Y-m-01') ?>">
        </div>
      </div>

      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" onclick="closeKpiModal()">Отмена</button>
        <button type="submit" class="btn btn-primary" id="kpi-submit">Добавить</button>
      </div>
    </form>
  </div>
</div>

<script>
function calcKpiPct() {
  const t = parseFloat(document.getElementById('kpi-target').value) || 0;
  const a = parseFloat(document.getElementById('kpi-actual').value) || 0;
  const pct = t > 0 ? Math.min(100, Math.round(a / t * 1000) / 10) : 0;
  const preview = document.getElementById('kpi-pct-preview');
  const bar     = document.getElementById('kpi-preview-bar');
  const lbl     = document.getElementById('kpi-pct-label');
  if (t > 0) {
    preview.style.display = '';
    bar.style.width = pct + '%';
    bar.style.background = pct >= 100 ? '#10b981' : pct >= 80 ? '#6366f1' : pct >= 50 ? '#f59e0b' : '#ef4444';
    lbl.textContent = 'Выполнение: ' + pct + '%';
  } else {
    preview.style.display = 'none';
  }
}

function autoSetPeriodStart() {
  const period = document.getElementById('kpi-period').value;
  const today  = new Date();
  let start;
  if (period === 'week') {
    const d = new Date(today);
    d.setDate(d.getDate() - ((d.getDay() + 6) % 7));
    start = d.toISOString().slice(0,10);
  } else if (period === 'month') {
    start = today.getFullYear() + '-' + String(today.getMonth()+1).padStart(2,'0') + '-01';
  } else if (period === 'quarter') {
    const q = Math.floor(today.getMonth() / 3);
    start = today.getFullYear() + '-' + String(q*3+1).padStart(2,'0') + '-01';
  } else {
    start = today.getFullYear() + '-01-01';
  }
  document.getElementById('kpi-period-start').value = start;
}

function openKpiModal(data) {
  const isEdit = data && data.id;
  document.getElementById('kpi-modal-title').textContent = isEdit ? 'Изменить KPI' : 'Добавить KPI';
  document.getElementById('kpi-submit').textContent      = isEdit ? 'Сохранить' : 'Добавить';
  document.getElementById('kpi-id').value          = data?.id ?? '';
  document.getElementById('kpi-emp').value         = data?.employee_id ?? '';
  document.getElementById('kpi-name').value        = data?.name ?? '';
  document.getElementById('kpi-desc').value        = data?.description ?? '';
  document.getElementById('kpi-target').value      = data?.target_value ?? 0;
  document.getElementById('kpi-actual').value      = data?.actual_value ?? 0;
  document.getElementById('kpi-unit').value        = data?.unit ?? 'шт.';
  document.getElementById('kpi-weight').value      = data?.weight ?? 0;
  document.getElementById('kpi-period').value      = data?.period ?? 'month';
  document.getElementById('kpi-period-start').value= data?.period_start ?? <?= json_encode(date('Y-m-01')) ?>;
  calcKpiPct();
  document.getElementById('kpi-modal-backdrop').classList.add('open');
  document.getElementById('kpi-name').focus();
}

function closeKpiModal() {
  document.getElementById('kpi-modal-backdrop').classList.remove('open');
}

document.getElementById('kpi-modal-backdrop').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeKpiModal();
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') closeKpiModal();
});

<?php if ($error): ?>
openKpiModal(<?= json_encode([
    'id'           => $_POST['id'] ?? '',
    'employee_id'  => $_POST['employee_id'] ?? '',
    'name'         => $_POST['name'] ?? '',
    'description'  => $_POST['description'] ?? '',
    'target_value' => $_POST['target_value'] ?? 0,
    'actual_value' => $_POST['actual_value'] ?? 0,
    'unit'         => $_POST['unit'] ?? 'шт.',
    'weight'       => $_POST['weight'] ?? 0,
    'period'       => $_POST['period'] ?? 'month',
    'period_start' => $_POST['period_start'] ?? date('Y-m-01'),
]) ?>);
<?php endif; ?>
</script>

<?php page_end(); ?>
