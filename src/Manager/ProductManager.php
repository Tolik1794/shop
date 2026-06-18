<?php

namespace App\Manager;

use App\Entity\Product;
use App\Entity\ProductImage;
use App\Repository\ProductRepository;
use App\Service\Catalog\CatalogSlugGenerator;
use App\Service\Catalog\PublicIdGenerator;
use App\Service\FileUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class ProductManager extends AbstractManager
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly PublicIdGenerator $publicIdGenerator,
		private readonly CatalogSlugGenerator $slugGenerator,
		private readonly FileUploader $fileUploader,
	)
	{
	}

	public function getRepository(): ProductRepository
	{
		return $this->entityManager->getRepository(Product::class);
	}

	public function getEntityManager(): EntityManagerInterface
	{
		return $this->entityManager;
	}

	public function save(object $entity): void
	{
		if ($entity instanceof Product) {
			$this->prepareCatalogFields($entity);
		}

		parent::save($entity);
	}

	/**
	 * Uploads new image files for a product, appending them after the existing images.
	 * Files are moved to disk and the filename is stored; ProductImage rows are persisted
	 * with the product on the next save.
	 *
	 * @param UploadedFile[] $files
	 */
	public function addUploadedImages(Product $product, array $files): void
	{
		$nextSortOrder = 0;
		foreach ($product->getImages() as $existing) {
			$nextSortOrder = max($nextSortOrder, $existing->getSortOrder() + 1);
		}

		foreach ($files as $file) {
			if (!$file instanceof UploadedFile) {
				continue;
			}

			$uploaded = $this->fileUploader->upload(
				$file,
				$this->fileUploader->getImageDirectory(ProductImage::IMAGE_FOLDER),
			);

			$image = (new ProductImage())
				->setPublicId($this->publicIdGenerator->generate())
				->setFileName($uploaded->getFilename())
				->setSortOrder($nextSortOrder++);

			$product->addImage($image);
		}
	}

	private function prepareCatalogFields(Product $product): void
	{
		if (!$product->getPublicId()) {
			$product->setPublicId($this->publicIdGenerator->generate());
		}

		if ($product->getStore() !== null) {
			$source = $product->getSlug() ?: (string) $product->getName();
			$product->setSlug($this->slugGenerator->generate(
				$source,
				$product->getStore(),
				Product::class,
				$product->getId(),
			));
		}

		foreach ($product->getImages() as $image) {
			if (!$image->getPublicId()) {
				$image->setPublicId($this->publicIdGenerator->generate());
			}
		}

		$product->bumpRevision();
	}
}
