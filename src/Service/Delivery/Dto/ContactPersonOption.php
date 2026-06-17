<?php

namespace App\Service\Delivery\Dto;

/**
 * A carrier sender contact person, fetched live from the carrier API for the contact
 * picker. {@see ref} is the carrier identifier (e.g. Nova Poshta ContactPerson Ref) stored
 * on {@see \App\Entity\Delivery\CarrierContact::$externalRef}; {@see name}/{@see phone} are display.
 */
final readonly class ContactPersonOption
{
	public function __construct(
		public string $ref,
		public string $name,
		public ?string $phone = null,
	)
	{
	}

	public function label(): string
	{
		return $this->phone !== null && $this->phone !== ''
			? sprintf('%s · %s', $this->name, $this->phone)
			: $this->name;
	}
}
