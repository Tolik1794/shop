<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add a stable public customer identifier exposed to the storefront customer account.
 * Existing customers are backfilled with a generated 32-char hex id and retain all
 * historical values; the identifier is non-PII and globally unique.
 */
final class Version20260621100000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Add stable public identifier (public_id) to customers.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE customer ADD public_id VARCHAR(32) DEFAULT NULL');
		$this->addSql("UPDATE customer SET public_id = REPLACE(gen_random_uuid()::text, '-', '') WHERE public_id IS NULL");
		$this->addSql('ALTER TABLE customer ALTER public_id SET NOT NULL');
		$this->addSql('CREATE UNIQUE INDEX uniq_customer_public_id ON customer (public_id)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP INDEX uniq_customer_public_id');
		$this->addSql('ALTER TABLE customer DROP public_id');
	}
}
