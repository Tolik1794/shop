<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Aligns the warehouse_responsible foreign-key index names with the names Doctrine derives
 * from the mapping, so doctrine:schema:validate reports an in-sync schema. Cosmetic only.
 */
final class Version20260615130000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Align warehouse_responsible index names with Doctrine mapping.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER INDEX idx_warehouse_resp_warehouse RENAME TO IDX_65DFC49D5080ECDE');
		$this->addSql('ALTER INDEX idx_warehouse_resp_user RENAME TO IDX_65DFC49DA76ED395');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER INDEX IDX_65DFC49D5080ECDE RENAME TO idx_warehouse_resp_warehouse');
		$this->addSql('ALTER INDEX IDX_65DFC49DA76ED395 RENAME TO idx_warehouse_resp_user');
	}
}
