<?php

namespace App\Service\ProductFeed;

use App\Entity\Product;
use App\Entity\ProductImage;
use App\Entity\Store;
use App\Repository\CategoryRepository;
use App\Repository\ProductImageRepository;
use App\Repository\ProductParameterRepository;
use App\Repository\ProductPriceRepository;
use App\Repository\ProductRepository;
use App\Repository\WarehouseStockRepository;
use App\Service\FileUploader;
use DateTimeImmutable;
use XMLWriter;

/**
 * Renders the store's storefront-visible catalog as a YML (yml_catalog) product feed,
 * the format marketplaces such as Prom and Rozetka import by URL.
 *
 * Products are read in keyset batches with one query per related collection, so the
 * query count grows with the number of batches, not the number of products.
 */
final class ProductFeedGenerator
{
	private const BATCH_SIZE = 200;
	private const MAX_PICTURES = 10;

	public function __construct(
		private readonly CategoryRepository $categoryRepository,
		private readonly ProductRepository $productRepository,
		private readonly ProductPriceRepository $productPriceRepository,
		private readonly WarehouseStockRepository $warehouseStockRepository,
		private readonly ProductParameterRepository $productParameterRepository,
		private readonly ProductImageRepository $productImageRepository,
		private readonly FileUploader $fileUploader,
	) {
	}

	/**
	 * @param string $baseUrl scheme and host used to build absolute picture URLs, e.g. https://shop.example
	 */
	public function generate(Store $store, string $baseUrl, ?DateTimeImmutable $now = null): string
	{
		$now ??= new DateTimeImmutable();
		$baseUrl = rtrim($baseUrl, '/');
		$currency = $store->getBaseCurrency();
		$currencyCode = (string) $currency?->getCode();
		$priceDecimals = $currency?->getDecimalPlaces() ?? 2;

		$xml = new XMLWriter();
		$xml->openMemory();
		$xml->setIndent(true);
		$xml->startDocument('1.0', 'UTF-8');
		$xml->startElement('yml_catalog');
		$xml->writeAttribute('date', $now->format('Y-m-d H:i'));
		$xml->startElement('shop');
		$xml->writeElement('name', self::clean((string) $store->getName()));
		$xml->writeElement('company', self::clean((string) ($store->getLegalEntity()?->getName() ?? $store->getName())));

		$xml->startElement('currencies');
		$xml->startElement('currency');
		$xml->writeAttribute('id', $currencyCode);
		$xml->writeAttribute('rate', '1');
		$xml->endElement();
		$xml->endElement();

		$categoryIds = $this->writeCategories($xml, $store);

		$xml->startElement('offers');
		$afterId = 0;
		do {
			$products = $this->productRepository->findStorefrontBatch($store, $afterId, self::BATCH_SIZE);
			if ($products === []) {
				break;
			}

			$this->writeOffers($xml, $store, $products, $categoryIds, $baseUrl, $currencyCode, $priceDecimals);
			$afterId = (int) end($products)->getId();
		} while (count($products) === self::BATCH_SIZE);
		$xml->endElement();

		$xml->endElement();
		$xml->endElement();
		$xml->endDocument();

		return $xml->outputMemory();
	}

	/**
	 * @return array<int, true> ids of the exported categories
	 */
	private function writeCategories(XMLWriter $xml, Store $store): array
	{
		$categories = $this->categoryRepository->findAllStorefront($store);
		$ids = [];
		foreach ($categories as $category) {
			$ids[(int) $category->getId()] = true;
		}

		$xml->startElement('categories');
		foreach ($categories as $category) {
			$xml->startElement('category');
			$xml->writeAttribute('id', (string) $category->getId());
			$parentId = (int) $category->getParent()?->getId();
			if (isset($ids[$parentId])) {
				$xml->writeAttribute('parentId', (string) $parentId);
			}
			$xml->text(self::clean((string) $category->getName()));
			$xml->endElement();
		}
		$xml->endElement();

		return $ids;
	}

