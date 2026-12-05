<?php

namespace App\Security;

final class PermissionCatalog
{
	public const string SYSTEM_ALL = 'system.all';

	public const array PERMISSIONS = [
		self::SYSTEM_ALL => ['System', 'Full system access', 'Allows every permission unless an individual deny override exists.'],
		'rbac.view' => ['Security', 'View groups and permissions', 'Can view RBAC configuration.'],
		'rbac.manage' => ['Security', 'Manage groups and permissions', 'Can manage user groups and permission assignments.'],
		'user.view' => ['Users', 'View users', 'Can open user lists and user profiles.'],
		'user.edit' => ['Users', 'Edit users', 'Can edit user store assignments, groups and permission overrides.'],
		'store.view' => ['Stores', 'View stores', 'Can view assigned stores.'],
		'store.view_all' => ['Stores', 'View all stores', 'Can view every store, ignoring store manager assignment.'],
		'store.create' => ['Stores', 'Create stores', 'Can create new stores.'],
		'store.edit' => ['Stores', 'Edit stores', 'Can edit assigned stores.'],
		'dashboard.view' => ['Dashboard', 'View dashboard', 'Can view store analytics dashboard.'],
		'dashboard.financial' => ['Dashboard', 'View financial analytics', 'Can view revenue, cost and margin analytics.'],
		'dashboard.costs.manage' => ['Dashboard', 'Record operating costs', 'Record store expenses and active work.'],
		'order.view' => ['Orders', 'View orders', 'Can view sales orders.'],
		'order.create' => ['Orders', 'Create orders', 'Can create sales orders.'],
		'order.edit' => ['Orders', 'Edit orders', 'Can edit sales orders.'],
		'order.confirm' => ['Orders', 'Confirm orders', 'Can confirm sales orders.'],
		'order.cancel' => ['Orders', 'Cancel orders', 'Can cancel sales orders.'],
		'order.rollback' => ['Orders', 'Rollback orders', 'Can rollback order status.'],
		'order.ship' => ['Orders', 'Ship orders', 'Can ship order lines.'],
		'order.return' => ['Orders', 'Return order lines', 'Can create customer returns for shipped order lines.'],
		'order.refuse' => ['Orders', 'Refuse order lines', 'Can refuse remaining quantity of an order line and release its reserved stock.'],
		'order.mark_delivered' => ['Orders', 'Mark orders delivered', 'Can mark shipped orders as delivered.'],
		'order.complete' => ['Orders', 'Complete orders', 'Can complete delivered orders.'],
		'order.comment.manage' => ['Orders', 'Manage order comments', 'Can create and manage order comments.'],
		'order.discount.override' => ['Orders', 'Override order discounts', 'Can enter manual discounts and allow below-cost discounted lines.'],
		'order.delivery_payer.manage' => ['Orders', 'Configure delivery payer', 'Can choose who pays for delivery (sender, recipient, third person) on the order. Without it the carrier default is shown read-only.'],
		'purchase.view' => ['Purchases', 'View purchases', 'Can view purchases.'],
		'purchase.create' => ['Purchases', 'Create purchases', 'Can create purchases.'],
		'purchase.edit' => ['Purchases', 'Edit purchases', 'Can edit purchases.'],
		'purchase.order' => ['Purchases', 'Order purchases', 'Can mark purchases as ordered.'],
		'purchase.receive' => ['Purchases', 'Receive purchases', 'Can receive purchased stock.'],
		'purchase.complete' => ['Purchases', 'Complete purchases', 'Can complete purchases.'],
		'purchase.cancel' => ['Purchases', 'Cancel purchases', 'Can cancel purchases.'],
		'payment.view' => ['Payments', 'View payments', 'Can view payments.'],
		'payment.create' => ['Payments', 'Create payments', 'Can create payments.'],
		'payment.reverse' => ['Payments', 'Reverse payments', 'Can reverse payments.'],
		'warehouse.view' => ['Warehouse', 'View warehouses', 'Can view warehouses.'],
		'warehouse.manage' => ['Warehouse', 'Manage warehouses', 'Can create and edit warehouses.'],
		'warehouse_stock.view' => ['Warehouse', 'View stock', 'Can view warehouse stock.'],
		'warehouse_stock.manage' => ['Warehouse', 'Manage stock', 'Can edit warehouse stock.'],
		'inventory_document.view' => ['Inventory', 'View inventory documents', 'Can view stock adjustment, movement and return documents.'],
		'inventory_document.create' => ['Inventory', 'Create inventory documents', 'Can create inventory documents.'],
		'inventory_document.post' => ['Inventory', 'Post inventory documents', 'Can post inventory documents to stock.'],
		'inventory_document.cancel' => ['Inventory', 'Cancel inventory documents', 'Can cancel inventory documents.'],
		'inventory_reason.manage' => ['Inventory', 'Manage inventory reasons', 'Can manage inventory reason dictionary.'],
		'category.manage' => ['Catalog', 'Manage categories', 'Can manage product categories.'],
		'category_parameter.manage' => ['Catalog', 'Manage category parameters', 'Can manage category parameter assignments.'],
		'product.view' => ['Catalog', 'View products', 'Can view products.'],
		'product.manage' => ['Catalog', 'Manage products', 'Can create and edit products.'],
		'product_price.manage' => ['Catalog', 'Manage product prices', 'Can manage product prices.'],
		'pricing.markup.manage' => ['Catalog', 'Manage markup settings', 'Can manage store default markup, category markup overrides and auto price rounding.'],
		'product_discount.view' => ['Catalog', 'View product discounts', 'Can view product discount rules.'],
		'product_discount.manage' => ['Catalog', 'Manage product discounts', 'Can create and edit product discount rules.'],
		'unit.manage' => ['Catalog', 'Manage units', 'Can manage units.'],
		'product_feed.view' => ['Catalog', 'View product feeds', 'Can view product feeds configured for assigned stores.'],
		'product_feed.manage' => ['Catalog', 'Manage product feeds', 'Can create product feeds, rotate their secret links and enable or disable them.'],
		'sales_channel.view' => ['Sales channels', 'View sales channels', 'Can view sales channels for assigned stores.'],
		'sales_channel.manage' => ['Sales channels', 'Manage sales channels', 'Can create and edit sales channel settings.'],
		'sales_channel.credentials' => ['Sales channels', 'Manage sales channel credentials', 'Can configure sales channel credentials.'],
		'sales_channel.sync' => ['Sales channels', 'Check sales channel connections', 'Can test sales channel connections.'],
		'exchange_rate.manage' => ['Settings', 'Manage exchange rates', 'Can manage exchange rates.'],
		'external_api_request.view' => ['System', 'View external API request history', 'Can view external API request history for integrations.'],
		'storefront.integration.view' => ['Storefront', 'View storefront integrations', 'Can view storefront integrations configured for assigned stores.'],
		'storefront.integration.manage' => ['Storefront', 'Manage storefront integrations', 'Can create and edit storefront integrations for assigned stores.'],
		'storefront.integration.rotate' => ['Storefront', 'Rotate storefront secrets', 'Can rotate storefront access tokens and webhook secrets.'],
		'storefront.integration.revoke' => ['Storefront', 'Revoke storefront integrations', 'Can permanently revoke storefront integrations.'],
		'customer.view' => ['Parties', 'View customers', 'Can view customers.'],
		'customer.manage' => ['Parties', 'Manage customers', 'Can manage customers.'],
		'customer_label.view' => ['Parties', 'View customer labels', 'Can view customer labels.'],
		'customer_label.manage' => ['Parties', 'Manage customer labels', 'Can create, edit and archive customer labels.'],
		'supplier.view' => ['Parties', 'View suppliers', 'Can view suppliers.'],
		'supplier.manage' => ['Parties', 'Manage suppliers', 'Can manage suppliers.'],
		'production_recipe.view' => ['Production', 'View production recipes', 'Can view production recipes.'],
		'production_recipe.manage' => ['Production', 'Manage production recipes', 'Can manage production recipes.'],
		'production_order.view' => ['Production', 'View production orders', 'Can view production orders.'],
		'production_order.create' => ['Production', 'Create production orders', 'Can create production orders.'],
		'production_order.edit' => ['Production', 'Edit production orders', 'Can edit production orders.'],
		'production_order.plan' => ['Production', 'Plan production orders', 'Can plan production orders.'],
		'production_order.reserve_materials' => ['Production', 'Reserve materials', 'Can reserve production materials.'],
		'production_order.start' => ['Production', 'Start production', 'Can start production orders.'],
		'production_order.complete' => ['Production', 'Complete production', 'Can complete production orders.'],
		'production_order.cancel' => ['Production', 'Cancel production', 'Can cancel production orders.'],
		'tax.view' => ['Tax', 'View tax module', 'Can view the tax control dashboard, income records, accruals and declaration drafts.'],
		'tax.income.manage' => ['Tax', 'Manage tax income', 'Can create manual income records, reclassify records, generate accruals and mark accruals paid.'],
		'tax.reports.manage' => ['Tax', 'Manage tax reports', 'Can generate declaration drafts, apply manual corrections and manage period lifecycle (close, declare, reopen).'],
		'tax.settings.manage' => ['Tax', 'Manage tax settings', 'Can manage legal entities and tax rate sets.'],
		'delivery.carrier.view' => ['Delivery', 'View delivery carriers', 'Can view delivery carriers configured for a store.'],
		'delivery.carrier.manage' => ['Delivery', 'Manage delivery carriers', 'Can manage carrier accounts, contacts, sending points, shipment defaults and service mapping.'],
		'delivery.carrier.credentials' => ['Delivery', 'Manage carrier credentials', 'Can view the masked state of and change carrier API keys/tokens. Separate from general carrier management so operators can set defaults without seeing keys.'],
		'delivery.dispatch.operate_all' => ['Delivery', 'Operate all warehouses', 'Can create, cancel and refresh declarations for every warehouse, ignoring per-warehouse responsibility.'],
		'delivery.declaration.view' => ['Delivery', 'View shipping declarations', 'Can view generated shipping declarations (waybills).'],
		'delivery.declaration.create' => ['Delivery', 'Generate shipping declarations', 'Can generate shipping declarations for shipment documents, individually or in bulk.'],
		'delivery.declaration.cancel' => ['Delivery', 'Cancel shipping declarations', 'Can cancel generated shipping declarations.'],
		'documentation.view' => ['Help', 'View documentation', 'Can open the admin documentation page and contextual help.'],
	];

