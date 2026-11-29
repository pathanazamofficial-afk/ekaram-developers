<?php
declare(strict_types=1);

final class BookingService
{
    public static function reserve(PDO $pdo, int $agentId, int $leadId, int $plotId): array
    {
        $visibleIds = Auth::visibleUserIds($agentId);
        if (!$visibleIds) {
            throw new DomainException('Employee reporting scope is not configured');
        }

        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $placeholders = implode(',', array_fill(0, count($visibleIds), '?'));
            $leadStatement = $pdo->prepare(
                "SELECT id, customer_id, project_id,
                        COALESCE(lead_owner_id, assigned_to, ?) AS resolved_owner_id,
                        lead_owner_id, ownership_locked_at
                 FROM leads WHERE id = ? AND assigned_to IN ($placeholders) FOR UPDATE"
            );
            $leadStatement->execute(array_merge([$agentId, $leadId], $visibleIds));
            $lead = $leadStatement->fetch();
            if ($lead === false || $lead['project_id'] === null || $lead['resolved_owner_id'] === null) {
                throw new DomainException('Select a lead assigned to your reporting team');
            }
            $leadOwnerId = (int) $lead['resolved_owner_id'];
            if ($lead['lead_owner_id'] === null) {
                $pdo->prepare(
                    'UPDATE leads SET lead_owner_id = :owner_id, ownership_locked_at = UTC_TIMESTAMP() WHERE id = :id'
                )->execute(['owner_id' => $leadOwnerId, 'id' => $leadId]);
                $pdo->prepare(
                    'INSERT INTO lead_ownership_history (lead_id, old_owner_id, new_owner_id, changed_by, reason)
                     VALUES (:lead_id, NULL, :owner_id, :actor, :reason)'
                )->execute([
                    'lead_id' => $leadId,
                    'owner_id' => $leadOwnerId,
                    'actor' => $agentId,
                    'reason' => 'Lead owner locked when booking was requested',
                ]);
            }

            $reservation = self::createReservation(
                $pdo,
                $agentId,
                $leadId,
                (int) $lead['customer_id'],
                (int) $lead['project_id'],
                $leadOwnerId,
                $plotId,
                $agentId
            );
            if ($ownsTransaction) {
                $pdo->commit();
            }

            return $reservation;
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function reserveForAdmin(PDO $pdo, int $adminId, int $leadId, int $plotId): array
    {
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $leadStatement = $pdo->prepare(
                "SELECT id, customer_id, project_id, lead_owner_id
                 FROM leads WHERE id = :lead_id AND created_by = :admin_id AND source = 'admin' FOR UPDATE"
            );
            $leadStatement->execute(['lead_id' => $leadId, 'admin_id' => $adminId]);
            $lead = $leadStatement->fetch();
            if ($lead === false || $lead['project_id'] === null) {
                throw new DomainException('The admin booking lead could not be found');
            }

            $reservation = self::createReservation(
                $pdo,
                $adminId,
                $leadId,
                (int) $lead['customer_id'],
                (int) $lead['project_id'],
                $lead['lead_owner_id'] === null ? null : (int) $lead['lead_owner_id'],
                $plotId,
                null
            );
            if ($ownsTransaction) {
                $pdo->commit();
            }

            return $reservation;
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    private static function createReservation(
        PDO $pdo,
        int $actorId,
        int $leadId,
        int $customerId,
        int $projectId,
        ?int $leadOwnerId,
        int $plotId,
        ?int $agentId
    ): array {
        $plotStatement = $pdo->prepare(
            'SELECT pl.id, pl.project_id, pl.status, pl.total_price, pl.area_sqyd, p.price_per_sqyd,
                    COALESCE(pl.total_price, ROUND(pl.area_sqyd * p.price_per_sqyd, 2)) AS booking_price
             FROM plots pl JOIN projects p ON p.id = pl.project_id
             WHERE pl.id = :id FOR UPDATE'
        );
        $plotStatement->execute(['id' => $plotId]);
        $plot = $plotStatement->fetch();
        if ($plot === false || (int) $plot['project_id'] !== $projectId) {
            throw new DomainException('The selected plot is not part of this lead project');
        }
        if ($plot['status'] !== 'available') {
            throw new DomainException('The plot is no longer available');
        }
        if ($plot['booking_price'] === null || (float) $plot['booking_price'] <= 0) {
            throw new DomainException('Set a valid plot price before booking it');
        }

        $activeBooking = $pdo->prepare(
            "SELECT id FROM bookings
             WHERE plot_id = :plot_id AND status IN ('reserved','pending_approval','confirmed')
             LIMIT 1 FOR UPDATE"
        );
        $activeBooking->execute(['plot_id' => $plotId]);
        if ($activeBooking->fetchColumn() !== false) {
            throw new DomainException('The plot already has an active booking or request');
        }

        $reference = 'EKA-' . strtoupper(bin2hex(random_bytes(6)));
        $bookingStatus = $agentId === null ? 'confirmed' : 'pending_approval';
        $insert = $pdo->prepare(
            "INSERT INTO bookings
             (booking_reference, plot_id, customer_id, lead_id, agent_id, lead_owner_id, status, reserved_at,
              reservation_expires_at, confirmed_by, confirmed_at, total_price)
             VALUES (:reference, :plot_id, :customer_id, :lead_id, :agent_id, :lead_owner_id, :status, UTC_TIMESTAMP(),
                     NULL, :confirmed_by, :confirmed_at, :total_price)"
        );
        $insert->execute([
            'reference' => $reference,
            'plot_id' => $plotId,
            'customer_id' => $customerId,
            'lead_id' => $leadId,
            'agent_id' => $agentId,
            'lead_owner_id' => $leadOwnerId,
            'status' => $bookingStatus,
            'confirmed_by' => $agentId === null ? $actorId : null,
            'confirmed_at' => $agentId === null ? gmdate('Y-m-d H:i:s') : null,
            'total_price' => $plot['booking_price'],
        ]);
        $bookingId = (int) $pdo->lastInsertId();
        if ($agentId === null) {
            $plotUpdate = $pdo->prepare("UPDATE plots SET status = 'booked' WHERE id = :id AND status = 'available'");
            $plotUpdate->execute(['id' => $plotId]);
            if ($plotUpdate->rowCount() !== 1) {
                throw new DomainException('The plot was booked by another request');
            }
            $pdo->prepare(
                "INSERT INTO plot_status_history (plot_id, old_status, new_status, changed_by)
                 VALUES (:plot_id, 'available', 'booked', :actor)"
            )->execute(['plot_id' => $plotId, 'actor' => $actorId]);
        }

        $pdo->prepare(
            "INSERT INTO booking_status_history (booking_id, old_status, new_status, changed_by)
             VALUES (:booking_id, NULL, :status, :actor)"
        )->execute(['booking_id' => $bookingId, 'status' => $bookingStatus, 'actor' => $actorId]);
        $pdo->prepare(
            'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, after_data)
             VALUES (:actor, :action, \'booking\', :entity_id, :after_data)'
        )->execute([
            'actor' => $actorId,
            'action' => $agentId === null ? 'admin_booking_created' : 'booking_request_created',
            'entity_id' => $bookingId,
            'after_data' => json_encode([
                'plot_id' => $plotId,
                'source' => $agentId === null ? 'admin' : 'marketing_associate',
            ], JSON_THROW_ON_ERROR),
        ]);

        return [
            'id' => $bookingId,
            'reference' => $reference,
        ];
    }
}
