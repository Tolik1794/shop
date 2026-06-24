<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add cod_fee to orders: the last estimated cash-on-delivery service fee (in the carrier
 * currency) produced by the order-form delivery recalculation. Kept separate from
 * delivery_cost. Nullable; existing orders keep null until recalculated.
 */
final class Version20260624120000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Add cod_fee to orders to persist the COD service fee from delivery recalculation.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE orders ADD cod_fee NUMERIC(14, 4) DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE orders DROP cod_fee');
	}
}
