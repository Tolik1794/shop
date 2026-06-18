<?php

namespace App\Controller\Admin;

use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use App\Exception\ConcurrencyConflictException;
use App\Form\Admin\Type\StorefrontIntegrationType;
use App\Manager\StorefrontIntegrationManager;
use App\Service\Concurrency\ConcurrencyGuard;
use App\Service\Storefront\StorefrontAllowlistParser;
use App\Service\Storefront\StorefrontCredentials;
use App\Tools\AbstractAdvancedController;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/store/{store_id}/storefront-integration', name: 'app_admin_storefront_integration_'), IsGranted('storefront.integration.view')]
final class StorefrontIntegrationController extends AbstractAdvancedController
{
	use ConcurrencyFormTrait;

	private const string REVEAL_SESSION_KEY = 'storefront_integration.reveal';

	public function __construct(
		private readonly StorefrontIntegrationManager $manager,
		private readonly StorefrontAllowlistParser $allowlistParser,
		private readonly ConcurrencyGuard $concurrencyGuard,
	)
	{
	}

	#[Route('/', name: 'index', methods: ['GET'])]
	public function index(#[MapEntity(expr: 'repository.find(store_id)')] Store $store): Response
	{
		return $this->renderIndex($store);
	}

	#[Route('/new', name: 'new', methods: ['GET', 'POST'])]
	#[IsGranted('storefront.integration.manage')]
	public function new(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store): Response
	{
		$integration = (new StorefrontIntegration())->setStore($store);
		$form = $this->createForm(StorefrontIntegrationType::class, $integration, ['method' => 'POST']);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid() && $this->applyAllowlists($form, $integration)) {
			$credentials = $this->manager->create($integration, $store);
			$this->rememberCredentials($request, $integration, $credentials);

			return $this->redirectToRoute('app_admin_storefront_integration_credentials', [
				'store_id' => $store->getId(),
				'id' => $integration->getId(),
			]);
		}

		return $this->render('admin/storefront_integration/form.html.twig', [
			'store' => $store,
			'entity' => $integration,
			'form' => $form,
		]);
	}

	#[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
	#[IsGranted('storefront.integration.manage')]
	public function edit(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		StorefrontIntegration $integration,
	): Response {
		$this->denyOutsideStore($integration, $store);
		if ($integration->isRevoked()) {
			throw $this->createNotFoundException();
		}

		$form = $this->createForm(StorefrontIntegrationType::class, $integration, ['method' => 'POST']);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $this->rejectStaleForm($form, $integration, $this->concurrencyGuard)) {
			return $this->renderForm($store, $integration, $form, Response::HTTP_CONFLICT);
		}

		if ($form->isSubmitted() && $form->isValid() && $this->applyAllowlists($form, $integration)) {
			try {
				$this->manager->update($integration);
			} catch (ConcurrencyConflictException $exception) {
				$form->addError(new FormError($exception->getMessage()));

				return $this->renderForm($store, $integration, $form, Response::HTTP_CONFLICT);
			}

			return $this->redirectToRoute('app_admin_storefront_integration_index', ['store_id' => $store->getId()]);
		}

