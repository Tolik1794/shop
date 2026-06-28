<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260628120000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Add Payment.idempotency_key and partial unique indexes to prevent duplicate payments.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE payment ADD idempotency_key VARCHAR(64) DEFAULT NULL');
		$this->addSql('CREATE UNIQUE INDEX uniq_payment_idempotency_key ON payment (idempotency_key) WHERE (idempotency_key IS NOT NULL)');
		$this->addSql('CREATE UNIQUE INDEX uniq_payment_store_external_reference ON payment (store_id, external_reference) WHERE (external_reference IS NOT NULL)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP INDEX uniq_payment_store_external_reference');
		$this->addSql('DROP INDEX uniq_payment_idempotency_key');
		$this->addSql('ALTER TABLE payment DROP idempotency_key');
	}
}
