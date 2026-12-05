<?php

namespace App\Manager;

use App\Entity\{OperatingEntry, Order, Store, WarehouseStockBatch};
use Doctrine\ORM\EntityManagerInterface;

final class OperatingEntryManager
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    public function record(Store $store, array $data): bool
    {
        $work = in_array($data['kind'], ['hourly','own'], true);
        $sale = $data['sale'] === null ? null : $this->em->find(Order::class,$data['sale']);
        $batch = $data['batch'] === null ? null : $this->em->find(WarehouseStockBatch::class,$data['batch']);
        $validWork = $data['amount'] === null && ($data['plannedMinutes'] !== null || $data['actualMinutes'] !== null)
            && (($data['kind'] === 'hourly') === ($data['hourlyRate'] !== null))
            && ($data['paidOn'] === null || ($data['actualMinutes'] !== null && $data['kind'] === 'hourly'));
        $validExpense = $data['amount'] !== null && $data['hourlyRate'] === null && $data['plannedMinutes'] === null && $data['actualMinutes'] === null;
        if (($work ? $validWork : $validExpense) && ($data['sale'] === null || $sale?->getStore() === $store)
            && ($data['batch'] === null || $batch?->getWarehouseStock()?->getWarehouse()?->getStore() === $store)) {
            $entry = new OperatingEntry();
            $entry->store = $store;
            $entry->sale = $sale;
            $entry->batch = $batch;
            foreach (['category','accruedOn','kind','paidOn','plannedMinutes','actualMinutes','amount','hourlyRate'] as $field) {
                $entry->$field = $data[$field];
            }
            $this->em->persist($entry);
            $this->em->flush();
            return true;
        }

        return false;
    }

    public function complete(Store $store, int $id, int $version, ?\DateTimeImmutable $paidOn, ?int $minutes): bool
    {
        $query = $this->em->createQueryBuilder()->update(OperatingEntry::class, 'entry')
            ->set('entry.version', 'entry.version + 1')
            ->where('entry.id = :id AND entry.store = :store AND entry.version = :version')->setParameter('version', $version)
            ->setParameter('id', $id)->setParameter('store', $store);
        if ($minutes !== null) {
            $query->set('entry.actualMinutes', ':minutes')->setParameter('minutes', $minutes)
                ->andWhere("entry.kind IN ('hourly','own') AND entry.actualMinutes IS NULL");
        }
        if ($paidOn !== null) {
            $query->set('entry.paidOn', ':paid')->setParameter('paid', $paidOn, 'date_immutable')
                ->andWhere("entry.kind <> 'own' AND entry.paidOn IS NULL");
            if ($minutes === null) {
                $query->andWhere('entry.amount IS NOT NULL OR entry.actualMinutes IS NOT NULL');
            }
        }
        return ($minutes !== null || $paidOn !== null) && $query->getQuery()->execute() === 1;
    }
}
