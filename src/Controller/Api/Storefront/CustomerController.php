<?php

namespace App\Controller\Api\Storefront;

use App\Entity\Customer;
use App\Repository\CustomerRepository;
use App\Security\Storefront\StorefrontApiUser;
use App\Service\Storefront\Catalog\StorefrontStoreResolver;
use App\Service\Storefront\ProblemDetailsFactory;
use App\Service\Storefront\StorefrontApiRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class CustomerController extends AbstractController
{
	public function __construct(
		private readonly StorefrontStoreResolver $storeResolver,
		private readonly CustomerRepository $customers,
		private readonly ProblemDetailsFactory $problems,
	) {
	}

	#[Route('/api/storefront/v1/customers/lookup', name: 'storefront_api_customer_lookup', methods: ['POST'])]
	public function lookup(Request $request): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$requestId = StorefrontApiRequest::requestId($request);
		$payload = json_decode($request->getContent(), true);
		$phone = is_array($payload) && is_string($payload['phone'] ?? null)
			? Customer::normalizePhone($payload['phone'])
			: null;

		if ($phone === null || preg_match('/^\+380[0-9]{9}$/', $phone) !== 1) {
			return $this->noStore($this->problems->validation($requestId, [[
				'path' => 'phone',
				'message' => 'phone must use the +380XXXXXXXXX format.',
				'code' => 'invalid',
			]]));
		}

		$customer = $this->customers->findOneAvailableByStoreAndPhone(
			$this->storeResolver->resolve($user),
			$phone,
		);
		$response = $customer instanceof Customer
			? [
				'found' => true,
				'customer' => [
					'firstName' => $customer->getName(),
					'lastName' => $customer->getLastName(),
					'email' => $customer->getEmail(),
				],
			]
			: ['found' => false];

		return $this->noStore($this->json($response));
	}

	#[Route('/api/storefront/v1/customers/resolve', name: 'storefront_api_customer_resolve', methods: ['POST'])]
	public function resolve(Request $request): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$requestId = StorefrontApiRequest::requestId($request);
		$payload = json_decode($request->getContent(), true);
		$phone = is_array($payload) && is_string($payload['phone'] ?? null)
			? Customer::normalizePhone($payload['phone'])
			: null;

		if ($phone === null || preg_match('/^\+380[0-9]{9}$/', $phone) !== 1) {
			return $this->noStore($this->problems->validation($requestId, [[
				'path' => 'phone',
				'message' => 'phone must use the +380XXXXXXXXX format.',
				'code' => 'invalid',
			]]));
		}

		$customer = $this->customers->findOneAvailableByStoreAndPhone(
			$this->storeResolver->resolve($user),
			$phone,
		);
		$response = $customer instanceof Customer
			? [
				'found' => true,
				'customer' => [
					'publicId' => $customer->getPublicId(),
					'firstName' => $customer->getName(),
					'lastName' => $customer->getLastName(),
					'email' => $customer->getEmail(),
				],
			]
			: ['found' => false];

		return $this->noStore($this->json($response));
	}

	private function noStore(JsonResponse $response): JsonResponse
	{
		$response->headers->set('Cache-Control', 'no-store, private');
		$response->headers->set('Pragma', 'no-cache');

		return $response;
	}
}
