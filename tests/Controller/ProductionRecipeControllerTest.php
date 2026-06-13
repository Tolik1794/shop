<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Permission;
use App\Entity\Product;
use App\Entity\ProductionOrder;
use App\Entity\ProductionOrderStatus;
use App\Entity\ProductionRecipe;
use App\Entity\ProductionRecipeItem;
use App\Entity\Store;
use App\Entity\Unit;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use App\Entity\User\UserPermissionOverride;
use App\Enum\ActiveStatusEnum;
use App\Enum\PermissionOverrideEffect;
use App\Enum\ProductKindEnum;
use App\Manager\ProductionManager;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class ProductionRecipeControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$this->client->loginUser($this->createUser('production-recipe-admin-' . uniqid() . '@example.com'));
	}

	public function testEditFormDisplaysSavedRecipeItemValues(): void
	{
		[$store, $recipe, $material] = $this->createRecipe('recipe-edit-' . uniqid());

		$this->client->request('GET', sprintf('/admin/store/%d/production/recipe/%d/edit', $store->getId(), $recipe->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.navbar-page-header__title', 'Edit production recipe');
		self::assertSelectorTextContains('.navbar-page-header__subtitle', $recipe->getProduct()?->getName());
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Production recipes');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', $recipe->getName());
		self::assertSelectorNotExists('main.content h1');
		self::assertSelectorExists('main.production-recipe-form.collection-form');
		self::assertSelectorExists('#production-recipe-form > .form-actions');
		self::assertSelectorTextContains('.form-actions', 'Save');
		self::assertSelectorTextContains('.form-actions', 'Save and continue');
		self::assertSelectorTextContains('.form-actions', 'Cancel');
		self::assertSelectorExists('.production-recipe-item.collection-form-entry');
		self::assertSelectorExists('.production-recipe-item.collection-form-entry--persisted[data-collection-entry-state="persisted"]');
		self::assertSelectorExists('template .production-recipe-item.collection-form-entry--new[data-collection-entry-state="new"]');
		self::assertSelectorExists('.production-recipe-item > .collection-form-entry__remove[data-action="production-form#removeEntry"]');
		self::assertSelectorExists('.collection-form-entry__top-row .collection-form-entry__field--primary');
		self::assertSelectorExists('.collection-form-entry__numbers-row .collection-form-entry__field--quantity');
		self::assertSelectorCount(1, '.collection-form-entry-list .collection-form-entry__numbers-row .collection-form-entry__field--number');
		self::assertSelectorExists('.collection-form-summary [data-production-form-target~="summaryEntryCount"]');
		self::assertSelectorTextContains('.collection-form-summary', 'Material count');
		self::assertSelectorExists(sprintf('select[name="production_recipe[items][0][material]"] option[value="%d"][selected]', $material->getId()));
		self::assertSelectorExists('input[name="production_recipe[items][0][quantity]"][value="2.5"]');
		self::assertSelectorExists('input[name="production_recipe[items][0][wastePercent]"][value="7.50"]');
	}

	public function testNewFormUsesSharedCollectionPattern(): void
	{
		$store = $this->createStore('recipe-new-layout-' . uniqid());
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/production/recipe/new', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.navbar-page-header__title', 'New production recipe');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'New');
		self::assertSelectorNotExists('main.content h1');
		self::assertSelectorExists('#production-recipe-form > .form-actions');
		self::assertSelectorTextContains('button[data-action="production-form#addEntry"]', 'Add material');
		self::assertSelectorExists('.collection-form-entry-list[data-production-form-target~="entries"]');
		self::assertSelectorExists('.collection-form-summary__empty[data-production-form-target~="summaryEmpty"]');
		self::assertSelectorExists('.collection-form-summary__content[data-production-form-target~="summaryContent"]');
		self::assertSelectorExists('template[data-production-form-target~="prototype"] .collection-form-entry--new[data-collection-entry-state="new"]');
		self::assertSelectorNotExists('template[data-production-form-target~="prototype"] .collection-form-entry--persisted');
	}

	public function testEditAcceptsOutputSelectedThroughAjaxSearch(): void
	{
		[$store, $recipe, $material] = $this->createRecipe('recipe-ajax-output-' . uniqid());
		$newOutput = $this->createProduct($store, 'New AJAX output ' . uniqid(), ProductKindEnum::FINISHED_PRODUCT, true);
		$this->entityManager->flush();
		$recipeId = (int) $recipe->getId();
		$newOutputId = (int) $newOutput->getId();
		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/production/recipe/%d/edit', $store->getId(), $recipe->getId()));
		$token = $crawler->filter('input[name="production_recipe[_token]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/production/recipe/%d/edit', $store->getId(), $recipe->getId()), [
			'production_recipe' => [
				'name' => $recipe->getName(),
				'product' => $newOutputId,
				'isDefault' => '0',
				'status' => 'active',
				'items' => [[
					'material' => $material->getId(),
					'quantity' => '2.5',
					'wastePercent' => '7.5',
				]],
				'_token' => $token,
			],
		]);

		self::assertResponseRedirects();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$savedRecipe = $this->entityManager->getRepository(ProductionRecipe::class)->find($recipeId);
		self::assertInstanceOf(ProductionRecipe::class, $savedRecipe);
		self::assertSame($newOutputId, $savedRecipe->getProduct()?->getId());
	}

	public function testCompletedProductionLocksRecipeEditing(): void
	{
		[$store, $recipe] = $this->createRecipe('recipe-locked-' . uniqid());
		$order = (new ProductionOrder())
			->setStore($store)
			->setProduct($recipe->getProduct())
			->setRecipe($recipe)
			->setStatus(ProductionOrderStatus::COMPLETED)
			->setPlannedQuantity('1.0000')
			->setCompletedQuantity('1.0000')
			->setCompletedAt(new DateTimeImmutable());
		$this->entityManager->persist($order);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/production/recipe/%d/edit', $store->getId(), $recipe->getId()));
		self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

		$this->client->request('GET', sprintf('/admin/store/%d/production/recipe/%d/show', $store->getId(), $recipe->getId()));
		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.alert-info', 'Production recipe cannot be changed after completed production.');
		self::assertSelectorNotExists(sprintf('a[href*="/production/recipe/%d/edit"]', $recipe->getId()));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Production recipe cannot be changed after completed production.');
		static::getContainer()->get(ProductionManager::class)->saveRecipe($recipe);
	}

	public function testCompletedProductionLocksRecipeDeletion(): void
	{
		[$store, $recipe] = $this->createRecipe('recipe-delete-locked-' . uniqid());
		$order = (new ProductionOrder())
			->setStore($store)
			->setProduct($recipe->getProduct())
			->setRecipe($recipe)
			->setStatus(ProductionOrderStatus::COMPLETED)
			->setPlannedQuantity('1.0000')
			->setCompletedQuantity('1.0000')
			->setCompletedAt(new DateTimeImmutable());
		$this->entityManager->persist($order);
		$this->entityManager->flush();

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Production recipe cannot be deleted after completed production.');
		static::getContainer()->get(ProductionManager::class)->delete($recipe);
	}

	public function testCanceledProductionDoesNotLockRecipeEditing(): void
	{
		[$store, $recipe] = $this->createRecipe('recipe-canceled-' . uniqid());
		$order = (new ProductionOrder())
			->setStore($store)
			->setProduct($recipe->getProduct())
			->setRecipe($recipe)
			->setStatus(ProductionOrderStatus::CANCELED)
			->setPlannedQuantity('1.0000')
			->setCanceledAt(new DateTimeImmutable());
		$this->entityManager->persist($order);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/production/recipe/%d/edit', $store->getId(), $recipe->getId()));

		self::assertResponseIsSuccessful();
	}

	public function testSetDefaultUnsetsPreviousDefault(): void
	{
		[$store, $recipe] = $this->createRecipe('recipe-default-' . uniqid());
		$recipe->setIsDefault(true);
		$secondRecipe = (new ProductionRecipe())
			->setStore($store)
			->setProduct($recipe->getProduct())
			->setName('Second recipe ' . uniqid());
		$this->entityManager->persist($secondRecipe);
		$this->entityManager->flush();
		$firstId = (int) $recipe->getId();
		$secondId = (int) $secondRecipe->getId();

		$token = $this->quickActionToken($store->getId(), $secondId, 'set-default');
		$this->client->request('POST', sprintf('/admin/store/%d/production/recipe/%d/set-default', $store->getId(), $secondId), [
			'_token' => $token,
		]);

		self::assertResponseRedirects();
		$this->entityManager->clear();
		$repository = $this->entityManager->getRepository(ProductionRecipe::class);
		self::assertFalse($repository->find($firstId)?->isDefault());
		self::assertTrue($repository->find($secondId)?->isDefault());
	}

	public function testSetDefaultWorksOnLockedRecipe(): void
	{
		[$store, $recipe] = $this->createLockedRecipe('recipe-default-locked-' . uniqid());
		$recipeId = (int) $recipe->getId();

		$token = $this->quickActionToken($store->getId(), $recipeId, 'set-default');
		$this->client->request('POST', sprintf('/admin/store/%d/production/recipe/%d/set-default', $store->getId(), $recipeId), [
			'_token' => $token,
		]);

		self::assertResponseRedirects();
		$this->entityManager->clear();
		self::assertTrue($this->entityManager->getRepository(ProductionRecipe::class)->find($recipeId)?->isDefault());
	}

	public function testDeactivateAndActivateWorkOnLockedRecipe(): void
	{
		[$store, $recipe] = $this->createLockedRecipe('recipe-status-locked-' . uniqid());
		$recipeId = (int) $recipe->getId();

		$token = $this->quickActionToken($store->getId(), $recipeId, 'deactivate');
		$this->client->request('POST', sprintf('/admin/store/%d/production/recipe/%d/deactivate', $store->getId(), $recipeId), [
			'_token' => $token,
		]);

		self::assertResponseRedirects();
		$this->entityManager->clear();
		self::assertSame(ActiveStatusEnum::INACTIVE, $this->entityManager->getRepository(ProductionRecipe::class)->find($recipeId)?->getStatus());

		$token = $this->quickActionToken($store->getId(), $recipeId, 'activate');
		$this->client->request('POST', sprintf('/admin/store/%d/production/recipe/%d/activate', $store->getId(), $recipeId), [
			'_token' => $token,
		]);

		self::assertResponseRedirects();
		$this->entityManager->clear();
		self::assertSame(ActiveStatusEnum::ACTIVE, $this->entityManager->getRepository(ProductionRecipe::class)->find($recipeId)?->getStatus());
	}

	public function testLockedRecipeShowStillRendersQuickActionButtons(): void
	{
		[$store, $recipe] = $this->createLockedRecipe('recipe-locked-buttons-' . uniqid());

		$this->client->request('GET', sprintf('/admin/store/%d/production/recipe/%d/show', $store->getId(), $recipe->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorNotExists(sprintf('a[href*="/production/recipe/%d/edit"]', $recipe->getId()));
		self::assertSelectorExists('.card-body form[action$="/set-default"] input.form-check-input[type="checkbox"]');
		self::assertSelectorExists('.card-body form[action$="/deactivate"] input.form-check-input[type="checkbox"][checked]');
	}

	public function testQuickActionReturnsJsonFragments(): void
	{
		[$store, $recipe] = $this->createRecipe('recipe-json-' . uniqid());
		$recipeId = (int) $recipe->getId();

		$token = $this->quickActionToken($store->getId(), $recipeId, 'set-default');
		$this->client->request(
			'POST',
			sprintf('/admin/store/%d/production/recipe/%d/set-default', $store->getId(), $recipeId),
			['_token' => $token],
			[],
			['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
		);

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('success', $data['flashes'][0]['type'] ?? null);
		self::assertStringContainsString('data-card-id="' . $recipeId . '"', $data['fragments']['card']);
		self::assertStringContainsString('id="' . $recipeId . '"', $data['fragments']['row']);
	}

	public function testQuickActionRejectsInvalidCsrfToken(): void
	{
		[$store, $recipe] = $this->createRecipe('recipe-csrf-' . uniqid());
		$recipeId = (int) $recipe->getId();

		$this->client->request(
			'POST',
			sprintf('/admin/store/%d/production/recipe/%d/set-default', $store->getId(), $recipeId),
			['_token' => 'invalid'],
			[],
			['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
		);

		self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('danger', $data['flashes'][0]['type'] ?? null);
		$this->entityManager->clear();
		self::assertFalse($this->entityManager->getRepository(ProductionRecipe::class)->find($recipeId)?->isDefault());
	}

	public function testQuickActionDeniedForRecipeOutsideStore(): void
	{
		[, $recipe] = $this->createRecipe('recipe-foreign-' . uniqid());
		$otherStore = $this->createStore('recipe-other-store-' . uniqid());
		$this->entityManager->flush();

		$this->client->request('POST', sprintf('/admin/store/%d/production/recipe/%d/set-default', $otherStore->getId(), $recipe->getId()), [
			'_token' => 'anything',
		]);

		self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
	}

	public function testQuickActionsRequireManagePermission(): void
	{
		[$store, $recipe] = $this->createRecipe('recipe-permission-' . uniqid());
		$user = $this->createUser('production-recipe-limited-' . uniqid() . '@example.com');
		$this->denyPermission($user, 'production_recipe.manage');
		$this->client->loginUser($user);

		$this->client->request('POST', sprintf('/admin/store/%d/production/recipe/%d/set-default', $store->getId(), $recipe->getId()), [
			'_token' => 'anything',
		]);

		self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
	}

	public function testProductionSearchEndpointsApplyContextFilters(): void
	{
		[$store, $recipe, $material] = $this->createRecipe('recipe-search-' . uniqid());
		$output = $recipe->getProduct();
		self::assertInstanceOf(Product::class, $output);

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/production/output-search?q=recipe%%20search',
			$store->getId(),
		));
		self::assertResponseIsSuccessful();
		$outputData = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame($output->getId(), $outputData['results'][0]['id'] ?? null);
		self::assertSame(['more' => false], $outputData['pagination']);

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/production/material-search?q=recipe%%20search',
			$store->getId(),
		));
		self::assertResponseIsSuccessful();
		$materialData = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame($material->getId(), $materialData['results'][0]['id'] ?? null);
		self::assertSame(['more' => false], $materialData['pagination']);
	}

	/**
	 * @return array{Store, ProductionRecipe}
	 */
	private function createLockedRecipe(string $slug): array
	{
		[$store, $recipe] = $this->createRecipe($slug);
		$order = (new ProductionOrder())
			->setStore($store)
			->setProduct($recipe->getProduct())
			->setRecipe($recipe)
			->setStatus(ProductionOrderStatus::COMPLETED)
			->setPlannedQuantity('1.0000')
			->setCompletedQuantity('1.0000')
			->setCompletedAt(new DateTimeImmutable());
		$this->entityManager->persist($order);
		$this->entityManager->flush();

		return [$store, $recipe];
	}

	private function quickActionToken(int $storeId, int $recipeId, string $action): string
	{
		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/production/recipe/%d/show', $storeId, $recipeId));

		return (string) $crawler->filter(sprintf('form[action$="/%s"] input[name="_token"]', $action))->attr('value');
	}

	private function denyPermission(User $user, string $code): void
	{
		$permission = $this->entityManager->getRepository(Permission::class)->findOneBy(['code' => $code]);
		if (!$permission instanceof Permission) {
			$permission = (new Permission())
				->setCode($code)
				->setName($code)
				->setCategory('Production');
			$this->entityManager->persist($permission);
		}

		$user->addPermissionOverride(
			(new UserPermissionOverride())
				->setPermission($permission)
				->setEffect(PermissionOverrideEffect::DENY)
		);
		$this->entityManager->flush();
	}

	/**
	 * @return array{Store, ProductionRecipe, Product}
	 */
	private function createRecipe(string $slug): array
	{
		$store = $this->createStore($slug);
		$output = $this->createProduct($store, 'Output ' . $slug, ProductKindEnum::FINISHED_PRODUCT, true);
		$material = $this->createProduct($store, 'Material ' . $slug, ProductKindEnum::MATERIAL);
		$recipe = (new ProductionRecipe())
			->setStore($store)
			->setProduct($output)
			->setName('Recipe ' . $slug)
			->addItem((new ProductionRecipeItem())
				->setMaterial($material)
				->setQuantity('2.5000')
				->setWastePercent('7.50'));
		$this->entityManager->persist($recipe);
		$this->entityManager->flush();

		return [$store, $recipe, $material];
	}

	private function createProduct(Store $store, string $name, ProductKindEnum $kind, bool $manufacturable = false): Product
	{
		$category = (new Category())->setName('Category ' . uniqid())->setLevel(1)->setStore($store);
		$unit = (new Unit())->setName('Piece ' . uniqid())->setCode('pc' . substr(uniqid(), -4))->setPrecision(1)->setStore($store);
		$product = (new Product())
			->setStore($store)
			->setCategory($category)
			->setUnit($unit)
			->setProductKind($kind)
			->setName($name)
			->setCode('product-' . uniqid())
			->setCanBeSold(true)
			->setCanBePurchased(true)
			->setCanBeManufactured($manufacturable);
		$this->entityManager->persist($category);
		$this->entityManager->persist($unit);
		$this->entityManager->persist($product);

		return $product;
	}

	private function createStore(string $slug): Store
	{
		$currency = $this->entityManager->getRepository(Currency::class)->find('UAH');
		if (!$currency instanceof Currency) {
			$currency = (new Currency())->setCode('UAH')->setName('Ukrainian hryvnia')->setSymbol('UAH')->setDecimalPlaces(2);
			$this->entityManager->persist($currency);
		}

		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setBaseCurrency($currency);
		$this->entityManager->persist($store);

		return $store;
	}

	private function createUser(string $email): User
	{
		$user = (new User())
			->setEmail($email)
			->setNickname(str_replace(['@', '.'], '-', $email))
			->setFirstName('Admin')
			->setLastName('User')
			->setDateOfBirth(new DateTime('1990-01-01'))
			->setPassword('password')
			->setRoles([RoleEnum::ROLE_SUPER_ADMIN->name]);
		$this->entityManager->persist($user);
		$this->entityManager->flush();

		return $user;
	}
}
