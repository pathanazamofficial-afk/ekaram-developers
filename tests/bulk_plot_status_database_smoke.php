<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/Services/BulkPlotStatusService.php';

$pdo = Database::connection();
foreach ([
    'CREATE TEMPORARY TABLE projects (id INT PRIMARY KEY, slug VARCHAR(50)) ENGINE=InnoDB',
    'CREATE TEMPORARY TABLE plots (id INT PRIMARY KEY, project_id INT, plot_number VARCHAR(50), status VARCHAR(30)) ENGINE=InnoDB',
    'CREATE TEMPORARY TABLE bookings (id INT PRIMARY KEY, plot_id INT, status VARCHAR(30)) ENGINE=InnoDB',
    'CREATE TEMPORARY TABLE plot_status_history (plot_id INT, old_status VARCHAR(30), new_status VARCHAR(30), changed_by INT) ENGINE=InnoDB',
    'CREATE TEMPORARY TABLE audit_logs (actor_user_id INT, action VARCHAR(100), entity_type VARCHAR(80), entity_id INT, before_data TEXT, after_data TEXT) ENGINE=InnoDB',
] as $sql) {
    $pdo->exec($sql);
}
$pdo->exec("INSERT INTO projects VALUES (1, 'quantum-city')");
$pdo->exec("INSERT INTO plots VALUES (1, 1, '1', 'available'), (2, 1, '2', 'booked'), (3, 1, '3', 'reserved')");
$pdo->exec("INSERT INTO bookings VALUES (1, 2, 'confirmed'), (2, 3, 'reserved')");
try {
    BulkPlotStatusService::apply($pdo, 1, [1 => 'blocked', 2 => 'available']);
    throw new RuntimeException('An active booking did not prevent a bulk change.');
} catch (DomainException $expected) {
    $status = $pdo->query('SELECT status FROM plots WHERE id = 1')->fetchColumn();
    if ($status !== 'available' || (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn() !== 0) {
        throw new RuntimeException('A conflict did not roll back earlier changes.');
    }
}
if (BulkPlotStatusService::apply($pdo, 1, [1 => 'blocked']) !== 1
    || $pdo->query('SELECT status FROM plots WHERE id = 1')->fetchColumn() !== 'blocked'
    || (int) $pdo->query('SELECT COUNT(*) FROM plot_status_history')->fetchColumn() !== 1
    || (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn() !== 1
) {
    throw new RuntimeException('Bulk status update did not persist its audit records.');
}
echo "Bulk status transaction checks passed with isolated temporary tables.\n";
