<?php
declare(strict_types=1);

final class PlotMapService
{
    public static function load(
        PDO $pdo,
        ?int $projectId,
        bool $includeAdminDetails = false,
        bool $useSourcePlanCandidates = true,
        bool $publishedOnly = false
    ): array {
        $select = "
            SELECT pl.id, pl.project_id, pl.plot_number, pl.dimensions, pl.length_ft, pl.width_ft,
                   pl.area_sqyd, pl.facing_direction, pl.status, pl.map_x, pl.map_y, pl.map_geometry,
                   p.name AS project_name, p.price_per_sqyd,
                   COALESCE(pl.total_price, ROUND(pl.area_sqyd * p.price_per_sqyd, 2)) AS total_price,
                   EXISTS(
                       SELECT 1 FROM bookings agreement_booking
                       JOIN booking_milestones agreement_milestone
                         ON agreement_milestone.booking_id = agreement_booking.id
                        AND agreement_milestone.milestone = 'agreement'
                       WHERE agreement_booking.plot_id = pl.id
                         AND agreement_booking.status NOT IN ('cancelled', 'expired')
                   ) AS agreement_completed,
                   (SELECT DATE_FORMAT(MAX(v.preferred_start), '%Y-%m-%d %H:%i')
                    FROM site_visits v
                    WHERE v.plot_id = pl.id AND v.status IN ('requested', 'confirmed')
                      AND v.preferred_start >= UTC_TIMESTAMP()) AS site_visit";
        $joins = '';

        if ($includeAdminDetails) {
            $select .= ",
                   b.id AS booking_id, b.booking_reference, b.status AS booking_status, b.total_price AS booking_price,
                   COALESCE(c.id, visit_customer.id) AS customer_id,
                   COALESCE(c.full_name, visit_customer.full_name) AS customer_name,
                   COALESCE(c.phone, visit_customer.phone) AS customer_phone,
                   COALESCE(booking_agent.full_name, visit_agent.full_name) AS associate_name,
                   (SELECT DATE_FORMAT(m.completed_at, '%Y-%m-%d')
                    FROM booking_milestones m WHERE m.booking_id = b.id AND m.milestone = 'agreement' LIMIT 1) AS agreement_status,
                   (SELECT DATE_FORMAT(m.completed_at, '%Y-%m-%d')
                    FROM booking_milestones m WHERE m.booking_id = b.id AND m.milestone = 'registration' LIMIT 1) AS registration_status,
                   (SELECT SUM(pc.amount) FROM plot_collections pc
                    WHERE pc.booking_id = b.id AND pc.status = 'verified') AS paid_amount,
                   (SELECT CONCAT_WS(' · ', DATE_FORMAT(pc.received_at, '%Y-%m-%d'), pc.payment_method,
                                     pc.payment_reference, pc.status)
                    FROM plot_collections pc WHERE pc.booking_id = b.id
                    ORDER BY pc.received_at DESC, pc.id DESC LIMIT 1) AS latest_payment,
                   (SELECT pc.admin_remarks FROM plot_collections pc
                    WHERE pc.booking_id = b.id AND pc.admin_remarks IS NOT NULL AND pc.admin_remarks <> ''
                    ORDER BY pc.received_at DESC, pc.id DESC LIMIT 1) AS payment_remarks,
                   (SELECT h.note FROM plot_status_history h WHERE h.plot_id = pl.id
                    AND h.note IS NOT NULL AND h.note <> '' ORDER BY h.created_at DESC, h.id DESC LIMIT 1) AS plot_note,
                   (SELECT h.note FROM booking_status_history h WHERE h.booking_id = b.id
                    AND h.note IS NOT NULL AND h.note <> '' ORDER BY h.created_at DESC, h.id DESC LIMIT 1) AS booking_note,
                   scheduled_visit.notes AS site_visit_notes";
            $joins = "
                LEFT JOIN bookings b ON b.id = (
                    SELECT b2.id FROM bookings b2 WHERE b2.plot_id = pl.id
                    ORDER BY (b2.status IN ('cancelled', 'expired')) ASC, b2.created_at DESC, b2.id DESC LIMIT 1
                )
                LEFT JOIN customers c ON c.id = b.customer_id
                LEFT JOIN users booking_agent ON booking_agent.id = b.agent_id
                LEFT JOIN site_visits scheduled_visit ON scheduled_visit.id = (
                    SELECT v.id FROM site_visits v WHERE v.plot_id = pl.id
                    AND v.status IN ('requested', 'confirmed')
                    ORDER BY v.preferred_start DESC, v.id DESC LIMIT 1
                )
                LEFT JOIN customers visit_customer ON visit_customer.id = scheduled_visit.customer_id
                LEFT JOIN users visit_agent ON visit_agent.id = scheduled_visit.assigned_to";
        }

        $conditions = [];
        $parameters = [];
        if ($projectId !== null) {
            $conditions[] = 'pl.project_id = :project_id';
            $parameters['project_id'] = $projectId;
        }
        if ($publishedOnly) {
            $conditions[] = "p.status = 'published'";
        }
        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $statement = $pdo->prepare(
            $select . "
            FROM plots pl
            JOIN projects p ON p.id = pl.project_id
            $joins
            $where
            ORDER BY p.name, CAST(pl.plot_number AS UNSIGNED), pl.plot_number"
        );
        $statement->execute($parameters);

        return PlotMapLayout::assign($statement->fetchAll(), $useSourcePlanCandidates);
    }
}
