<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Aligns the universal carrier model foreign-key index names with the names Doctrine
 * derives from the mapping, so doctrine:schema:validate reports an in-sync schema.
 * Cosmetic only (index renames); no structural change.
 */
final class Version20260614190000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Align universal carrier foreign-key index names with Doctrine mapping.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER INDEX idx_carrier_service_mapping_account RENAME TO IDX_8EE2A9549B6B5FBA');
		$this->addSql('ALTER INDEX idx_carrier_store_link_store RENAME TO IDX_4DF6CB91B092A811');
		$this->addSql('ALTER INDEX idx_carrier_store_link_account RENAME TO IDX_4DF6CB919B6B5FBA');
		$this->addSql('ALTER INDEX idx_carrier_sending_point_account RENAME TO IDX_C71670629B6B5FBA');
		$this->addSql('ALTER INDEX idx_carrier_sending_point_warehouse RENAME TO IDX_C71670625080ECDE');
		$this->addSql('ALTER INDEX idx_carrier_sending_point_default_contact RENAME TO IDX_C7167062AF827129');
		$this->addSql('ALTER INDEX idx_carrier_account_carrier RENAME TO IDX_29C570EC21DFC797');
		$this->addSql('ALTER INDEX idx_carrier_account_legal_entity RENAME TO IDX_29C570EC6DEC420C');
		$this->addSql('ALTER INDEX idx_carrier_contact_account RENAME TO IDX_1891C0709B6B5FBA');
		$this->addSql('ALTER INDEX idx_carrier_contact_source_manager RENAME TO IDX_1891C07048A4547');
		$this->addSql('ALTER INDEX idx_carrier_reference_sync_carrier RENAME TO IDX_B602629721DFC797');
		$this->addSql('ALTER INDEX idx_shipping_declaration_sending_point RENAME TO IDX_F6C85D616E23B675');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER INDEX IDX_8EE2A9549B6B5FBA RENAME TO idx_carrier_service_mapping_account');
		$this->addSql('ALTER INDEX IDX_4DF6CB91B092A811 RENAME TO idx_carrier_store_link_store');
		$this->addSql('ALTER INDEX IDX_4DF6CB919B6B5FBA RENAME TO idx_carrier_store_link_account');
		$this->addSql('ALTER INDEX IDX_C71670629B6B5FBA RENAME TO idx_carrier_sending_point_account');
		$this->addSql('ALTER INDEX IDX_C71670625080ECDE RENAME TO idx_carrier_sending_point_warehouse');
		$this->addSql('ALTER INDEX IDX_C7167062AF827129 RENAME TO idx_carrier_sending_point_default_contact');
		$this->addSql('ALTER INDEX IDX_29C570EC21DFC797 RENAME TO idx_carrier_account_carrier');
		$this->addSql('ALTER INDEX IDX_29C570EC6DEC420C RENAME TO idx_carrier_account_legal_entity');
		$this->addSql('ALTER INDEX IDX_1891C0709B6B5FBA RENAME TO idx_carrier_contact_account');
		$this->addSql('ALTER INDEX IDX_1891C07048A4547 RENAME TO idx_carrier_contact_source_manager');
		$this->addSql('ALTER INDEX IDX_B602629721DFC797 RENAME TO idx_carrier_reference_sync_carrier');
		$this->addSql('ALTER INDEX IDX_F6C85D616E23B675 RENAME TO idx_shipping_declaration_sending_point');
	}
}
