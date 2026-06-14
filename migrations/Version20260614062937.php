<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Structured delivery address on orders (carrier + city/warehouse refs) and
 * product physical parameters (weight + dimensions) for carrier capacity filtering.
 */
final class Version20260614062937 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Order structured delivery address (carrier/city/warehouse) and product weight/dimensions.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE orders ADD delivery_type VARCHAR(32) DEFAULT NULL');
        $this->addSql('ALTER TABLE orders ADD delivery_city_ref VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE orders ADD delivery_city_name VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE orders ADD delivery_warehouse_ref VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE orders ADD delivery_warehouse_name VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE orders ADD delivery_carrier_id INT DEFAULT NULL');
        $this->addSql(<<<'SQL'
            ALTER TABLE
              orders
            ADD
              CONSTRAINT FK_E52FFDEE3F9A50B3 FOREIGN KEY (delivery_carrier_id) REFERENCES delivery_carrier (id)
        SQL);
        $this->addSql('CREATE INDEX IDX_E52FFDEE3F9A50B3 ON orders (delivery_carrier_id)');
        $this->addSql('ALTER TABLE product ADD weight NUMERIC(10, 3) DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD length_cm NUMERIC(10, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD width_cm NUMERIC(10, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD height_cm NUMERIC(10, 2) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT FK_E52FFDEE3F9A50B3');
        $this->addSql('DROP INDEX IDX_E52FFDEE3F9A50B3');
        $this->addSql('ALTER TABLE orders DROP delivery_type');
        $this->addSql('ALTER TABLE orders DROP delivery_city_ref');
        $this->addSql('ALTER TABLE orders DROP delivery_city_name');
        $this->addSql('ALTER TABLE orders DROP delivery_warehouse_ref');
        $this->addSql('ALTER TABLE orders DROP delivery_warehouse_name');
        $this->addSql('ALTER TABLE orders DROP delivery_carrier_id');
        $this->addSql('ALTER TABLE product DROP weight');
        $this->addSql('ALTER TABLE product DROP length_cm');
        $this->addSql('ALTER TABLE product DROP width_cm');
        $this->addSql('ALTER TABLE product DROP height_cm');
    }
}
