<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260614160000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Rename generated default dispatch location and contact names.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql("UPDATE dispatch_location source SET name = 'Основна точка відправлення' WHERE source.name = 'Default dispatch location' AND NOT EXISTS (SELECT 1 FROM dispatch_location target WHERE target.store_id = source.store_id AND target.name = 'Основна точка відправлення')");
		$this->addSql("UPDATE store_contact_profile source SET name = 'Основний контакт відправника' WHERE source.name = 'Default dispatch contact' AND NOT EXISTS (SELECT 1 FROM store_contact_profile target WHERE target.store_id = source.store_id AND target.name = 'Основний контакт відправника')");
	}

	public function down(Schema $schema): void
	{
		$this->addSql("UPDATE dispatch_location source SET name = 'Default dispatch location' WHERE source.name = 'Основна точка відправлення' AND NOT EXISTS (SELECT 1 FROM dispatch_location target WHERE target.store_id = source.store_id AND target.name = 'Default dispatch location')");
		$this->addSql("UPDATE store_contact_profile source SET name = 'Default dispatch contact' WHERE source.name = 'Основний контакт відправника' AND NOT EXISTS (SELECT 1 FROM store_contact_profile target WHERE target.store_id = source.store_id AND target.name = 'Default dispatch contact')");
	}
}
