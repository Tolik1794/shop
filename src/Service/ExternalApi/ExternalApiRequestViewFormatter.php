<?php

namespace App\Service\ExternalApi;

use App\Entity\ExternalApiRequestLog;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ExternalApiRequestViewFormatter
{
	private const array METHOD_DESCRIPTION_KEYS = [
		'Address/getCities' => 'cities',
		'Address/getWarehouses' => 'warehouses',
		'Counterparty/getCounterparties' => 'counterparties',
		'Counterparty/getCounterpartyContactPersons' => 'contact_persons',
		'Counterparty/save' => 'save_counterparty',
		'InternetDocument/delete' => 'delete_declaration',
		'InternetDocument/getDocumentDeliveryDate' => 'delivery_date',
		'InternetDocument/getDocumentPrice' => 'delivery_price',
		'InternetDocument/save' => 'create_declaration',
		'ScanSheet/insertDocuments' => 'create_scan_sheet',
		'TrackingDocument/getStatusDocuments' => 'track_declaration',
		'exchange' => 'exchange_rates',
	];

	public function __construct(private readonly TranslatorInterface $translator)
	{
	}

	/**
	 * @return array{method: string, methodDescription: ?string, relatedCompact: string, relatedFull: string}
	 */
	public function format(ExternalApiRequestLog $log): array
	{
		$method = $log->getApiMethod() ?: $this->translator->trans('external_api_request.method_unknown');
		$descriptionKey = self::METHOD_DESCRIPTION_KEYS[$log->getApiMethod() ?? ''] ?? null;
		[$relatedCompact, $relatedFull] = $this->relatedEntity($log);

		return [
			'method' => $method,
			'methodDescription' => $descriptionKey !== null
				? $this->translator->trans('external_api_request.method_description.' . $descriptionKey)
				: null,
			'relatedCompact' => $relatedCompact,
			'relatedFull' => $relatedFull,
		];
	}

	/**
	 * @return array{0: string, 1: string}
	 */
	private function relatedEntity(ExternalApiRequestLog $log): array
	{
		$label = trim((string) $log->getRelatedEntityLabel());
		$metadata = $log->getMetadata() ?? [];
		$orderNumber = is_scalar($metadata['order_number'] ?? null) ? trim((string) $metadata['order_number']) : '';

		if (preg_match('/^TTN\s+(.+)$/u', $label, $matches) === 1) {
			$number = trim($matches[1]);

			return [
				$this->translator->trans('external_api_request.related.ttn', ['%number%' => $this->shortenIdentifier($number)]),
				$this->translator->trans('external_api_request.related.ttn', ['%number%' => $number]),
			];
		}

		if ($orderNumber !== '' && ($log->getRelatedEntityType() === 'shipping_declaration' || $label === '')) {
			$orderLabel = $this->translator->trans('external_api_request.related.order', ['%number%' => $orderNumber]);
			$full = $label !== '' ? $label . ' · ' . $orderLabel : $orderLabel;

			return [$orderLabel, $full];
		}

		if ($label !== '') {
			return [$this->shortenText($label), $label];
		}

		$type = $log->getRelatedEntityType();
		if ($type === null || $type === '') {
			return ['—', '—'];
		}

		$typeKey = match ($type) {
			'order' => 'order_generic',
			'customer', 'counterparty' => 'counterparty',
			'payment' => 'payment',
			'shipping_declaration' => 'declaration',
			'inventory_document' => 'inventory_document',
			default => null,
		};

		$translatedType = $typeKey !== null
			? $this->translator->trans('external_api_request.related.' . $typeKey)
			: str_replace('_', ' ', $type);
		$full = $log->getRelatedEntityId() !== null
			? $translatedType . ' #' . $log->getRelatedEntityId()
			: $translatedType;

		return [$this->shortenText($full), $full];
	}

	private function shortenIdentifier(string $value): string
	{
		if (mb_strlen($value) <= 12) {
			return $value;
		}

		return mb_substr($value, 0, 6) . '...' . mb_substr($value, -4);
	}

	private function shortenText(string $value): string
	{
		if (mb_strlen($value) <= 28) {
			return $value;
		}

		return mb_substr($value, 0, 27) . '…';
	}
}
