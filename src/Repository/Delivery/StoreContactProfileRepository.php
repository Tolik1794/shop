<?php
namespace App\Repository\Delivery;
use App\Entity\Delivery\StoreContactProfile;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
class StoreContactProfileRepository extends ServiceEntityRepository { public function __construct(ManagerRegistry $registry) { parent::__construct($registry, StoreContactProfile::class); } }
