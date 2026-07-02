<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/assets/icons.php';
require_once __DIR__ . '/includes/layout.php';

require_manager();

$db = get_db();

[$year, $month] = parse_month($_GET['month'] ?? '');
$days_in  = (int)date('t', mktime(0, 0, 0, $month, 1, $year));
$today    = date('Y-m-d');
$prefix   = sprintf('%04d-%02d', $year, $month);
$ajax     = isset($_GET['ajax']);

// Month navigation
$prev = date('Y-m', mktime(0, 0, 0, $month - 1, 1, $year));
$next = date('Y-m', mktime(0, 0, 0, $month + 1, 1, $year));
$cur_month_param = sprintf('%04d-%02d', $year, $month);

// Employees (with schedule info)
$employees = $db->query(
    "SELECT id, name, department, position, avatar_color, is_active,
            work_start_time, work_norm_hours
     FROM employees WHERE is_active=1 ORDER BY name"
)->fetchAll();

// Attendance map (status + note + times)
$stmt = $db->prepare(
    "SELECT employee_id, date, status, note, arrival_time, departure_time
     FROM attendance WHERE date LIKE ?"
);
$stmt->execute([$prefix . '-%']);
$att_map  = [];
$note_map = [];
$time_map = [];
foreach ($stmt->fetchAll() as $r) {
    $att_map[$r['employee_id']][$r['date']]   = $r['status'];
    $note_map[$r['employee_id']][$r['date']]  = $r['note'] ?? '';
    $time_map[$r['employee_id']][$r['date']]  = [
        'a' => $r['arrival_time']   ?? '',
        'd' => $r['departure_time'] ?? '',
    ];
}

// Holiday map for this month
$holiday_map = get_holidays_for_month($year, $month, $db);

// Active schedules per employee (for modal time hints)
$emp_ids   = array_column($employees, 'id');
$sched_map = get_active_schedules_batch($emp_ids, $today, $db);

// Working days counters
$working_days = 0;
$working_days_past = 0;
for ($d = 1; $d <= $days_in; $d++) {
    $date = sprintf('%s-%02d', $prefix, $d);
    $dow  = (int)(new DateTimeImmutable($date))->format('N');
    $is_hol = isset($holiday_map[$date]);
    if ($dow < 6 && !$is_hol) {
        $working_days++;
        if ($date <= $today) $working_days_past++;
    }
}

$kpi = kpi_today();

if ($ajax) {
    render_table($employees, $att_map, $note_map, $time_map, $holiday_map, $sched_map,
                 $year, $month, $days_in, $today, $prefix,
                 $prev, $next, $working_days_past, $working_days, $cur_month_param);
    exit;
}

page_start(month_label($year, $month), 'home');

$kpi_cards = [
    ['label'=>'Всего сотрудников', 'value'=> $kpi['total'],   'icon'=>'users',        'color'=>'c-indigo'],
    ['label'=>'Сегодня пришло',    'value'=> $kpi['present'],  'icon'=>'check-circle', 'color'=>'c-green'],
    ['label'=>'На больничном',     'value'=> $kpi['sick'],     'icon'=>'hospital',     'color'=>'c-blue'],
    ['label'=>'В отпуске',         'value'=> $kpi['vacation'], 'icon'=>'beach',        'color'=>'c-cyan'],
];
?>

<div class="kpi-grid fade-in">
<?php foreach ($kpi_cards as $i => $card): ?>
  <div class="kpi-card" style="animation-delay:<?= $i * 60 ?>ms">
    <div class="kpi-icon <?= $card['color'] ?>"><?= svg($card['icon'], 22) ?></div>
    <div class="kpi-body">
      <div class="kpi-label"><?= h($card['label']) ?></div>
      <div class="kpi-value"><?= $card['value'] ?></div>
    </div>
  </div>
<?php endforeach; ?>
</div>

