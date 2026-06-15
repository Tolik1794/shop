<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Records the carrier scan sheet / register (реєстр) a waybill was grouped into on the
 * shipping declaration, so the register number is visible after a batch handover.
 */
final class Version20260615110000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Add scan sheet (register) number/ref to shipping declarations.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE shipping_declaration ADD scan_sheet_number VARCHAR(255) DEFAULT NULL');
		$this->addSql('ALTER TABLE shipping_declaration ADD scan_sheet_ref VARCHAR(255) DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE shipping_declaration DROP scan_sheet_number');
		$this->addSql('ALTER TABLE shipping_declaration DROP scan_sheet_ref');
	}
}
