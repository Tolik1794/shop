<?php

namespace App\Controller\Admin;

use App\Entity\ProductionRecipe;
use App\Entity\ProductionRecipeItem;
use App\Entity\Store;
use App\Form\Admin\FilterType\ProductionRecipeFilterType;
use App\Form\Admin\Type\ProductionRecipeType;
use App\Enum\ActiveStatusEnum;
use App\Manager\ProductionManager;
use App\Service\FilterFormHandler;
use App\Tools\AbstractAdvancedController;
use Knp\Component\Pager\PaginatorInterface;
use RuntimeException;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/store/{store_id}/production/recipe', name: 'app_admin_production_recipe_'), IsGranted('production_recipe.view')]
class ProductionRecipeController extends AbstractAdvancedController
{
	use QuickActionResponseTrait;

	private const int DEFAULT_PAGE_LIMIT = 20;

	public function __construct(private readonly ProductionManager $productionManager)
	{
	}

	#[Route('/', name: 'index', methods: ['GET'])]
	public function index(
		PaginatorInterface $paginator,
		Request $request,
		FilterFormHandler $filterFormHandler,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
	): Response
	{
		$queryBuilder = $this->productionManager->getRecipeRepository()->findAvailableByStoreQB($store);
		$filterForm = $this->createForm(ProductionRecipeFilterType::class)->handleRequest($request);

		if ($filterForm->isSubmitted() && $filterForm->isValid()) {
			$filterFormHandler->handleFilterForm($filterForm, $queryBuilder);
		}

		$page = $request->query->getInt('page', 1);

		if ($page < 1) return $this->redirectToFirstPage();

		$pagination = $paginator->paginate($queryBuilder, $page, options: [
			'defaultSortFieldName' => ['productionRecipe.id'],
			'defaultSortDirection' => 'desc',
		]);

		if ($pagination->count() === 0 && $pagination->getTotalItemCount() > 0) {
			return $this->redirectToLastPage($pagination);
		}

		$recipe = $request->query->get('id')
			? $this->productionManager->getRecipeRepository()->findOneBy([
				'id' => $request->query->get('id'),
				'store' => $store,
			])
			: $pagination->current();

		return $this->render('admin/production_recipe/index.html.twig', [
			'pagination' => $pagination,
			'first_entity' => $recipe,
			'filter_form' => $filterForm->createView(),
		]);
	}

	#[Route('/new', name: 'new', methods: ['GET', 'POST'])]
	#[IsGranted('production_recipe.manage')]
	public function new(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
	): Response
	{
		$recipe = (new ProductionRecipe())
			->setStore($store)
			->addItem(new ProductionRecipeItem());
		$form = $this->createRecipeForm($recipe, $store);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			try {
				$this->productionManager->saveRecipe($recipe);
			} catch (RuntimeException $exception) {
				$form->addError(new FormError($exception->getMessage()));
			}

			if ($form->isValid()) {
				return $this->stayOrRedirect(
					route: 'app_admin_production_recipe_index',
					parameters: ['store_id' => $store->getId()],
					stayRoute: 'app_admin_production_recipe_edit',
					stayParameters: ['store_id' => $store->getId(), 'id' => $recipe->getId()],
				);
			}
		}

		return $this->renderForm($recipe, $form, null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
	}

	#[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
	#[IsGranted('production_recipe.manage')]
	public function edit(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		ProductionRecipe $recipe,
	): Response
	{
		$this->denyRecipeOutsideStore($recipe, $store);
		if ($this->productionManager->isRecipeLocked($recipe)) {
			throw $this->createAccessDeniedException('Production recipe cannot be changed after completed production.');
		}

		$originalItems = [];
		foreach ($recipe->getItems() as $item) {
			$originalItems[$item->getId()] = $item;
		}

		$form = $this->createRecipeForm($recipe, $store);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			$removedItems = array_filter(
				$originalItems,
				static fn (ProductionRecipeItem $item): bool => !$recipe->getItems()->contains($item),
			);

			try {
				$this->productionManager->saveRecipe($recipe, $removedItems);
			} catch (RuntimeException $exception) {
				$form->addError(new FormError($exception->getMessage()));
			}

			if ($form->isValid()) {
				return $this->stayOrRedirect('app_admin_production_recipe_index', ['store_id' => $store->getId()]);
			}
		}

