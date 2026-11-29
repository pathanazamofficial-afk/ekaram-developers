<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$visitId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($visitId === false) {
    http_response_code(400);
    exit('A site visit ID is required.');
}
$statement = $pdo->prepare(
    'SELECT v.*, c.full_name, c.phone, c.email, c.address AS customer_address,
            p.name AS project_name, pl.plot_number, a.full_name AS associate_name,
            l.message AS lead_message, l.enquiry_type, l.source
     FROM site_visits v JOIN customers c ON c.id = v.customer_id
     JOIN projects p ON p.id = v.project_id
     LEFT JOIN plots pl ON pl.id = v.plot_id
     LEFT JOIN users a ON a.id = v.assigned_to
     LEFT JOIN leads l ON l.id = v.lead_id
     WHERE v.id = :id'
);
$statement->execute(['id' => $visitId]);
$visit = $statement->fetch();
if ($visit === false) {
    http_response_code(404);
    exit('Site visit request not found.');
}
$employees = $pdo->query(
    "SELECT u.id, u.full_name, designation.name AS designation_name
     FROM users u JOIN roles r ON r.id = u.role_id AND r.code = 'marketing_associate'
     JOIN marketing_associates ma ON ma.user_id = u.id AND ma.approval_status = 'approved'
     JOIN roles designation ON designation.code = ma.designation_code
     WHERE u.account_status = 'active' AND ma.designation_code IS NOT NULL
     ORDER BY designation.hierarchy_level, u.full_name"
)->fetchAll();
$requestDetails = [];
if (is_string($visit['notes']) && $visit['notes'] !== '') {
    $decoded = json_decode($visit['notes'], true);
    if (is_array($decoded)) {
        $requestDetails = $decoded;
    }
}
$localTimezone = new DateTimeZone($app['timezone']);
$localStart = (new DateTimeImmutable($visit['preferred_start'], new DateTimeZone('UTC')))->setTimezone($localTimezone);
$allowedVisitStatuses = [
    'requested' => ['requested', 'confirmed', 'rejected', 'cancelled'],
    'confirmed' => ['confirmed', 'completed', 'cancelled', 'no_show'],
    'rejected' => ['rejected'],
    'completed' => ['completed'],
    'cancelled' => ['cancelled'],
    'no_show' => ['no_show'],
][$visit['status']] ?? [$visit['status']];
$backUrl = (string) ($_GET['return'] ?? '/admin/site-visits.php');
$backScheme = parse_url($backUrl, PHP_URL_SCHEME);
$backHost = parse_url($backUrl, PHP_URL_HOST);
if (!in_array(parse_url($backUrl, PHP_URL_PATH), ['/admin/site-visits.php', '/admin/site-visits-calendar.php'], true)
    || $backScheme !== null || $backHost !== null
) {
    $backUrl = '/admin/site-visits.php';
}
?>
<?php adminPageStart($admin, 'Site Visit Request Details', 'site-visit-profile', [['label' => 'Site Visit Requests', 'href' => '/admin/site-visits.php'], ['label' => 'SV-' . sprintf('%06d', (int) $visitId)]], $backUrl); ?>
<section class="admin-section">
  <h2>SV-<?= sprintf('%06d', (int) $visitId) ?> · <?= Security::escape($visit['full_name']) ?></h2>
  <p><strong>Customer:</strong> <a href="/admin/customer.php?id=<?= (int) $visit['customer_id'] ?>"><?= Security::escape($visit['full_name']) ?></a> · <?= Security::escape($visit['phone']) ?> · <?= Security::escape((string) ($visit['email'] ?? '')) ?></p>
  <p><strong>Address:</strong> <?= Security::escape((string) ($visit['visit_address'] ?? $visit['customer_address'] ?? '')) ?></p>
  <p><strong>Project / plot:</strong> <?= Security::escape($visit['project_name'] . ($visit['plot_number'] ? ' / ' . $visit['plot_number'] : '')) ?></p>
  <p><strong>Lead:</strong> <?= Security::escape((string) ($visit['enquiry_type'] ?? 'site visit')) ?> · <?= Security::escape((string) ($visit['source'] ?? '')) ?> · <?= Security::escape((string) ($visit['lead_message'] ?? '')) ?></p>
  <?php if (isset($requestDetails['visitor_count'])): ?><p><strong>Visitors:</strong> <?= (int) $requestDetails['visitor_count'] ?></p><?php endif; ?>
  <?php if (!empty($requestDetails['reference_name']) || !empty($requestDetails['reference_contact'])): ?><p><strong>Reference:</strong> <?= Security::escape((string) ($requestDetails['reference_name'] ?? '')) ?><?= !empty($requestDetails['reference_contact']) ? ' · ' . Security::escape((string) $requestDetails['reference_contact']) : '' ?></p><?php endif; ?>