<!-- Attendance table card -->
<div class="card fade-in" style="animation-delay:120ms">
  <div class="card-header">
    <div class="month-nav">
      <button class="btn btn-ghost btn-sm month-nav-btn" data-month="<?= $prev ?>"><?= svg('chevron-left',16) ?></button>
      <span class="month-nav-label" id="month-label"><?= h(month_label($year, $month)) ?></span>
      <button class="btn btn-ghost btn-sm month-nav-btn" data-month="<?= $next ?>"><?= svg('chevron-right',16) ?></button>
    </div>
    <div class="flex gap-8" style="align-items:center">
      <div class="search-wrap">
        <?= svg('search',14) ?>
        <input type="text" class="search-input" id="emp-search" placeholder="Поиск сотрудника...">
      </div>
      <a href="export.php?month=<?= $cur_month_param ?>" class="btn btn-ghost btn-sm" id="export-link">
        <?= svg('download',15) ?> CSV
      </a>
    </div>
  </div>

  <div id="table-section">
<?php
render_table($employees, $att_map, $note_map, $time_map, $holiday_map, $sched_map,
             $year, $month, $days_in, $today, $prefix,
             $prev, $next, $working_days_past, $working_days, $cur_month_param);
?>
  </div>

  <!-- Legend -->
  <div class="flex gap-8" style="margin-top:16px;flex-wrap:wrap">
    <?php foreach (['present','late','absent','sick','vacation','remote','business_trip','day_off'] as $s):
        $inf = status_info($s);
    ?>
    <span class="badge-pill bp-<?= $s ?>"><?= h($inf['label']) ?></span>
    <?php endforeach; ?>
    <span class="badge-pill bp-holiday">Праздник</span>
    <span class="text-muted" style="font-size:.72rem;align-self:center">· клик открывает окно статуса</span>
  </div>
</div>

<!-- ── Attendance status modal ───────────────────────────────────────────── -->
<div class="modal-backdrop" id="att-modal-backdrop">
  <div class="modal" style="max-width:420px;max-height:92vh;overflow-y:auto">
    <h3 id="att-modal-title" style="margin-bottom:4px">Изменить статус</h3>
    <p id="att-modal-date" style="margin-bottom:16px;font-size:.82rem"></p>

    <div class="form-group" style="margin-bottom:12px">
      <label class="form-label">Статус</label>
      <select class="form-control" id="att-modal-status" onchange="onStatusChange()"></select>
    </div>

    <!-- Time tracking -->
    <div id="att-time-section" style="margin-bottom:12px">
      <div class="input-group" style="margin-bottom:0">
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label"><?= svg('clock',12) ?> Приход</label>
          <input type="time" class="form-control" id="att-arrival" oninput="calcLateness()">
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label"><?= svg('clock',12) ?> Уход</label>
          <input type="time" class="form-control" id="att-departure" oninput="calcLateness()">
        </div>
      </div>
      <div id="att-time-info" style="margin-top:6px;font-size:.75rem;display:flex;gap:8px;flex-wrap:wrap"></div>
    </div>

    <div class="form-group" style="margin-bottom:20px">
      <label class="form-label">Комментарий</label>
      <input type="text" class="form-control" id="att-modal-note"
             placeholder="Добавить комментарий..." maxlength="255">
    </div>

    <div class="modal-actions">
      <button class="btn btn-ghost" id="att-modal-cancel" type="button">Отмена</button>
      <button class="btn btn-primary" id="att-modal-save" type="button">Сохранить</button>
    </div>
  </div>
</div>

<script>
const CSRF = <?= json_encode(csrf_token()) ?>;

const WORKDAY_STATUSES = [
  {value: '',              label: '— Не отмечено'},
  {value: 'present',       label: 'Присутствует'},
  {value: 'late',          label: 'Опоздал'},
  {value: 'remote',        label: 'Удалёнка'},
  {value: 'business_trip', label: 'Командировка'},
  {value: 'sick',          label: 'Больничный'},
  {value: 'vacation',      label: 'Отпуск'},
  {value: 'day_off',       label: 'Отгул'},
  {value: 'absent',        label: 'Прогул'},
];
const WEEKEND_STATUSES = [
  {value: '',              label: '— Выходной (по умолчанию)'},
  {value: 'present',       label: 'Присутствует'},
  {value: 'remote',        label: 'Удалёнка'},
  {value: 'business_trip', label: 'Командировка'},
  {value: 'sick',          label: 'Больничный'},
  {value: 'vacation',      label: 'Отпуск'},
  {value: 'day_off',       label: 'Отгул'},
  {value: 'absent',        label: 'Отсутствует'},
];
const HOLIDAY_STATUSES = [
  {value: '',              label: '— Праздничный день (по умолчанию)'},
  {value: 'present',       label: 'Присутствует'},
  {value: 'remote',        label: 'Удалёнка'},
  {value: 'business_trip', label: 'Командировка'},
  {value: 'sick',          label: 'Больничный'},
  {value: 'vacation',      label: 'Отпуск'},
  {value: 'day_off',       label: 'Отгул'},
  {value: 'absent',        label: 'Отсутствует'},
];