		return $this->renderForm($store, $integration, $form);
	}

	#[Route('/{id}/rotate-token', name: 'rotate_token', methods: ['POST'])]
	#[IsGranted('storefront.integration.rotate')]
	public function rotateToken(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store, StorefrontIntegration $integration): Response
	{
		$this->denyOutsideStore($integration, $store);
		$this->assertCsrf($request, 'rotate_storefront_token_' . $integration->getId());
		try {
			$credentials = $this->manager->rotateAccessToken($integration);
		} catch (ConcurrencyConflictException) {
			$this->addFlash('danger', 'storefront.integration.message.conflict');

			return $this->renderIndex($store, Response::HTTP_CONFLICT);
		} catch (RuntimeException) {
			$this->addFlash('danger', 'storefront.integration.message.change_failed');

			return $this->renderIndex($store, Response::HTTP_UNPROCESSABLE_ENTITY);
		}
		$this->rememberCredentials($request, $integration, $credentials);

		return $this->redirectToRoute('app_admin_storefront_integration_credentials', ['store_id' => $store->getId(), 'id' => $integration->getId()]);
	}

	#[Route('/{id}/rotate-webhook-secret', name: 'rotate_webhook_secret', methods: ['POST'])]
	#[IsGranted('storefront.integration.rotate')]
	public function rotateWebhookSecret(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store, StorefrontIntegration $integration): Response
	{
		$this->denyOutsideStore($integration, $store);
		$this->assertCsrf($request, 'rotate_storefront_webhook_' . $integration->getId());
		try {
			$credentials = $this->manager->rotateWebhookSecret($integration);
		} catch (ConcurrencyConflictException) {
			$this->addFlash('danger', 'storefront.integration.message.conflict');

			return $this->renderIndex($store, Response::HTTP_CONFLICT);
		} catch (RuntimeException) {
			$this->addFlash('danger', 'storefront.integration.message.change_failed');

			return $this->renderIndex($store, Response::HTTP_UNPROCESSABLE_ENTITY);
		}
		$this->rememberCredentials($request, $integration, $credentials);

		return $this->redirectToRoute('app_admin_storefront_integration_credentials', ['store_id' => $store->getId(), 'id' => $integration->getId()]);
	}

	#[Route('/{id}/revoke', name: 'revoke', methods: ['POST'])]
	#[IsGranted('storefront.integration.revoke')]
	public function revoke(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store, StorefrontIntegration $integration): Response
	{
		$this->denyOutsideStore($integration, $store);
		$this->assertCsrf($request, 'revoke_storefront_integration_' . $integration->getId());
		try {
			$this->manager->revoke($integration);
		} catch (ConcurrencyConflictException) {
			$this->addFlash('danger', 'storefront.integration.message.conflict');

			return $this->renderIndex($store, Response::HTTP_CONFLICT);
		}

		return $this->redirectToRoute('app_admin_storefront_integration_index', ['store_id' => $store->getId()]);
	}

	#[Route('/{id}/credentials', name: 'credentials', methods: ['GET'])]
	public function credentials(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store, StorefrontIntegration $integration): Response
	{
		$this->denyOutsideStore($integration, $store);
		$payload = $request->getSession()->remove(self::REVEAL_SESSION_KEY);
		if (!is_array($payload) || ($payload['integrationId'] ?? null) !== $integration->getId()) {
			return $this->redirectToRoute('app_admin_storefront_integration_index', ['store_id' => $store->getId()]);
		}

		$response = $this->render('admin/storefront_integration/credentials.html.twig', [
			'store' => $store,
			'entity' => $integration,
			'access_token' => $payload['accessToken'] ?? null,
			'webhook_secret' => $payload['webhookSecret'] ?? null,
		]);
		$response->setPrivate();
		$response->headers->set('Cache-Control', 'no-store, private');
		$response->headers->set('Pragma', 'no-cache');

		return $response;
	}

	private function applyAllowlists(\Symfony\Component\Form\FormInterface $form, StorefrontIntegration $integration): bool
	{
		try {
			$integration
				->setAllowedIps($this->allowlistParser->parseIps((string) $form->get('allowedIpsText')->getData()))
				->setAllowedOrigins($this->allowlistParser->parseOrigins((string) $form->get('allowedOriginsText')->getData()));
		} catch (InvalidArgumentException $exception) {
			$form->addError(new FormError($exception->getMessage()));

			return false;
		}

		return true;
	}

	private function rememberCredentials(Request $request, StorefrontIntegration $integration, StorefrontCredentials $credentials): void
	{
		$request->getSession()->set(self::REVEAL_SESSION_KEY, [
			'integrationId' => $integration->getId(),
			'accessToken' => $credentials->accessToken !== '' ? $credentials->accessToken : null,
			'webhookSecret' => $credentials->webhookSecret,
		]);
	}

	private function assertCsrf(Request $request, string $tokenId): void
	{
		if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
			throw $this->createAccessDeniedException();
		}
	}

	private function denyOutsideStore(StorefrontIntegration $integration, Store $store): void
	{
		if ($integration->getStore()?->getId() !== $store->getId()) {
			throw $this->createNotFoundException();
		}
	}

	private function renderForm(Store $store, StorefrontIntegration $integration, \Symfony\Component\Form\FormInterface $form, int $status = Response::HTTP_OK): Response
	{
		return $this->render('admin/storefront_integration/form.html.twig', [
			'store' => $store,
			'entity' => $integration,
			'form' => $form,
		], new Response(status: $status));
	}

	private function renderIndex(Store $store, int $status = Response::HTTP_OK): Response
	{
		return $this->render('admin/storefront_integration/index.html.twig', [
			'store' => $store,
			'integrations' => $this->manager->getRepository()->findBy(
				['store' => $store],
				['name' => 'ASC', 'id' => 'ASC'],
			),
		], new Response(status: $status));
	}
}
