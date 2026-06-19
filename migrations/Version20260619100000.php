<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Stage 10 — add stable storefront identity and idempotency metadata to sales orders.
 * Existing orders are backfilled as admin-originated and retain all historical values.
 */
final class Version20260619100000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Add storefront source, integration identity and idempotency metadata to orders.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE orders ADD public_id VARCHAR(32) DEFAULT NULL');
		$this->addSql("UPDATE orders SET public_id = REPLACE(gen_random_uuid()::text, '-', '') WHERE public_id IS NULL");
		$this->addSql('ALTER TABLE orders ALTER public_id SET NOT NULL');
		$this->addSql("ALTER TABLE orders ADD source VARCHAR(32) DEFAULT 'admin' NOT NULL");
		$this->addSql('ALTER TABLE orders ALTER source DROP DEFAULT');
		$this->addSql('ALTER TABLE orders ADD storefront_integration_id INT DEFAULT NULL');
		$this->addSql('ALTER TABLE orders ADD client_order_id VARCHAR(128) DEFAULT NULL');
		$this->addSql('ALTER TABLE orders ADD idempotency_key_hash VARCHAR(64) DEFAULT NULL');
		$this->addSql('ALTER TABLE orders ADD storefront_payload_hash VARCHAR(64) DEFAULT NULL');
		$this->addSql('ALTER TABLE orders ADD customer_comment_snapshot TEXT DEFAULT NULL');
		$this->addSql('ALTER TABLE orders ADD CONSTRAINT FK_E52FFDEE155C960 FOREIGN KEY (storefront_integration_id) REFERENCES storefront_integration (id) NOT DEFERRABLE');
		$this->addSql('CREATE INDEX IDX_E52FFDEE155C960 ON orders (storefront_integration_id)');
		$this->addSql('CREATE UNIQUE INDEX uniq_order_public_id ON orders (public_id)');
		$this->addSql('CREATE UNIQUE INDEX uniq_order_integration_client_id ON orders (storefront_integration_id, client_order_id)');
		$this->addSql('CREATE UNIQUE INDEX uniq_order_integration_idempotency ON orders (storefront_integration_id, idempotency_key_hash)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE orders DROP CONSTRAINT FK_E52FFDEE155C960');
		$this->addSql('DROP INDEX IDX_E52FFDEE155C960');
		$this->addSql('DROP INDEX uniq_order_public_id');
		$this->addSql('DROP INDEX uniq_order_integration_client_id');
		$this->addSql('DROP INDEX uniq_order_integration_idempotency');
		$this->addSql('ALTER TABLE orders DROP public_id');
		$this->addSql('ALTER TABLE orders DROP source');
		$this->addSql('ALTER TABLE orders DROP storefront_integration_id');
		$this->addSql('ALTER TABLE orders DROP client_order_id');
		$this->addSql('ALTER TABLE orders DROP idempotency_key_hash');
		$this->addSql('ALTER TABLE orders DROP storefront_payload_hash');
		$this->addSql('ALTER TABLE orders DROP customer_comment_snapshot');
	}
}
