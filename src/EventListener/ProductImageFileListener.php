<?php

namespace App\EventListener;

use App\Entity\ProductImage;
use App\Service\FileUploader;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Removes the stored image file from disk after a ProductImage row is deleted, so deleting
 * an image (directly or via orphanRemoval) does not leave orphaned files behind.
 */
#[AsEntityListener(event: Events::postRemove, entity: ProductImage::class)]
final class ProductImageFileListener
{
	public function __construct(
		private readonly FileUploader $fileUploader,
		private readonly Filesystem $filesystem,
	) {
	}

	public function postRemove(ProductImage $image): void
	{
		$fileName = $image->getFileName();
		if ($fileName === null || $fileName === '') {
			return;
		}

		$this->filesystem->remove($this->fileUploader->getImagePath($fileName, ProductImage::IMAGE_FOLDER));
	}
}
