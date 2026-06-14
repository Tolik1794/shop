<?php

namespace App\Controller\Admin\Delivery;

use App\Entity\Delivery\DispatchLocation;
use App\Entity\Delivery\DispatchLocationCarrier;
use App\Entity\Delivery\StoreContactProfile;
use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Entity\Store;
use App\Form\Admin\Type\DispatchLocationCarrierType;
use App\Form\Admin\Type\DispatchLocationType;
use App\Form\Admin\Type\StoreContactProfileType;
use App\Service\Delivery\Provider\CarrierSettingField;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use App\Repository\Delivery\DispatchLocationCarrierRepository;
use App\Repository\Delivery\DispatchLocationRepository;
use App\Repository\Delivery\StoreContactProfileRepository;
use App\Service\Delivery\DispatchLocationManager;
use App\Tools\AbstractAdvancedController;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/store/{store_id}/delivery/dispatch', name: 'app_admin_delivery_dispatch_'), IsGranted('delivery.carrier.view')]
class DispatchLocationController extends AbstractAdvancedController
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly DeliveryProviderRegistry $providerRegistry,
		private readonly DispatchLocationRepository $dispatchLocationRepository,
		private readonly DispatchLocationCarrierRepository $dispatchLocationCarrierRepository,
		private readonly StoreContactProfileRepository $contactProfileRepository,
		private readonly DispatchLocationManager $dispatchLocationManager,
	) {
	}

	#[Route('/', name: 'index', methods: ['GET'])]
	public function index(#[MapEntity(expr: 'repository.find(store_id)')] Store $store): Response
	{
		$mappingsByLocation = [];
		foreach ($this->dispatchLocationCarrierRepository->findForStore($store) as $mapping) {
			$mappingsByLocation[$mapping->getDispatchLocation()?->getId()][] = $mapping;
		}
		$rows = [];
		foreach ($this->dispatchLocationRepository->findForDeliveryIndex($store) as $location) {
			$rows[] = ['location' => $location, 'mappings' => $mappingsByLocation[$location->getId()] ?? []];
		}

		return $this->render('admin/delivery/dispatch/index.html.twig', [
			'store' => $store,
			'rows' => $rows,
		]);
	}

	#[Route('/location/new', name: 'location_new', methods: ['GET', 'POST'])]
	#[Route('/location/{id}/edit', name: 'location_edit', methods: ['GET', 'POST'])]
	#[IsGranted('delivery.carrier.manage')]
	public function location(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store, ?DispatchLocation $dispatchLocation = null): Response
	{
		$isNew = $dispatchLocation === null;
		$dispatchLocation ??= (new DispatchLocation())->setStore($store);
		$this->denyOutsideStore($dispatchLocation->getStore(), $store);
		$carrierConfigurations = $this->carrierConfigurations($store, $dispatchLocation);
		$form = $this->createForm(DispatchLocationType::class, $dispatchLocation, [
			'method' => 'POST',
			'store' => $store,
			'contact_profiles' => $this->contactProfileRepository->findBy(['store' => $store], ['name' => 'ASC']),
			'carrier_configurations' => $carrierConfigurations,
		])->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			foreach ($carrierConfigurations as &$configuration) {
				$prefix = 'carrier_' . $configuration['storeCarrier']->getId() . '_';
				$configuration['enabled'] = (bool) $form->get($prefix . 'enabled')->getData();
				$configuration['values'] = [];
				foreach ($configuration['fields'] as $field) {
					$configuration['values'][$field->key] = $form->get($prefix . $field->key)->getData();
				}
			}
			unset($configuration);
			$this->dispatchLocationManager->save($dispatchLocation, $carrierConfigurations);
			return $this->redirectToRoute('app_admin_delivery_dispatch_index', ['store_id' => $store->getId()]);
		}

		$contactForm = $this->createForm(StoreContactProfileType::class, new StoreContactProfile(), [
			'method' => 'POST',
			'action' => $this->generateUrl('app_admin_delivery_dispatch_contact_new', ['store_id' => $store->getId()]),
		]);

		return $this->render('admin/delivery/dispatch/form.html.twig', [
			'store' => $store,
			'page_title' => $isNew ? 'delivery.dispatch.location_new' : 'delivery.dispatch.location_edit',
			'current_label' => $isNew ? 'admin.common.new' : $dispatchLocation->getName(),
			'subtitle' => $isNew ? '' : $dispatchLocation->getName(),
			'card_title' => $isNew ? 'delivery.dispatch.location_new' : $dispatchLocation->getName(),
			'form' => $form,
			'carrier_configurations' => $carrierConfigurations,
			'contact_form' => $contactForm,
		]);
	}

	#[Route('/contact/new', name: 'contact_new', methods: ['GET', 'POST'])]
	#[Route('/contact/{id}/edit', name: 'contact_edit', methods: ['GET', 'POST'])]
	#[IsGranted('delivery.carrier.manage')]
	public function contact(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store, ?StoreContactProfile $contact = null): Response
	{
		$isNew = $contact === null;
		$contact ??= (new StoreContactProfile())->setStore($store);
		$this->denyOutsideStore($contact->getStore(), $store);
		$form = $this->createForm(StoreContactProfileType::class, $contact, ['method' => 'POST'])->handleRequest($request);

		if ($request->isXmlHttpRequest() && !$form->isSubmitted()) {
			return new JsonResponse([
				'id' => $contact->getId(),
				'name' => $contact->getName(),
				'contactName' => $contact->getContactName(),
				'phone' => $contact->getPhone(),
				'email' => $contact->getEmail(),
				'status' => $contact->getStatus()->value,
			]);
		}

		if ($form->isSubmitted() && $form->isValid()) {
			$contact->setUpdatedAt(new DateTimeImmutable());
			$this->entityManager->persist($contact);
			$this->entityManager->flush();
			if ($request->isXmlHttpRequest()) {
				return new JsonResponse(['id' => $contact->getId(), 'name' => $contact->getName()]);
			}
			return $this->redirectToRoute('app_admin_delivery_dispatch_index', ['store_id' => $store->getId()]);
		}

		if ($request->isXmlHttpRequest()) {
			$errors = [];
			foreach ($form->getErrors(true) as $error) {
				$errors[] = $error->getMessage();
			}

			return new JsonResponse(['errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
		}

		return $this->render('admin/delivery/dispatch/form.html.twig', [
			'store' => $store,
			'page_title' => $isNew ? 'delivery.dispatch.contact_new' : 'delivery.dispatch.contact_edit',
			'current_label' => $isNew ? 'admin.common.new' : $contact->getName(),
			'subtitle' => $isNew ? '' : $contact->getName(),
			'card_title' => $isNew ? 'delivery.dispatch.contact_new' : $contact->getName(),
			'form' => $form,
		]);
	}

	#[Route('/location/{id}/carrier/{store_carrier_id}', name: 'carrier', methods: ['GET', 'POST'])]
	#[IsGranted('delivery.carrier.manage')]
	public function carrier(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')] Store $store,
		DispatchLocation $dispatchLocation,
		#[MapEntity(id: 'store_carrier_id')] StoreDeliveryCarrier $storeCarrier,
	): Response {
		$this->denyOutsideStore($dispatchLocation->getStore(), $store);
		$this->denyOutsideStore($storeCarrier->getStore(), $store);
		return $this->redirectToRoute('app_admin_delivery_dispatch_location_edit', [
			'store_id' => $store->getId(),
			'id' => $dispatchLocation->getId(),
			'_fragment' => 'carrier-' . $storeCarrier->getCarrier()?->getCode(),
		]);
	}

	/** @return array<int, array{storeCarrier: StoreDeliveryCarrier, mapping: DispatchLocationCarrier, fields: CarrierSettingField[]}> */
	private function carrierConfigurations(Store $store, DispatchLocation $location): array
	{
		$configurations = [];
		foreach ($this->entityManager->getRepository(StoreDeliveryCarrier::class)->findForStore($store) as $storeCarrier) {
			$mapping = $location->getId() !== null
				? $this->dispatchLocationCarrierRepository->findOneBy(['dispatchLocation' => $location, 'storeDeliveryCarrier' => $storeCarrier])
				: null;
			$mapping ??= (new DispatchLocationCarrier())->setDispatchLocation($location)->setStoreDeliveryCarrier($storeCarrier)->setEnabled(false);
			$provider = $this->providerRegistry->getOrNull($storeCarrier->getCarrier()?->getCode() ?? '');
			$fields = array_values(array_filter($provider?->getSettingFields() ?? [], static fn (CarrierSettingField $field): bool => $field->scope === CarrierSettingField::SCOPE_DISPATCH));
			$configurations[] = compact('storeCarrier', 'mapping', 'fields');
		}

		return $configurations;
	}

	private function denyOutsideStore(?Store $owner, Store $store): void
	{
		if ($owner?->getId() !== $store->getId()) throw $this->createNotFoundException();
	}
}
