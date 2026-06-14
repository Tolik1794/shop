<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260614153000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Align dispatch location index names with Doctrine mapping.';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER INDEX idx_dispatch_location_store RENAME TO IDX_B90ED45DB092A811');
		$this->addSql('ALTER INDEX idx_dispatch_location_contact RENAME TO IDX_B90ED45DB434B2F');
		$this->addSql('ALTER INDEX idx_dispatch_resp_location RENAME TO IDX_2E0711B8C95576');
		$this->addSql('ALTER INDEX idx_dispatch_resp_user RENAME TO IDX_2E0711B8A76ED395');
		$this->addSql('ALTER INDEX idx_store_contact_profile_store RENAME TO IDX_7A04E240B092A811');
		$this->addSql('ALTER INDEX idx_shipping_declaration_dispatch_location RENAME TO IDX_F6C85D61C95576');
		$this->addSql('ALTER INDEX idx_dispatch_carrier_location RENAME TO IDX_8503DA35C95576');
		$this->addSql('ALTER INDEX idx_dispatch_carrier_store_carrier RENAME TO IDX_8503DA3557315E1D');
		$this->addSql('ALTER INDEX idx_warehouse_dispatch_location RENAME TO IDX_ECB38BFCC95576');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER INDEX IDX_B90ED45DB092A811 RENAME TO idx_dispatch_location_store');
		$this->addSql('ALTER INDEX IDX_B90ED45DB434B2F RENAME TO idx_dispatch_location_contact');
		$this->addSql('ALTER INDEX IDX_2E0711B8C95576 RENAME TO idx_dispatch_resp_location');
		$this->addSql('ALTER INDEX IDX_2E0711B8A76ED395 RENAME TO idx_dispatch_resp_user');
		$this->addSql('ALTER INDEX IDX_7A04E240B092A811 RENAME TO idx_store_contact_profile_store');
		$this->addSql('ALTER INDEX IDX_F6C85D61C95576 RENAME TO idx_shipping_declaration_dispatch_location');
		$this->addSql('ALTER INDEX IDX_8503DA35C95576 RENAME TO idx_dispatch_carrier_location');
		$this->addSql('ALTER INDEX IDX_8503DA3557315E1D RENAME TO idx_dispatch_carrier_store_carrier');
		$this->addSql('ALTER INDEX IDX_ECB38BFCC95576 RENAME TO idx_warehouse_dispatch_location');
	}
}
