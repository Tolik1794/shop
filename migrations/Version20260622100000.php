<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add delivery_cost to orders: the last estimated carrier delivery cost (in the carrier
 * currency) produced by the order-form recalculation. Nullable; existing orders keep null
 * until recalculated.
 */
final class Version20260622100000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Add delivery_cost to orders for delivery cost recalculation.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE orders ADD delivery_cost NUMERIC(14, 4) DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE orders DROP delivery_cost');
	}
}
