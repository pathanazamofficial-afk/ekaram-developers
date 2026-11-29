<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$projects = $pdo->query('SELECT id, name FROM projects ORDER BY name')->fetchAll();
$projectId = filter_var($_GET['project_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$statusFilter = trim((string) ($_GET['status'] ?? 'available'));
if (!in_array($statusFilter, array_merge(['all'], array_keys(PlotStatus::LABELS)), true)) {
    $statusFilter = 'available';
}
$conditions = [];
$params = [];
if ($projectId !== false && $projectId !== null) {
    $conditions[] = 'pl.project_id = :project_id';
    $params['project_id'] = (int) $projectId;
} else {
    $projectId = null;
}
if ($statusFilter !== 'all') {
    $conditions[] = 'pl.status = :status';
    $params['status'] = $statusFilter;
}
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
$returnQuery = array_filter([
    'project_id' => $projectId,
    'status' => $statusFilter,
], static fn(mixed $value): bool => $value !== null && $value !== '');
$returnUrl = '/admin/plot-availability.php' . ($returnQuery ? '?' . http_build_query($returnQuery) : '');
$statement = $pdo->prepare(
    "SELECT pl.id, pl.plot_number, pl.status, pl.area_sqyd, pl.facing_direction,
            p.name AS project_name, p.price_per_sqyd,
            COALESCE(pl.total_price, ROUND(pl.area_sqyd * p.price_per_sqyd, 2)) AS total_price
     FROM plots pl JOIN projects p ON p.id = pl.project_id $where
     ORDER BY p.name, CAST(pl.plot_number AS UNSIGNED), pl.plot_number"
);
$statement->execute($params);
$plots = $statement->fetchAll();
?>
<?php adminPageStart($admin, 'Plot Availability', 'plot-availability', [['label' => 'Layout Management'], ['label' => 'Plot Availability']]); ?>
<section class="admin-section">
  <form class="customer-search" method="get" action="/admin/plot-availability.php">
    <label>Project<select name="project_id"><option value="">All projects</option><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>" <?= $projectId === (int) $project['id'] ? 'selected' : '' ?>><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
    <label>Inventory status<select name="status"><?php foreach (['all' => 'All statuses'] + PlotStatus::LABELS as $code => $label): ?><option value="<?= Security::escape($code) ?>" <?= $statusFilter === $code ? 'selected' : '' ?>><?= Security::escape($label) ?></option><?php endforeach; ?></select></label>
    <button class="button button-dark" type="submit">Filter</button>
    <a class="button button-outline-dark" href="/admin/plot-availability.php">Reset</a>
  </form>
  <p>Click a plot to open its dedicated details and status-management page.</p>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Project</th><th>Plot</th><th>Facing</th><th>Area</th><th>Total price</th><th>Availability</th><th>Details</th></tr></thead><tbody>
  <?php foreach ($plots as $plot): ?>
    <tr><td><?= Security::escape($plot['project_name']) ?></td><td><?= Security::escape($plot['plot_number']) ?></td><td><?= Security::escape((string) ($plot['facing_direction'] ?? 'Not specified')) ?></td><td><?= $plot['area_sqyd'] === null ? '—' : Security::escape((string) $plot['area_sqyd']) . ' sq. yds.' ?></td><td><?= $plot['total_price'] === null ? '—' : '₹' . Security::escape(Money::format((string) $plot['total_price'])) ?></td><td><span class="plot-status-indicator" data-plot-status-color="<?= Security::escape($plot['status']) ?>"><?= Security::escape(PlotStatus::LABELS[$plot['status']] ?? $plot['status']) ?></span></td><td><a href="/admin/plot.php?id=<?= (int) $plot['id'] ?>&amp;return=<?= rawurlencode($returnUrl) ?>">Details</a></td></tr>
  <?php endforeach; ?>
  <?php if (!$plots): ?><tr><td colspan="7">No plots match these filters.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php adminPageEnd(); ?>
