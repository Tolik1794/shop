<?php

namespace App\Service\Delivery\Provider;

use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\ContactPersonOption;

/**
 * Optional capability of a {@see DeliveryProviderInterface}: listing the sender
 * counterparty's registered contact persons so an operator can pick one instead of
 * typing its carrier reference by hand.
 *
 * A provider that does not implement this interface simply offers no contact picker
 * (the contact reference is entered manually).
 */
interface DeliveryContactProviderInterface
{
	/**
	 * Lists the contact persons registered under the sender counterparty. Hits the live
	 * carrier API; returns an empty array when the carrier rejects the request.
	 *
	 * @return ContactPersonOption[]
	 */
	public function listSenderContacts(string $counterpartyRef, CarrierCredentials $credentials): array;
}
