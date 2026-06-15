<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Seeds the Ukrposhta carrier catalog row for the skeleton provider (universality check).
 * The adapter is not a live integration yet, so the carrier is seeded inactive.
 */
final class Version20260615100000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Seed the Ukrposhta carrier catalog row (skeleton provider).';
	}

	public function up(Schema $schema): void
	{
		$this->addSql(<<<'SQL'
			INSERT INTO delivery_carrier (code, name, active, created_at, updated_at)
			VALUES ('ukrposhta', 'Ukrposhta', false, NOW(), NOW())
			ON CONFLICT (code) DO NOTHING
		SQL);
	}

	public function down(Schema $schema): void
	{
		$this->addSql("DELETE FROM delivery_carrier WHERE code = 'ukrposhta'");
	}
}
