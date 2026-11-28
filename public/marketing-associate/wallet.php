<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
$pdo = $associatePdo;
$userId = $associateUserId;
$statement = $pdo->prepare(
    'SELECT w.id, w.cached_balance, ma.account_number_last4, ma.ifsc_encrypted, ma.branch_location_encrypted
     FROM marketing_associates ma LEFT JOIN wallets w ON w.user_id = ma.user_id
     WHERE ma.user_id = :user_id'
);
$statement->execute(['user_id' => $userId]);
$wallet = $statement->fetch();
$walletId = $wallet['id'] === null ? null : (int) $wallet['id'];
$balance = (string) ($wallet['cached_balance'] ?? '0.00');
$statement = $pdo->prepare(
    "SELECT COALESCE(SUM(amount), 0) FROM withdrawal_requests
     WHERE user_id = :user_id AND status IN ('requested','approved','processing')"
);
$statement->execute(['user_id' => $userId]);
$pending = (string) $statement->fetchColumn();
$available = Money::fromMinorUnits(Money::toMinorUnits($balance) - Money::toMinorUnits($pending));
$credited = '0.00';
$withdrawn = '0.00';
$transactions = [];
if ($walletId !== null) {
    $statement = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM wallet_transactions WHERE wallet_id = :wallet_id AND transaction_type = 'credit'");
    $statement->execute(['wallet_id' => $walletId]);
    $credited = (string) $statement->fetchColumn();
    $statement = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM wallet_transactions WHERE wallet_id = :wallet_id AND transaction_type = 'debit' AND reference_type = 'withdrawal'");
    $statement->execute(['wallet_id' => $walletId]);
    $withdrawn = (string) $statement->fetchColumn();
    $statement = $pdo->prepare(
        'SELECT wt.id, wt.transaction_type, wt.amount, wt.balance_after, wt.reference_type, wt.description,
                wt.created_at, wr.status AS withdrawal_status, wr.request_reference
         FROM wallet_transactions wt
         LEFT JOIN withdrawal_requests wr ON wr.id = wt.reference_id
           AND wt.reference_type IN (\'withdrawal\', \'withdrawal_reservation\', \'withdrawal_release\')
         WHERE wt.wallet_id = :wallet_id ORDER BY wt.id DESC LIMIT 100'
    );
    $statement->execute(['wallet_id' => $walletId]);
    $transactions = $statement->fetchAll();
}
$statement = $pdo->prepare(
    'SELECT id, request_reference, amount, status, requested_at, payment_reference, admin_remarks
     FROM withdrawal_requests WHERE user_id = :user_id ORDER BY id DESC LIMIT 50'
);
$statement->execute(['user_id' => $userId]);
$withdrawals = $statement->fetchAll();
$ifsc = is_string($wallet['ifsc_encrypted'] ?? null)
    ? MarketingAssociateDataProtection::decrypt('ifsc_code', $wallet['ifsc_encrypted'])
    : null;
$branch = is_string($wallet['branch_location_encrypted'] ?? null)
    ? MarketingAssociateDataProtection::decrypt('branch_location', $wallet['branch_location_encrypted'])
    : null;
$verifiedBank = $wallet['account_number_last4'] !== null && $ifsc !== null;
associatePageStart($associate, $associateProfile, 'My Wallet', 'wallet', [['label' => 'My Wallet']]);
?>
<section class="admin-section">
  <h2>Wallet summary</h2>
  <div class="admin-stat-grid wallet-summary-grid">
    <div><strong>₹<?= Security::escape(Money::format($credited)) ?></strong><span>Total money credited</span></div>
    <div><strong>₹<?= Security::escape(Money::format($withdrawn)) ?></strong><span>Total money withdrawn</span></div>
    <div><strong>₹<?= Security::escape(Money::format($pending)) ?></strong><span>Pending withdrawal reserve</span></div>
    <div><strong>₹<?= Security::escape(Money::format($available)) ?></strong><span>Available balance</span></div>
  </div>
  <?php if ($verifiedBank): ?><p>Verified payout account: •••• <?= Security::escape($wallet['account_number_last4']) ?> · IFSC <?= Security::escape($ifsc) ?> · <?= Security::escape($branch ?? '') ?></p><?php else: ?><p>Your payout bank details are not on file. Contact Admin to securely add or verify them before requesting a withdrawal.</p><?php endif; ?>
  <h3>Request a withdrawal</h3>
  <?php if ($verifiedBank): ?>
    <form class="admin-form admin-grid" data-admin-form action="/api/marketing-associate/wallet.php" method="post">
      <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="request_withdrawal">
      <label>Available balance<input value="₹<?= Security::escape(Money::format($available)) ?>" readonly></label>
      <label>Withdrawal amount (INR)<input name="amount" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" max="<?= Security::escape($available) ?>" required></label>
      <label class="full">Withdrawal remarks (optional)<textarea name="remarks" maxlength="500" rows="2"></textarea></label>
      <button class="button button-dark full" type="submit" <?= Money::toMinorUnits($available) < 1 ? 'disabled' : '' ?>>Submit withdrawal request</button>
    </form>
  <?php else: ?><p class="empty-state">Withdrawal requests are unavailable until Admin verifies your payout account.</p><?php endif; ?>
</section>
<section class="admin-section">
  <h2>Wallet transaction history</h2>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Transaction</th><th>Date and time (UTC)</th><th>Type</th><th>Description</th><th>Credit</th><th>Debit</th><th>Status</th><th>Running balance</th></tr></thead><tbody>
  <?php foreach ($transactions as $transaction):
      $type = (string) $transaction['transaction_type'];
      $debit = $type === 'debit' || ($type === 'adjustment' && $transaction['reference_type'] === 'wallet_reversal');
      $state = $transaction['withdrawal_status'] !== null ? ucfirst($transaction['withdrawal_status'] === 'requested' ? 'pending' : $transaction['withdrawal_status']) : 'Posted';
  ?>
    <tr><td>#<?= (int) $transaction['id'] ?></td><td><?= Security::escape($transaction['created_at']) ?></td><td><?= Security::escape(ucfirst($type)) ?></td><td><?= Security::escape((string) $transaction['description']) ?><?= $transaction['request_reference'] ? ' · ' . Security::escape($transaction['request_reference']) : '' ?></td><td><?= $type === 'credit' ? '₹' . Security::escape(Money::format((string) $transaction['amount'])) : '—' ?></td><td><?= $debit ? '₹' . Security::escape(Money::format((string) $transaction['amount'])) : '—' ?></td><td><?= Security::escape($state) ?></td><td>₹<?= Security::escape(Money::format((string) $transaction['balance_after'])) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$transactions): ?><tr><td colspan="8">No wallet transactions yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<section class="admin-section">
  <h2>Withdrawal history</h2>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Request ID</th><th>Requested (UTC)</th><th>Amount</th><th>Status</th><th>Payment reference / remarks</th></tr></thead><tbody>
  <?php foreach ($withdrawals as $withdrawal): ?><tr><td><?= Security::escape((string) $withdrawal['request_reference']) ?></td><td><?= Security::escape($withdrawal['requested_at']) ?></td><td>₹<?= Security::escape(Money::format((string) $withdrawal['amount'])) ?></td><td><?= Security::escape(ucfirst($withdrawal['status'] === 'requested' ? 'pending' : $withdrawal['status'])) ?></td><td><?= Security::escape((string) ($withdrawal['payment_reference'] ?: $withdrawal['admin_remarks'])) ?></td></tr><?php endforeach; ?>
  <?php if (!$withdrawals): ?><tr><td colspan="5">No withdrawal requests yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php associatePageEnd(); ?>
