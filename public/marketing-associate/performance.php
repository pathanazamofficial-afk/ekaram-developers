<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
$userId = $associateUserId;
$statement = $associatePdo->prepare(
    "SELECT
       (SELECT COUNT(*) FROM site_visits WHERE assigned_to = :visits_user AND status = 'completed') AS completed_visits,
       (SELECT COALESCE(SUM(amount), 0) FROM commissions
        WHERE user_id = :commission_user AND status IN ('approved','paid')) AS commission_earned"
);
$statement->execute(['visits_user' => $userId, 'commission_user' => $userId]);
$summary = $statement->fetch();
$statement = $associatePdo->prepare(
    "SELECT DATE_FORMAT(performance.period, '%Y-%m') AS report_month,
            SUM(performance.leads_count) AS leads_count,
            SUM(performance.visits_count) AS visits_count,
            SUM(performance.bookings_count) AS bookings_count,
            SUM(performance.commission_amount) AS commission_amount
     FROM (
       SELECT DATE_FORMAT(l.created_at, '%Y-%m-01') AS period, COUNT(*) AS leads_count, 0 AS visits_count,
              0 AS bookings_count, 0 AS commission_amount
       FROM leads l WHERE l.assigned_to = :leads_user AND l.created_at >= UTC_DATE() - INTERVAL 6 MONTH
       GROUP BY DATE_FORMAT(l.created_at, '%Y-%m-01')
       UNION ALL
       SELECT DATE_FORMAT(v.created_at, '%Y-%m-01'), 0, COUNT(*), 0, 0
       FROM site_visits v WHERE v.assigned_to = :visits_user AND v.created_at >= UTC_DATE() - INTERVAL 6 MONTH
       GROUP BY DATE_FORMAT(v.created_at, '%Y-%m-01')
       UNION ALL
       SELECT DATE_FORMAT(b.created_at, '%Y-%m-01'), 0, 0, COUNT(*), 0
       FROM bookings b WHERE b.agent_id = :bookings_user AND b.created_at >= UTC_DATE() - INTERVAL 6 MONTH
       GROUP BY DATE_FORMAT(b.created_at, '%Y-%m-01')
       UNION ALL
       SELECT DATE_FORMAT(c.created_at, '%Y-%m-01'), 0, 0, 0, SUM(c.amount)
       FROM commissions c WHERE c.user_id = :commission_user AND c.status IN ('approved','paid')
         AND c.created_at >= UTC_DATE() - INTERVAL 6 MONTH
       GROUP BY DATE_FORMAT(c.created_at, '%Y-%m-01')
     ) performance
     GROUP BY DATE_FORMAT(performance.period, '%Y-%m')
     ORDER BY report_month DESC"
);
$statement->execute([
    'leads_user' => $userId,
    'visits_user' => $userId,
    'bookings_user' => $userId,
    'commission_user' => $userId,
]);
$monthlyReport = $statement->fetchAll();
$statement = $associatePdo->prepare(
    'SELECT b.booking_reference, b.status, b.total_price, b.created_at, pl.plot_number, p.name AS project_name
     FROM bookings b JOIN plots pl ON pl.id = b.plot_id JOIN projects p ON p.id = pl.project_id
     WHERE b.agent_id = :user_id ORDER BY b.id DESC LIMIT 100'
);
$statement->execute(['user_id' => $userId]);
$bookings = $statement->fetchAll();
associatePageStart($associate, $associateProfile, 'My Performance', 'performance', [['label' => 'My Performance']]);
?>
<section class="admin-section">
  <h2>Performance summary</h2>
  <p>Completed site visits: <?= (int) $summary['completed_visits'] ?> · Commission earned: ₹<?= Security::escape(Money::format((string) $summary['commission_earned'])) ?></p>
  <h3>Monthly report (last six months)</h3>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Month</th><th>Leads</th><th>Site visits</th><th>Bookings</th><th>Commission earned</th></tr></thead><tbody>
  <?php foreach ($monthlyReport as $month): ?><tr><td><?= Security::escape($month['report_month']) ?></td><td><?= (int) $month['leads_count'] ?></td><td><?= (int) $month['visits_count'] ?></td><td><?= (int) $month['bookings_count'] ?></td><td>₹<?= Security::escape(Money::format((string) $month['commission_amount'])) ?></td></tr><?php endforeach; ?>
  <?php if (!$monthlyReport): ?><tr><td colspan="5">No performance activity recorded yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<section class="admin-section">
  <h2>Booking history</h2>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Booking</th><th>Project</th><th>Plot</th><th>Booked on (UTC)</th><th>Amount</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($bookings as $booking): ?><tr><td><?= Security::escape($booking['booking_reference']) ?></td><td><?= Security::escape($booking['project_name']) ?></td><td><?= Security::escape($booking['plot_number']) ?></td><td><?= Security::escape($booking['created_at']) ?></td><td>₹<?= Security::escape(Money::format((string) $booking['total_price'])) ?></td><td><?= Security::escape(ucwords(str_replace('_', ' ', $booking['status']))) ?></td></tr><?php endforeach; ?>
  <?php if (!$bookings): ?><tr><td colspan="6">No bookings yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php associatePageEnd(); ?>
