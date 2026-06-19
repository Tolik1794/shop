<?php

namespace App\Repository;

use App\Entity\Store;
use App\Entity\User\User;
use App\Security\PermissionChecker;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * @extends ServiceEntityRepository<Store>
 *
 * @method Store|null find($id, $lockMode = null, $lockVersion = null)
 * @method Store|null findOneBy(array $criteria, array $orderBy = null)
 * @method Store[]    findAll()
 * @method Store[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class StoreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly PermissionChecker $permissionChecker)
    {
        parent::__construct($registry, Store::class);
    }

    public function add(Store $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Store $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

	/**
	 * Raises the store's storefront prune watermark (never lowers it). Partial DQL update.
	 */
	public function bumpStorefrontPrunedSeq(int $storeId, int $seq): void
	{
		$this->createQueryBuilder('store')
			->update()
			->set('store.storefrontPrunedSeq', ':seq')
			->where('store.id = :id')
			->andWhere('store.storefrontPrunedSeq < :seq')
			->setParameter('seq', $seq)
			->setParameter('id', $storeId)
			->getQuery()
			->execute();
	}

	public function findAvailableStoresQB(User|UserInterface $user): QueryBuilder
	{
		$qb = $this->createQueryBuilder('store')
			->leftJoin('store.managers', 'managers');

		if ($this->permissionChecker->isGranted($user, 'store.view_all')) return $qb;

		if ($user->getManagerStores()->count() > 0) $manager = $user;
		else $manager = $user->getParent();

		$qb->where('managers = :manager')
			->setParameter('manager', $manager);

		return $qb;
	}
}
