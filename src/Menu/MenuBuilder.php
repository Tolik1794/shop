<?php

namespace App\Menu;

use Knp\Menu\FactoryInterface;
use Knp\Menu\ItemInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class MenuBuilder
{
	public function __construct(
		private readonly FactoryInterface $factory,
		private readonly RequestStack $requestStack,
		private readonly TranslatorInterface $translator,
		private readonly AuthorizationCheckerInterface $authorizationChecker,
	)
	{
	}

	public function mainAdminMenu(array $options): ItemInterface
	{
		$menu = $this->factory->createItem('mainAdmin', [
			'childrenAttributes' => [
				'class' => 'sidebar-nav',
			],
		]);

		$this->addSidebarLink($menu, 'store.view', 'admin.menu.stores', 'admin_store_index', $this->routeParameters(), 'fa-store');
		$this->addSidebarLink($menu, 'user.view', 'admin.menu.managers', 'admin_user_index', $this->routeParameters(), 'fa-users');
		$this->addSidebarLink($menu, 'rbac.view', 'admin.menu.access_groups', 'admin_user_group_index', $this->routeParameters(), 'fa-user-shield');
		$this->addSidebarLink($menu, 'tax.settings.manage', 'admin.menu.legal_entities', 'admin_legal_entity_index', $this->routeParameters(), 'fa-building');
		$this->addSidebarLink($menu, 'tax.view', 'admin.menu.tax_control', 'admin_tax_control_index', $this->routeParameters(), 'fa-chart-pie');
		$this->addSidebarLink($menu, 'tax.view', 'admin.menu.tax_accruals', 'admin_tax_accrual_index', $this->routeParameters(), 'fa-calendar-check');
		$this->addSidebarLink($menu, 'tax.view', 'admin.menu.tax_reports', 'admin_tax_report_index', $this->routeParameters(), 'fa-file-lines');
		$this->addSidebarLink($menu, 'tax.view', 'admin.menu.tax_income', 'admin_tax_income_index', $this->routeParameters(), 'fa-coins');
		$this->addSidebarLink($menu, 'documentation.view', 'admin.menu.help', 'admin_documentation_index', $this->routeParameters(), 'fa-book');

		return $menu;
	}

	public function mainAdminStoreMenu(array $options): ItemInterface
	{
		$storeId = $this->requestStack->getCurrentRequest()?->attributes->get('store_id');
		$routeParameters = $this->routeParameters(['store_id' => $storeId]);

		$menu = $this->factory->createItem('mainAdminStore', [
			'childrenAttributes' => [
				'class' => 'sidebar-nav',
			],
		]);

		$this->addSidebarLink($menu, 'dashboard.view', 'admin.menu.dashboard', 'admin_store_main', $routeParameters, 'fa-gauge-high');

		$sales = $this->createSidebarGroup('admin.menu.sales', 'fa-cash-register', 'menu-sales');
		$this->addSidebarLink($sales, 'order.view', 'admin.menu.orders', 'app_admin_order_index', $routeParameters, 'fa-cart-shopping');
		$this->addSidebarLink($sales, 'customer.view', 'admin.menu.customers', 'app_admin_customer_index', $routeParameters, 'fa-address-book');
		$this->addSidebarLink($sales, 'payment.view', 'admin.menu.payments', 'app_admin_payment_index', $routeParameters, 'fa-money-bill-wave');
		$this->addSidebarLink($sales, 'product_discount.view', 'admin.menu.discounts', 'app_admin_product_discount_index', $routeParameters, 'fa-percent');
		$this->addSidebarGroup($menu, $sales);

		$procurement = $this->createSidebarGroup('admin.menu.procurement', 'fa-basket-shopping', 'menu-procurement');
		$this->addSidebarLink($procurement, 'purchase.view', 'admin.menu.purchases', 'app_admin_purchase_index', $routeParameters, 'fa-file-invoice');
		$this->addSidebarLink($procurement, 'supplier.view', 'admin.menu.suppliers', 'app_admin_supplier_index', $routeParameters, 'fa-truck');
		$this->addSidebarGroup($menu, $procurement);

		$production = $this->createSidebarGroup('admin.menu.production', 'fa-industry', 'menu-production');
		$this->addSidebarLink($production, 'production_order.view', 'admin.menu.production_orders', 'app_admin_production_order_index', $routeParameters, 'fa-industry');
		$this->addSidebarLink($production, 'production_recipe.view', 'admin.menu.production_recipes', 'app_admin_production_recipe_index', $routeParameters, 'fa-list-check');
		$this->addSidebarGroup($menu, $production);

		$warehouse = $this->createSidebarGroup('admin.menu.warehouse', 'fa-boxes-stacked', 'menu-warehouse');
		$this->addSidebarLink($warehouse, 'inventory_document.view', 'admin.menu.inventory_documents', 'app_admin_inventory_document_index', $routeParameters, 'fa-clipboard-list');
		$this->addSidebarLink($warehouse, 'warehouse.view', 'admin.menu.warehouses', 'app_admin_warehouse_index', $routeParameters, 'fa-warehouse');
		$this->addSidebarLink($warehouse, 'inventory_reason.manage', 'admin.menu.inventory_reasons', 'app_admin_inventory_reason_index', $routeParameters, 'fa-circle-question');
		$this->addSidebarLink($warehouse, 'delivery.carrier.view', 'admin.menu.delivery_carriers', 'app_admin_delivery_carrier_index', $routeParameters, 'fa-truck-fast');
		$this->addSidebarGroup($menu, $warehouse);

		$catalog = $this->createSidebarGroup('admin.menu.catalog', 'fa-shapes', 'menu-catalog');
		$this->addSidebarLink($catalog, 'product.view', 'admin.menu.products', 'admin_product_index', $routeParameters, 'fa-box-open');
		$this->addSidebarLink($catalog, 'category.manage', 'admin.menu.categories', 'admin_category_index', $routeParameters, 'fa-layer-group');
		$this->addSidebarLink($catalog, 'unit.manage', 'admin.menu.units', 'app_admin_unit_index', $routeParameters, 'fa-ruler-combined');
		$this->addSidebarLink($catalog, 'product_feed.view', 'admin.menu.product_feeds', 'app_admin_product_feed_index', $routeParameters, 'fa-rss');
		$this->addSidebarLink($catalog, 'sales_channel.view', 'sales_channel.title', 'app_admin_sales_channel_index', $routeParameters, 'fa-store');
		$this->addSidebarGroup($menu, $catalog);

		$system = $this->createSidebarGroup('admin.menu.system', 'fa-gears', 'menu-system');
		$this->addSidebarLink($system, 'customer_label.view', 'admin.menu.customer_labels', 'app_admin_customer_label_index', $routeParameters, 'fa-tags');
		$this->addSidebarLink($system, 'storefront.integration.view', 'admin.menu.storefront_integrations', 'app_admin_storefront_integration_index', $routeParameters, 'fa-link');
		$this->addSidebarLink($system, 'exchange_rate.manage', 'admin.menu.exchange_rates', 'app_admin_exchange_rate_index', $routeParameters, 'fa-money-bill-transfer');
		$this->addSidebarLink($system, 'external_api_request.view', 'admin.menu.external_api_requests', 'app_admin_external_api_request_index', $routeParameters, 'fa-plug-circle-bolt');
		$this->addSidebarLink($system, 'documentation.view', 'admin.menu.help', 'admin_documentation_index', $this->routeParameters(), 'fa-book');
		$this->addSidebarGroup($menu, $system);

		return $menu;
	}

	public function userAdminMenu(array $options): ItemInterface
	{
		$menu = $this->factory->createItem('userAdmin', [
			'childrenAttributes' => [
				'class' => 'sidebar-nav',
			],
		]);

		$menu->addChild($this->trans('admin.menu.profile'), [
			'route' => 'admin_user_profile',
			'routeParameters' => $this->routeParameters(),
		]);

		$menu->addChild('')
			->setLabel('<div class="dropdown-divider"></div>')
			->setExtra('safe_label', true);

		$menu->addChild($this->trans('admin.menu.logout'), [
			'route' => 'app_logout',
			'routeParameters' => $this->routeParameters(),
		]);

		foreach ($menu as $item) {
			$item->setLinkAttribute('class', 'dropdown-item');
		}

		return $menu;
	}

	private function createSidebarGroup(string $label, string $icon, string $collapseId, string $parent = 'sidebar'): ItemInterface
	{
		$group = $this->factory->createItem($this->trans($label), [
			'uri' => '#',
			'attributes' => [
				'class' => 'sidebar-item',
			],
			'linkAttributes' => [
				'data-bs-target' => '#' . $collapseId,
				'data-bs-toggle' => 'collapse',
				'aria-expanded' => 'false',
				'class' => 'sidebar-link collapsed',
			],
			'childrenAttributes' => [
				'class' => 'sidebar-dropdown list-unstyled collapse',
				'id' => $collapseId,
				'data-bs-parent' => $parent,
			],
		]);
		$group->setExtra('icon', $icon);

		return $group;
	}

	private function addSidebarGroup(ItemInterface $menu, ItemInterface $group): void
	{
		if ($group->count() > 0) {
			$menu->addChild($group);
		}
	}

	/**
	 * @param array<string, mixed> $routeParameters
	 */
	private function addSidebarLink(ItemInterface $menu, string $permission, string $label, string $route, array $routeParameters, string $icon): void
	{
		if (!$this->authorizationChecker->isGranted($permission)) {
			return;
		}

		$item = $menu->addChild($this->trans($label), [
			'route' => $route,
			'routeParameters' => $routeParameters,
			'attributes' => [
				'class' => 'sidebar-item',
			],
			'linkAttributes' => [
				'class' => 'sidebar-link',
			],
		]);
		$item->setExtra('icon', $icon);
	}

	/**
	 * @param array<string, mixed> $parameters
	 * @return array<string, mixed>
	 */
	private function routeParameters(array $parameters = []): array
	{
		$locale = $this->requestStack->getCurrentRequest()?->attributes->get('_locale');

		return $locale ? array_replace($parameters, ['_locale' => $locale]) : $parameters;
	}

	private function trans(string $key): string
	{
		return $this->translator->trans($key);
	}
}
