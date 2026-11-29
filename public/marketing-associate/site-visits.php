<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
$pdo = $associatePdo;
$userId = $associateUserId;
$statement = $pdo->prepare(
    'SELECT v.id, v.preferred_start, v.status, v.preferred_food, v.vehicle_type, v.notes,
            c.full_name AS customer_name, p.name AS project_name, pl.plot_number
     FROM site_visits v JOIN customers c ON c.id = v.customer_id
     JOIN projects p ON p.id = v.project_id LEFT JOIN plots pl ON pl.id = v.plot_id
     WHERE v.assigned_to = :user_id ORDER BY v.preferred_start DESC LIMIT 100'
);
$statement->execute(['user_id' => $userId]);
$visits = $statement->fetchAll();
$timezone = new DateTimeZone($app['timezone']);
foreach ($visits as &$visit) {
    $visit['local_start'] = (new DateTimeImmutable($visit['preferred_start'], new DateTimeZone('UTC')))->setTimezone($timezone)->format('d M Y, H:i');
    $visit['details'] = is_string($visit['notes']) ? json_decode($visit['notes'], true) : null;
    if (!is_array($visit['details'])) {
        $visit['details'] = [];
    }
}
unset($visit);
$today = (new DateTimeImmutable('now', $timezone))->format('Y-m-d');
associatePageStart($associate, $associateProfile, 'My Site Visits', 'site-visits', [['label' => 'Site Visit Requests']]);
?>
<section class="admin-section">
  <p>Pending requests can be cancelled or rescheduled. Confirmed visits are managed by Admin.</p>
  <div class="admin-table-wrap"><table class="admin-table visit-admin-table"><thead><tr><th>Request</th><th>Customer</th><th>Project / plot</th><th>Visit details</th><th>Actions</th></tr></thead><tbody>
  <?php foreach ($visits as $visit): ?>
    <tr>
      <td>SV-<?= sprintf('%06d', (int) $visit['id']) ?><br><?= Security::escape(ucwords(str_replace('_', ' ', $visit['status']))) ?></td>
      <td><?= Security::escape($visit['customer_name']) ?></td>
      <td><?= Security::escape($visit['project_name']) ?><?= $visit['plot_number'] ? '<br>Plot ' . Security::escape((string) $visit['plot_number']) : '' ?></td>
      <td><?= Security::escape($visit['local_start']) ?><br><?= Security::escape((string) ($visit['vehicle_type'] ?? 'Not specified')) ?> vehicle · <?= (int) ($visit['details']['visitor_count'] ?? 1) ?> visitor(s)<br><?= Security::escape((string) $visit['preferred_food']) ?> food</td>
      <td>
        <?php if ($visit['status'] === 'requested'): ?>
          <form class="admin-form visit-associate-action" data-admin-form data-admin-stay action="/api/marketing-associate/requests.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="reschedule_site_visit"><input type="hidden" name="site_visit_id" value="<?= (int) $visit['id'] ?>">
            <label>New date<input type="date" name="visit_date" min="<?= Security::escape($today) ?>" required></label>
            <label>New time slot<select name="time_slot" required><option value="">Select a time slot</option><option value="slot_1">10:00 AM – 12:00 PM</option><option value="slot_2">12:00 PM – 2:00 PM</option><option value="slot_3">2:00 PM – 4:00 PM</option><option value="slot_4">4:00 PM – 6:00 PM</option></select></label>
            <button type="submit">Request reschedule</button>
          </form>
          <form data-admin-form data-admin-stay data-confirm="Cancel this pending site visit request?" action="/api/marketing-associate/requests.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="cancel_site_visit"><input type="hidden" name="site_visit_id" value="<?= (int) $visit['id'] ?>">
            <button class="button-danger" type="submit">Cancel request</button>
          </form>
        <?php else: ?><span>No associate actions available.</span><?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$visits): ?><tr><td colspan="5">No site visit requests yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php associatePageEnd(['/assets/js/marketing-associate-requests.js', '/assets/js/associate-form.js']); ?>
