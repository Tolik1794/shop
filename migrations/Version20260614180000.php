<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Phase 2 data migration: populate the universal carrier model from the legacy
 * store-anchored tables.
 *
 * Mapping:
 *  - store_delivery_carrier (+ store.legal_entity) -> carrier_account (one per
 *    carrier + legal entity; representative row chosen for credentials/settings)
 *    and carrier_store_link (one per source store);
 *  - the representative settings -> carrier_shipment_defaults (account scope);
 *  - dispatch_location_carrier (+ contact profile) -> carrier_contact (sender Ref +
 *    name/phone), one per account + dispatch location;
 *  - warehouses of those dispatch locations -> carrier_sending_point (city/warehouse
 *    refs), wired to the matching default contact.
 *
 * Stores without a legal entity are skipped (no account can be anchored); their legacy
 * configuration is preserved intact in the old tables for manual reconciliation. The old
 * tables are NOT dropped here — a later cleanup migration removes them after review.
 */
final class Version20260614180000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Migrate legacy store-anchored carrier configuration into the universal carrier account model.';
	}

	public function up(Schema $schema): void
	{
		// 1. One carrier account per (carrier, legal entity). The representative source row
		//    prefers a row that actually carries credentials, then the lowest store id.
		$this->addSql(<<<'SQL'
			INSERT INTO carrier_account (carrier_id, legal_entity_id, enabled, is_default, credentials, external_sender_ref, created_at, updated_at)
			SELECT DISTINCT ON (sdc.carrier_id, s.legal_entity_id)
				sdc.carrier_id,
				s.legal_entity_id,
				sdc.enabled,
				true,
				sdc.credentials,
				NULLIF(sdc.settings ->> 'senderRef', ''),
				NOW(),
				NOW()
			FROM store_delivery_carrier sdc
			INNER JOIN store s ON s.id = sdc.store_id
			WHERE s.legal_entity_id IS NOT NULL
			ORDER BY sdc.carrier_id, s.legal_entity_id, (sdc.credentials IS NOT NULL) DESC, sdc.store_id ASC
		SQL);

		// 2. Link every source store to its carrier account (multi-store availability).
		$this->addSql(<<<'SQL'
			INSERT INTO carrier_store_link (store_id, account_id, enabled, created_at, updated_at)
			SELECT sdc.store_id, ca.id, sdc.enabled, NOW(), NOW()
			FROM store_delivery_carrier sdc
			INNER JOIN store s ON s.id = sdc.store_id
			INNER JOIN carrier_account ca ON ca.carrier_id = sdc.carrier_id AND ca.legal_entity_id = s.legal_entity_id
			WHERE s.legal_entity_id IS NOT NULL
			ON CONFLICT DO NOTHING
		SQL);

		// 3. Account-scoped shipment defaults from the representative source settings.
		$this->addSql(<<<'SQL'
			INSERT INTO carrier_shipment_defaults (account_id, service_type, payer_type, payment_method, cargo_type, weight, seats, description, created_at, updated_at)
			SELECT
				ca.id,
				NULLIF(rep.settings ->> 'serviceType', ''),
				NULLIF(rep.settings ->> 'payerType', ''),
				NULLIF(rep.settings ->> 'paymentMethod', ''),
				NULLIF(rep.settings ->> 'cargoType', ''),
				NULLIF(rep.settings ->> 'defaultWeight', '')::numeric,
				NULLIF(rep.settings ->> 'defaultSeats', '')::int,
				NULLIF(rep.settings ->> 'defaultDescription', ''),
				NOW(),
				NOW()
			FROM carrier_account ca
			INNER JOIN LATERAL (
				SELECT sdc.settings
				FROM store_delivery_carrier sdc
				INNER JOIN store s ON s.id = sdc.store_id
				WHERE sdc.carrier_id = ca.carrier_id AND s.legal_entity_id = ca.legal_entity_id
				ORDER BY (sdc.credentials IS NOT NULL) DESC, sdc.store_id ASC
				LIMIT 1
			) rep ON true
			WHERE COALESCE(
				NULLIF(rep.settings ->> 'serviceType', ''),
				NULLIF(rep.settings ->> 'payerType', ''),
				NULLIF(rep.settings ->> 'paymentMethod', ''),
				NULLIF(rep.settings ->> 'cargoType', ''),
				NULLIF(rep.settings ->> 'defaultWeight', ''),
				NULLIF(rep.settings ->> 'defaultSeats', ''),
				NULLIF(rep.settings ->> 'defaultDescription', '')
			) IS NOT NULL
		SQL);

		// 4. One sender contact per account + dispatch location (Ref + name/phone/email).
		$this->addSql(<<<'SQL'
			INSERT INTO carrier_contact (account_id, external_ref, name, phone, status, created_at, updated_at)
			SELECT DISTINCT ON (ca.id, dl.id)
				ca.id,
				NULLIF(dlc.settings ->> 'senderContactRef', ''),
				COALESCE(NULLIF(cp.contact_name, ''), cp.name, dl.name),
				COALESCE(NULLIF(cp.phone, ''), '—'),
				'active',
				NOW(),
				NOW()
			FROM dispatch_location_carrier dlc
			INNER JOIN dispatch_location dl ON dl.id = dlc.dispatch_location_id
			INNER JOIN store_delivery_carrier sdc ON sdc.id = dlc.store_delivery_carrier_id
			INNER JOIN store s ON s.id = sdc.store_id
			INNER JOIN carrier_account ca ON ca.carrier_id = sdc.carrier_id AND ca.legal_entity_id = s.legal_entity_id
			LEFT JOIN store_contact_profile cp ON cp.id = dl.contact_profile_id
			WHERE s.legal_entity_id IS NOT NULL
			ORDER BY ca.id, dl.id, dlc.id
		SQL);

		// 5. One sending point per account + warehouse, with carrier city/warehouse refs.
		$this->addSql(<<<'SQL'
			INSERT INTO carrier_sending_point (account_id, warehouse_id, type, external_city_ref, external_address_ref, enabled, status, created_at, updated_at)
			SELECT DISTINCT ON (ca.id, w.id)
				ca.id,
				w.id,
				'carrier_branch',
				NULLIF(dlc.settings ->> 'senderCityRef', ''),
				NULLIF(dlc.settings ->> 'senderWarehouseRef', ''),
				dlc.enabled,
				'active',
				NOW(),
				NOW()
			FROM warehouse w
			INNER JOIN dispatch_location dl ON dl.id = w.dispatch_location_id
			INNER JOIN dispatch_location_carrier dlc ON dlc.dispatch_location_id = dl.id
			INNER JOIN store_delivery_carrier sdc ON sdc.id = dlc.store_delivery_carrier_id
			INNER JOIN store s ON s.id = sdc.store_id
			INNER JOIN carrier_account ca ON ca.carrier_id = sdc.carrier_id AND ca.legal_entity_id = s.legal_entity_id
			WHERE s.legal_entity_id IS NOT NULL
			ORDER BY ca.id, w.id, dlc.id
		SQL);

		// 6. Wire each sending point to the contact migrated for its dispatch location.
		$this->addSql(<<<'SQL'
			UPDATE carrier_sending_point sp
			SET default_contact_id = sub.cc_id
			FROM (
				SELECT DISTINCT ON (ca.id, w.id)
					ca.id AS account_id,
					w.id AS warehouse_id,
					cc.id AS cc_id
				FROM warehouse w
				INNER JOIN dispatch_location dl ON dl.id = w.dispatch_location_id
				INNER JOIN dispatch_location_carrier dlc ON dlc.dispatch_location_id = dl.id
				INNER JOIN store_delivery_carrier sdc ON sdc.id = dlc.store_delivery_carrier_id
				INNER JOIN store s ON s.id = sdc.store_id
				INNER JOIN carrier_account ca ON ca.carrier_id = sdc.carrier_id AND ca.legal_entity_id = s.legal_entity_id
				LEFT JOIN store_contact_profile cp ON cp.id = dl.contact_profile_id
				INNER JOIN carrier_contact cc
					ON cc.account_id = ca.id
					AND cc.name = COALESCE(NULLIF(cp.contact_name, ''), cp.name, dl.name)
					AND cc.phone = COALESCE(NULLIF(cp.phone, ''), '—')
				WHERE s.legal_entity_id IS NOT NULL
				ORDER BY ca.id, w.id, cc.id
			) sub
			WHERE sp.account_id = sub.account_id AND sp.warehouse_id = sub.warehouse_id
		SQL);

		// 7. Backfill sending_point on historical declarations where it is unambiguous
		//    (same account + warehouse via the recorded dispatch location).
		$this->addSql(<<<'SQL'
			UPDATE shipping_declaration sd
			SET sending_point_id = sp.id
			FROM warehouse w
			INNER JOIN carrier_sending_point sp ON sp.warehouse_id = w.id
			INNER JOIN carrier_account ca ON ca.id = sp.account_id
			WHERE sd.sending_point_id IS NULL
				AND sd.dispatch_location_id = w.dispatch_location_id
				AND ca.carrier_id = sd.carrier_id
				AND w.store_id = sd.store_id
				AND (
					SELECT COUNT(DISTINCT sp2.id)
					FROM warehouse w2
					INNER JOIN carrier_sending_point sp2 ON sp2.warehouse_id = w2.id
					INNER JOIN carrier_account ca2 ON ca2.id = sp2.account_id
					WHERE w2.dispatch_location_id = sd.dispatch_location_id
						AND ca2.carrier_id = sd.carrier_id
				) = 1
		SQL);
	}

	public function down(Schema $schema): void
	{
		// Unwire and clear the migrated rows (the new tables hold only migrated data here).
		$this->addSql('UPDATE shipping_declaration SET sending_point_id = NULL');
		$this->addSql('UPDATE carrier_sending_point SET default_contact_id = NULL');
		$this->addSql('DELETE FROM carrier_shipment_defaults');
		$this->addSql('DELETE FROM carrier_sending_point');
		$this->addSql('DELETE FROM carrier_contact');
		$this->addSql('DELETE FROM carrier_store_link');
		$this->addSql('DELETE FROM carrier_account');
	}
}
