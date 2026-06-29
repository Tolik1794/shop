<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260628140000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Enforce one row per (carrier, external_ref) in the carrier reference city/warehouse caches so a re-run or overlapping sync cannot leave duplicated directory entries.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('DROP INDEX idx_carrier_reference_city_lookup');
		$this->addSql('CREATE UNIQUE INDEX uniq_carrier_reference_city_carrier_ref ON carrier_reference_city (carrier_id, external_ref)');
		$this->addSql('CREATE UNIQUE INDEX uniq_carrier_reference_warehouse_carrier_ref ON carrier_reference_warehouse (carrier_id, external_ref)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP INDEX uniq_carrier_reference_warehouse_carrier_ref');
		$this->addSql('DROP INDEX uniq_carrier_reference_city_carrier_ref');
		$this->addSql('CREATE INDEX idx_carrier_reference_city_lookup ON carrier_reference_city (carrier_id, external_ref)');
	}
}