	private const array GROUP_PERMISSIONS = [
		'super_admin' => [self::SYSTEM_ALL],
		'admin' => [
			'rbac.view', 'rbac.manage', 'user.view', 'user.edit',
			'store.view', 'store.view_all', 'store.create', 'store.edit',
			'dashboard.view', 'dashboard.financial', 'dashboard.costs.manage',
			'order.view', 'order.create', 'order.edit', 'order.confirm', 'order.cancel', 'order.rollback', 'order.ship', 'order.return', 'order.refuse', 'order.mark_delivered', 'order.complete', 'order.comment.manage', 'order.discount.override', 'order.delivery_payer.manage',
			'purchase.view', 'purchase.create', 'purchase.edit', 'purchase.order', 'purchase.receive', 'purchase.complete', 'purchase.cancel',
			'payment.view', 'payment.create', 'payment.reverse',
			'warehouse.view', 'warehouse.manage', 'warehouse_stock.view', 'warehouse_stock.manage',
			'inventory_document.view', 'inventory_document.create', 'inventory_document.post', 'inventory_document.cancel', 'inventory_reason.manage',
			'category.manage', 'category_parameter.manage', 'product.view', 'product.manage', 'product_price.manage', 'pricing.markup.manage', 'product_discount.view', 'product_discount.manage', 'unit.manage', 'product_feed.view', 'product_feed.manage', 'exchange_rate.manage', 'external_api_request.view',
			'storefront.integration.view', 'storefront.integration.manage', 'storefront.integration.rotate', 'storefront.integration.revoke',
			'sales_channel.view', 'sales_channel.manage', 'sales_channel.credentials', 'sales_channel.sync',
			'customer.view', 'customer.manage', 'customer_label.view', 'customer_label.manage', 'supplier.view', 'supplier.manage',
			'production_recipe.view', 'production_recipe.manage', 'production_order.view', 'production_order.create', 'production_order.edit', 'production_order.plan', 'production_order.reserve_materials', 'production_order.start', 'production_order.complete', 'production_order.cancel',
			'tax.view', 'tax.income.manage', 'tax.reports.manage', 'tax.settings.manage',
			'delivery.carrier.view', 'delivery.carrier.manage', 'delivery.carrier.credentials', 'delivery.dispatch.operate_all', 'delivery.declaration.view', 'delivery.declaration.create', 'delivery.declaration.cancel',
			'documentation.view',
		],
		'store_admin' => [
			'user.view', 'user.edit',
			'store.view', 'store.edit',
			'dashboard.view', 'dashboard.financial', 'dashboard.costs.manage',
			'order.view', 'order.create', 'order.edit', 'order.confirm', 'order.cancel', 'order.rollback', 'order.ship', 'order.return', 'order.refuse', 'order.mark_delivered', 'order.complete', 'order.comment.manage', 'order.discount.override', 'order.delivery_payer.manage',
			'purchase.view', 'purchase.create', 'purchase.edit', 'purchase.order', 'purchase.receive', 'purchase.complete', 'purchase.cancel',
			'payment.view', 'payment.create', 'payment.reverse',
			'warehouse.view', 'warehouse.manage', 'warehouse_stock.view', 'warehouse_stock.manage',
			'inventory_document.view', 'inventory_document.create', 'inventory_document.post', 'inventory_document.cancel', 'inventory_reason.manage',
			'category.manage', 'category_parameter.manage', 'product.view', 'product.manage', 'product_price.manage', 'pricing.markup.manage', 'product_discount.view', 'product_discount.manage', 'unit.manage', 'product_feed.view', 'product_feed.manage', 'exchange_rate.manage', 'external_api_request.view',
			'storefront.integration.view', 'storefront.integration.manage', 'storefront.integration.rotate', 'storefront.integration.revoke',
			'sales_channel.view', 'sales_channel.manage', 'sales_channel.credentials', 'sales_channel.sync',
			'customer.view', 'customer.manage', 'customer_label.view', 'customer_label.manage', 'supplier.view', 'supplier.manage',
			'production_recipe.view', 'production_recipe.manage', 'production_order.view', 'production_order.create', 'production_order.edit', 'production_order.plan', 'production_order.reserve_materials', 'production_order.start', 'production_order.complete', 'production_order.cancel',
			'tax.view', 'tax.income.manage', 'tax.reports.manage', 'tax.settings.manage',
			'delivery.carrier.view', 'delivery.carrier.manage', 'delivery.carrier.credentials', 'delivery.dispatch.operate_all', 'delivery.declaration.view', 'delivery.declaration.create', 'delivery.declaration.cancel',
			'documentation.view',
		],
		'manager' => [
			'store.view', 'dashboard.view',
			'order.view', 'order.create', 'order.edit', 'order.confirm', 'order.cancel', 'order.rollback', 'order.return', 'order.refuse', 'order.comment.manage', 'order.delivery_payer.manage',
			'purchase.view', 'purchase.create', 'purchase.edit', 'purchase.order', 'purchase.cancel',
			'payment.view', 'payment.create',
			'warehouse.view', 'warehouse_stock.view',
			'customer.view', 'customer.manage', 'customer_label.view', 'customer_label.manage', 'supplier.view', 'supplier.manage',
			'product.view',
			'production_recipe.view', 'production_order.view', 'production_order.create', 'production_order.edit', 'production_order.plan',
			'delivery.declaration.view',
			'documentation.view',
		],
		'stockkeeper' => [
			'store.view', 'dashboard.view',
			'warehouse.view', 'warehouse_stock.view', 'warehouse_stock.manage',
			'inventory_document.view', 'inventory_document.create', 'inventory_document.post', 'inventory_document.cancel',
			'purchase.view', 'purchase.receive',
			'order.view', 'order.ship', 'order.return', 'order.mark_delivered',
			'product.view',
			'production_recipe.view', 'production_order.view', 'production_order.reserve_materials', 'production_order.start', 'production_order.complete',
			'delivery.carrier.view', 'delivery.declaration.view', 'delivery.declaration.create', 'delivery.declaration.cancel',
			'documentation.view',
		],
		'user' => ['store.view', 'dashboard.view', 'documentation.view'],
	];

