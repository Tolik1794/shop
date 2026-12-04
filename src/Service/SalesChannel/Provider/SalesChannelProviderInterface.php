<?php

namespace App\Service\SalesChannel\Provider;

use App\Service\SalesChannel\SalesChannelConnectionResult;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** A marketplace adapter performs HTTP requests without accessing the database. */
#[AutoconfigureTag('app.sales_channel_provider')]
interface SalesChannelProviderInterface
{
	public function getCode(): string;

	public function getConnectionEndpoint(): string;

	/** @return array<string, mixed> Safe query parameters for the request log. */
	public function getConnectionQuery(): array;

	public function testConnection(#[SensitiveParameter] string $token): SalesChannelConnectionResult;
}
