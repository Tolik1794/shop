<?php

namespace App\Controller\Admin\Delivery;

use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierContact;
use App\Entity\Delivery\CarrierSendingPoint;
use App\Entity\Delivery\CarrierServiceMapping;
use App\Entity\Delivery\CarrierShipmentDefaults;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Store;
use App\Form\Admin\Type\CarrierContactType;
use App\Form\Admin\Type\CarrierSendingPointType;
use App\Form\Admin\Type\CarrierServiceMappingType;
use App\Form\Admin\Type\CarrierShipmentDefaultsType;
use App\Repository\Delivery\CarrierContactRepository;
use App\Repository\Delivery\CarrierReferenceCityRepository;
use App\Repository\Delivery\CarrierReferenceWarehouseRepository;
use App\Repository\Delivery\CarrierSendingPointRepository;
use App\Repository\Delivery\CarrierServiceMappingRepository;
use App\Repository\Delivery\CarrierShipmentDefaultsRepository;
use App\Repository\WarehouseRepository;
use App\Service\Delivery\CarrierAccountManager;
use App\Tools\AbstractAdvancedController;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Per-account carrier settings tabs: sender contacts, sending points and shipment
 * defaults. All operate on the store's carrier account (its legal entity's account); when
 * none exists yet the operator is sent to the Connection tab to create one first.
 */
