<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Seeds the delivery.carrier.credentials permission and grants it to the admin and
 * store_admin groups. Separates viewing/changing carrier API keys from general carrier
 * management so operators can adjust defaults without seeing secrets.
 */
final class Version20260614200000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Seed delivery.carrier.credentials permission and grant it to admin and store_admin groups.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql(<<<'SQL'
			INSERT INTO permission (code, name, category, description, sort_order, created_at, updated_at)
			SELECT 'delivery.carrier.credentials', 'Manage carrier credentials', 'Delivery',
				'Can view the masked state of and change carrier API keys/tokens. Separate from general carrier management so operators can set defaults without seeing keys.',
				COALESCE(MAX(sort_order), 0) + 10, NOW(), NOW()
			FROM permission
			ON CONFLICT (code) DO NOTHING
		SQL);

		$this->addSql(<<<'SQL'
			INSERT INTO user_group_permission (user_group_id, permission_id)
			SELECT user_group.id, permission.id
			FROM user_group, permission
			WHERE user_group.code IN ('admin', 'store_admin')
				AND permission.code = 'delivery.carrier.credentials'
			ON CONFLICT DO NOTHING
		SQL);
	}

	public function down(Schema $schema): void
	{
		$this->addSql("DELETE FROM permission WHERE code = 'delivery.carrier.credentials'");
	}
}
