<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260629100000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Add CHECK constraint stock_reservation.quantity > 0 as a last-resort database guard for the reservation quantity invariant.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE stock_reservation ADD CONSTRAINT chk_stock_reservation_quantity CHECK (quantity > 0)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE stock_reservation DROP CONSTRAINT chk_stock_reservation_quantity');
	}
}
