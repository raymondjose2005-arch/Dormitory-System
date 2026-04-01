<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';

require_db_ready();
require_login();

$pageTitle = 'Residents';
$activePage = 'residents';

$pdo = db();

if (is_post()) {
    csrf_verify();

    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($id > 0 && in_array($action, ['activate', 'deactivate'], true)) {
        $newStatus = $action === 'activate' ? 'active' : 'inactive';
        $stmt = $pdo->prepare("UPDATE residents SET status=? WHERE id=?");
        $stmt->execute([$newStatus, $id]);

        audit_log('resident.status', "Resident #{$id} set to {$newStatus}");
        flash_set('success', 'Resident status updated.');
        redirect('residents.php');
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$status = (string)($_GET['status'] ?? '');

$params = [];
$where = [];

if ($q !== '') {
    $where[] = "(r.resident_code LIKE ? OR r.first_name LIKE ? OR r.last_name LIKE ? OR rm.room_code LIKE ?)";
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($status === 'active' || $status === 'inactive') {
    $where[] = "r.status = ?";
    $params[] = $status;
}

$sql = "SELECT r.id, r.resident_code, r.first_name, r.last_name, r.phone, r.status,
               rm.room_code
        FROM residents r
        LEFT JOIN rooms rm ON rm.id = r.room_id
        " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
        ORDER BY r.created_at DESC
        LIMIT 200";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$residents = $stmt->fetchAll();

include __DIR__ . '/includes/layout_top.php';
?>

<div class="page-head">
  <div>
    <h1>Residents</h1>
    <div class="muted" style="font-size: 13px; margin-top: 4px">
      Manage resident profiles and room assignments.
    </div>
  </div>
  <div class="toolbar">
    <a class="btn primary" href="resident_form.php">Add resident</a>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <h2>List</h2>
    <form method="get" class="toolbar" style="justify-content: flex-end">
      <input
        class="input"
        style="height: 42px; border-radius: 14px; border: 1px solid var(--border); background: var(--surface-2); padding: 0 12px"
        type="search"
        name="q"
        placeholder="Search..."
        value="<?= h($q) ?>"
      />
      <select
        name="status"
        style="height: 42px; border-radius: 14px; border: 1px solid var(--border); background: var(--surface-2); padding: 0 10px"
      >
        <option value="">All</option>
        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
        <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
      </select>
      <button class="btn" type="submit">Filter</button>
    </form>
  </div>

  <div class="table-wrap" role="region" aria-label="Residents table">
    <table>
      <thead>
        <tr>
          <th>Code</th>
          <th>Name</th>
          <th>Room</th>
          <th>Phone</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$residents) : ?>
        <tr><td colspan="6">No residents found.</td></tr>
        <?php else : ?>
        <?php foreach ($residents as $r) : ?>
        <tr>
          <td><?= h((string)$r['resident_code']) ?></td>
          <td><?= h((string)$r['last_name']) ?>, <?= h((string)$r['first_name']) ?></td>
          <td><?= h((string)($r['room_code'] ?? '-')) ?></td>
          <td><?= h((string)($r['phone'] ?? '')) ?></td>
          <td>
            <span class="tag <?= h(strtolower((string)$r['status']) === 'active' ? 'ok' : 'warn') ?>">
              <?= h((string)$r['status']) ?>
            </span>
          </td>
          <td>
            <div class="toolbar">
              <a class="btn" href="resident_form.php?id=<?= (int)$r['id'] ?>">Edit</a>
              <form method="post" style="display: inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>" />
                <?php if ((string)$r['status'] === 'active') : ?>
                <input type="hidden" name="action" value="deactivate" />
                <button class="btn" type="submit">Deactivate</button>
                <?php else : ?>
                <input type="hidden" name="action" value="activate" />
                <button class="btn" type="submit">Activate</button>
                <?php endif; ?>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/layout_bottom.php'; ?>