	/**
	 * @param Product[]         $products
	 * @param array<int, true>  $categoryIds
	 */
	private function writeOffers(
		XMLWriter $xml,
		Store $store,
		array $products,
		array $categoryIds,
		string $baseUrl,
		string $currencyCode,
		int $priceDecimals,
	): void {
		$ids = array_map(static fn (Product $product): int => (int) $product->getId(), $products);

		$prices = $this->productPriceRepository->findCurrentRegularBasePrices($ids);
		$available = $this->warehouseStockRepository->findAvailableQuantitiesByStore($store, $ids);
		$parameters = self::groupByProduct($this->productParameterRepository->findByProducts($ids));
		$images = self::groupByProduct($this->productImageRepository->findByProducts($ids));

		foreach ($products as $product) {
			$id = (int) $product->getId();
			$categoryId = (int) $product->getCategory()?->getId();
			$price = (float) ($prices[$id] ?? $product->getBaseSalePrice() ?? 0);

			// An offer without a price or pointing at a hidden category is rejected by marketplaces.
			if ($price <= 0 || !isset($categoryIds[$categoryId])) {
				continue;
			}

			$quantity = max(0, (int) floor((float) ($available[$id] ?? 0)));

			$xml->startElement('offer');
			$xml->writeAttribute('id', (string) $product->getPublicId());
			// Only physical stock counts as available: backorder and made-to-order items must not be promised.
			$xml->writeAttribute('available', $quantity > 0 ? 'true' : 'false');

			$xml->writeElement('name', self::clean((string) $product->getName()));
			$xml->writeElement('price', number_format($price, $priceDecimals, '.', ''));
			$xml->writeElement('currencyId', $currencyCode);
			$xml->writeElement('categoryId', (string) $categoryId);

			/** @var ProductImage $image */
			foreach (array_slice($images[$id] ?? [], 0, self::MAX_PICTURES) as $image) {
				$xml->writeElement(
					'picture',
					$baseUrl . $this->fileUploader->getAppImagePath((string) $image->getFileName(), ProductImage::IMAGE_FOLDER),
				);
			}

			if (($brand = trim((string) $product->getBrand())) !== '') {
				$xml->writeElement('vendor', self::clean($brand));
			}
			$xml->writeElement('vendorCode', self::clean((string) $product->getCode()));
			if (($barcode = trim((string) $product->getBarcode())) !== '') {
				$xml->writeElement('barcode', self::clean($barcode));
			}

			$description = trim((string) ($product->getDescription() ?? $product->getShortDescription()));
			if ($description !== '') {
				$xml->writeElement('description', self::clean($description));
			}

			// Both spellings are emitted because Rozetka reads stock_quantity and Prom reads quantity_in_stock.
			$xml->writeElement('stock_quantity', (string) $quantity);
			$xml->writeElement('quantity_in_stock', (string) $quantity);

			if ($product->getWeight() !== null) {
				$xml->writeElement('weight', (string) $product->getWeight());
			}
			if ($product->getLengthCm() !== null && $product->getWidthCm() !== null && $product->getHeightCm() !== null) {
				$xml->writeElement('dimensions', sprintf('%s/%s/%s', $product->getLengthCm(), $product->getWidthCm(), $product->getHeightCm()));
			}

			foreach ($parameters[$id] ?? [] as $parameter) {
				$name = trim((string) $parameter->getProductParameterName()?->getName());
				$value = trim((string) $parameter->getValue());
				if ($name === '' || $value === '') {
					continue;
				}

				$xml->startElement('param');
				$xml->writeAttribute('name', self::clean($name));
				$xml->text(self::clean($value));
				$xml->endElement();
			}

			$xml->endElement();
		}
	}

	/** Drops characters that are not allowed in XML 1.0 and would make the whole feed unparseable. */
	private static function clean(string $value): string
	{
		return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value);
	}

	/**
	 * @template T of object
	 *
	 * @param T[] $items each with getProduct(): ?Product
	 *
	 * @return array<int, T[]>
	 */
	private static function groupByProduct(array $items): array
	{
		$grouped = [];
		foreach ($items as $item) {
			$grouped[(int) $item->getProduct()?->getId()][] = $item;
		}

		return $grouped;
	}
}