const CSS_MAP = {
  'present':'st-present','late':'st-late','absent':'st-absent',
  'sick':'st-sick','vacation':'st-vacation','remote':'st-remote',
  'business_trip':'st-business_trip','day_off':'st-day_off',
  '':'st-none'
};
const LABEL = {
  'present':'Присутствует','late':'Опоздал','absent':'Прогул',
  'sick':'Больничный','vacation':'Отпуск','remote':'Удалёнка',
  'business_trip':'Командировка','day_off':'Отгул','':'Не отмечено'
};

// ── Time helpers ───────────────────────────────────────────────────────────
function timeToMin(t) {
  if (!t) return null;
  const [h,m] = t.split(':').map(Number);
  return h * 60 + m;
}
function minToFmt(m) {
  const h = Math.floor(Math.abs(m) / 60);
  const mn = Math.abs(m) % 60;
  if (h > 0 && mn > 0) return h + 'ч ' + mn + 'м';
  if (h > 0) return h + 'ч';
  return mn + 'м';
}

let modalBtn      = null;
let modalWorkStart = null;
let modalNormHours = 8;

function calcLateness() {
  const arr  = document.getElementById('att-arrival').value;
  const dep  = document.getElementById('att-departure').value;
  const info = document.getElementById('att-time-info');
  info.innerHTML = '';

  if (!arr) return;
  if (modalWorkStart) {
    const lm = timeToMin(arr) - timeToMin(modalWorkStart);
    if (lm > 0) {
      info.innerHTML += `<span class="time-chip late">Опоздание: +${minToFmt(lm)}</span>`;
    } else if (lm < 0) {
      info.innerHTML += `<span class="time-chip">Ранний приход: ${minToFmt(-lm)}</span>`;
    }
  }
  if (arr && dep) {
    const worked = timeToMin(dep) - timeToMin(arr);
    const norm   = Math.round(modalNormHours * 60);
    const ot     = worked - norm;
    if (ot > 0) {
      info.innerHTML += `<span class="time-chip overtime">Переработка: +${minToFmt(ot)}</span>`;
    } else if (worked > 0) {
      info.innerHTML += `<span class="time-chip">Отработано: ${minToFmt(worked)}</span>`;
    }
  }
}

function onStatusChange() {
  const st = document.getElementById('att-modal-status').value;
  const timeSection = document.getElementById('att-time-section');
  const showTime = ['present','late','remote','business_trip'].includes(st) || st === '';
  timeSection.style.display = showTime ? '' : '';  // always show for flexibility
  calcLateness();
}

// ── Modal ──────────────────────────────────────────────────────────────────
function openAttModal(btn) {
  modalBtn = btn;
  const tr        = btn.closest('tr');
  modalWorkStart  = tr?.dataset.startTime ?? null;
  modalNormHours  = parseFloat(tr?.dataset.normHours ?? '8');

  const isWeekend  = btn.dataset.weekend  === '1';
  const isHoliday  = btn.dataset.holiday  === '1';
  const empName    = tr?.querySelector('.emp-name')?.textContent.trim() ?? '';
  const date       = btn.dataset.date;
  const curStatus  = btn.dataset.status ?? '';
  const curNote    = btn.dataset.note   ?? '';
  const curArr     = btn.dataset.arrival   ?? '';
  const curDep     = btn.dataset.departure ?? '';
  const holName    = btn.dataset.holidayName ?? '';

  document.getElementById('att-modal-title').textContent = empName;
  let dateLabel = date;
  if (isHoliday && holName) dateLabel += ' · ' + holName;
  else if (isWeekend) dateLabel += ' · Выходной день';
  document.getElementById('att-modal-date').textContent = dateLabel;

  const sel      = document.getElementById('att-modal-status');
  sel.innerHTML  = '';
  const statuses = isWeekend ? WEEKEND_STATUSES : (isHoliday ? HOLIDAY_STATUSES : WORKDAY_STATUSES);
  statuses.forEach(s => {
    const opt = document.createElement('option');
    opt.value = s.value;
    opt.textContent = s.label;
    if (s.value === curStatus) opt.selected = true;
    sel.appendChild(opt);
  });

  document.getElementById('att-modal-note').value   = curNote;
  document.getElementById('att-arrival').value      = curArr ? curArr.slice(0,5) : '';
  document.getElementById('att-departure').value    = curDep ? curDep.slice(0,5) : '';
  document.getElementById('att-time-info').innerHTML = '';

  document.getElementById('att-modal-backdrop').classList.add('open');
  calcLateness();
  sel.focus();
}

