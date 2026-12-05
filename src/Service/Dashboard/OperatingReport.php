<?php

namespace App\Service\Dashboard;

use App\Entity\Store;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

final class OperatingReport
{
    public function __construct(private readonly Connection $connection) {}

    public function period(Store $store, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $params = ['store' => $store->getId(), 'start' => $from->format('Y-m-d'), 'end' => $until->format('Y-m-d')];
        $sales = $this->connection->fetchAssociative("SELECT
            COALESCE(SUM(-m.quantity_change * COALESCE(
                CASE WHEN COALESCE(original.type,d.type)='sale_shipment' THEN l.total_price_base / NULLIF(l.quantity,0) END,
                oe.total_price_base / NULLIF(oe.quantity,0))),0) AS revenue,
            COUNT(*) FILTER (WHERE (oe.quantity IS NULL OR oe.quantity = 0 OR oe.total_price_base IS NULL)
                AND (COALESCE(original.type,d.type)<>'sale_shipment' OR l.total_price_base IS NULL OR l.quantity=0)) AS missing,
            COALESCE(SUM(-m.quantity_change * m.unit_cost),0) AS cost
            FROM stock_movement m JOIN inventory_document_line l ON l.id=m.inventory_document_line_id
            JOIN inventory_document d ON d.id=l.inventory_document_id
            LEFT JOIN inventory_document original ON original.id=d.reversed_document_id
            LEFT JOIN order_entry oe ON oe.id=l.order_entry_id
            WHERE d.store_id=:store AND m.created_at>=:start AND m.created_at<:end
            AND COALESCE(original.type,d.type) IN ('sale_shipment','customer_return')", $params);
        $entries = $this->connection->fetchAllAssociative('SELECT * FROM operating_entry WHERE store_id=:store
            AND accrued_on>=:start AND accrued_on<:end ORDER BY accrued_on,id', $params);
        $cash = $this->connection->fetchOne("SELECT COALESCE(SUM(CASE direction WHEN 'incoming' THEN amount_base ELSE -amount_base END),0)
            FROM payment WHERE store_id=:store AND paid_at>=:start AND paid_at<:end", $params);
        $paid = $this->connection->fetchOne('SELECT COALESCE(SUM(COALESCE(amount, ROUND(actual_minutes * hourly_rate / 60, 2))),0)
            FROM operating_entry WHERE store_id=:store AND paid_on>=:start AND paid_on<:end', $params);
        $stock = $this->connection->fetchOne('SELECT COALESCE(SUM(m.quantity_change*m.unit_cost),0)
            FROM stock_movement m JOIN inventory_document_line l ON l.id=m.inventory_document_line_id
            JOIN inventory_document d ON d.id=l.inventory_document_id WHERE d.store_id=:store AND m.created_at<:end',
            ['store' => $params['store'], 'end' => $params['end']]);
        $gross = $sales['missing'] == 0 ? $sales['revenue'] - $sales['cost'] : null;
        $expense = 0;
        $plannedMinutes = $actualMinutes = 0;
        $completePlan = true;
        $hasExpense = $hasTime = false;
        $completeTime = true;
        foreach ($entries as $entry) {
            if ($entry['amount'] !== null) {
                $hasExpense = true;
                $expense += $entry['amount'];
            } else {
                $hasTime = true;
                $completePlan = $completePlan && $entry['planned_minutes'] !== null;
                $plannedMinutes += $entry['planned_minutes'] ?? 0;
                $actualMinutes += $entry['actual_minutes'] ?? 0;
                $completeTime = $completeTime && $entry['actual_minutes'] !== null;
                $expense += round(($entry['actual_minutes'] ?? 0) * ($entry['hourly_rate'] ?? 0) / 60, 2);
            }
        }
        return ['entries' => $entries, 'Realized revenue' => $gross === null ? null : $sales['revenue'],
            'Cost of goods sold' => $sales['cost'], 'Gross profit' => $gross,
            'Planned active minutes' => $hasTime && $completePlan ? $plannedMinutes : null,
            'Actual active minutes' => $hasTime && $completeTime ? $actualMinutes : null,
            'Operating profit' => $gross !== null && $hasExpense && $hasTime && $completeTime ? $gross - $expense : null,
            'Net cash flow' => $cash - $paid, 'Closing inventory' => $stock];
    }

    public function plan(array $input): array
    {
        $margin = isset($input['price'], $input['cost'], $input['variable']) ?
            round($input['price'] - $input['cost'] - $input['variable'], 2) : null;
        $units = $margin > 0 && isset($input['fixed']) ? (int) ceil(round($input['fixed'] * 100) / round($margin * 100)) : null;
        $minutes = isset($input['produced'], $input['sold'], $input['productionMinutes'], $input['saleMinutes'], $input['fixedMinutes'])
            ? $input['produced'] * $input['productionMinutes'] + $input['sold'] * $input['saleMinutes'] + $input['fixedMinutes'] : null;
        $thresholdMinutes = $units !== null && isset($input['productionMinutes'], $input['saleMinutes'], $input['fixedMinutes'])
            ? $units * ($input['productionMinutes'] + $input['saleMinutes']) + $input['fixedMinutes'] : null;
        return ['Unit margin' => $margin, 'Break-even units' => $units, 'Break-even hours' => $thresholdMinutes,
            'Planned active hours' => $minutes];
    }
}
