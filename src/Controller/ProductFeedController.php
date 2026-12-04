<?php

namespace App\Controller;

use App\Entity\ProductFeed;
use App\Enum\ActiveStatusEnum;
use App\Manager\ProductFeedManager;
use App\Service\ProductFeed\ProductFeedCache;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Public product feed endpoint read by marketplaces. There is no session or login: the
 * secret token in the URL is the only credential, so every failure answers 404 and never
 * reveals whether the feed exists.
 */
final class ProductFeedController extends AbstractController
{
	public function __construct(
		private readonly ProductFeedManager $manager,
		private readonly ProductFeedCache $feedCache,
	) {
	}

	#[Route(
		'/feed/{publicId}/{token}.xml',
		name: 'product_feed_show',
		requirements: ['publicId' => '[a-f0-9]{32}', 'token' => '[a-f0-9]{64}'],
		methods: ['GET'],
	)]
	public function show(Request $request, string $publicId, string $token): Response
	{
		$feed = $this->manager->getRepository()->findOneByPublicId($publicId);

		if (
			!$feed instanceof ProductFeed
			|| !$this->manager->isValidToken($feed, $token)
			|| !$feed->isActive()
			|| $feed->getStore()?->getStatus() !== ActiveStatusEnum::ACTIVE
		) {
			throw $this->createNotFoundException();
		}

		$content = $this->feedCache->get($feed, $request->getSchemeAndHttpHost());
		$this->manager->getRepository()->touchLastFetchedAt((int) $feed->getId(), new DateTimeImmutable());

		return new Response($content, Response::HTTP_OK, [
			'Content-Type' => 'application/xml; charset=UTF-8',
			'Cache-Control' => 'no-store, private',
			'X-Robots-Tag' => 'noindex, nofollow',
		]);
	}
}
