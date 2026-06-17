<?php

namespace App\Controller\Api\Admin\Delivery;

use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Store;
use App\Service\Delivery\CarrierAccountManager;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * Select2 lookup of the sender counterparty's contact persons for carrier contact
 * configuration. Unlike the cached city/warehouse pickers this hits the live carrier API,
 * since contact persons are few and not part of the synced reference directory. Gated by
 * delivery management so it stays behind the same permission as the contact form.
 */
#[Route('/api/admin/store/{store_id}/delivery/carrier/{carrier_id}/contact-persons', name: 'app_api_admin_delivery_contact_persons_'), IsGranted('delivery.carrier.manage')]
class CarrierContactLookupController extends AbstractController
{
	public function __construct(
		private readonly CarrierAccountManager $accountManager,
		private readonly DeliveryProviderRegistry $providerRegistry,
		private readonly TranslatorInterface $translator,
		private readonly LoggerInterface $logger,
	)
	{
	}

	#[Route('', name: 'list', methods: ['GET'])]
	public function list(
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		#[MapEntity(id: 'carrier_id')]
		DeliveryCarrier $carrier,
	): JsonResponse
	{
		$account = $this->accountManager->resolveStoreAccount($store, $carrier);
		$senderRef = $account?->getExternalSenderRef();
		if ($account === null || $senderRef === null || $senderRef === '') {
			return $this->select2([], $this->translator->trans('delivery.contact.lookup.no_sender'));
		}

		$provider = $this->providerRegistry->getContactProvider((string) $carrier->getCode());
		if ($provider === null) {
			return $this->select2([], $this->translator->trans('delivery.address.not_configured'));
		}

		try {
			$contacts = $provider->listSenderContacts($senderRef, $this->accountManager->decryptCredentials($account));
		} catch (Throwable $exception) {
			$this->logger->warning('Delivery contact-person lookup failed.', [
				'carrier' => $carrier->getCode(),
				'error' => $exception->getMessage(),
			]);

			return $this->select2([], $this->translator->trans('delivery.address.lookup_failed'));
		}

		$results = array_map(static fn ($contact): array => [
			'id' => $contact->ref,
			'text' => $contact->label(),
			'name' => $contact->name,
			'phone' => $contact->phone ?? '',
		], $contacts);

		if ($results === []) {
			return $this->select2([], $this->translator->trans('delivery.contact.lookup.empty'));
		}

		return $this->select2($results);
	}

	/**
	 * @param array<int, array<string, mixed>> $results
	 */
	private function select2(array $results, ?string $notice = null): JsonResponse
	{
		$payload = ['results' => $results, 'pagination' => ['more' => false]];

		if ($notice !== null) {
			$payload['notice'] = $notice;
		}

		return $this->json($payload);
	}
}
