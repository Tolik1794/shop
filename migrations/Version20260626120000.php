<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260626120000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Add documentation.view permission and assign it to all access groups.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql("INSERT INTO permission (code, name, category, description, sort_order, created_at, updated_at) SELECT 'documentation.view', 'View documentation', 'Help', 'Can open the admin documentation page and contextual help.', COALESCE(MAX(sort_order), 0) + 10, NOW(), NOW() FROM permission ON CONFLICT (code) DO UPDATE SET name = EXCLUDED.name, category = EXCLUDED.category, description = EXCLUDED.description, updated_at = NOW()");
		$this->addSql("INSERT INTO user_group_permission (user_group_id, permission_id) SELECT user_group.id, permission.id FROM user_group, permission WHERE user_group.code IN ('admin', 'store_admin', 'manager', 'stockkeeper', 'user') AND permission.code = 'documentation.view' ON CONFLICT DO NOTHING");
	}

	public function down(Schema $schema): void
	{
		$this->addSql("DELETE FROM user_group_permission USING user_group, permission WHERE user_group_permission.user_group_id = user_group.id AND user_group_permission.permission_id = permission.id AND user_group.code IN ('admin', 'store_admin', 'manager', 'stockkeeper', 'user') AND permission.code = 'documentation.view'");
		$this->addSql("DELETE FROM permission WHERE code = 'documentation.view'");
	}
}
