<?php

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Index(name: 'operating_entry_store_date', columns: ['store_id', 'accrued_on'])]
#[ORM\Index(name: 'operating_entry_store', columns: ['store_id'])]
#[ORM\Index(name: 'operating_entry_sale', columns: ['sale_id'])]
#[ORM\Index(name: 'operating_entry_batch', columns: ['batch_id'])]
class OperatingEntry
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\Version, ORM\Column(type: 'integer')]
    public int $version = 1;

    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
    public Store $store;

    #[ORM\Column(length: 80)]
    public string $category;

    #[ORM\Column(type: 'date_immutable')]
    public DateTimeImmutable $accruedOn;

    #[ORM\Column(length: 12)]
    public string $kind;

    #[ORM\Column(type: 'decimal', precision: 14, scale: 2, nullable: true)]
    public ?string $amount = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    public ?DateTimeImmutable $paidOn = null;

    #[ORM\Column(nullable: true)]
    public ?int $plannedMinutes = null;

    #[ORM\Column(nullable: true)]
    public ?int $actualMinutes = null;

    #[ORM\Column(type: 'decimal', precision: 14, scale: 2, nullable: true)]
    public ?string $hourlyRate = null;

    #[ORM\ManyToOne]
    public ?Order $sale = null;

    #[ORM\ManyToOne]
    public ?WarehouseStockBatch $batch = null;
}
