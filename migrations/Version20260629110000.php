<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260629110000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Add CHECK constraint payment.amount > 0 as a last-resort database guard for the payment amount invariant (the form already enforces GreaterThan(0)).';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE payment ADD CONSTRAINT chk_payment_amount CHECK (amount > 0)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE payment DROP CONSTRAINT chk_payment_amount');
	}
}
