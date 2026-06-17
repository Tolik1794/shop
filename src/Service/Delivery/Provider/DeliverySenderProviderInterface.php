<?php

namespace App\Service\Delivery\Provider;

use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\CounterpartyOption;

/**
 * Optional capability of a {@see DeliveryProviderInterface}: listing the sender
 * counterparties registered on the carrier account so an operator can pick one instead of
 * typing its carrier reference by hand.
 *
 * A provider that does not implement this interface simply offers no sender picker
 * (the sender reference is entered manually).
 */
interface DeliverySenderProviderInterface
{
	/**
	 * Lists the sender counterparties available for the credentials' API key. Hits the live
	 * carrier API; returns an empty array when the carrier rejects the request.
	 *
	 * @return CounterpartyOption[]
	 */
	public function listSenderCounterparties(CarrierCredentials $credentials): array;
}
