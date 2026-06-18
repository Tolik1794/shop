<?php

namespace App\Service\ExternalApi;

use DOMDocument;
use JsonException;

final class ExternalApiPayloadFormatter
{
	public function detectFormat(?string $contentType, ?string $body): string
	{
		$contentType = strtolower((string) $contentType);
		$body = trim((string) $body);

		if ($body === '') {
			return 'empty';
		}
		if (str_contains($contentType, 'json') || $this->isJson($body)) {
			return 'json';
		}
		if (str_contains($contentType, 'html')) {
			return 'html';
		}
		if (str_contains($contentType, 'xml') || str_starts_with($body, '<')) {
			return 'xml';
		}
		if (str_contains($contentType, 'form')) {
			return 'form-data';
		}

		return 'text';
	}

	public function format(?string $body, ?string $format): string
	{
		$body = (string) $body;
		if ($body === '') {
			return '';
		}

		return match ($format) {
			'json' => $this->formatJson($body),
			'xml' => $this->formatXml($body),
			default => $body,
		};
	}

	public function preview(?string $body, int $limit = 180): string
	{
		$body = trim(preg_replace('/\s+/', ' ', (string) $body) ?? '');
		if ($body === '') {
			return '';
		}

		if (mb_strlen($body) <= $limit) {
			return $body;
		}

		return mb_substr($body, 0, $limit - 1) . '…';
	}

	private function formatJson(string $body): string
	{
		try {
			$decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

			return json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
		} catch (JsonException) {
			return $body;
		}
	}

	private function formatXml(string $body): string
	{
		$previous = libxml_use_internal_errors(true);
		$document = new DOMDocument('1.0');
		$document->preserveWhiteSpace = false;
		$document->formatOutput = true;

		if (!$document->loadXML($body)) {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);

			return $body;
		}

		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		return trim((string) $document->saveXML());
	}

	private function isJson(string $body): bool
	{
		try {
			json_decode($body, true, 512, JSON_THROW_ON_ERROR);

			return true;
		} catch (JsonException) {
			return false;
		}
	}
}