function closeAttModal() {
  document.getElementById('att-modal-backdrop').classList.remove('open');
  modalBtn = null;
}

async function saveAttModal() {
  if (!modalBtn) return;
  const empId  = modalBtn.dataset.emp;
  const date   = modalBtn.dataset.date;
  const isWknd = modalBtn.dataset.weekend === '1';
  const isHol  = modalBtn.dataset.holiday === '1';
  const holName= modalBtn.dataset.holidayName ?? '';
  const status = document.getElementById('att-modal-status').value;
  const note   = document.getElementById('att-modal-note').value.trim();
  const arr    = document.getElementById('att-arrival').value;
  const dep    = document.getElementById('att-departure').value;

  const saveEl = document.getElementById('att-modal-save');
  saveEl.disabled    = true;
  saveEl.textContent = 'Сохранение...';

  const fd = new FormData();
  fd.append('csrf_token',    CSRF);
  fd.append('employee_id',   empId);
  fd.append('date',          date);
  fd.append('status',        status);
  fd.append('note',          note);
  fd.append('arrival_time',  arr);
  fd.append('departure_time',dep);

  try {
    const res  = await fetch('mark.php', {method:'POST', body:fd});
    const data = await res.json();
    if (data.success) {
      modalBtn.dataset.status    = status;
      modalBtn.dataset.note      = note;
      modalBtn.dataset.arrival   = arr;
      modalBtn.dataset.departure = dep;

      // Determine display for weekend/holiday cleared
      const isSpecialEmpty = (isWknd || isHol) && status === '';
      if (isSpecialEmpty) {
        modalBtn.textContent = isHol ? 'ПД' : '—';
        modalBtn.className   = 'st-btn ' + (isHol ? 'st-holiday' : 'st-weekend');
      } else {
        modalBtn.textContent = data.short;
        modalBtn.className   = 'st-btn ' + data.css;
      }

      const empName = modalBtn.closest('tr')?.querySelector('.emp-name')?.textContent.trim() ?? '';
      let lbl = data.label;
      if (isHol && status === '') lbl = holName || 'Праздничный день';
      else if (isWknd && status === '') lbl = 'Выходной';
      modalBtn.setAttribute('data-tip', `${empName} · ${date} · ${lbl}`);

      // Show late/overtime chips on btn tooltip
      if (data.late_fmt)  lbl += ` (опоздание +${data.late_fmt})`;
      if (data.ot_fmt)    lbl += ` (переработка +${data.ot_fmt})`;
      modalBtn.setAttribute('data-tip', `${empName} · ${date} · ${lbl}`);

      showToast(`${isSpecialEmpty ? lbl : data.label} — сохранено`, 'ok');
      closeAttModal();
    } else {
      showToast('Ошибка сохранения', 'err');
    }
  } catch {
    showToast('Ошибка соединения', 'err');
  } finally {
    saveEl.disabled    = false;
    saveEl.textContent = 'Сохранить';
  }
}

document.getElementById('att-modal-cancel').addEventListener('click', closeAttModal);
document.getElementById('att-modal-save').addEventListener('click', saveAttModal);
document.getElementById('att-modal-backdrop').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeAttModal();
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') closeAttModal();
});

// ── Attach listeners ───────────────────────────────────────────────────────
function attachListeners() {
  document.querySelectorAll('.st-btn[data-emp]').forEach(btn => btn.replaceWith(btn.cloneNode(true)));
  document.querySelectorAll('.st-btn[data-emp]').forEach(btn => {
    btn.addEventListener('click', () => openAttModal(btn));
  });
}

