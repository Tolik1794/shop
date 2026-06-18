<?php

namespace App\Twig;

use App\Entity\ProductImage;
use App\Service\FileUploader;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Exposes the web-relative path of a stored product image so templates can pipe it through
 * LiipImagine's `imagine_filter`, reusing the FileUploader directory configuration.
 */
class CatalogImageExtension extends AbstractExtension
{
	public function __construct(private readonly FileUploader $fileUploader)
	{
	}

	public function getFunctions(): array
	{
		return [
			new TwigFunction('product_image_path', [$this, 'productImagePath']),
		];
	}

	public function productImagePath(string $fileName): string
	{
		return $this->fileUploader->getAppImagePath($fileName, ProductImage::IMAGE_FOLDER);
	}
}
