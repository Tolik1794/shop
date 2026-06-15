<?php

namespace App\Controller\Admin\Delivery;

use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Delivery\ShippingDeclaration;
use App\Entity\InventoryDocument;
use App\Entity\Store;
use App\Enum\InventoryDocumentType;
use App\Exception\ConcurrencyConflictException;
use App\Repository\Delivery\DeliveryCarrierRepository;
use App\Repository\InventoryDocumentRepository;
use App\Service\Delivery\Exception\DeclarationAlreadyExistsException;
use App\Service\Delivery\Exception\DeliveryProviderNotFoundException;
use App\Service\Delivery\Exception\ShippingDeclarationException;
use App\Service\Delivery\CarrierAccountManager;
use App\Service\Delivery\ShippingDeclarationService;
use App\Service\Delivery\ShippingStatusUpdater;
use App\Service\Delivery\DispatchAccessChecker;
use App\Tools\AbstractAdvancedController;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\IsGranted;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Shipping declaration actions on sale shipment inventory documents: a single
 * declaration on the document show card, and bulk generation from the inventory
 * document list. Store scope is enforced by AdminStoreAccessSubscriber and an
 * explicit document/declaration ownership check.
 */
#[Route('/admin/store/{store_id}', name: 'app_admin_shipping_declaration_')]
class ShippingDeclarationController extends AbstractAdvancedController
{
	public function __construct(
		private readonly ShippingDeclarationService $declarationService,
		private readonly ShippingStatusUpdater $statusUpdater,
		private readonly DispatchAccessChecker $dispatchAccessChecker,
		private readonly CarrierAccountManager $carrierAccountManager,
		private readonly DeliveryCarrierRepository $carrierRepository,
		private readonly InventoryDocumentRepository $inventoryDocumentRepository,
		private readonly TranslatorInterface $translator,
	)
	{
	}

	/**
	 * Embedded fragment rendered inside the inventory document show card for
	 * sale shipment documents. Not linked directly; included via render(controller).
	 */
	#[Route('/inventory-document/{id}/declaration-section', name: 'section', methods: ['GET'])]
	#[IsGranted('delivery.declaration.view')]
	public function documentSection(
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		InventoryDocument $inventoryDocument,
	): Response
	{
		$this->denyOutsideStore($inventoryDocument->getStore(), $store);

		return $this->render('admin/delivery/declaration/_document_section.html.twig', [
			'store' => $store,
			'document' => $inventoryDocument,
			'declaration' => $inventoryDocument->getActiveShippingDeclaration(),
			'carriers' => $this->carrierAccountManager->enabledCarriersForStore($store),
		]);
	}

	/**
	 * AJAX price/date estimate for a shipment document and carrier, shown on the document
	 * card before a waybill is created. Read-only; returns a JSON message on failure.
	 */
	#[Route('/inventory-document/{id}/declaration-estimate', name: 'estimate', methods: ['GET'])]
	#[IsGranted('delivery.declaration.view')]
	public function estimate(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		InventoryDocument $inventoryDocument,
	): JsonResponse
	{
		$this->denyOutsideStore($inventoryDocument->getStore(), $store);

		$carrier = $this->resolveCarrier($store, $request->query->get('carrier'));
		if ($carrier === null) {
			return $this->json(['ok' => false, 'message' => $this->translator->trans('delivery.carrier.not_configured')]);
		}

		$result = $this->declarationService->estimatePrice($inventoryDocument, $carrier);

		if (!$result->successful) {
			return $this->json(['ok' => false, 'message' => $result->errorMessage ?? $this->translator->trans('delivery.estimate.failed')]);
		}

		return $this->json([
			'ok' => true,
			'cost' => $result->cost,
			'currency' => $result->currencyCode,
			'deliveryDate' => $result->estimatedDeliveryDate?->format('Y-m-d'),
		]);
	}

