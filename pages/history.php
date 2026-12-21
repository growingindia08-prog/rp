<?php
if (!defined('CRM_APP')) { exit; }
$me = current_user();

// Admin-only page
if (!can('history.view')) {
    flash('error', 'Edit History sirf Admin ke liye hai.');
    redirect('dashboard');
}

ensure_edit_logs();

/* =========================================================
   Filters
   ========================================================= */
$clientFilter = (int)q('client', '0');
$entityFilter = q('entity');
$userFilter   = (int)q('user', '0');
$from         = (string)(safe_date(q('from')) ?? '');
$to           = (string)(safe_date(q('to')) ?? '');
$search       = q('q');
$pageNum      = max(1, (int)q('p', '1'));
$perPage      = 15;

$entityTypes = [
    'client'     => 'Client details',
    'remark'     => 'Status / Remark',
    'user'       => 'User account',
    'collection' => 'Collection',
    'attendance' => 'Attendance (Admin edit)',
];

$where = [];
$args = [];
if ($clientFilter) { $where[] = 'client_id = ?'; $args[] = $clientFilter; }
if ($entityFilter !== '' && isset($entityTypes[$entityFilter])) { $where[] = 'entity_type = ?'; $args[] = $entityFilter; }
if ($userFilter) { $where[] = 'changed_by = ?'; $args[] = $userFilter; }
if ($from !== '') { $where[] = 'changed_at >= ?'; $args[] = $from . ' 00:00:00'; }
if ($to !== '') { $where[] = 'changed_at <= ?'; $args[] = $to . ' 23:59:59'; }
if ($search !== '') {
    $where[] = '(entity_label LIKE ? OR field_name LIKE ? OR old_value LIKE ? OR new_value LIKE ?)';
    $like = '%' . $search . '%';
    array_push($args, $like, $like, $like, $like);
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$totalBatches = 0;
$batches = [];
try {
    $stmt = db()->prepare("SELECT COUNT(DISTINCT batch_id) FROM edit_logs {$whereSql}");
    $stmt->execute($args);
    $totalBatches = (int)$stmt->fetchColumn();

    $pages = max(1, (int)ceil($totalBatches / $perPage));
    $pageNum = min($pageNum, $pages);
    $offset = ($pageNum - 1) * $perPage;

    $stmt = db()->prepare("SELECT batch_id, MAX(changed_at) AS at, MAX(changed_by) AS by_id, MAX(entity_label) AS label
        FROM edit_logs {$whereSql}
        GROUP BY batch_id ORDER BY at DESC LIMIT {$perPage} OFFSET {$offset}");
    $stmt->execute($args);
    $batches = decorate_edit_batches($stmt->fetchAll());
} catch (Throwable $e) {
    $batches = [];
}

/* ---------- Stats ---------- */
$stats = ['total' => 0, 'today' => 0, 'month' => 0, 'editors' => 0];
try {
    $stats['total'] = (int)db()->query("SELECT COUNT(*) FROM edit_logs")->fetchColumn();
    $stmt = db()->prepare("SELECT COUNT(DISTINCT batch_id) FROM edit_logs WHERE changed_at >= ?");
    $stmt->execute([today() . ' 00:00:00']);
    $stats['today'] = (int)$stmt->fetchColumn();
    $stmt = db()->prepare("SELECT COUNT(DISTINCT batch_id) FROM edit_logs WHERE changed_at >= ?");
    $stmt->execute([date('Y-m-01') . ' 00:00:00']);
    $stats['month'] = (int)$stmt->fetchColumn();
    $stats['editors'] = (int)db()->query("SELECT COUNT(DISTINCT changed_by) FROM edit_logs WHERE changed_by > 0")->fetchColumn();
} catch (Throwable $e) {}

$allUsers = db()->query("SELECT id, username, role FROM users ORDER BY username ASC")->fetchAll();
$clientRow = $clientFilter ? find_client($clientFilter) : null;

$baseParams = array_filter([
    'client' => $clientFilter ?: null,
    'entity' => $entityFilter !== '' ? $entityFilter : null,
    'user'   => $userFilter ?: null,
    'from'   => $from !== '' ? $from : null,
    'to'     => $to !== '' ? $to : null,
    'q'      => $search !== '' ? $search : null,
], fn($v) => $v !== null && $v !== '');

$pageTitle = 'Edit History';
$activePage = 'history';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow">Audit trail</p>
    <h1>Edit History</h1>
    <p class="sub">
      <?php if ($clientRow): ?>
        <a class="link-more" href="<?= e(url('client', ['id' => $clientRow['id']])) ?>">← <?= e($clientRow['client_name']) ?></a>
        · is client ke edits
      <?php else: ?>
        CRM me hua har edit — kaun, kab, kya badla
      <?php endif; ?>
      · <b><?= number_format($totalBatches) ?></b> edit events
    </p>
  </div>
  <div class="page-actions">
    <span class="badge amber"><?= icon('lock', 11) ?> Admin only</span>
  </div>
</div>

<div class="grid grid-4 mb-3">
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon indigo"><?= icon('history', 18) ?></div><div class="stat-label">Total Changes</div></div>
    <div class="stat-value"><?= number_format($stats['total']) ?></div>
    <div class="stat-foot">field-level records</div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon green"><?= icon('clock', 18) ?></div><div class="stat-label">Aaj ke Edits</div></div>
    <div class="stat-value"><?= number_format($stats['today']) ?></div>
    <div class="stat-foot"><?= e(date('d M Y')) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon amber"><?= icon('calendar', 18) ?></div><div class="stat-label">Is Month</div></div>
    <div class="stat-value"><?= number_format($stats['month']) ?></div>
    <div class="stat-foot"><?= e(date('F Y')) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon blue"><?= icon('users', 18) ?></div><div class="stat-label">Editors</div></div>
    <div class="stat-value"><?= number_format($stats['editors']) ?></div>
    <div class="stat-foot">unique users ne edit kiya</div>
  </div>
</div>

<div class="card mb-3">
  <div class="card-body">
    <form method="get" class="row wrap" style="gap:10px;align-items:flex-end">
      <input type="hidden" name="page" value="history">
      <div class="field" style="min-width:150px">
        <label class="label">Type</label>
        <select class="select" name="entity">
          <option value="">All types</option>
          <?php foreach ($entityTypes as $k => $lbl): ?>
            <option value="<?= e($k) ?>" <?= $entityFilter === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" style="min-width:150px">
        <label class="label">Edited by</label>
        <select class="select" name="user">
          <option value="">Koi bhi</option>
          <?php foreach ($allUsers as $u): ?>
            <option value="<?= (int)$u['id'] ?>" <?= $userFilter === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['username']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label class="label">From</label><input class="input" type="date" name="from" value="<?= e($from) ?>"></div>
      <div class="field"><label class="label">To</label><input class="input" type="date" name="to" value="<?= e($to) ?>"></div>
      <div class="field" style="flex:1;min-width:180px">
        <label class="label">Search</label>
        <input class="input" type="search" name="q" value="<?= e($search) ?>" placeholder="client, field ya value…">
      </div>
      <?php if ($clientFilter): ?><input type="hidden" name="client" value="<?= (int)$clientFilter ?>"><?php endif; ?>
      <div class="row" style="gap:8px">
        <button class="btn btn-primary" type="submit"><?= icon('filter', 15) ?> Filter</button>
        <a class="btn btn-ghost" href="<?= e(url('history')) ?>">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <div>
      <div class="card-title"><?= icon('history', 17) ?> Changes</div>
      <div class="card-sub">Latest sabse upar · har box ek save operation hai</div>
    </div>
  </div>

  <?php if ($batches): ?>
    <div class="card-body">
      <div class="history-list">
        <?php foreach ($batches as $b): ?>
          <div class="history-item">
            <span class="avatar avatar-sm" style="background: <?= e(avatar_color($b['by_name'])) ?>"><?= e(initials($b['by_name'])) ?></span>
            <div class="history-body">
              <div class="history-top">
                <strong><?= e($b['by_name']) ?></strong>
                <?php
                  $typeLabel = $entityTypes[$b['entity_type']] ?? ucfirst((string)$b['entity_type']);
                ?>
                <span class="badge"><?= e($typeLabel) ?></span>
                <?php if ($b['client_id']): ?>
                  <a class="link-more" href="<?= e(url('client', ['id' => $b['client_id']])) ?>"><?= e($b['label']) ?></a>
                <?php else: ?>
                  <span class="text-xs text-muted"><?= e($b['label']) ?></span>
                <?php endif; ?>
                <span class="text-xs text-muted" style="margin-left:auto">
                  <?= e(fmt_date(substr($b['at'], 0, 10))) ?> · <?= e(fmt_time(substr($b['at'], 11, 5))) ?>
                </span>
              </div>
              <?php foreach ($b['changes'] as $ch): ?>
                <div class="history-change">
                  <span class="hc-field"><?= e($ch['field_name']) ?></span>
                  <span class="hc-old"><?= e(mb_strimwidth((string)$ch['old_value'], 0, 90, '…')) ?></span>
                  <span class="hc-arrow">→</span>
                  <span class="hc-new"><?= e(mb_strimwidth((string)$ch['new_value'], 0, 90, '…')) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <?php
      $pages = max(1, (int)ceil($totalBatches / $perPage));
      $start = ($pageNum - 1) * $perPage + 1;
      $end = min($pageNum * $perPage, $totalBatches);
    ?>
    <div class="card-foot" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
      <span class="text-xs text-muted">Showing <?= $start ?>–<?= $end ?> of <?= number_format($totalBatches) ?> edit events</span>
      <?php if ($pages > 1): ?>
        <div class="pagination">
          <?php if ($pageNum > 1): ?>
            <a href="<?= e(url('history', array_merge($baseParams, ['p' => $pageNum - 1]))) ?>"><?= icon('chevron-left', 14) ?></a>
          <?php endif; ?>
          <?php for ($i = max(1, $pageNum - 2); $i <= min($pages, $pageNum + 2); $i++): ?>
            <a class="<?= $i === $pageNum ? 'active' : '' ?>" href="<?= e(url('history', array_merge($baseParams, ['p' => $i]))) ?>"><?= $i ?></a>
          <?php endfor; ?>
          <?php if ($pageNum < $pages): ?>
            <a href="<?= e(url('history', array_merge($baseParams, ['p' => $pageNum + 1]))) ?>"><?= icon('chevron-right', 14) ?></a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="card-body">
      <div class="empty-state">
        <div class="es-icon"><?= icon('history', 24) ?></div>
        <h4>Koi edit record nahi</h4>
        <p>Jab bhi koi client detail, status/remark ya user account edit karega, uska record yahan aayega.</p>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
