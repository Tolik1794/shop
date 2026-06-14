<?php

namespace App\Service\Delivery\Provider;

/**
 * Describes a single configurable field a provider needs, so the per-store
 * configuration form can be rendered generically from the provider's schema
 * (keeping the form universal across carriers).
 *
 * Fields with {@see sensitive} = true are stored in the encrypted credential
 * blob; the rest are stored as plain JSON settings.
 */
final readonly class CarrierSettingField
{
	public const string TYPE_TEXT = 'text';
	public const string TYPE_PASSWORD = 'password';
	public const string TYPE_TEXTAREA = 'textarea';
	public const string TYPE_NUMBER = 'number';
	public const string SCOPE_ACCOUNT = 'account';
	public const string SCOPE_DISPATCH = 'dispatch';
	public const string SECTION_CONNECTION = 'connection';
	public const string SECTION_DEFAULTS = 'defaults';
	public const string SECTION_DISPATCH = 'dispatch';

	public function __construct(
		public string $key,
		public string $label,
		public string $type = self::TYPE_TEXT,
		public bool $sensitive = false,
		public bool $required = false,
		public ?string $help = null,
		public string $scope = self::SCOPE_ACCOUNT,
		public string $section = self::SECTION_DEFAULTS,
	)
	{
	}
}
