<?php

namespace App\Form\Admin\Type;

use App\Entity\Delivery\CarrierAccount;
use App\Service\Delivery\Provider\CarrierSettingField;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Carrier account form (Connection tab): the (carrier + legal entity) pairing with its
 * sender reference and encrypted credentials.
 *
 * The sensitive credential fields (built from the provider's {@see CarrierSettingField}
 * schema) are only added when {@see include_credentials} is true — i.e. the operator holds
 * the delivery.carrier.credentials permission. They are unmapped and never pre-filled; the
 * controller persists them through CarrierAccountManager.
 */
class CarrierAccountType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder
			->add('enabled', CheckboxType::class, [
				'required' => false,
				'label' => 'delivery.field.enabled',
			])
			->add('isDefault', CheckboxType::class, [
				'required' => false,
				'label' => 'delivery.account.field.is_default',
				'help' => 'delivery.account.field.is_default_help',
			])
			->add('externalSenderRef', TextType::class, [
				'required' => false,
				'label' => 'delivery.account.field.sender_ref',
				'help' => 'delivery.field.np_ref_help',
			]);

		if ($options['include_credentials'] === true) {
			/** @var CarrierSettingField[] $credentialFields */
			$credentialFields = $options['credential_fields'];

			foreach ($credentialFields as $field) {
				$builder->add($field->key, PasswordType::class, [
					'mapped' => false,
					'required' => false,
					'label' => $field->label,
					'help' => $field->help,
					'attr' => ['autocomplete' => 'new-password', 'placeholder' => 'delivery.field.secret_placeholder'],
				]);
			}
		}
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults([
			'data_class' => CarrierAccount::class,
			'include_credentials' => false,
			'credential_fields' => [],
		]);

		$resolver->setAllowedTypes('include_credentials', 'bool');
		$resolver->setAllowedTypes('credential_fields', 'array');
	}
}
