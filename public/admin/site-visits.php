<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$projects = $pdo->query('SELECT id, name FROM projects ORDER BY name')->fetchAll();
$employees = $pdo->query(
    "SELECT u.id, u.full_name FROM users u
     JOIN roles r ON r.id = u.role_id AND r.code = 'marketing_associate'
     JOIN marketing_associates ma ON ma.user_id = u.id AND ma.approval_status = 'approved'
     WHERE u.account_status = 'active' AND ma.designation_code IS NOT NULL
     ORDER BY u.full_name"
)->fetchAll();
$statuses = ['requested', 'confirmed', 'rejected', 'completed', 'cancelled', 'no_show'];
$status = trim((string) ($_GET['status'] ?? ''));
if (!in_array($status, $statuses, true)) {
    $status = '';
}
$projectId = filter_var($_GET['project_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$associateId = filter_var($_GET['associate_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$date = trim((string) ($_GET['date'] ?? ''));
$conditions = [];
$params = [];
if ($status !== '') {
    $conditions[] = 'v.status = :status';
    $params['status'] = $status;
}
if ($projectId !== false && $projectId !== null) {
    $conditions[] = 'v.project_id = :project_id';
    $params['project_id'] = (int) $projectId;
} else {
    $projectId = null;
}
if ($associateId !== false && $associateId !== null) {
    $conditions[] = 'v.assigned_to = :associate_id';
    $params['associate_id'] = (int) $associateId;
} else {
    $associateId = null;
}
if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
    $localDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone($app['timezone']));
    $dateErrors = DateTimeImmutable::getLastErrors();
    if ($localDate !== false && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))) {
        $conditions[] = 'v.preferred_start >= :date_start AND v.preferred_start < :date_end';
        $params['date_start'] = $localDate->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $params['date_end'] = $localDate->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    } else {
        $date = '';
    }
} else {
    $date = '';
}
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
$returnQuery = array_filter([
    'status' => $status,
    'project_id' => $projectId,
    'associate_id' => $associateId,
    'date' => $date,
], static fn(mixed $value): bool => $value !== null && $value !== '');
$returnUrl = '/admin/site-visits.php' . ($returnQuery ? '?' . http_build_query($returnQuery) : '');
$statement = $pdo->prepare(
    "SELECT v.id, v.preferred_start, v.status, v.assigned_to, v.vehicle_type,
            c.full_name, c.phone, p.name AS project_name, a.full_name AS associate_name,
            pl.plot_number
     FROM site_visits v JOIN customers c ON c.id = v.customer_id
     JOIN projects p ON p.id = v.project_id
     LEFT JOIN users a ON a.id = v.assigned_to
     LEFT JOIN plots pl ON pl.id = v.plot_id
     $where ORDER BY v.preferred_start DESC LIMIT 300"
);
$statement->execute($params);
$visits = $statement->fetchAll();
$localTimezone = new DateTimeZone($app['timezone']);
?>
<?php adminPageStart($admin, 'All Site Visit Requests', 'site-visits', [['label' => 'Site Visit Requests'], ['label' => 'All Requests']]); ?>
<section class="admin-section">
  <div class="admin-actions"><a class="button button-dark" href="/admin/site-visit-create.php">Create request</a><a class="button button-outline-dark" href="/admin/site-visits-calendar.php">Calendar view</a></div>
  <form class="customer-search" method="get" action="/admin/site-visits.php">
    <label>Status<select name="status"><option value="">All statuses</option><?php foreach ($statuses as $option): ?><option value="<?= Security::escape($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= Security::escape(ucwords(str_replace('_', ' ', $option))) ?></option><?php endforeach; ?></select></label>
    <label>Project<select name="project_id"><option value="">All projects</option><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>" <?= $projectId === (int) $project['id'] ? 'selected' : '' ?>><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
    <label>Assigned associate<select name="associate_id"><option value="">All associates</option><?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>" <?= $associateId === (int) $employee['id'] ? 'selected' : '' ?>><?= Security::escape($employee['full_name']) ?></option><?php endforeach; ?></select></label>
    <label>Visit date<input type="date" name="date" value="<?= Security::escape($date) ?>"></label>
    <button class="button button-dark" type="submit">Filter</button>
    <a class="button button-outline-dark" href="/admin/site-visits.php">Clear</a>
  </form>
  <p>Showing up to 300 most recent requests. Visit times are displayed in <?= Security::escape($app['timezone']) ?>.</p>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Request</th><th>Customer</th><th>Project / plot</th><th>Visit time</th><th>Associate</th><th>Status</th><th>Details</th></tr></thead><tbody>
  <?php foreach ($visits as $visit): ?>
    <tr><td>SV-<?= sprintf('%06d', (int) $visit['id']) ?></td><td><?= Security::escape($visit['full_name']) ?><br><?= Security::escape($visit['phone']) ?></td><td><?= Security::escape($visit['project_name'] . ($visit['plot_number'] ? ' / ' . $visit['plot_number'] : '')) ?></td><td><?= Security::escape((new DateTimeImmutable($visit['preferred_start'], new DateTimeZone('UTC')))->setTimezone($localTimezone)->format('d M Y, H:i')) ?></td><td><?= Security::escape((string) ($visit['associate_name'] ?? 'Unassigned')) ?></td><td><?= Security::escape(ucwords(str_replace('_', ' ', $visit['status']))) ?></td><td><a href="/admin/site-visit.php?id=<?= (int) $visit['id'] ?>&amp;return=<?= rawurlencode($returnUrl) ?>">Open request</a></td></tr>
  <?php endforeach; ?>
  <?php if (!$visits): ?><tr><td colspan="7">No site visit requests match these filters.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php adminPageEnd(); ?>
