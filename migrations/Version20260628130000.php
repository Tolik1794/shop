<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260628130000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Add composite (store_id, date) indexes for store dashboard range queries on orders, purchase and inventory_document.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE INDEX idx_order_store_created_at ON orders (store_id, created_at)');
		$this->addSql('CREATE INDEX idx_purchase_store_created_at ON purchase (store_id, created_at)');
		$this->addSql('CREATE INDEX idx_inventory_document_store_document_date ON inventory_document (store_id, document_date)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP INDEX idx_order_store_created_at');
		$this->addSql('DROP INDEX idx_purchase_store_created_at');
		$this->addSql('DROP INDEX idx_inventory_document_store_document_date');
	}
}
