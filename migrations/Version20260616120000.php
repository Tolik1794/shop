<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Order delivery: per-order delivery payer and cash-on-delivery (накладений платіж) toggle,
 * plus the dedicated RBAC permission gating the delivery payer choice.
 */
final class Version20260616120000 extends AbstractMigration
{
	private const array PERMISSIONS = [
		['order.delivery_payer.manage', 'Orders', 'Configure delivery payer', 'Can choose who pays for delivery (sender, recipient, third person) on the order. Without it the carrier default is shown read-only.'],
	];

	private const array GROUP_PERMISSION_CODES = [
		'admin' => ['order.delivery_payer.manage'],
		'store_admin' => ['order.delivery_payer.manage'],
		'manager' => ['order.delivery_payer.manage'],
	];

	public function getDescription(): string
	{
		return 'Order delivery payer and cash-on-delivery toggle with the order.delivery_payer.manage permission.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE orders ADD delivery_payer_type VARCHAR(32) DEFAULT NULL');
		// Temporary SQL default backfills existing rows; the schema keeps the default in the entity only.
		$this->addSql('ALTER TABLE orders ADD cod_enabled BOOLEAN DEFAULT false NOT NULL');
		$this->addSql('ALTER TABLE orders ALTER cod_enabled DROP DEFAULT');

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

		$this->addSql('ALTER TABLE orders DROP cod_enabled');
		$this->addSql('ALTER TABLE orders DROP delivery_payer_type');
	}
}