// ── Month navigation (AJAX) ────────────────────────────────────────────────
let currentMonth = <?= json_encode($cur_month_param) ?>;

document.addEventListener('click', async function(e) {
  const btn = e.target.closest('.month-nav-btn');
  if (!btn) return;
  e.preventDefault();
  await loadMonth(btn.dataset.month);
});

async function loadMonth(month) {
  const section = document.getElementById('table-section');
  section.style.opacity = '.4';
  try {
    const res  = await fetch(`index.php?month=${month}&ajax=1`);
    const html = await res.text();
    section.innerHTML     = html;
    section.style.opacity = '1';
    document.getElementById('month-label').textContent =
      section.querySelector('[data-month-label]')?.dataset.monthLabel ?? month;
    const expLink = document.getElementById('export-link');
    if (expLink) expLink.href = `export.php?month=${month}`;
    currentMonth = month;
    history.pushState({month}, '', `index.php?month=${month}`);
    attachListeners();
  } catch {
    section.style.opacity = '1';
    showToast('Ошибка загрузки', 'err');
  }
}

window.addEventListener('popstate', e => {
  loadMonth(e.state?.month ?? <?= json_encode(date('Y-m')) ?>);
});

document.getElementById('emp-search').addEventListener('input', function() {
  const q = this.value.toLowerCase();
  document.querySelectorAll('#att-tbody tr').forEach(row => {
    const name = row.querySelector('.emp-name')?.textContent?.toLowerCase() ?? '';
    row.style.display = name.includes(q) ? '' : 'none';
  });
});

attachListeners();
</script>

<?php
page_end();