	#[Route('/inventory-document/{id}/declaration', name: 'generate', methods: ['POST'])]
	#[IsGranted('delivery.declaration.create')]
	public function generate(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		InventoryDocument $inventoryDocument,
	): Response
	{
		$this->denyOutsideStore($inventoryDocument->getStore(), $store);

		if (!$this->isCsrfTokenValid('generate_declaration_' . $inventoryDocument->getId(), (string) $request->request->get('_token'))) {
			$this->addFlash('danger', 'delivery.flash.declaration_failed');

			return $this->redirectToDocument($store, $inventoryDocument);
		}

		$carrier = $this->resolveCarrier($store, $request->request->get('carrier'));

		if ($carrier === null) {
			$this->addFlash('danger', 'delivery.carrier.not_configured');

			return $this->redirectToDocument($store, $inventoryDocument);
		}

		try {
			$declaration = $this->declarationService->generate($inventoryDocument, $carrier, $this->getUser());

			if ($declaration->getStatus()->isActive()) {
				$this->addFlash('success', 'delivery.flash.declaration_created');
			} else {
				$this->addFlash('danger', $this->translator->trans('delivery.flash.declaration_failed', ['%error%' => (string) $declaration->getErrorMessage()]));
			}
		} catch (DeclarationAlreadyExistsException) {
			$this->addFlash('warning', 'delivery.flash.declaration_exists');
		} catch (DeliveryProviderNotFoundException) {
			$this->addFlash('danger', 'delivery.carrier.integration_pending');
		} catch (ConcurrencyConflictException $exception) {
			$this->addFlash('danger', $exception->getMessage());
		} catch (ShippingDeclarationException $exception) {
			$this->addFlash('danger', $this->translator->trans('delivery.flash.declaration_failed', ['%error%' => $exception->getMessage()]));
		}

		return $this->redirectToDocument($store, $inventoryDocument);
	}

