<?php

namespace App\Controller\Admin;

use App\Dto\SalesChannelInput;
use App\Entity\SalesChannel;
use App\Entity\Store;
use App\Exception\ConcurrencyConflictException;
use App\Form\Admin\Type\SalesChannelType;
use App\Manager\SalesChannelManager;
use App\Service\Concurrency\ConcurrencyGuard;
use App\Tools\AbstractAdvancedController;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Profiler\Profiler;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/store/{store_id}/sales-channel', name: 'app_admin_sales_channel_'), IsGranted('sales_channel.view')]
final class SalesChannelController extends AbstractAdvancedController
{
	use ConcurrencyFormTrait;

	public function __construct(
		private readonly SalesChannelManager $manager,
		private readonly EntityManagerInterface $entityManager,
		private readonly ConcurrencyGuard $guard,
		private readonly ?Profiler $profiler = null,
	) {
	}

	#[Route('/', name: 'index', methods: ['GET'])]
	public function index(#[MapEntity(expr: 'repository.find(store_id)')] Store $store): Response
	{
		return $this->render('admin/sales_channel/index.html.twig', [
			'store' => $store,
			'channels' => $this->entityManager->getRepository(SalesChannel::class)->findBy(['store' => $store], ['name' => 'ASC']),
		]);
	}

	#[Route('/new', name: 'new', methods: ['GET', 'POST'])]
	#[IsGranted('sales_channel.manage')]
	public function new(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store): Response
	{
		$channel = (new SalesChannel())->setStore($store);

		return $this->form($request, $store, $channel);
	}

	#[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
	#[IsGranted('sales_channel.manage')]
	public function edit(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store, SalesChannel $channel): Response
	{
		$this->denyOutsideStore($channel, $store);

		return $this->form($request, $store, $channel);
	}

	#[Route('/{id}/test', name: 'test', methods: ['POST'])]
	#[IsGranted('sales_channel.sync')]
	public function test(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store, SalesChannel $channel): Response
	{
		$this->denyOutsideStore($channel, $store);
		if (!$this->isCsrfTokenValid('test_sales_channel_' . $channel->getId(), (string) $request->request->get('_token'))) {
			throw $this->createAccessDeniedException();
		}

		// HTTP profiling may retain outgoing authorization headers and product data.
		$this->profiler?->disable();
		$result = $this->manager->testConnection($channel);
		$this->addFlash($result->successful ? 'success' : 'danger', $result->successful ? 'sales_channel.message.connected' : 'sales_channel.message.connection_failed');

		return $this->redirectToRoute('app_admin_sales_channel_index', ['store_id' => $store->getId()]);
	}

	private function form(Request $request, Store $store, SalesChannel $channel): Response
	{
		// The profiler captures raw request bodies; token submissions must never be persisted there.
		if ($request->isMethod('POST')) {
			$this->profiler?->disable();
		}
		$input = SalesChannelInput::fromChannel($channel);
		$form = $this->createForm(SalesChannelType::class, $input, [
			'version' => $channel->getVersion(),
			'can_manage_credentials' => $this->isGranted('sales_channel.credentials'),
		]);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $channel->getId() !== null && $this->rejectStaleForm($form, $channel, $this->guard)) {
			return $this->renderFormPage($store, $channel, $form, Response::HTTP_CONFLICT);
		}

		if ($form->isSubmitted() && $form->isValid()) {
			$existing = $this->entityManager->getRepository(SalesChannel::class)->findOneBy(['store' => $store, 'name' => trim($input->name)]);
			if ($existing !== null && $existing->getId() !== $channel->getId()) {
				$form->get('name')->addError(new FormError('sales_channel.message.duplicate'));
			} else {
				try {
					if ($channel->getId() === null) {
						$this->manager->create($store, $input);
					} else {
						$this->manager->update($channel, $input, $form->get('version')->getData());
					}

					return $this->redirectToRoute('app_admin_sales_channel_index', ['store_id' => $store->getId()]);
				} catch (ConcurrencyConflictException $exception) {
					$form->addError(new FormError($exception->getMessage()));

					return $this->renderFormPage($store, $channel, $form, Response::HTTP_CONFLICT);
				}
			}
		}

		return $this->renderFormPage($store, $channel, $form, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
	}

	private function renderFormPage(Store $store, SalesChannel $channel, \Symfony\Component\Form\FormInterface $form, int $status): Response
	{
		return $this->render('admin/sales_channel/form.html.twig', ['store' => $store, 'entity' => $channel, 'form' => $form], new Response(status: $status));
	}

	private function denyOutsideStore(SalesChannel $channel, Store $store): void
	{
		if ($channel->getStore()?->getId() !== $store->getId()) {
			throw $this->createNotFoundException();
		}
	}
}
