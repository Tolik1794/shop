<?php

namespace App\Service\Delivery\Dto;

/**
 * A carrier sender counterparty, fetched live from the carrier API for the sender picker.
 * {@see ref} is the carrier identifier (e.g. Nova Poshta Counterparty Sender Ref) stored on
 * {@see \App\Entity\Delivery\CarrierAccount::$externalSenderRef}; {@see name} is display.
 */
final readonly class CounterpartyOption
{
	public function __construct(
		public string $ref,
		public string $name,
	)
	{
	}

	public function label(): string
	{
		return $this->name !== '' ? $this->name : $this->ref;
	}
}
