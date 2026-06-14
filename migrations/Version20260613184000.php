<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Delivery carriers RBAC: seeds delivery.* permissions and assigns them to the
 * default permission groups. Idempotent so it is safe across environments.
 */
final class Version20260613184000 extends AbstractMigration
{
	private const array PERMISSIONS = [
		['delivery.carrier.view', 'Delivery', 'View delivery carriers', 'Can view delivery carriers configured for a store.'],
		['delivery.carrier.manage', 'Delivery', 'Manage delivery carriers', 'Can enable carriers for a store and edit their settings and API credentials.'],
		['delivery.declaration.view', 'Delivery', 'View shipping declarations', 'Can view generated shipping declarations (waybills).'],
		['delivery.declaration.create', 'Delivery', 'Generate shipping declarations', 'Can generate shipping declarations for shipment documents, individually or in bulk.'],
		['delivery.declaration.cancel', 'Delivery', 'Cancel shipping declarations', 'Can cancel generated shipping declarations.'],
	];

	private const array GROUP_PERMISSION_CODES = [
		'admin' => ['delivery.carrier.view', 'delivery.carrier.manage', 'delivery.declaration.view', 'delivery.declaration.create', 'delivery.declaration.cancel'],
		'store_admin' => ['delivery.carrier.view', 'delivery.carrier.manage', 'delivery.declaration.view', 'delivery.declaration.create', 'delivery.declaration.cancel'],
		'manager' => ['delivery.declaration.view'],
		'stockkeeper' => ['delivery.carrier.view', 'delivery.declaration.view', 'delivery.declaration.create', 'delivery.declaration.cancel'],
	];

	public function getDescription(): string
	{
		return 'Delivery carriers RBAC: seed delivery.* permissions and assign them to default groups.';
	}

	public function up(Schema $schema): void
	{
		$sortOffset = 10;
		foreach (self::PERMISSIONS as [$code, $category, $name, $description]) {
			$this->addSql(
				'INSERT INTO permission (code, name, category, description, sort_order, created_at, updated_at) SELECT ?, ?, ?, ?, COALESCE(MAX(sort_order), 0) + ?, NOW(), NOW() FROM permission ON CONFLICT (code) DO UPDATE SET name = EXCLUDED.name, category = EXCLUDED.category, description = EXCLUDED.description, updated_at = NOW()',
				[$code, $name, $category, $description, $sortOffset],
			);
			$sortOffset += 10;
		}

		foreach (self::GROUP_PERMISSION_CODES as $groupCode => $permissionCodes) {
			foreach ($permissionCodes as $permissionCode) {
				$this->addSql(
					'INSERT INTO user_group_permission (user_group_id, permission_id) SELECT user_group.id, permission.id FROM user_group, permission WHERE user_group.code = ? AND permission.code = ? ON CONFLICT DO NOTHING',
					[$groupCode, $permissionCode],
				);
			}
		}
	}

	public function down(Schema $schema): void
	{
		foreach (array_reverse(self::GROUP_PERMISSION_CODES) as $groupCode => $permissionCodes) {
			foreach ($permissionCodes as $permissionCode) {
				$this->addSql('DELETE FROM user_group_permission USING user_group, permission WHERE user_group_permission.user_group_id = user_group.id AND user_group_permission.permission_id = permission.id AND user_group.code = ? AND permission.code = ?', [$groupCode, $permissionCode]);
			}
		}

		foreach (array_reverse(self::PERMISSIONS) as [$code]) {
			$this->addSql('DELETE FROM permission WHERE code = ?', [$code]);
		}
	}
}
