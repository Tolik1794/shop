<?php

namespace App\Controller\Admin\Delivery;

use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Store;
use App\Form\Admin\Type\CarrierAccountType;
use App\Service\Delivery\CarrierAccountManager;
use App\Service\Delivery\Provider\CarrierSettingField;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use App\Tools\AbstractAdvancedController;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * Carrier "Connection" settings tab: manages {@see CarrierAccount}s (carrier + legal
 * entity) for a store, their sender reference and encrypted credentials.
 *
 * API keys/tokens are gated by the separate delivery.carrier.credentials permission: an
 * operator with only delivery.carrier.manage can edit account flags but never sees or
 * changes the secrets. Store scope is enforced by AdminStoreAccessSubscriber.
 */
#[Route('/admin/store/{store_id}/delivery/carrier/{carrier_id}', name: 'app_admin_delivery_account_'), IsGranted('delivery.carrier.view')]
class CarrierAccountController extends AbstractAdvancedController
{
	public function __construct(
		private readonly CarrierAccountManager $accountManager,
		private readonly DeliveryProviderRegistry $providerRegistry,
		private readonly TranslatorInterface $translator,
	)
	{
	}

	#[Route('/connection', name: 'connection', methods: ['GET'])]
	public function connection(
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		#[MapEntity(id: 'carrier_id')]
		DeliveryCarrier $carrier,
	): Response
	{
		$provider = $this->providerRegistry->getOrNull($carrier->getCode() ?? '');
		$sensitiveFields = $this->credentialFields($carrier);

		$rows = [];
		foreach ($this->accountManager->getStoreLinkRepository()->findForStoreAndCarrier($store, $carrier) as $link) {
			$account = $link->getAccount();
			$rows[] = [
				'account' => $account,
				'link' => $link,
				'has_secret' => $account !== null && $this->accountManager->hasStoredSecret($account, $sensitiveFields),
			];
		}

		return $this->render('admin/delivery/account/connection.html.twig', [
			'store' => $store,
			'carrier' => $carrier,
			'rows' => $rows,
			'integration_available' => $provider !== null,
			'store_legal_entity' => $store->getLegalEntity(),
			'can_test' => $provider !== null && $this->isGranted('delivery.carrier.manage'),
		]);
	}

	#[Route('/account/new', name: 'new', methods: ['GET', 'POST'])]
	#[Route('/account/{account_id}/edit', name: 'edit', methods: ['GET', 'POST'])]
	#[IsGranted('delivery.carrier.manage')]
	public function edit(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		#[MapEntity(id: 'carrier_id')]
		DeliveryCarrier $carrier,
		#[MapEntity(id: 'account_id')]
		?CarrierAccount $account = null,
	): Response
	{
		$legalEntity = $store->getLegalEntity();
		if ($legalEntity === null) {
			$this->addFlash('warning', 'delivery.account.flash.no_legal_entity');

			return $this->redirectToRoute('app_admin_delivery_account_connection', ['store_id' => $store->getId(), 'carrier_id' => $carrier->getId()]);
		}

		$account ??= $this->accountManager->findOrCreate($carrier, $legalEntity);
		$canManageCredentials = $this->isGranted('delivery.carrier.credentials');
		$sensitiveFields = $this->credentialFields($carrier);

		$form = $this->createForm(CarrierAccountType::class, $account, [
			'method' => 'POST',
			'include_credentials' => $canManageCredentials,
			'credential_fields' => $sensitiveFields,
		]);

		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			$submitted = [];
			if ($canManageCredentials) {
				foreach ($sensitiveFields as $field) {
					$submitted[$field->key] = $form->has($field->key) ? $form->get($field->key)->getData() : null;
				}
			}

			$this->accountManager->applyCredentials($account, $submitted, $sensitiveFields, $canManageCredentials);
			$this->accountManager->save($account, $store);

			$this->addFlash('success', 'delivery.account.flash.saved');

			return $this->redirectToRoute('app_admin_delivery_account_connection', ['store_id' => $store->getId(), 'carrier_id' => $carrier->getId()]);
		}

		return $this->render('admin/delivery/account/form.html.twig', [
			'store' => $store,
			'carrier' => $carrier,
			'form' => $form,
			'account' => $account,
			'legal_entity' => $legalEntity,
			'can_manage_credentials' => $canManageCredentials,
			'has_secret' => $this->accountManager->hasStoredSecret($account, $sensitiveFields),
		]);
	}

	#[Route('/account/{account_id}/test-connection', name: 'test', methods: ['POST'])]
	#[IsGranted('delivery.carrier.manage')]
	public function testConnection(
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		#[MapEntity(id: 'carrier_id')]
		DeliveryCarrier $carrier,
		#[MapEntity(id: 'account_id')]
		CarrierAccount $account,
	): JsonResponse
	{
		$provider = $this->providerRegistry->getOrNull($carrier->getCode() ?? '');
		if ($provider === null) {
			return $this->json(['ok' => false, 'message' => $this->translator->trans('delivery.account.test.no_provider')], Response::HTTP_BAD_REQUEST);
		}

		$credentials = $this->accountManager->decryptCredentials($account);

		try {
			$result = $provider->testConnection($credentials);
		} catch (Throwable $exception) {
			return $this->json(['ok' => false, 'message' => $exception->getMessage()]);
		}

		return $this->json([
			'ok' => $result->successful,
			'message' => $result->successful
				? $this->translator->trans('delivery.account.test.ok')
				: ($result->message ?? $this->translator->trans('delivery.account.test.failed')),
		]);
	}

	/**
	 * Select2 lookup of the account's sender counterparties from the carrier API. Lets an
	 * operator pick the sender Ref instead of typing it; works only once the API key is stored
	 * (decrypted server-side), mirroring the Test Connection action's credential handling.
	 */
	#[Route('/account/{account_id}/senders', name: 'senders', methods: ['GET'])]
	#[IsGranted('delivery.carrier.manage')]
	public function senders(
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		#[MapEntity(id: 'carrier_id')]
		DeliveryCarrier $carrier,
		#[MapEntity(id: 'account_id')]
		CarrierAccount $account,
	): JsonResponse
	{
		$provider = $this->providerRegistry->getSenderProvider($carrier->getCode() ?? '');
		if ($provider === null) {
			return $this->select2([], $this->translator->trans('delivery.address.not_configured'));
		}

		$credentials = $this->accountManager->decryptCredentials($account);
		$apiKey = $credentials->get('apiKey');
		if ($apiKey === null || $apiKey === '') {
			return $this->select2([], $this->translator->trans('delivery.account.sender_lookup.no_key'));
		}

		try {
			$senders = $provider->listSenderCounterparties($credentials);
		} catch (Throwable) {
			return $this->select2([], $this->translator->trans('delivery.address.lookup_failed'));
		}

		$results = array_map(static fn ($sender): array => [
			'id' => $sender->ref,
			'text' => $sender->label(),
		], $senders);

		if ($results === []) {
			return $this->select2([], $this->translator->trans('delivery.account.sender_lookup.empty'));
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

	/**
	 * Sensitive (credential) account-scope connection fields from the provider schema.
	 *
	 * @return CarrierSettingField[]
	 */
	private function credentialFields(DeliveryCarrier $carrier): array
	{
		$provider = $this->providerRegistry->getOrNull($carrier->getCode() ?? '');

		return array_values(array_filter(
			$provider?->getSettingFields() ?? [],
			static fn (CarrierSettingField $field): bool => $field->sensitive,
		));
	}
}