// ── Table partial renderer ────────────────────────────────────────────────
function render_table(
    array $employees, array $att_map, array $note_map, array $time_map, array $holiday_map,
    array $sched_map,
    int $year, int $month, int $days_in, string $today, string $prefix,
    string $prev, string $next,
    int $working_days_past, int $working_days, string $cur_month_param
): void {
    $day_names = ['','Пн','Вт','Ср','Чт','Пт','Сб','Вс'];
    ?>
<span hidden data-month-label="<?= h(month_label($year, $month)) ?>"></span>
<div class="table-outer">
<table class="att-table">
<thead>
<tr>
  <th class="col-emp th-day" style="text-align:left">
    <div class="emp-cell" style="color:var(--muted);font-size:.72rem;font-weight:600;text-transform:uppercase;letter-spacing:.5px">Сотрудник</div>
  </th>
  <?php for ($d = 1; $d <= $days_in; $d++):
    $date     = sprintf('%s-%02d', $prefix, $d);
    $dow      = (int)(new DateTimeImmutable($date))->format('N');
    $is_today = ($date === $today);
    $is_wknd  = $dow >= 6;
    $is_hol   = isset($holiday_map[$date]);
  ?>
  <th class="th-day<?= $is_today ? ' today-col' : '' ?><?= ($is_wknd || $is_hol) ? ' weekend-col' : '' ?>"
      <?= $is_hol ? 'title="' . h($holiday_map[$date]) . '"' : '' ?>>
    <div class="dd"><?= $d ?></div>
    <div class="dow"><?= $is_hol ? '★' : $day_names[$dow] ?></div>
  </th>
  <?php endfor; ?>
  <th class="th-summary">Итого</th>
</tr>
</thead>
<tbody id="att-tbody">
<?php foreach ($employees as $emp):
    $spark_data = employee_sparkline_data((int)$emp['id'], 30);
    $pct        = attendance_percent((int)$emp['id'], $year, $month);
    $present_n  = 0;
    for ($d = 1; $d <= $days_in; $d++) {
        $date = sprintf('%s-%02d', $prefix, $d);
        $dow  = (int)(new DateTimeImmutable($date))->format('N');
        $is_hol = isset($holiday_map[$date]);
        if ($dow >= 6 || $is_hol) continue;
        $s = $att_map[$emp['id']][$date] ?? '';
        if (in_array($s, ['present','late','remote'], true)) $present_n++;
    }
    $sched      = $sched_map[(int)$emp['id']] ?? null;
    $start_time = $sched ? substr((string)$sched['start_time'], 0, 5)
                         : substr((string)($emp['work_start_time'] ?? '09:00:00'), 0, 5);
    $norm_hours = $sched ? (float)$sched['norm_hours'] : (float)($emp['work_norm_hours'] ?? 8);
?>
<tr data-start-time="<?= h($start_time) ?>" data-norm-hours="<?= h((string)$norm_hours) ?>">
  <td class="col-emp">
    <div class="emp-cell">
      <?= render_avatar($emp['name'], $emp['avatar_color'], 32) ?>
      <div class="emp-info">
        <a href="employee.php?id=<?= $emp['id'] ?>" class="emp-name" style="text-decoration:none;color:inherit"><?= h($emp['name']) ?></a>
        <div class="emp-dept"><?= h($emp['position'] ?: $emp['department']) ?></div>
      </div>
    </div>
  </td>
  <?php for ($d = 1; $d <= $days_in; $d++):
    $date       = sprintf('%s-%02d', $prefix, $d);
    $dow        = (int)(new DateTimeImmutable($date))->format('N');
    $is_today   = ($date === $today);
    $is_wknd    = $dow >= 6;
    $is_future  = ($date > $today);
    $is_hol     = isset($holiday_map[$date]);
    $hol_name   = $holiday_map[$date] ?? '';
    $status     = $att_map[$emp['id']][$date] ?? '';
    $note       = h($note_map[$emp['id']][$date] ?? '');
    $arr        = h($time_map[$emp['id']][$date]['a'] ?? '');
    $dep        = h($time_map[$emp['id']][$date]['d'] ?? '');
    $inf        = status_info($status);
  ?>
  <td class="day-td<?= $is_today ? ' today-col' : '' ?><?= ($is_wknd || $is_hol) ? ' weekend-col' : '' ?>">
    <?php if ($is_hol && $status === ''): ?>
      <?php /* Holiday cell — no DB record */ ?>
      <button class="st-btn st-holiday"
              data-emp="<?= $emp['id'] ?>"
              data-date="<?= $date ?>"
              data-status=""
              data-note=""
              data-arrival=""
              data-departure=""
              data-weekend="0"
              data-holiday="1"
              data-holiday-name="<?= h($hol_name) ?>"
              data-tip="<?= h($emp['name']) ?> · <?= $date ?> · <?= h($hol_name) ?>"
              type="button">ПД</button>
    <?php elseif ($is_wknd && $status === ''): ?>
      <?php /* Weekend cell — no DB record */ ?>
      <button class="st-btn st-weekend"
              data-emp="<?= $emp['id'] ?>"
              data-date="<?= $date ?>"
              data-status=""
              data-note=""
              data-arrival=""
              data-departure=""
              data-weekend="1"
              data-holiday="0"
              data-tip="<?= h($emp['name']) ?> · <?= $date ?> · Выходной"
              type="button">—</button>
    <?php else: ?>
      <?php /* Regular cell or DB override on weekend/holiday */ ?>
      <button class="st-btn <?= $inf['css'] ?>"
              data-emp="<?= $emp['id'] ?>"
              data-date="<?= $date ?>"
              data-status="<?= $status ?>"
              data-note="<?= $note ?>"
              data-arrival="<?= $arr ?>"
              data-departure="<?= $dep ?>"
              data-weekend="<?= $is_wknd ? '1' : '0' ?>"
              data-holiday="<?= $is_hol ? '1' : '0' ?>"
              data-holiday-name="<?= h($hol_name) ?>"
              data-tip="<?= h($emp['name']) ?> · <?= $date ?> · <?= h($inf['label']) ?><?= $arr ? ' · ↑'.h(substr($arr,0,5)) : '' ?>"
              <?= ($is_future && !$is_wknd && !$is_hol) ? 'style="opacity:.35"' : '' ?>
              type="button"><?= h($inf['short']) ?></button>
    <?php endif; ?>
  </td>
  <?php endfor; ?>
  <td class="summary-cell">
    <div class="spark-wrap">
      <?= svg_sparkline($spark_data, 60, 24) ?>
      <?= svg_arc($pct, 52, $pct >= 80 ? '#10b981' : ($pct >= 50 ? '#f59e0b' : '#ef4444')) ?>
    </div>
    <div style="font-size:.7rem;color:var(--muted);margin-top:2px;font-family:'JetBrains Mono',monospace">
      <?= $present_n ?>/<?= $working_days_past ?>
    </div>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php
}
