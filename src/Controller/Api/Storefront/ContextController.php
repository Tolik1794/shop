<?php

namespace App\Controller\Api\Storefront;

use App\Dto\Storefront\ContextDto;
use App\Manager\StoreManager;
use App\Security\Storefront\StorefrontApiUser;
use App\Service\FileUploader;
use App\Service\Storefront\Catalog\StorefrontStoreResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class ContextController extends AbstractController
{
	public function __construct(
		private readonly StorefrontStoreResolver $storeResolver,
		private readonly FileUploader $fileUploader,
	) {
	}

	#[Route('/api/storefront/v1/context', name: 'storefront_api_context', methods: ['GET'])]
	public function context(): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$store = $this->storeResolver->resolve($user);

		$logoUrl = $store->getAvatar()
			? $this->fileUploader->getAppImagePath($store->getAvatar(), StoreManager::AVATAR_FOLDER)
			: null;

		return $this->json(ContextDto::fromStore($store, $logoUrl));
	}
}
