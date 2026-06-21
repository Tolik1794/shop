<?php

namespace App\Controller\Api\Storefront;

use App\Dto\Storefront\OrderDto;
use App\Security\Storefront\StorefrontApiUser;
use App\Service\Storefront\Catalog\StorefrontStoreResolver;
use App\Service\Storefront\Order\StorefrontOrderCreateHandler;
use App\Service\Storefront\ProblemDetailsFactory;
use App\Service\Storefront\StorefrontApiRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class OrderController extends AbstractController
{
	private const PUBLIC_ID_PATTERN = '/^[A-Za-z0-9_-]{16,64}$/';
	private const CLIENT_ORDER_ID_PATTERN = '/^[A-Za-z0-9._:-]{1,128}$/';
	private const CARRIER_CODE_PATTERN = '/^[a-z0-9_]{1,64}$/';

	public function __construct(
		private readonly StorefrontStoreResolver $storeResolver,
		private readonly StorefrontOrderCreateHandler $handler,
		private readonly ProblemDetailsFactory $problems,
	) {
	}

	#[Route('/api/storefront/v1/orders', name: 'storefront_api_order_create', methods: ['POST'])]
	public function create(Request $request): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$requestId = StorefrontApiRequest::requestId($request);
		$idempotencyKey = trim((string) $request->headers->get('Idempotency-Key'));
		$payload = json_decode($request->getContent(), true);

		$violations = $this->validateCreate($payload, $idempotencyKey);
		if ($violations !== []) {
			return $this->problems->validation($requestId, $violations);
		}

		$result = $this->handler->create(
			$user->getIntegrationId(),
			$this->storeResolver->resolve($user),
			$idempotencyKey,
			$payload,
		);

		return $this->json(
			new OrderDto($result->order),
			Response::HTTP_CREATED,
			['Idempotency-Replayed' => $result->replayed ? 'true' : 'false'],
		);
	}

	#[Route(
		'/api/storefront/v1/orders/by-client-id/{clientOrderId}',
		name: 'storefront_api_order_by_client_id',
		methods: ['GET'],
		requirements: ['clientOrderId' => '[A-Za-z0-9._:-]{1,128}'],
	)]
	public function byClientId(string $clientOrderId): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();

		return $this->json(new OrderDto(
			$this->handler->findByClientOrderId($user->getIntegrationId(), $clientOrderId),
		));
	}

	/**
	 * @return list<array{path: string, message: string, code: string}>
	 */
	private function validateCreate(mixed $payload, string $idempotencyKey): array
	{
		$violations = [];
		if (strlen($idempotencyKey) < 16 || strlen($idempotencyKey) > 255) {
			$violations[] = $this->violation('Idempotency-Key', 'Idempotency-Key must contain 16 to 255 characters.', 'invalid_length');
		}
		if (!is_array($payload)) {
			return [...$violations, $this->violation('', 'Request body must be a JSON object.', 'invalid_json')];
		}

		$clientOrderId = $payload['clientOrderId'] ?? null;
		if (!is_string($clientOrderId) || preg_match(self::CLIENT_ORDER_ID_PATTERN, $clientOrderId) !== 1) {
			$violations[] = $this->violation('clientOrderId', 'clientOrderId has an invalid format.', 'invalid');
		}
		$fingerprint = $payload['pricingFingerprint'] ?? null;
		if (!is_string($fingerprint) || preg_match('/^[a-f0-9]{64}$/i', $fingerprint) !== 1) {
			$violations[] = $this->violation('pricingFingerprint', 'pricingFingerprint must be a 64-character hexadecimal value.', 'invalid');
		}

		$violations = [...$violations, ...$this->validateCustomer($payload['customer'] ?? null)];
		$violations = [...$violations, ...$this->validateItems($payload['items'] ?? null)];
		$violations = [...$violations, ...$this->validateDelivery($payload['delivery'] ?? null)];
		$violations = [...$violations, ...$this->validatePayment($payload['payment'] ?? null)];

		$comment = $payload['customerComment'] ?? null;
		if ($comment !== null && (!is_string($comment) || mb_strlen($comment) > 2000)) {
			$violations[] = $this->violation('customerComment', 'customerComment must be a string up to 2000 characters.', 'invalid');
		}

		return $violations;
	}

	/**
	 * @return list<array{path: string, message: string, code: string}>
	 */
	private function validatePayment(mixed $payment): array
	{
		if (!is_array($payment)) {
			return [$this->violation('payment', 'payment is required.', 'required')];
		}
		if (($payment['method'] ?? null) !== 'cash_on_delivery') {
			return [$this->violation('payment.method', 'payment.method must be cash_on_delivery.', 'invalid')];
		}

		return [];
	}

	/**
	 * @return list<array{path: string, message: string, code: string}>
	 */
	private function validateCustomer(mixed $customer): array
	{
		if (!is_array($customer)) {
			return [$this->violation('customer', 'customer is required.', 'required')];
		}

		$violations = [];
		foreach (['firstName', 'lastName'] as $field) {
			$value = $customer[$field] ?? null;
			if (!is_string($value) || trim($value) === '' || mb_strlen($value) > 255) {
				$violations[] = $this->violation('customer.' . $field, $field . ' must contain 1 to 255 characters.', 'invalid');
			}
		}
		if (!is_string($customer['phone'] ?? null) || preg_match('/^\+380[0-9]{9}$/', $customer['phone']) !== 1) {
			$violations[] = $this->violation('customer.phone', 'phone must use the +380XXXXXXXXX format.', 'invalid');
		}
		$email = $customer['email'] ?? null;
		if ($email !== null && (!is_string($email) || mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
			$violations[] = $this->violation('customer.email', 'email must be a valid address.', 'invalid');
		}

		return $violations;
	}

	/**
	 * @return list<array{path: string, message: string, code: string}>
	 */
	private function validateItems(mixed $items): array
	{
		if (!is_array($items) || $items === []) {
			return [$this->violation('items', 'items must be a non-empty array.', 'required')];
		}
		if (count($items) > 100) {
			return [$this->violation('items', 'At most 100 items are allowed.', 'too_many')];
		}

		$violations = [];
		$seen = [];
		foreach ($items as $index => $item) {
			if (!is_array($item)) {
				$violations[] = $this->violation("items[$index]", 'Each item must be an object.', 'invalid');
				continue;
			}
			$publicId = $item['productPublicId'] ?? null;
			if (!is_string($publicId) || preg_match(self::PUBLIC_ID_PATTERN, $publicId) !== 1) {
				$violations[] = $this->violation("items[$index].productPublicId", 'productPublicId has an invalid format.', 'invalid');
			} elseif (isset($seen[$publicId])) {
				$violations[] = $this->violation("items[$index].productPublicId", 'Duplicate product lines are not allowed.', 'duplicate');
			}
			$seen[(string) $publicId] = true;

			$quantity = $item['quantity'] ?? null;
			$quantityValue = is_scalar($quantity) ? (string) $quantity : '';
			if (preg_match('/^(0|[1-9][0-9]*)(\.[0-9]{1,4})?$/', $quantityValue) !== 1
				|| (float) $quantityValue <= 0
				|| (float) $quantityValue > 9999999999
			) {
				$violations[] = $this->violation("items[$index].quantity", 'quantity must be a positive decimal.', 'invalid');
			}
		}

		return $violations;
	}

	/**
	 * @return list<array{path: string, message: string, code: string}>
	 */
	private function validateDelivery(mixed $delivery): array
	{
		if ($delivery === null) {
			return [];
		}
		if (!is_array($delivery)) {
			return [$this->violation('delivery', 'delivery must be an object or null.', 'invalid')];
		}

		$type = $delivery['type'] ?? null;
		if (!is_string($type) || !in_array($type, ['warehouse', 'postomat', 'courier', 'manual'], true)) {
			return [$this->violation('delivery.type', 'delivery.type is invalid.', 'invalid')];
		}

		$required = match ($type) {
			'warehouse', 'postomat' => ['carrierCode', 'cityRef', 'warehouseRef'],
			'courier' => ['carrierCode', 'address'],
			default => ['address'],
		};
		$violations = [];
		foreach ($required as $field) {
			if (!is_string($delivery[$field] ?? null) || trim($delivery[$field]) === '') {
				$violations[] = $this->violation('delivery.' . $field, $field . ' is required for this delivery type.', 'required');
			}
		}
		if (isset($delivery['carrierCode']) && $delivery['carrierCode'] !== null
			&& (!is_string($delivery['carrierCode']) || preg_match(self::CARRIER_CODE_PATTERN, $delivery['carrierCode']) !== 1)
		) {
			$violations[] = $this->violation('delivery.carrierCode', 'carrierCode has an invalid format.', 'invalid');
		}
		foreach (['cityRef', 'warehouseRef'] as $field) {
			if (isset($delivery[$field]) && (!is_string($delivery[$field]) || mb_strlen($delivery[$field]) > 255)) {
				$violations[] = $this->violation('delivery.' . $field, $field . ' must be a string up to 255 characters.', 'invalid');
			}
		}
		if (isset($delivery['address']) && (!is_string($delivery['address']) || mb_strlen($delivery['address']) > 2000)) {
			$violations[] = $this->violation('delivery.address', 'address must be a string up to 2000 characters.', 'invalid');
		}

		return $violations;
	}

	/**
	 * @return array{path: string, message: string, code: string}
	 */
	private function violation(string $path, string $message, string $code): array
	{
		return compact('path', 'message', 'code');
	}
}
