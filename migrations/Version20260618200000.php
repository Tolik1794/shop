<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Stage 6 — add a stable public_id to Store so the storefront API /context can expose an
 * opaque store identifier. Added nullable, backfilled for existing rows, then constrained.
 */
final class Version20260618200000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Add Store.public_id for the storefront API context endpoint.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE store ADD public_id VARCHAR(32) DEFAULT NULL');
		$this->addSql("UPDATE store SET public_id = REPLACE(gen_random_uuid()::text, '-', '') WHERE public_id IS NULL");
		$this->addSql('ALTER TABLE store ALTER public_id SET NOT NULL');
		$this->addSql('CREATE UNIQUE INDEX uniq_store_public_id ON store (public_id)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP INDEX uniq_store_public_id');
		$this->addSql('ALTER TABLE store DROP public_id');
	}
}
