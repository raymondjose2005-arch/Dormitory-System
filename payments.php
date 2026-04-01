<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';

require_db_ready();
require_login();

$pageTitle = 'Payments';
$activePage = 'payments';

$pdo = db();

if (is_post()) {
    csrf_verify();

    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($id > 0 && $action === 'mark_paid') {
        $stmt = $pdo->prepare("UPDATE payments SET status='paid', paid_at=NOW() WHERE id=?");
        $stmt->execute([$id]);
        audit_log('payment.paid', "Payment #{$id} marked as paid");
        flash_set('success', 'Payment marked as paid.');
        redirect('payments.php');
    }

    if ($id > 0 && $action === 'mark_pending') {
        $stmt = $pdo->prepare("UPDATE payments SET status='pending', paid_at=NULL WHERE id=?");
        $stmt->execute([$id]);
        audit_log('payment.pending', "Payment #{$id} marked as pending");
        flash_set('success', 'Payment marked as pending.');
        redirect('payments.php');
    }

    if ($id > 0 && $action === 'delete') {
        $stmt = $pdo->prepare("DELETE FROM payments WHERE id=?");
        $stmt->execute([$id]);
        audit_log('payment.delete', "Payment #{$id} deleted");
        flash_set('success', 'Payment deleted.');
        redirect('payments.php');
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$status = (string)($_GET['status'] ?? '');

$where = [];
$params = [];

if ($q !== '') {
    $where[] = "(r.resident_code LIKE ? OR r.first_name LIKE ? OR r.last_name LIKE ? OR rm.room_code LIKE ?)";
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if (in_array($status, ['pending', 'paid'], true)) {
    $where[] = "p.status = ?";
    $params[] = $status;
}

$sql = "SELECT p.id, p.due_date, p.amount, p.status, p.paid_at, p.method,
               r.first_name, r.last_name, r.resident_code,
               rm.room_code
        FROM payments p
        JOIN residents r ON r.id = p.resident_id
        LEFT JOIN rooms rm ON rm.id = r.room_id
        " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
        ORDER BY p.due_date DESC, p.id DESC
        LIMIT 250";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll();

include __DIR__ . '/includes/layout_top.php';
?>

<div class="page-head">
  <div>
    <h1>Payments</h1>
    <div class="muted" style="font-size: 13px; margin-top: 4px">
      Track dues and payment status.
    </div>
  </div>
  <div class="toolbar">
    <a class="btn primary" href="payment_form.php">Add payment</a>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <h2>List</h2>
    <form method="get" class="toolbar" style="justify-content: flex-end">
      <input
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
        <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending</option>
        <option value="paid" <?= $status === 'paid' ? 'selected' : '' ?>>Paid</option>
      </select>
      <button class="btn" type="submit">Filter</button>
    </form>
  </div>

  <div class="table-wrap" role="region" aria-label="Payments table">
    <table>
      <thead>
        <tr>
          <th>Resident</th>
          <th>Room</th>
          <th>Due date</th>
          <th>Amount</th>
          <th>Status</th>
          <th>Paid at</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$payments) : ?>
        <tr><td colspan="7">No payments found.</td></tr>
        <?php else : ?>
        <?php foreach ($payments as $p) : ?>
        <?php
          $tag = (string)$p['status'] === 'paid' ? 'ok' : 'warn';
        ?>
        <tr>
          <td><?= h((string)$p['last_name']) ?>, <?= h((string)$p['first_name']) ?></td>
          <td><?= h((string)($p['room_code'] ?? '-')) ?></td>
          <td><?= h((string)$p['due_date']) ?></td>
          <td><?= h((string)($config['app']['currency_code'] ?? 'PHP')) ?> <?= h(number_format((float)$p['amount'], 2)) ?></td>
          <td><span class="tag <?= h($tag) ?>"><?= h((string)$p['status']) ?></span></td>
          <td><?= h((string)($p['paid_at'] ?? '')) ?></td>
          <td>
            <div class="toolbar">
              <a class="btn" href="payment_form.php?id=<?= (int)$p['id'] ?>">Edit</a>
              <form method="post" style="display: inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>" />
                <?php if ((string)$p['status'] === 'paid') : ?>
                <input type="hidden" name="action" value="mark_pending" />
                <button class="btn" type="submit">Set pending</button>
                <?php else : ?>
                <input type="hidden" name="action" value="mark_paid" />
                <button class="btn" type="submit">Mark paid</button>
                <?php endif; ?>
              </form>
              <form method="post" style="display: inline" onsubmit="return confirm('Delete this payment?')">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>" />
                <input type="hidden" name="action" value="delete" />
                <button class="btn danger" type="submit">Delete</button>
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