	/**
	 * Bulk toolbar fragment (carrier picker + generate button) embedded in the
	 * inventory document list. Renders nothing when no carrier is enabled; the
	 * actual bulk action enforces the create permission.
	 */
	#[Route('/delivery/declaration/bulk-toolbar', name: 'bulk_toolbar', methods: ['GET'])]
	public function bulkToolbar(#[MapEntity(expr: 'repository.find(store_id)')] Store $store): Response
	{
		return $this->render('admin/delivery/declaration/_bulk_toolbar.html.twig', [
			'store' => $store,
			'carriers' => $this->carrierAccountManager->enabledCarriersForStore($store),
		]);
	}

	#[Route('/delivery/declaration/bulk', name: 'bulk', methods: ['POST'])]
	#[IsGranted('delivery.declaration.create')]
	public function bulk(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
	): Response
	{
		if (!$this->isCsrfTokenValid('bulk_declaration_' . $store->getId(), (string) $request->request->get('_token'))) {
			$this->addFlash('danger', 'delivery.flash.declaration_failed');

			return $this->redirectToIndex($store);
		}

		$carrier = $this->resolveCarrier($store, $request->request->get('carrier'));
		$ids = array_filter(array_map('intval', (array) $request->request->all('documents')));

		if ($carrier === null) {
			$this->addFlash('danger', 'delivery.carrier.not_configured');

			return $this->redirectToIndex($store);
		}

		if ($ids === []) {
			$this->addFlash('warning', 'delivery.declaration.no_selection');

			return $this->redirectToIndex($store);
		}

		$documents = $this->inventoryDocumentRepository->findBy([
			'id' => $ids,
			'store' => $store,
			'type' => InventoryDocumentType::SALE_SHIPMENT,
		]);

		$result = $this->declarationService->generateBulk($documents, $carrier, $this->getUser());

		$this->addFlash('success', $this->translator->trans('delivery.flash.bulk_summary', [
			'%created%' => $result->createdCount(),
			'%skipped%' => $result->skippedCount(),
			'%failed%' => $result->failedCount(),
		]));

		return $this->redirectToIndex($store);
	}

	#[Route('/delivery/scan-sheet', name: 'scan_sheet', methods: ['POST'])]
	#[IsGranted('delivery.declaration.create')]
	public function scanSheet(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
	): Response
	{
		if (!$this->isCsrfTokenValid('scan_sheet_' . $store->getId(), (string) $request->request->get('_token'))) {
			$this->addFlash('danger', 'delivery.flash.declaration_failed');

			return $this->redirectToIndex($store);
		}

		$carrier = $this->resolveCarrier($store, $request->request->get('carrier'));
		$ids = array_filter(array_map('intval', (array) $request->request->all('documents')));

		if ($carrier === null) {
			$this->addFlash('danger', 'delivery.carrier.not_configured');

			return $this->redirectToIndex($store);
		}

		if ($ids === []) {
			$this->addFlash('warning', 'delivery.declaration.no_selection');

			return $this->redirectToIndex($store);
		}

		$documents = $this->inventoryDocumentRepository->findBy([
			'id' => $ids,
			'store' => $store,
			'type' => InventoryDocumentType::SALE_SHIPMENT,
		]);

		try {
			$result = $this->declarationService->createScanSheet($documents, $carrier, $this->getUser());
		} catch (ShippingDeclarationException $exception) {
			$this->addFlash('danger', $exception->getMessage());

			return $this->redirectToIndex($store);
		}

		if ($result->successful) {
			$this->addFlash('success', $this->translator->trans('delivery.scan_sheet.created', ['%number%' => (string) $result->externalNumber]));
		} else {
			$this->addFlash('warning', $this->translator->trans('delivery.scan_sheet.failed', ['%error%' => (string) $result->errorMessage]));
		}

		return $this->redirectToIndex($store);
	}

	#[Route('/shipping-declaration/{id}/cancel', name: 'cancel', methods: ['POST'])]
	#[IsGranted('delivery.declaration.cancel')]
	public function cancel(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		ShippingDeclaration $declaration,
	): Response
	{
		$this->denyOutsideStore($declaration->getStore(), $store);
		$document = $declaration->getInventoryDocument();

		if (!$this->isCsrfTokenValid('cancel_declaration_' . $declaration->getId(), (string) $request->request->get('_token'))) {
			$this->addFlash('danger', 'delivery.flash.declaration_failed');

			return $this->redirectToDocument($store, $document);
		}

		try {
			$this->declarationService->cancel($declaration, $this->getUser());
			$this->addFlash('success', 'delivery.flash.declaration_canceled');
		} catch (ConcurrencyConflictException | ShippingDeclarationException $exception) {
			$this->addFlash('danger', $exception->getMessage());
		}

		return $this->redirectToDocument($store, $document);
	}

	#[Route('/shipping-declaration/{id}/refresh', name: 'refresh', methods: ['POST'])]
	#[IsGranted('delivery.declaration.view')]
	public function refresh(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		ShippingDeclaration $declaration,
	): Response
	{
		$this->denyOutsideStore($declaration->getStore(), $store);

		if (!$this->isCsrfTokenValid('refresh_declaration_' . $declaration->getId(), (string) $request->request->get('_token'))) {
			$this->addFlash('danger', 'delivery.flash.declaration_failed');

			return $this->redirectToDocument($store, $declaration->getInventoryDocument());
		}

		try {
			$warehouse = $declaration->getSendingPoint()?->getWarehouse();
			if ($warehouse !== null) {
				$this->dispatchAccessChecker->assertCanOperate($this->getUser(), $warehouse);
			} else {
				$this->dispatchAccessChecker->assertCanOperateLegacy($this->getUser());
			}
			$changed = $this->statusUpdater->refresh($declaration);
			$this->addFlash('success', $changed ? 'delivery.flash.status_refreshed' : 'delivery.flash.status_unchanged');
		} catch (ShippingDeclarationException $exception) {
			$this->addFlash('danger', $exception->getMessage());
		}

		return $this->redirectToDocument($store, $declaration->getInventoryDocument());
	}

	private function resolveCarrier(Store $store, mixed $carrierId): ?DeliveryCarrier
	{
		$carrier = is_numeric($carrierId) ? $this->carrierRepository->find((int) $carrierId) : null;

		if ($carrier === null) {
			return null;
		}

		// Only carriers the store has an enabled account for may be used.
		return $this->carrierAccountManager->resolveForStore($store, $carrier) !== null ? $carrier : null;
	}

	private function denyOutsideStore(?Store $owner, Store $store): void
	{
		if ($owner?->getId() !== $store->getId()) {
			throw $this->createNotFoundException();
		}
	}

	private function redirectToDocument(Store $store, ?InventoryDocument $document): Response
	{
		return $this->redirectToRoute('app_admin_inventory_document_index', array_filter([
			'store_id' => $store->getId(),
			'id' => $document?->getId(),
		]));
	}

	private function redirectToIndex(Store $store): Response
	{
		return $this->redirectToRoute('app_admin_inventory_document_index', ['store_id' => $store->getId()]);
	}
}
