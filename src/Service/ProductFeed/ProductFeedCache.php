<?php

namespace App\Service\ProductFeed;

use App\Entity\ProductFeed;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Serves the rendered feed from the application cache so that a marketplace polling the
 * URL does not re-read the whole catalog on every request. Stock and price changes reach
 * the feed within TTL_SECONDS.
 */
final class ProductFeedCache
{
	public const TTL_SECONDS = 600;

	public function __construct(
		private readonly CacheInterface $cache,
		private readonly ProductFeedGenerator $generator,
	) {
	}

	public function get(ProductFeed $feed, string $baseUrl): string
	{
		// The base URL is part of the key because picture links inside the feed are built from it.
		$key = sprintf('product_feed.%d.%s', (int) $feed->getId(), hash('sha256', $baseUrl));

		return $this->cache->get($key, function (ItemInterface $item) use ($feed, $baseUrl): string {
			$item->expiresAfter(self::TTL_SECONDS);

			return $this->generator->generate($feed->getStore(), $baseUrl);
		});
	}
}