		return $this->renderForm(
			$recipe,
			$form,
			$this->productionManager->getRecipeRepository()->getIndexPage($recipe, self::DEFAULT_PAGE_LIMIT),
			$form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
		);
	}

	#[Route('/{id}/show', name: 'show', methods: ['GET'])]
	public function show(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		ProductionRecipe $recipe,
	): Response
	{
		$this->denyRecipeOutsideStore($recipe, $store);

		return $this->render('admin/production_recipe/show.html.twig', [
			'entity' => $recipe,
			'query_params' => $request->query->all(),
			'recipe_locked' => $this->productionManager->isRecipeLocked($recipe),
		]);
	}

	#[Route('/{id}/set-default', name: 'set_default', methods: ['POST'])]
	#[IsGranted('production_recipe.manage')]
	public function setDefault(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		ProductionRecipe $recipe,
	): Response
	{
		$this->denyRecipeOutsideStore($recipe, $store);

		if (!$this->isCsrfTokenValid('set_default_production_recipe_' . $recipe->getId(), (string) $request->request->get('_token'))) {
			$this->addFlash('danger', 'Production recipe action token is invalid.');

			return $this->quickActionResponse($request, $store, $recipe, Response::HTTP_UNPROCESSABLE_ENTITY);
		}

		try {
			$this->productionManager->setDefaultRecipe($recipe);
			$this->addFlash('success', 'Production recipe set as default.');
		} catch (RuntimeException $exception) {
			$this->addFlash('danger', $exception->getMessage());

			return $this->quickActionResponse($request, $store, $recipe, Response::HTTP_UNPROCESSABLE_ENTITY);
		}

		return $this->quickActionResponse($request, $store, $recipe);
	}

	#[Route('/{id}/activate', name: 'activate', methods: ['POST'])]
	#[IsGranted('production_recipe.manage')]
	public function activate(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		ProductionRecipe $recipe,
	): Response
	{
		return $this->changeStatus($request, $store, $recipe, ActiveStatusEnum::ACTIVE);
	}

	#[Route('/{id}/deactivate', name: 'deactivate', methods: ['POST'])]
	#[IsGranted('production_recipe.manage')]
	public function deactivate(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		ProductionRecipe $recipe,
	): Response
	{
		return $this->changeStatus($request, $store, $recipe, ActiveStatusEnum::INACTIVE);
	}

	private function changeStatus(Request $request, Store $store, ProductionRecipe $recipe, ActiveStatusEnum $status): Response
	{
		$this->denyRecipeOutsideStore($recipe, $store);
		$tokenId = ($status === ActiveStatusEnum::ACTIVE ? 'activate' : 'deactivate') . '_production_recipe_' . $recipe->getId();

		if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
			$this->addFlash('danger', 'Production recipe action token is invalid.');

			return $this->quickActionResponse($request, $store, $recipe, Response::HTTP_UNPROCESSABLE_ENTITY);
		}

		try {
			$this->productionManager->setRecipeStatus($recipe, $status);
			$this->addFlash('success', $status === ActiveStatusEnum::ACTIVE ? 'Production recipe activated.' : 'Production recipe deactivated.');
		} catch (RuntimeException $exception) {
			$this->addFlash('danger', $exception->getMessage());

			return $this->quickActionResponse($request, $store, $recipe, Response::HTTP_UNPROCESSABLE_ENTITY);
		}

		return $this->quickActionResponse($request, $store, $recipe);
	}

	private function quickActionResponse(Request $request, Store $store, ProductionRecipe $recipe, int $status = Response::HTTP_OK): Response
	{
		if (!$this->wantsQuickActionJson($request)) {
			return $this->redirectToRoute('app_admin_production_recipe_index', [
				'store_id' => $store->getId(),
				'id' => $recipe->getId(),
			]);
		}

		return $this->quickActionJsonResponse($request, [
			'card' => $this->renderView('admin/production_recipe/show.html.twig', [
				'entity' => $recipe,
				'query_params' => $request->query->all(),
				'recipe_locked' => $this->productionManager->isRecipeLocked($recipe),
			]),
			'row' => $this->renderView('admin/production_recipe/_index_row.html.twig', [
				'entity' => $recipe,
				'first_entity' => $recipe,
			]),
		], $status);
	}

	private function createRecipeForm(ProductionRecipe $recipe, Store $store): FormInterface
	{
		return $this->createForm(ProductionRecipeType::class, $recipe, [
			'method' => 'POST',
			'store' => $store,
			'product_ajax_url' => $this->generateUrl('app_api_admin_production_search_output_products', [
				'store_id' => $store->getId(),
			]),
			'material_ajax_url' => $this->generateUrl('app_api_admin_production_search_material_products', [
				'store_id' => $store->getId(),
			]),
			'attr' => [
				'data-select-two-target' => 'form',
			],
		]);
	}

	private function renderForm(ProductionRecipe $recipe, FormInterface $form, ?int $recipeIndexPage, int $status): Response
	{
		$response = $this->render('admin/production_recipe/form.html.twig', [
			'entity' => $recipe,
			'form' => $form,
			'recipe_index_page' => $recipeIndexPage,
		]);
		$response->setStatusCode($status);

		return $response;
	}

	private function denyRecipeOutsideStore(ProductionRecipe $recipe, Store $store): void
	{
		if ($recipe->getStore()?->getId() !== $store->getId()) {
			throw $this->createNotFoundException();
		}
	}
}
