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

$RU_MON = ['Январь','Февраль','Март','Апрель','Май','Июнь',
           'Июль','Август','Сентябрь','Октябрь','Ноябрь','Декабрь'];

$sel_month = preg_match('/^\d{4}-\d{2}$/', $_GET['month'] ?? '') ? $_GET['month'] : date('Y-m');
$sel_dept  = trim($_GET['dept'] ?? '');

$depts = $db->query(
    "SELECT DISTINCT department FROM employees WHERE is_active=1 AND department IS NOT NULL AND department<>'' ORDER BY department"
)->fetchAll(PDO::FETCH_COLUMN);

/* ── Excel download ────────────────────────────────────────────────────── */
if (isset($_GET['download'])) {
    [$year, $month] = parse_month($sel_month);
    $days_in  = (int)date('t', mktime(0, 0, 0, $month, 1, $year));
    $prefix   = sprintf('%04d-%02d', $year, $month);
    $mon_name = $RU_MON[$month - 1];

    if ($sel_dept !== '') {
        $eStmt = $db->prepare("SELECT * FROM employees WHERE is_active=1 AND department=? ORDER BY name");
        $eStmt->execute([$sel_dept]);
    } else {
        $eStmt = $db->query("SELECT * FROM employees WHERE is_active=1 ORDER BY department, name");
    }
    $employees = $eStmt->fetchAll();

    $aStmt = $db->prepare(
        "SELECT employee_id, date, status FROM attendance WHERE date>=? AND date<? ORDER BY date"
    );
    $aStmt->execute([$prefix . '-01', date('Y-m-d', strtotime($prefix . '-01 +1 month'))]);
    $att_map = [];
    foreach ($aStmt->fetchAll() as $r) {
        $att_map[$r['employee_id']][$r['date']] = $r['status'];
    }

    /* All calendar days (weekends included for context) */
    $DOW = ['','Пн','Вт','Ср','Чт','Пт','Сб','Вс'];
    $days = [];
    for ($d = 1; $d <= $days_in; $d++) {
        $dt  = sprintf('%s-%02d', $prefix, $d);
        $dow = (int)(new DateTimeImmutable($dt))->format('N');
        $days[] = ['date' => $dt, 'day' => $d, 'dow' => $dow, 'wknd' => $dow >= 6];
    }

    /* Status display config */
    $ST = [
        'present'       => ['bg' => '#C6EFCE', 'fg' => '#276221', 'lbl' => 'П'],
        'late'          => ['bg' => '#FFEB9C', 'fg' => '#9C5700', 'lbl' => 'О'],
        'absent'        => ['bg' => '#FFC7CE', 'fg' => '#9C0006', 'lbl' => 'Пр'],
        'sick'          => ['bg' => '#BDD7EE', 'fg' => '#1F497D', 'lbl' => 'Б'],
        'vacation'      => ['bg' => '#D9E1F2', 'fg' => '#1F3864', 'lbl' => 'Отп'],
        'remote'        => ['bg' => '#E2EFDA', 'fg' => '#375623', 'lbl' => 'Уд'],
        'business_trip' => ['bg' => '#FFF2CC', 'fg' => '#7F6000', 'lbl' => 'Ко'],
        'day_off'       => ['bg' => '#EDEDED', 'fg' => '#595959', 'lbl' => 'В'],
    ];
    $PRESENT_STATUSES = ['present', 'late', 'remote', 'business_trip'];

    $filename = "attendance_{$prefix}.xls";
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header("Content-Disposition: attachment; filename=\"{$filename}\"");
    header('Pragma: no-cache');
    header('Expires: 0');
?>
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><style>
body  { font-family: Calibri,Arial,sans-serif; font-size:10pt; }
table { border-collapse:collapse; }
th,td { border:1px solid #C8C8C8; padding:3px 6px; white-space:nowrap; }

/* Header rows */
.hdr   { background:#2D3561; color:#fff; font-weight:700; text-align:center; }
.hdr-n { background:#3D4C8C; color:#fff; font-weight:700; text-align:center; font-size:9pt; }
.hdr-d { background:#4E5FA8; color:#DDE; text-align:center; font-size:8pt; }
.hdr-w { background:#5C5C7A; color:#C8C8E0; text-align:center; font-size:8pt; }

/* Employee info */
.nm  { background:#F2F2F2; font-weight:600; }
.dep { background:#F9F9F9; color:#555; font-size:9pt; }

/* Status cells */
<?php foreach ($ST as $k => $v): ?>
.s-<?= $k ?> { background:<?= $v['bg'] ?>; color:<?= $v['fg'] ?>; text-align:center; font-weight:600; font-size:9pt; }
<?php endforeach; ?>
.s-wknd { background:#F0F0F0; color:#AAAAAA; text-align:center; font-size:8pt; }
.s-none { text-align:center; color:#D0D0D0; }

/* Summary */
.sum-p { background:#C6EFCE; color:#276221; font-weight:700; text-align:center; }
.sum-w { background:#EDEDED; color:#595959; text-align:center; }
.sum-x { background:#FFF2CC; color:#7F6000; font-weight:700; text-align:center; }
</style></head>
<body>
<p style="font-size:14pt;font-weight:bold;margin:0 0 12px">
  Отчёт по посещаемости &mdash; <?= $mon_name . ' ' . $year ?>
  <?= $sel_dept ? ' &mdash; ' . htmlspecialchars($sel_dept) : '' ?>
</p>
<table>
  <!-- Row 1: Day numbers -->
  <tr>
    <th class="hdr" rowspan="2">ФИО</th>
    <th class="hdr" rowspan="2">Отдел</th>
    <th class="hdr" rowspan="2">Должность</th>
    <?php foreach ($days as $dt): ?>
    <th class="<?= $dt['wknd'] ? 'hdr-w' : 'hdr-n' ?>"><?= $dt['day'] ?></th>
    <?php endforeach; ?>
    <th class="hdr" rowspan="2">Прис.</th>
    <th class="hdr" rowspan="2">Раб.дн.</th>
    <th class="hdr" rowspan="2">%</th>
  </tr>
  <!-- Row 2: Day of week -->
  <tr>
    <?php foreach ($days as $dt): ?>
    <th class="<?= $dt['wknd'] ? 'hdr-w' : 'hdr-d' ?>"><?= $DOW[$dt['dow']] ?></th>
    <?php endforeach; ?>
  </tr>

  <?php
  $prev_dept = null;
  foreach ($employees as $emp):
    /* Department separator row */
    if (!$sel_dept && $emp['department'] !== $prev_dept):
      $prev_dept = $emp['department'];
      $col_count = 3 + count($days) + 3;
  ?>
  <tr>
    <td colspan="<?= $col_count ?>"
        style="background:#E8EAEF;color:#2D3561;font-weight:700;font-size:9pt;padding:4px 8px">
      <?= htmlspecialchars($emp['department']) ?>
    </td>
  </tr>
  <?php endif; ?>
  <tr>
    <td class="nm"><?= htmlspecialchars($emp['name'])       ?></td>
    <td class="dep"><?= htmlspecialchars($emp['department']) ?></td>
    <td class="dep"><?= htmlspecialchars($emp['position'])   ?></td>
    <?php
    $present  = 0;
    $workdays = 0;
    foreach ($days as $dt):
      if ($dt['wknd']):
    ?>
    <td class="s-wknd">—</td>
    <?php else:
        $workdays++;
        $status = $att_map[$emp['id']][$dt['date']] ?? '';
        if ($status && isset($ST[$status])):
          if (in_array($status, $PRESENT_STATUSES)) $present++;
    ?>
    <td class="s-<?= $status ?>"><?= $ST[$status]['lbl'] ?></td>
    <?php else: ?>
    <td class="s-none">—</td>
    <?php endif; endif; endforeach; ?>
    <?php $pct = $workdays > 0 ? round($present / $workdays * 100, 1) : 0; ?>
    <td class="sum-p"><?= $present ?></td>
    <td class="sum-w"><?= $workdays ?></td>
    <td class="sum-x"><?= $pct ?>%</td>
  </tr>
  <?php endforeach; ?>
</table>

<!-- Legend -->
<br>
<table style="margin-top:8px">
  <tr>
    <?php foreach ($ST as $k => $v): ?>
    <td style="background:<?= $v['bg'] ?>;color:<?= $v['fg'] ?>;font-size:9pt;padding:3px 10px;border:1px solid #C8C8C8;font-weight:600">
      <?= $v['lbl'] ?> — <?= [
        'present'=>'Присутствовал','late'=>'Опоздал','absent'=>'Прогул',
        'sick'=>'Больничный','vacation'=>'Отпуск','remote'=>'Удалёнка',
        'business_trip'=>'Командировка','day_off'=>'Отгул',
      ][$k] ?>
    </td>
    <?php endforeach; ?>
  </tr>
</table>
</body></html>
<?php
    exit;
}

/* ── Filter page ───────────────────────────────────────────────────────── */
/* Build list of last 24 months for the picker */
$month_options = [];
for ($i = 0; $i < 24; $i++) {
    $ym  = date('Y-m', strtotime("-$i months"));
    [$y, $m] = explode('-', $ym);
    $month_options[] = ['val' => $ym, 'label' => $RU_MON[(int)$m - 1] . ' ' . $y];
}

/* Stats preview */
[$pv_year, $pv_month] = parse_month($sel_month);
$pv_days   = (int)date('t', mktime(0, 0, 0, $pv_month, 1, $pv_year));
$pv_prefix = sprintf('%04d-%02d', $pv_year, $pv_month);

$emp_cnt_q = $sel_dept
    ? $db->prepare("SELECT COUNT(*) FROM employees WHERE is_active=1 AND department=?")
    : null;
if ($emp_cnt_q) { $emp_cnt_q->execute([$sel_dept]); $pv_emp = (int)$emp_cnt_q->fetchColumn(); }
else { $pv_emp = (int)$db->query("SELECT COUNT(*) FROM employees WHERE is_active=1")->fetchColumn(); }

$pv_att = (int)$db->prepare(
    "SELECT COUNT(*) FROM attendance WHERE date>=? AND date<?"
)->execute([$pv_prefix.'-01', date('Y-m-d', strtotime($pv_prefix.'-01 +1 month'))]) ? 0 : 0;
$attCnt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE date>=? AND date<?");
$attCnt->execute([$pv_prefix.'-01', date('Y-m-d', strtotime($pv_prefix.'-01 +1 month'))]);
$pv_records = (int)$attCnt->fetchColumn();

page_start('Экспорт в Excel', 'export');
?>

<div class="page-header">
  <div>
    <h1 class="page-title"><?= svg('download', 22) ?> Экспорт в Excel</h1>
    <p style="color:var(--muted);font-size:.875rem;margin-top:4px">
      Скачайте отчёт по посещаемости с цветовой разметкой статусов
    </p>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:start;max-width:820px">

  <!-- Filter form -->
  <div class="card">
    <div style="font-size:.72rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:16px">
      Параметры экспорта
    </div>
    <form method="GET" action="export.php" id="export-form">
      <input type="hidden" name="download" value="1">

      <div class="form-group">
        <label class="form-label"><?= svg('calendar',13) ?> Период</label>
        <select name="month" class="form-control" id="sel-month" onchange="updatePreview()">
          <?php foreach ($month_options as $mo): ?>
          <option value="<?= $mo['val'] ?>" <?= $mo['val'] === $sel_month ? 'selected' : '' ?>>
            <?= h($mo['label']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label class="form-label"><?= svg('users',13) ?> Отдел</label>
        <select name="dept" class="form-control" onchange="updatePreview()">
          <option value="">— Все отделы</option>
          <?php foreach ($depts as $dept): ?>
          <option value="<?= h($dept) ?>" <?= $dept === $sel_dept ? 'selected' : '' ?>>
            <?= h($dept) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>

      <button type="submit" class="btn btn-primary" style="width:100%;margin-top:8px;gap:8px">
        <?= svg('download', 16) ?> Скачать Excel (.xls)
      </button>
    </form>
  </div>

  <!-- Preview / info -->
  <div>
    <!-- Stats -->
    <div class="card" style="margin-bottom:16px">
      <div style="font-size:.72rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:14px">
        Предпросмотр
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
        <div style="background:var(--surface2);border:1px solid var(--border);border-radius:10px;padding:14px;text-align:center">
          <div style="font-size:1.8rem;font-weight:800;color:var(--accent);font-family:'JetBrains Mono',monospace" id="pv-emp"><?= $pv_emp ?></div>
          <div style="font-size:.72rem;color:var(--muted);margin-top:3px">сотрудников</div>
        </div>
        <div style="background:var(--surface2);border:1px solid var(--border);border-radius:10px;padding:14px;text-align:center">
          <div style="font-size:1.8rem;font-weight:800;color:var(--accent2);font-family:'JetBrains Mono',monospace" id="pv-days"><?= $pv_days ?></div>
          <div style="font-size:.72rem;color:var(--muted);margin-top:3px">дней в месяце</div>
        </div>
        <div style="background:var(--surface2);border:1px solid var(--border);border-radius:10px;padding:14px;text-align:center">
          <div style="font-size:1.8rem;font-weight:800;color:var(--success);font-family:'JetBrains Mono',monospace" id="pv-rec"><?= $pv_records ?></div>
          <div style="font-size:.72rem;color:var(--muted);margin-top:3px">записей</div>
        </div>
        <div style="background:var(--surface2);border:1px solid var(--border);border-radius:10px;padding:14px;text-align:center">
          <div style="font-size:1rem;font-weight:700;color:var(--text)" id="pv-col"><?= $pv_days + 6 ?></div>
          <div style="font-size:.72rem;color:var(--muted);margin-top:3px">столбцов в файле</div>
        </div>
      </div>
    </div>

    <!-- Legend -->
    <div class="card">
      <div style="font-size:.72rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:12px">
        Цвета статусов в файле
      </div>
      <div style="display:flex;flex-direction:column;gap:6px">
        <?php
        $legend = [
          ['П',   'Присутствовал', '#C6EFCE','#276221'],
          ['О',   'Опоздал',       '#FFEB9C','#9C5700'],
          ['Пр',  'Прогул',        '#FFC7CE','#9C0006'],
          ['Б',   'Больничный',    '#BDD7EE','#1F497D'],
          ['Отп', 'Отпуск',        '#D9E1F2','#1F3864'],
          ['Уд',  'Удалёнка',      '#E2EFDA','#375623'],
          ['Ко',  'Командировка',  '#FFF2CC','#7F6000'],
          ['В',   'Отгул',         '#EDEDED','#595959'],
        ];
        foreach ($legend as [$code, $label, $bg, $fg]):
        ?>
        <div style="display:flex;align-items:center;gap:10px">
          <span style="background:<?= $bg ?>;color:<?= $fg ?>;font-weight:700;font-size:.78rem;
                       padding:2px 8px;border-radius:5px;min-width:32px;text-align:center;
                       border:1px solid rgba(0,0,0,.1)"><?= $code ?></span>
          <span style="font-size:.84rem;color:var(--muted)"><?= $label ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<script>
const EMP_DATA = <?= json_encode(array_map(fn($d) => ['dept' => $d], $depts)) ?>;
const MONTH_DAYS = <?= json_encode(array_column($month_options, 'val')) ?>;

function updatePreview() {
  const month = document.querySelector('[name="month"]').value;
  const dept  = document.querySelector('[name="dept"]').value;
  // Update columns count (days + 3 info + 3 summary)
  const [y, m] = month.split('-').map(Number);
  const daysInMonth = new Date(y, m, 0).getDate();
  document.getElementById('pv-days').textContent = daysInMonth;
  document.getElementById('pv-col').textContent  = daysInMonth + 6;
}
</script>

<?php
page_end();