</section>
<section class="admin-section">
  <h2>Update request</h2>
  <form class="admin-form admin-grid" data-admin-form action="/api/admin/site-visits.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int) $visitId ?>">
    <label>Status<select name="status" required><?php foreach ($allowedVisitStatuses as $status): ?><option value="<?= Security::escape($status) ?>"><?= Security::escape(ucwords(str_replace('_', ' ', $status))) ?></option><?php endforeach; ?></select></label>
    <label>Assign associate<select name="assigned_to"><option value="">Unassigned</option><?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>" <?= (int) $visit['assigned_to'] === (int) $employee['id'] ? 'selected' : '' ?>><?= Security::escape($employee['full_name'] . ' · ' . $employee['designation_name']) ?></option><?php endforeach; ?></select></label>
    <label>Visit date and time (<?= Security::escape($app['timezone']) ?>)<input type="datetime-local" name="preferred_start" value="<?= Security::escape($localStart->format('Y-m-d\TH:i')) ?>" required></label>
    <label>Vehicle arrangement<select name="vehicle_type"><option value="">Not specified</option><option value="own" <?= $visit['vehicle_type'] === 'own' ? 'selected' : '' ?>>Associate's own</option><option value="company" <?= $visit['vehicle_type'] === 'company' ? 'selected' : '' ?>>Company vehicle</option></select></label>
    <label>Food preference<select name="preferred_food"><?php foreach (['unspecified' => 'Unspecified', 'veg' => 'Vegetarian', 'non_veg' => 'Non-vegetarian'] as $code => $label): ?><option value="<?= Security::escape($code) ?>" <?= $visit['preferred_food'] === $code ? 'selected' : '' ?>><?= Security::escape($label) ?></option><?php endforeach; ?></select></label>
    <label>Vehicle model<input name="vehicle_model" maxlength="100" value="<?= Security::escape((string) ($visit['vehicle_model'] ?? '')) ?>"></label>
    <label>Vehicle number<input name="vehicle_number" maxlength="30" value="<?= Security::escape((string) ($visit['vehicle_number'] ?? '')) ?>"></label>
    <label>Driver name<input name="driver_name" maxlength="150" value="<?= Security::escape((string) ($visit['driver_name'] ?? '')) ?>"></label>
    <label>Driver phone<input name="driver_phone" maxlength="25" value="<?= Security::escape((string) ($visit['driver_phone'] ?? '')) ?>"></label>
    <label>Pickup location<input name="pickup_location" maxlength="500" value="<?= Security::escape((string) ($visit['pickup_location'] ?? '')) ?>"></label>
    <label>Visit address<input name="visit_address" maxlength="500" value="<?= Security::escape((string) ($visit['visit_address'] ?? '')) ?>" disabled></label>
    <label class="full">Special instructions<textarea name="special_instructions" rows="3" maxlength="2000"><?= Security::escape((string) ($visit['special_instructions'] ?? '')) ?></textarea></label>
    <label class="full">Admin remarks (required for rejection)<textarea name="admin_remarks" rows="3" maxlength="1000"><?= Security::escape((string) ($visit['admin_remarks'] ?? '')) ?></textarea></label>
    <button class="button button-dark full" type="submit">Save request</button>
  </form>
</section>
<?php adminPageEnd(); ?>
