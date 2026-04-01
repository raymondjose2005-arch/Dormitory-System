<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';

require_db_ready();
require_login();

$pageTitle = 'Payment';
$activePage = 'payments';

$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$editing = $id > 0;

$payment = [
    'resident_id' => '',
    'due_date' => date('Y-m-d'),
    'amount' => 0,
    'status' => 'pending',
    'method' => '',
    'notes' => '',
];

if ($editing) {
    $stmt = $pdo->prepare('SELECT * FROM payments WHERE id=? LIMIT 1');
    $stmt->execute([$id]);
    $dbPay = $stmt->fetch();
    if (!$dbPay) {
        flash_set('danger', 'Payment not found.');
        redirect('payments.php');
    }
    $payment = array_merge($payment, $dbPay);
    $pageTitle = 'Edit payment';
} else {
    $pageTitle = 'Add payment';
}

$residents = $pdo->query(
    "SELECT id, resident_code, first_name, last_name
     FROM residents
     WHERE status='active'
     ORDER BY last_name, first_name"
)->fetchAll();

$errors = [];

if (is_post()) {
    csrf_verify();

    $payment['resident_id'] = (int)($_POST['resident_id'] ?? 0);
    $payment['due_date'] = (string)($_POST['due_date'] ?? '');
    $payment['amount'] = (float)($_POST['amount'] ?? 0);
    $payment['status'] = (string)($_POST['status'] ?? 'pending');
    $payment['method'] = trim((string)($_POST['method'] ?? ''));
    $payment['notes'] = trim((string)($_POST['notes'] ?? ''));

    if ($payment['resident_id'] <= 0) {
        $errors[] = 'Resident is required.';
    }
    if ($payment['due_date'] === '') {
        $errors[] = 'Due date is required.';
    }
    if (!in_array($payment['status'], ['pending', 'paid'], true)) {
        $errors[] = 'Invalid status.';
    }
    if ($payment['amount'] < 0) {
        $errors[] = 'Amount cannot be negative.';
    }

    if (!$errors) {
        try {
            if ($editing) {
                $stmt = $pdo->prepare(
                    "UPDATE payments
                     SET resident_id=?, due_date=?, amount=?, status=?, method=?, notes=?,
                         paid_at = CASE WHEN ?='paid' THEN COALESCE(paid_at, NOW()) ELSE NULL END
                     WHERE id=?"
                );
                $stmt->execute([
                    $payment['resident_id'],
                    $payment['due_date'],
                    $payment['amount'],
                    $payment['status'],
                    $payment['method'] ?: null,
                    $payment['notes'] ?: null,
                    $payment['status'],
                    $id,
                ]);
                audit_log('payment.update', "Updated payment #{$id}");
                flash_set('success', 'Payment updated.');
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO payments (resident_id, due_date, amount, status, paid_at, method, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                $paidAt = $payment['status'] === 'paid' ? date('Y-m-d H:i:s') : null;
                $stmt->execute([
                    $payment['resident_id'],
                    $payment['due_date'],
                    $payment['amount'],
                    $payment['status'],
                    $paidAt,
                    $payment['method'] ?: null,
                    $payment['notes'] ?: null,
                ]);
                audit_log('payment.create', "Added payment for resident #{$payment['resident_id']}");
                flash_set('success', 'Payment added.');
            }

            redirect('payments.php');
        } catch (Throwable $e) {
            $errors[] = 'Save failed: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/includes/layout_top.php';
?>

<div class="page-head">
  <div>
    <h1><?= h($editing ? 'Edit payment' : 'Add payment') ?></h1>
    <div class="muted" style="font-size: 13px; margin-top: 4px">Create or update a payment record.</div>
  </div>
  <div class="toolbar">
    <a class="btn" href="payments.php">Back</a>
  </div>
</div>

<?php if ($errors) : ?>
<div class="alert alert-danger">
  <strong>Please fix the following:</strong>
  <ul style="margin: 8px 0 0; padding-left: 18px">
    <?php foreach ($errors as $err) : ?>
    <li><?= h($err) ?></li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-head">
    <h2>Payment information</h2>
  </div>

  <form method="post" class="form">
    <?= csrf_field() ?>

    <div class="field">
      <label for="resident_id">Resident</label>
      <select id="resident_id" name="resident_id" required>
        <option value="">— Select resident —</option>
        <?php foreach ($residents as $r) : ?>
        <option value="<?= (int)$r['id'] ?>" <?= (int)$payment['resident_id'] === (int)$r['id'] ? 'selected' : '' ?>>
          <?= h((string)$r['resident_code']) ?> • <?= h((string)$r['last_name']) ?>, <?= h((string)$r['first_name']) ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="field">
      <label for="due_date">Due date</label>
      <input id="due_date" name="due_date" type="date" required value="<?= h((string)$payment['due_date']) ?>" />
    </div>

    <div class="field">
      <label for="amount">Amount (<?= h((string)($config['app']['currency_code'] ?? 'PHP')) ?>)</label>
      <input id="amount" name="amount" type="number" step="0.01" min="0" value="<?= h((string)$payment['amount']) ?>" />
    </div>

    <div class="field">
      <label for="status">Status</label>
      <select id="status" name="status">
        <option value="pending" <?= (string)$payment['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
        <option value="paid" <?= (string)$payment['status'] === 'paid' ? 'selected' : '' ?>>Paid</option>
      </select>
    </div>

    <div class="field">
      <label for="method">Method</label>
      <input id="method" name="method" type="text" value="<?= h((string)$payment['method']) ?>" placeholder="Cash, GCash, Bank transfer..." />
    </div>

    <div class="field">
      <label for="notes">Notes</label>
      <textarea id="notes" name="notes"><?= h((string)$payment['notes']) ?></textarea>
    </div>

    <div class="actions">
      <button class="btn primary" type="submit"><?= h($editing ? 'Save changes' : 'Create payment') ?></button>
      <a class="btn" href="payments.php">Cancel</a>
    </div>
  </form>
</div>

<?php include __DIR__ . '/includes/layout_bottom.php'; ?>

