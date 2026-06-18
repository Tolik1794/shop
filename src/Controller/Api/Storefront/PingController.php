<?php

namespace App\Controller\Api\Storefront;

use App\Security\Storefront\StorefrontApiUser;
use App\Service\Storefront\StorefrontApiRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Connectivity / token probe for the Storefront API. Confirms that a request reached the
 * stateless firewall, authenticated against an integration, and carries a correlation id.
 */
final class PingController extends AbstractController
{
	#[Route('/api/storefront/v1/ping', name: 'storefront_api_ping', methods: ['GET'])]
	public function ping(Request $request): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();

		return $this->json([
			'status' => 'ok',
			'integration' => $user->getPublicId(),
			'requestId' => StorefrontApiRequest::requestId($request),
		]);
	}
}
