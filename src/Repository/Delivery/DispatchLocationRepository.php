<?php
namespace App\Repository\Delivery;
use App\Entity\Delivery\DispatchLocation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
class DispatchLocationRepository extends ServiceEntityRepository { public function __construct(ManagerRegistry $registry) { parent::__construct($registry, DispatchLocation::class); } }
