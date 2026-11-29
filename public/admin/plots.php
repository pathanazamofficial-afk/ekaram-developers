<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$projects = $pdo->query('SELECT id, name FROM projects ORDER BY name')->fetchAll();
$search = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($search) > 80) {
    $search = mb_substr($search, 0, 80);
}
$projectId = filter_var($_GET['project_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$validStatuses = array_keys(PlotStatus::LABELS);
if (!in_array($statusFilter, $validStatuses, true)) {
    $statusFilter = '';
}
$conditions = [];
$params = [];
if ($search !== '') {
    $conditions[] = 'pl.plot_number LIKE :plot_search';
    $params['plot_search'] = '%' . $search . '%';
}
if ($projectId !== false && $projectId !== null) {
    $conditions[] = 'pl.project_id = :project_id';
    $params['project_id'] = (int) $projectId;
} else {
    $projectId = null;
}
if ($statusFilter !== '') {
    $conditions[] = 'pl.status = :status';
    $params['status'] = $statusFilter;
}
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
$returnQuery = array_filter([
    'q' => $search,
    'project_id' => $projectId,
    'status' => $statusFilter,
], static fn(mixed $value): bool => $value !== null && $value !== '');
$returnUrl = '/admin/plots.php' . ($returnQuery ? '?' . http_build_query($returnQuery) : '');
$count = $pdo->prepare("SELECT COUNT(*) FROM plots pl $where");
$count->execute($params);
$total = (int) $count->fetchColumn();
$statement = $pdo->prepare(
    "SELECT pl.id, pl.project_id, pl.plot_number, pl.dimensions, pl.area_sqyd, pl.status,
            (SELECT c.full_name FROM bookings b JOIN customers c ON c.id = b.customer_id
             WHERE b.plot_id = pl.id AND b.status NOT IN ('cancelled', 'expired')
             ORDER BY b.id DESC LIMIT 1) AS customer_name,
            p.name AS project_name, p.status AS project_status
     FROM plots pl JOIN projects p ON p.id = pl.project_id $where
     ORDER BY p.name, CAST(pl.plot_number AS UNSIGNED), pl.plot_number"
);
$statement->execute($params);
$plots = $statement->fetchAll();
?>
<?php adminPageStart($admin, 'Plot List', 'plots', [['label' => 'Layout Management'], ['label' => 'Plot List']]); ?>
<section class="admin-section">
  <?php if ($projects): ?>
  <h2>Add a plot</h2>
  <form class="admin-form admin-grid" data-admin-form action="/api/admin/plots.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <input type="hidden" name="action" value="create">
    <label>Project<select name="project_id" required><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>"><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
    <label>Plot number<input name="plot_number" required maxlength="50"></label>
    <label>Dimensions<input name="dimensions" required maxlength="100" placeholder="30 x 50 ft"></label>
    <label>Area (sq. yd.)<input name="area_sqyd" type="number" min="0" step="0.01"></label>
    <label>Facing<select name="facing_direction"><option value="">Not specified</option><?php foreach (PlotFacing::DIRECTIONS as $direction): ?><option value="<?= Security::escape($direction) ?>"><?= Security::escape($direction) ?></option><?php endforeach; ?></select></label>
    <label>Length (ft)<input name="length_ft" type="number" min="0" step="0.01"></label>
    <label>Width (ft)<input name="width_ft" type="number" min="0" step="0.01"></label>
    <label>Status<select name="status"><option value="available">Available</option><option value="blocked">Blocked</option></select></label>
    <button class="button button-dark full" type="submit">Add plot</button>
  </form>
  <?php endif; ?>
</section>
<section class="admin-section">
  <h2>Inventory (<?= $total ?> plots)</h2>
  <form class="customer-search" method="get" action="/admin/plots.php">
    <label>Plot number<input name="q" value="<?= Security::escape($search) ?>" maxlength="80"></label>
    <label>Project<select name="project_id"><option value="">All projects</option><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>" <?= $projectId === (int) $project['id'] ? 'selected' : '' ?>><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
    <label>Status<select name="status"><option value="">All statuses</option><?php foreach (PlotStatus::LABELS as $code => $label): ?><option value="<?= Security::escape($code) ?>" <?= $statusFilter === $code ? 'selected' : '' ?>><?= Security::escape($label) ?></option><?php endforeach; ?></select></label>
    <button class="button button-dark" type="submit">Filter</button>
    <a class="button button-outline-dark" href="/admin/plots.php">Clear</a>
  </form>
  <p><a href="/admin/plot-availability.php">Open availability view</a></p>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Plot</th><th>Project</th><th>Dimensions</th><th>Area</th><th>Customer</th><th>Status</th><th>Actions</th></tr></thead><tbody>
  <?php foreach ($plots as $plot): ?>
    <tr><td><?= Security::escape($plot['plot_number']) ?></td><td><?= Security::escape($plot['project_name']) ?></td><td><?= Security::escape($plot['dimensions']) ?></td><td><?= $plot['area_sqyd'] === null ? '—' : Security::escape((string) $plot['area_sqyd']) . ' sq. yds.' ?></td><td><?= Security::escape((string) ($plot['customer_name'] ?? '—')) ?></td><td><span class="plot-status-indicator" data-plot-status-color="<?= Security::escape($plot['status']) ?>"><?= Security::escape(PlotStatus::LABELS[$plot['status']] ?? $plot['status']) ?></span></td><td><a href="/admin/plot.php?id=<?= (int) $plot['id'] ?>&amp;return=<?= rawurlencode($returnUrl) ?>">Open plot</a><?php if ($plot['status'] === 'available' && $plot['project_status'] === 'published'): ?> · <a href="/admin/booking-create.php?project_id=<?= (int) $plot['project_id'] ?>&amp;plot_id=<?= (int) $plot['id'] ?>">Book</a><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$plots): ?><tr><td colspan="7">No plots match these filters.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php adminPageEnd(); ?>
