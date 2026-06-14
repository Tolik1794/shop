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
use App\Tools\AbstractAdvancedController;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/store/{store_id}/delivery/dispatch', name: 'app_admin_delivery_dispatch_'), IsGranted('delivery.carrier.view')]
class DispatchLocationController extends AbstractAdvancedController
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly DeliveryProviderRegistry $providerRegistry,
	) {
	}

	#[Route('/', name: 'index', methods: ['GET'])]
	public function index(#[MapEntity(expr: 'repository.find(store_id)')] Store $store): Response
	{
		return $this->render('admin/delivery/dispatch/index.html.twig', [
			'store' => $store,
			'locations' => $this->entityManager->getRepository(DispatchLocation::class)->findBy(['store' => $store], ['name' => 'ASC']),
			'contacts' => $this->entityManager->getRepository(StoreContactProfile::class)->findBy(['store' => $store], ['name' => 'ASC']),
		]);
	}

	#[Route('/location/new', name: 'location_new', methods: ['GET', 'POST'])]
	#[Route('/location/{id}/edit', name: 'location_edit', methods: ['GET', 'POST'])]
	#[IsGranted('delivery.carrier.manage')]
	public function location(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store, ?DispatchLocation $dispatchLocation = null): Response
	{
		$dispatchLocation ??= (new DispatchLocation())->setStore($store);
		$this->denyOutsideStore($dispatchLocation->getStore(), $store);
		$form = $this->createForm(DispatchLocationType::class, $dispatchLocation, [
			'method' => 'POST',
			'store' => $store,
			'contact_profiles' => $this->entityManager->getRepository(StoreContactProfile::class)->findBy(['store' => $store], ['name' => 'ASC']),
		])->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			$dispatchLocation->setUpdatedAt(new DateTimeImmutable());
			$this->entityManager->persist($dispatchLocation);
			$this->entityManager->flush();
			return $this->redirectToRoute('app_admin_delivery_dispatch_index', ['store_id' => $store->getId()]);
		}

		return $this->render('admin/delivery/dispatch/form.html.twig', ['store' => $store, 'title' => 'delivery.dispatch.location', 'form' => $form]);
	}

	#[Route('/contact/new', name: 'contact_new', methods: ['GET', 'POST'])]
	#[Route('/contact/{id}/edit', name: 'contact_edit', methods: ['GET', 'POST'])]
	#[IsGranted('delivery.carrier.manage')]
	public function contact(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store, ?StoreContactProfile $contact = null): Response
	{
		$contact ??= (new StoreContactProfile())->setStore($store);
		$this->denyOutsideStore($contact->getStore(), $store);
		$form = $this->createForm(StoreContactProfileType::class, $contact, ['method' => 'POST'])->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			$contact->setUpdatedAt(new DateTimeImmutable());
			$this->entityManager->persist($contact);
			$this->entityManager->flush();
			return $this->redirectToRoute('app_admin_delivery_dispatch_index', ['store_id' => $store->getId()]);
		}

		return $this->render('admin/delivery/dispatch/form.html.twig', ['store' => $store, 'title' => 'delivery.dispatch.contact_profile', 'form' => $form]);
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
		$mapping = $this->entityManager->getRepository(DispatchLocationCarrier::class)->findOneBy(['dispatchLocation' => $dispatchLocation, 'storeDeliveryCarrier' => $storeCarrier])
			?? (new DispatchLocationCarrier())->setDispatchLocation($dispatchLocation)->setStoreDeliveryCarrier($storeCarrier);
		$provider = $this->providerRegistry->getOrNull($storeCarrier->getCarrier()?->getCode() ?? '');
		$fields = array_values(array_filter($provider?->getSettingFields() ?? [], static fn (CarrierSettingField $field): bool => $field->scope === CarrierSettingField::SCOPE_DISPATCH));
		$form = $this->createForm(DispatchLocationCarrierType::class, $mapping, ['method' => 'POST', 'fields' => $fields]);
		foreach ($fields as $field) $form->get($field->key)->setData(($mapping->getSettings() ?? [])[$field->key] ?? null);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			$settings = [];
			foreach ($fields as $field) $settings[$field->key] = trim((string) $form->get($field->key)->getData());
			$mapping->setSettings(array_filter($settings, static fn (string $value): bool => $value !== ''))->setUpdatedAt(new DateTimeImmutable());
			$this->entityManager->persist($mapping);
			$this->entityManager->flush();
			return $this->redirectToRoute('app_admin_delivery_carrier_configure', ['store_id' => $store->getId(), 'carrier_id' => $storeCarrier->getCarrier()?->getId()]);
		}

		return $this->render('admin/delivery/dispatch/form.html.twig', ['store' => $store, 'title' => $dispatchLocation->getName() . ' / ' . $storeCarrier->getCarrier()?->getName(), 'form' => $form]);
	}

	private function denyOutsideStore(?Store $owner, Store $store): void
	{
		if ($owner?->getId() !== $store->getId()) throw $this->createNotFoundException();
	}
}
