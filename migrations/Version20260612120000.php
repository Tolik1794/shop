<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Automatic sale pricing: store/category markup settings, product auto pricing flag and markup RBAC permission.
 */
final class Version20260612120000 extends AbstractMigration
{
	private const array PERMISSIONS = [
		['pricing.markup.manage', 'Catalog', 'Manage markup settings', 'Can manage store default markup, category markup overrides and auto price rounding.'],
	];

	private const array GROUP_PERMISSION_CODES = [
		'admin' => ['pricing.markup.manage'],
		'store_admin' => ['pricing.markup.manage'],
	];

	public function getDescription(): string
	{
		return 'Automatic sale pricing: store/category markup settings, product auto pricing flag and markup RBAC permission.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE store ADD default_markup_percent NUMERIC(7, 4) DEFAULT NULL');
		// Temporary SQL defaults backfill existing rows; the schema keeps defaults in entity constructors only.
		$this->addSql("ALTER TABLE store ADD auto_price_rounding_step NUMERIC(8, 4) DEFAULT '0.0100' NOT NULL");
		$this->addSql('ALTER TABLE store ALTER auto_price_rounding_step DROP DEFAULT');
		$this->addSql('ALTER TABLE category ADD markup_percent NUMERIC(7, 4) DEFAULT NULL');
		$this->addSql('ALTER TABLE product ADD auto_pricing BOOLEAN DEFAULT true NOT NULL');
		$this->addSql('ALTER TABLE product ALTER auto_pricing DROP DEFAULT');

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

		$this->addSql('ALTER TABLE product DROP auto_pricing');
		$this->addSql('ALTER TABLE category DROP markup_percent');
		$this->addSql('ALTER TABLE store DROP auto_price_rounding_step');
		$this->addSql('ALTER TABLE store DROP default_markup_percent');
	}
}
