<?php

namespace App\Controller\Admin;

use App\Entity\ProductFeed;
use App\Entity\Store;
use App\Enum\ActiveStatusEnum;
use App\Form\Admin\Type\ProductFeedType;
use App\Manager\ProductFeedManager;
use App\Tools\AbstractAdvancedController;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/store/{store_id}/product-feed', name: 'app_admin_product_feed_'), IsGranted('product_feed.view')]
final class ProductFeedController extends AbstractAdvancedController
{
	private const string REVEAL_SESSION_KEY = 'product_feed.reveal';

	public function __construct(private readonly ProductFeedManager $manager)
	{
	}

	#[Route('/', name: 'index', methods: ['GET'])]
	public function index(#[MapEntity(expr: 'repository.find(store_id)')] Store $store): Response
	{
		return $this->render('admin/product_feed/index.html.twig', [
			'store' => $store,
			'feeds' => $this->manager->getRepository()->findByStore($store),
		]);
	}

	#[Route('/new', name: 'new', methods: ['GET', 'POST'])]
	#[IsGranted('product_feed.manage')]
	public function new(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store): Response
	{
		$feed = (new ProductFeed())->setStore($store);
		$form = $this->createForm(ProductFeedType::class, $feed, ['method' => 'POST']);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			$token = $this->manager->create($feed, $store);

			return $this->redirectToLink($request, $store, $feed, $token);
		}

		return $this->render('admin/product_feed/form.html.twig', [
			'store' => $store,
			'form' => $form,
		]);
	}

	#[Route('/{id}/rotate', name: 'rotate', methods: ['POST'])]
	#[IsGranted('product_feed.manage')]
	public function rotate(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store, ProductFeed $feed): Response
	{
		$this->denyOutsideStore($feed, $store);
		$this->assertCsrf($request, 'rotate_product_feed_' . $feed->getId());

		return $this->redirectToLink($request, $store, $feed, $this->manager->rotateToken($feed));
	}

	#[Route('/{id}/status', name: 'status', methods: ['POST'])]
	#[IsGranted('product_feed.manage')]
	public function status(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store, ProductFeed $feed): Response
	{
		$this->denyOutsideStore($feed, $store);
		$this->assertCsrf($request, 'status_product_feed_' . $feed->getId());

		$status = ActiveStatusEnum::tryFrom((string) $request->request->get('status'));
		if ($status === null || !in_array($status, ActiveStatusEnum::userSelectableCases(), true)) {
			throw $this->createNotFoundException();
		}

		$this->manager->changeStatus($feed, $status);

		return $this->redirectToRoute('app_admin_product_feed_index', ['store_id' => $store->getId()]);
	}

	#[Route('/{id}/link', name: 'link', methods: ['GET'])]
	#[IsGranted('product_feed.manage')]
	public function link(Request $request, #[MapEntity(expr: 'repository.find(store_id)')] Store $store, ProductFeed $feed): Response
	{
		$this->denyOutsideStore($feed, $store);
		$payload = $request->getSession()->remove(self::REVEAL_SESSION_KEY);
		if (!is_array($payload) || ($payload['feedId'] ?? null) !== $feed->getId()) {
			return $this->redirectToRoute('app_admin_product_feed_index', ['store_id' => $store->getId()]);
		}

		$response = $this->render('admin/product_feed/link.html.twig', [
			'store' => $store,
			'entity' => $feed,
			'token' => (string) $payload['token'],
		]);
		$response->setPrivate();
		$response->headers->set('Cache-Control', 'no-store, private');
		$response->headers->set('Pragma', 'no-cache');

		return $response;
	}

	/** Keeps the plaintext token in the session only until the one-time link page is opened. */
	private function redirectToLink(Request $request, Store $store, ProductFeed $feed, string $token): Response
	{
		$request->getSession()->set(self::REVEAL_SESSION_KEY, ['feedId' => $feed->getId(), 'token' => $token]);

		return $this->redirectToRoute('app_admin_product_feed_link', ['store_id' => $store->getId(), 'id' => $feed->getId()]);
	}

	private function assertCsrf(Request $request, string $tokenId): void
	{
		if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
			throw $this->createAccessDeniedException();
		}
	}

	private function denyOutsideStore(ProductFeed $feed, Store $store): void
	{
		if ($feed->getStore()?->getId() !== $store->getId()) {
			throw $this->createNotFoundException();
		}
	}
}
