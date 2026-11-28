<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$projects = $pdo->query("SELECT id, name FROM projects WHERE status = 'published' ORDER BY name")->fetchAll();
$today = (new DateTimeImmutable('now', new DateTimeZone($app['timezone'])))->format('Y-m-d');
?>
<?php adminPageStart($admin, 'New Site Visit Request', 'site-visit-create', [['label' => 'Site Visit Requests', 'href' => '/admin/site-visits.php'], ['label' => 'New Request']], '/admin/site-visits.php'); ?>
<section class="admin-section">
  <p>Create a site visit from a customer enquiry. This uses the existing lead intake workflow; requests start in the requested state.</p>
  <?php if ($projects): ?>
  <form class="admin-form admin-grid" data-admin-form action="/api/leads.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <input type="hidden" name="website" value="">
    <input type="hidden" name="form_type" value="site_visit">
    <input type="hidden" name="interest" value="site_visit">
    <label>Customer name<input name="name" required minlength="2" maxlength="150"></label>
    <label>Phone<input name="phone" type="tel" required maxlength="25"></label>
    <label>Email (optional)<input name="email" type="email" maxlength="190"></label>
    <label>Project<select name="project_id" required><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>"><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
    <label>Preferred date<input type="date" name="preferred_date" min="<?= Security::escape($today) ?>" required></label>
    <label>Preferred two-hour time slot<select name="preferred_time" required><option value="">Select a time slot</option><option value="10:00">10:00 AM – 12:00 PM</option><option value="12:00">12:00 PM – 2:00 PM</option><option value="14:00">2:00 PM – 4:00 PM</option><option value="16:00">4:00 PM – 6:00 PM</option></select></label>
    <label>Number of visitors<input type="number" name="visitor_count" min="1" max="50" value="1" required></label>
    <label class="full">Customer address<input name="address" maxlength="500" required></label>
    <label class="full">Request notes<textarea name="message" rows="3" maxlength="2000"></textarea></label>
    <label class="full admin-check"><input name="consent" type="checkbox" value="1" required> Customer has agreed to be contacted about this site visit.</label>
    <button class="button button-dark full" type="submit">Create site visit request</button>
  </form>
  <?php else: ?><p class="empty-state">There are no published projects available for site visit requests.</p><?php endif; ?>
</section>
<?php adminPageEnd(); ?>
