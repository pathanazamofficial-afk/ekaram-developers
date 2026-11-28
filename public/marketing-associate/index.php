<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
$pdo = $associatePdo;
$userId = $associateUserId;
$statement = $pdo->prepare(
    "SELECT
       (SELECT COUNT(*) FROM leads WHERE assigned_to = :leads_user) AS total_leads,
       (SELECT COUNT(*) FROM site_visits WHERE assigned_to = :visits_user) AS total_visits,
       (SELECT COUNT(*) FROM bookings WHERE agent_id = :bookings_user) AS total_bookings,
       (SELECT COALESCE(SUM(amount), 0) FROM commissions
        WHERE user_id = :commission_user AND status IN ('approved','paid')) AS commission_earned,
       COALESCE((SELECT cached_balance FROM wallets WHERE user_id = :wallet_user), 0) AS wallet_balance"
);
$statement->execute([
    'leads_user' => $userId,
    'visits_user' => $userId,
    'bookings_user' => $userId,
    'commission_user' => $userId,
    'wallet_user' => $userId,
]);
$metrics = $statement->fetch();
$statement = $pdo->prepare(
    'SELECT title, message, created_at FROM notifications WHERE user_id = :user_id ORDER BY id DESC LIMIT 10'
);
$statement->execute(['user_id' => $userId]);
$notifications = $statement->fetchAll();
$targetDesignation = MarketingAssociateHierarchy::targetDesignation($associateProfile['designation_code']);
associatePageStart($associate, $associateProfile, 'Dashboard', 'dashboard', [['label' => 'Overview']]);
?>
<section class="associate-dashboard-heading">
  <div><?php if ($associateProfile['profile_photo_path'] !== null): ?><img class="associate-dashboard-photo" src="/api/marketing-associate/photo.php?associate_id=<?= $userId ?>" alt="Your profile photo" style="object-position: <?= (int) $associateProfile['photo_position_x'] ?>% <?= (int) $associateProfile['photo_position_y'] ?>%"><?php else: ?><span class="associate-dashboard-photo associate-avatar-placeholder" aria-hidden="true"><?= Security::escape(strtoupper(substr($associate['full_name'], 0, 1))) ?></span><?php endif; ?></div>
  <div>
    <h2>Welcome, <?= Security::escape($associate['full_name']) ?></h2>
    <p>Associate #<?= sprintf('%03d', (int) $associateProfile['associate_id']) ?> · <?= Security::escape((string) $associateProfile['employee_id']) ?> · <?= Security::escape($associateProfile['phone']) ?></p>
    <p>Login ID: <strong><?= Security::escape((string) $associateProfile['login_id']) ?></strong> · Designation: <?= Security::escape(MarketingAssociateHierarchy::DESIGNATIONS[$associateProfile['designation_code']]) ?></p>
    <p>Reporting manager: <?= Security::escape((string) ($associateProfile['manager_name'] ?? 'Not assigned')) ?></p>
  </div>
</section>
<p class="associate-portal-note">Your designation controls reporting and team permissions. Customer, plot, booking, visit and wallet records are available on their own pages.</p>
<section class="admin-stat-grid associate-stat-grid" aria-label="Performance summary">
  <div><strong><?= (int) $metrics['total_leads'] ?></strong><span>Total Leads</span></div>
  <div><strong><?= (int) $metrics['total_visits'] ?></strong><span>Total Site Visits</span></div>
  <div><strong><?= (int) $metrics['total_bookings'] ?></strong><span>Total Bookings</span></div>
  <div><strong>₹<?= Security::escape(Money::format((string) $metrics['commission_earned'])) ?></strong><span>Commission Earned</span></div>
  <div><strong>₹<?= Security::escape(Money::format((string) $metrics['wallet_balance'])) ?></strong><span>Wallet Balance</span></div>
</section>
<section class="admin-section">
  <h2>Quick links</h2>
  <div class="admin-actions">
    <a class="button button-dark" href="/marketing-associate/customers.php">My Customers</a>
    <a class="button button-dark" href="/marketing-associate/plots.php">Plot Availability</a>
    <a class="button button-dark" href="/marketing-associate/booking-request.php">New Booking Request</a>
    <a class="button button-dark" href="/marketing-associate/site-visit-request.php">Request Site Visit</a>
    <a class="button button-outline-dark" href="/marketing-associate/wallet.php">My Wallet</a>
    <a class="button button-outline-dark" href="/marketing-associate/performance.php">My Performance</a>
  </div>
  <p><?php if ($targetDesignation !== null): ?>Eligible next designation: <?= Security::escape(MarketingAssociateHierarchy::DESIGNATIONS[$targetDesignation]) ?>.<?php else: ?>You may invite a Marketing Associate candidate.<?php endif; ?> Admin assigns final designations and approves registrations.</p>
</section>
<section class="admin-section">
  <h2>Recent notifications</h2>
  <div class="admin-record-list">
    <?php foreach ($notifications as $notification): ?><article class="admin-record notification-row"><strong><?= Security::escape($notification['title']) ?></strong><p><?= Security::escape($notification['message']) ?></p><small><?= Security::escape($notification['created_at']) ?> UTC</small></article><?php endforeach; ?>
    <?php if (!$notifications): ?><p class="empty-state">No notifications.</p><?php endif; ?>
  </div>
</section>
<?php associatePageEnd(); ?>