#[Route('/admin/store/{store_id}/delivery/carrier/{carrier_id}', name: 'app_admin_delivery_config_'), IsGranted('delivery.carrier.view')]
class CarrierConfigurationController extends AbstractAdvancedController
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly CarrierAccountManager $accountManager,
		private readonly CarrierContactRepository $contactRepository,
		private readonly CarrierSendingPointRepository $sendingPointRepository,
		private readonly CarrierShipmentDefaultsRepository $defaultsRepository,
		private readonly CarrierServiceMappingRepository $serviceMappingRepository,
		private readonly CarrierReferenceCityRepository $referenceCityRepository,
		private readonly CarrierReferenceWarehouseRepository $referenceWarehouseRepository,
		private readonly WarehouseRepository $warehouseRepository,
	)
	{
	}

	#[Route('/contacts', name: 'contacts', methods: ['GET'])]
	public function contacts(
		#[MapEntity(expr: 'repository.find(store_id)')] Store $store,
		#[MapEntity(id: 'carrier_id')] DeliveryCarrier $carrier,
	): Response
	{
		$account = $this->accountManager->resolveStoreAccount($store, $carrier);
		if ($account === null) {
			return $this->redirectToConnection($store, $carrier);
		}

		return $this->render('admin/delivery/config/contacts.html.twig', [
			'store' => $store,
			'carrier' => $carrier,
			'contacts' => $this->contactRepository->findForAccount($account),
		]);
	}

	#[Route('/contact/new', name: 'contact_new', methods: ['GET', 'POST'])]
	#[Route('/contact/{contact_id}/edit', name: 'contact_edit', methods: ['GET', 'POST'])]
	#[IsGranted('delivery.carrier.manage')]
	public function editContact(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')] Store $store,
		#[MapEntity(id: 'carrier_id')] DeliveryCarrier $carrier,
		#[MapEntity(id: 'contact_id')] ?CarrierContact $contact = null,
	): Response
	{
		$account = $this->accountManager->resolveStoreAccount($store, $carrier);
		if ($account === null) {
			return $this->redirectToConnection($store, $carrier);
		}

		$contact ??= (new CarrierContact())->setAccount($account);
		$form = $this->createForm(CarrierContactType::class, $contact, ['managers' => $store->getManagers()->toArray()]);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			$this->entityManager->persist($contact);
			$this->entityManager->flush();
			$this->addFlash('success', 'delivery.contact.flash.saved');

			return $this->redirectToRoute('app_admin_delivery_config_contacts', ['store_id' => $store->getId(), 'carrier_id' => $carrier->getId()]);
		}

		return $this->render('admin/delivery/config/contact_form.html.twig', [
			'store' => $store,
			'carrier' => $carrier,
			'form' => $form,
			'contact' => $contact,
		]);
	}

	#[Route('/sending-points', name: 'sending_points', methods: ['GET'])]
	public function sendingPoints(
		#[MapEntity(expr: 'repository.find(store_id)')] Store $store,
		#[MapEntity(id: 'carrier_id')] DeliveryCarrier $carrier,
	): Response
	{
		$account = $this->accountManager->resolveStoreAccount($store, $carrier);
		if ($account === null) {
			return $this->redirectToConnection($store, $carrier);
		}

		return $this->render('admin/delivery/config/sending_points.html.twig', [
			'store' => $store,
			'carrier' => $carrier,
			'points' => $this->sendingPointRepository->findForAccount($account),
		]);
	}

	#[Route('/sending-point/new', name: 'sending_point_new', methods: ['GET', 'POST'])]
	#[Route('/sending-point/{point_id}/edit', name: 'sending_point_edit', methods: ['GET', 'POST'])]
	#[IsGranted('delivery.carrier.manage')]
	public function editSendingPoint(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')] Store $store,
		#[MapEntity(id: 'carrier_id')] DeliveryCarrier $carrier,
		#[MapEntity(id: 'point_id')] ?CarrierSendingPoint $point = null,
	): Response
	{
		$account = $this->accountManager->resolveStoreAccount($store, $carrier);
		if ($account === null) {
			return $this->redirectToConnection($store, $carrier);
		}

		$point ??= (new CarrierSendingPoint())->setAccount($account);
		$form = $this->createForm(CarrierSendingPointType::class, $point, [
			'warehouses' => $this->warehouseRepository->findBy(['store' => $store], ['name' => 'ASC']),
			'contacts' => $this->contactRepository->findForAccount($account),
		]);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			$this->entityManager->persist($point);
			$this->entityManager->flush();
			$this->addFlash('success', 'delivery.sending_point.flash.saved');

			return $this->redirectToRoute('app_admin_delivery_config_sending_points', ['store_id' => $store->getId(), 'carrier_id' => $carrier->getId()]);
		}

		return $this->render('admin/delivery/config/sending_point_form.html.twig', [
			'store' => $store,
			'carrier' => $carrier,
			'form' => $form,
			'point' => $point,
			'selected_city_label' => $this->cityLabel($carrier, $point->getExternalCityRef()),
			'selected_address_label' => $this->addressLabel($carrier, $point->getExternalAddressRef()),
		]);
	}

	private function cityLabel(DeliveryCarrier $carrier, ?string $cityRef): ?string
	{
		if ($cityRef === null || $cityRef === '') {
			return null;
		}

		$city = $this->referenceCityRepository->findOneForCarrierAndRef($carrier, $cityRef);
		if ($city === null) {
			return $cityRef;
		}

		$label = (string) $city->getName();
		$area = $city->getAreaDescription();

		return $area !== null && $area !== '' ? sprintf('%s (%s)', $label, $area) : $label;
	}

	private function addressLabel(DeliveryCarrier $carrier, ?string $addressRef): ?string
	{
		if ($addressRef === null || $addressRef === '') {
			return null;
		}

		return $this->referenceWarehouseRepository->findOneForCarrierAndRef($carrier, $addressRef)?->getName() ?? $addressRef;
	}

	/**
	 * Shipment defaults are scoped to this store only (its store↔account link), so the values
	 * configured here never affect other stores sharing the same carrier account.
	 */
	#[Route('/defaults', name: 'defaults', methods: ['GET', 'POST'])]
	public function defaults(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')] Store $store,
		#[MapEntity(id: 'carrier_id')] DeliveryCarrier $carrier,
	): Response
	{
		$account = $this->accountManager->resolveStoreAccount($store, $carrier);
		$link = $account !== null ? $this->accountManager->getStoreLinkRepository()->findOneForStoreAndAccount($store, $account) : null;
		if ($link === null) {
			return $this->redirectToConnection($store, $carrier);
		}

		$defaults = $this->defaultsRepository->findForStoreLink($link) ?? (new CarrierShipmentDefaults())->setStoreLink($link);
		$canManage = $this->isGranted('delivery.carrier.manage');
		$form = $this->createForm(CarrierShipmentDefaultsType::class, $defaults, ['disabled' => !$canManage]);
		$form->handleRequest($request);

		if ($canManage && $form->isSubmitted() && $form->isValid()) {
			$this->entityManager->persist($defaults);
			$this->entityManager->flush();
			$this->addFlash('success', 'delivery.defaults.flash.saved');

			return $this->redirectToRoute('app_admin_delivery_config_defaults', ['store_id' => $store->getId(), 'carrier_id' => $carrier->getId()]);
		}

		return $this->render('admin/delivery/config/defaults.html.twig', [
			'store' => $store,
			'carrier' => $carrier,
			'form' => $form,
			'can_manage' => $canManage,
		]);
	}

	#[Route('/service-mapping', name: 'service_mapping', methods: ['GET'])]
	public function serviceMapping(
		#[MapEntity(expr: 'repository.find(store_id)')] Store $store,
		#[MapEntity(id: 'carrier_id')] DeliveryCarrier $carrier,
	): Response
	{
		$account = $this->accountManager->resolveStoreAccount($store, $carrier);
		if ($account === null) {
			return $this->redirectToConnection($store, $carrier);
		}

		return $this->render('admin/delivery/config/service_mapping.html.twig', [
			'store' => $store,
			'carrier' => $carrier,
			'mappings' => $this->serviceMappingRepository->findForAccount($account),
		]);
	}

	#[Route('/service-mapping/new', name: 'service_mapping_new', methods: ['GET', 'POST'])]
	#[Route('/service-mapping/{mapping_id}/edit', name: 'service_mapping_edit', methods: ['GET', 'POST'])]
	#[IsGranted('delivery.carrier.manage')]
	public function editServiceMapping(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')] Store $store,
		#[MapEntity(id: 'carrier_id')] DeliveryCarrier $carrier,
		#[MapEntity(id: 'mapping_id')] ?CarrierServiceMapping $mapping = null,
	): Response
	{
		$account = $this->accountManager->resolveStoreAccount($store, $carrier);
		if ($account === null) {
			return $this->redirectToConnection($store, $carrier);
		}

		$mapping ??= (new CarrierServiceMapping())->setAccount($account);
		$form = $this->createForm(CarrierServiceMappingType::class, $mapping);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			$this->entityManager->persist($mapping);
			$this->entityManager->flush();
			$this->addFlash('success', 'delivery.service_mapping.flash.saved');

			return $this->redirectToRoute('app_admin_delivery_config_service_mapping', ['store_id' => $store->getId(), 'carrier_id' => $carrier->getId()]);
		}

		return $this->render('admin/delivery/config/service_mapping_form.html.twig', [
			'store' => $store,
			'carrier' => $carrier,
			'form' => $form,
			'mapping' => $mapping,
		]);
	}

	private function redirectToConnection(Store $store, DeliveryCarrier $carrier): RedirectResponse
	{
		$this->addFlash('warning', 'delivery.config.flash.no_account');

		return $this->redirectToRoute('app_admin_delivery_account_connection', ['store_id' => $store->getId(), 'carrier_id' => $carrier->getId()]);
	}
}
