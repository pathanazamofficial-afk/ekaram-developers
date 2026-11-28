<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
$admin = Auth::requireAdminPage();
adminPageStart($admin, 'Bulk Plot Status', 'bulk-plot-status', [['label' => 'Layout Management', 'href' => '/admin/plots.php'], ['label' => 'Bulk Plot Status']], '/admin/plots.php');
?>
<section class="admin-section">
  <p>Enter plot numbers or ranges, for example <strong>5-12, 40, 41</strong>. Hold uses the admin-blocked status. These changes do not create bookings or customers. Plots with active bookings or reservations must be changed through their booking workflow.</p>
  <form action="/api/admin/bulk-plot-status.php" method="post" data-admin-form data-admin-stay data-confirm="Apply these plot status changes? Existing bookings will not be changed.">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <?php foreach (['available' => 'Available', 'booked' => 'Booked', 'recent_agreement' => 'Recent Agreement', 'sold' => 'Sold', 'blocked' => 'Hold (admin-blocked)'] as $value => $label): ?>
      <label><?= Security::escape($label) ?><textarea name="<?= Security::escape($value) ?>" rows="3" placeholder="5-12, 40, 41"></textarea></label>
    <?php endforeach; ?>
    <button class="button button-dark" type="submit">Apply statuses</button>
    <p data-admin-message role="status" aria-live="polite"></p>
  </form>
</section>
<?php adminPageEnd(); ?>
