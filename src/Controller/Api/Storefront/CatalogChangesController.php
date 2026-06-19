<?php

namespace App\Controller\Api\Storefront;

use App\Dto\Storefront\CatalogChangePageDto;
use App\Repository\StorefrontOutboxEventRepository;
use App\Security\Storefront\StorefrontApiUser;
use App\Service\Storefront\Catalog\CatalogChangeAssembler;
use App\Service\Storefront\Catalog\CursorCodec;
use App\Service\Storefront\Catalog\StorefrontStoreResolver;
use App\Service\Storefront\ProblemDetailsFactory;
use App\Service\Storefront\StorefrontApiRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Ordered catalog change stream after an opaque cursor. Returns 410 when the cursor predates
 * the retained outbox window so the client rebuilds from a fresh snapshot.
 */
final class CatalogChangesController extends AbstractController
{
	private const DEFAULT_LIMIT = 50;
	private const MAX_LIMIT = 100;

	public function __construct(
		private readonly StorefrontStoreResolver $storeResolver,
		private readonly StorefrontOutboxEventRepository $outboxEvents,
		private readonly CatalogChangeAssembler $changeAssembler,
		private readonly CursorCodec $cursorCodec,
		private readonly ProblemDetailsFactory $problems,
	) {
	}

	#[Route('/api/storefront/v1/catalog/changes', name: 'storefront_api_catalog_changes', methods: ['GET'])]
	public function changes(Request $request): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$store = $this->storeResolver->resolve($user);
		$requestId = StorefrontApiRequest::requestId($request);

		$after = $request->query->get('after');
		if ($after === null || $after === '') {
			return $this->problems->validation($requestId, [['path' => 'after', 'message' => 'The after cursor is required.', 'code' => 'required']]);
		}

		$decoded = $this->cursorCodec->decode((string) $after);
		if ($decoded === null || !isset($decoded['seq'])) {
			return $this->problems->validation($requestId, [['path' => 'after', 'message' => 'Invalid cursor.', 'code' => 'invalid_cursor']]);
		}
		$afterSeq = (int) $decoded['seq'];

		if ($afterSeq < $store->getStorefrontPrunedSeq()) {
			return $this->problems->create(
				Response::HTTP_GONE,
				'sync_cursor_expired',
				'Cursor is no longer retained; rebuild from a snapshot.',
				$requestId,
			);
		}

		$limit = max(1, min(self::MAX_LIMIT, $request->query->getInt('limit', self::DEFAULT_LIMIT)));
		$events = $this->outboxEvents->findAfterForStore($store, $afterSeq, $limit + 1);

		$hasMore = count($events) > $limit;
		$events = array_slice($events, 0, $limit);

		$changes = $this->changeAssembler->assemble($events, $store);
		$nextCursor = $events !== []
			? $this->cursorCodec->encode(['seq' => (int) end($events)->getId()])
			: (string) $after;

		return $this->json(new CatalogChangePageDto($changes, $nextCursor, $hasMore));
	}
}
