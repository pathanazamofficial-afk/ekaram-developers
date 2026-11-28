<?php
declare(strict_types=1);

final class BulkPlotStatusService
{
    public static function parse(array $inputs): array
    {
        $changes = [];
        foreach (['available', 'booked', 'recent_agreement', 'sold', 'blocked'] as $status) {
            $raw = $inputs[$status] ?? '';
            if (!is_string($raw) || strlen($raw) > 4000) {
                throw new InvalidArgumentException('Invalid plot number list.');
            }
            if (trim($raw) === '') {
                continue;
            }
            $parts = preg_split('/[,\r\n]+/', trim($raw));
            foreach ($parts as $part) {
                $part = trim($part);
                if (!preg_match('/^([1-9]\d{0,2})(?:\s*-\s*([1-9]\d{0,2}))?$/D', $part, $match)) {
                    throw new InvalidArgumentException('Use plot numbers or ranges separated by commas or new lines.');
                }
                $first = (int) $match[1];
                $last = isset($match[2]) ? (int) $match[2] : $first;
                if ($last < $first || $last > 235) {
                    throw new InvalidArgumentException('Plot numbers must be between 1 and 235 and ranges must be ascending.');
                }
                for ($number = $first; $number <= $last; $number++) {
                    if (isset($changes[$number])) {
                        throw new InvalidArgumentException('Plot ' . $number . ' appears more than once.');
                    }
                    $changes[$number] = $status;
                }
            }
        }
        if ($changes === []) {
            throw new InvalidArgumentException('Enter at least one plot number.');
        }
        ksort($changes, SORT_NUMERIC);
        return $changes;
    }

    public static function apply(PDO $pdo, int $actorId, array $changes): int
    {
        $pdo->beginTransaction();
        try {
            $project = $pdo->prepare("SELECT id FROM projects WHERE slug = 'quantum-city' FOR UPDATE");
            $project->execute();
            $projectId = $project->fetchColumn();
            if ($projectId === false) {
                throw new DomainException('Quantum City project not found.');
            }
            $find = $pdo->prepare('SELECT id, plot_number, status FROM plots WHERE project_id = :project AND plot_number = :number FOR UPDATE');
            $bookings = $pdo->prepare("SELECT id FROM bookings WHERE plot_id = :plot AND status IN ('reserved','pending_approval','confirmed') LIMIT 1 FOR UPDATE");
            $update = $pdo->prepare('UPDATE plots SET status = :status WHERE id = :id');
            $history = $pdo->prepare('INSERT INTO plot_status_history (plot_id, old_status, new_status, changed_by) VALUES (:id, :old, :new, :actor)');
            $audit = $pdo->prepare("INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, before_data, after_data) VALUES (:actor, 'bulk_plot_status_updated', 'plot', :id, :before_data, :after_data)");
            $updated = 0;
            foreach ($changes as $number => $status) {
                $find->execute(['project' => $projectId, 'number' => (string) $number]);
                $plot = $find->fetch();
                if ($plot === false) {
                    throw new DomainException('Plot ' . $number . ' was not found. No changes were saved.');
                }
                if ($plot['status'] === $status) {
                    continue;
                }
                $bookings->execute(['plot' => $plot['id']]);
                if ($plot['status'] === 'reserved' || $bookings->fetchColumn() !== false) {
                    throw new DomainException('Plot ' . $number . ' has an active booking or reservation. Use its booking workflow; no changes were saved.');
                }
                $update->execute(['status' => $status, 'id' => $plot['id']]);
                $history->execute(['id' => $plot['id'], 'old' => $plot['status'], 'new' => $status, 'actor' => $actorId]);
                $audit->execute([
                    'actor' => $actorId, 'id' => $plot['id'],
                    'before_data' => json_encode(['status' => $plot['status']], JSON_THROW_ON_ERROR),
                    'after_data' => json_encode(['status' => $status], JSON_THROW_ON_ERROR),
                ]);
                $updated++;
            }
            $pdo->commit();
            return $updated;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}