	public const array GROUPS = [
		'super_admin' => ['Super Administrator', 'Full system access.', true],
		'admin' => ['Administrator', 'Global administrator without the system.all bypass.', true],
		'store_admin' => ['Store Administrator', 'Can manage assigned stores and store operations.', true],
		'manager' => ['Manager', 'Can run daily sales, purchase and party workflows.', true],
		'stockkeeper' => ['Stockkeeper', 'Can manage stock, warehouse and inventory workflows.', true],
		'user' => ['User', 'Minimal dashboard access for assigned stores.', true],
	];

	private const array LEGACY_ROLE_GROUPS = [
		'ROLE_SUPER_ADMIN' => ['super_admin'],
		'ROLE_ADMIN' => ['admin'],
		'ROLE_STORE_ADMIN' => ['store_admin'],
		'ROLE_STORE_MANAGER' => ['manager'],
		'ROLE_USER' => ['user'],
	];

	public function permissions(): array
	{
		return self::PERMISSIONS;
	}

	public function has(string $permissionCode): bool
	{
		return isset(self::PERMISSIONS[$permissionCode]);
	}

	public function groupPermissions(string $groupCode): array
	{
		return self::GROUP_PERMISSIONS[$groupCode] ?? [];
	}

	public function legacyRoleGroupCodes(array $roles): array
	{
		$groupCodes = [];

		foreach ($roles as $role) {
			foreach (self::LEGACY_ROLE_GROUPS[$role] ?? [] as $groupCode) {
				$groupCodes[] = $groupCode;
			}
		}

		return array_values(array_unique($groupCodes));
	}
}
