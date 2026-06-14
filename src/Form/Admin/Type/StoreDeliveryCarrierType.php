<?php

namespace App\Form\Admin\Type;

use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Service\Delivery\Provider\CarrierSettingField;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Per-store carrier configuration form. The credential/setting fields are built
 * dynamically from the provider's {@see CarrierSettingField} schema so the form
 * stays universal across carriers. Sensitive fields are unmapped and never
 * pre-filled; the controller persists them through StoreDeliveryCarrierManager.
 */
class StoreDeliveryCarrierType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder->add('enabled', CheckboxType::class, [
			'required' => false,
			'label' => 'delivery.field.enabled',
		]);

		/** @var CarrierSettingField[] $fields */
		$fields = $options['fields'];

		foreach ($fields as $field) {
			$builder->add($field->key, $this->fieldType($field), [
				'mapped' => false,
				'required' => false,
				'label' => $field->label,
				'help' => $field->help,
				'attr' => $field->type === CarrierSettingField::TYPE_PASSWORD
					? ['autocomplete' => 'new-password', 'placeholder' => 'delivery.field.secret_placeholder']
					: [],
			]);
		}
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults([
			'data_class' => StoreDeliveryCarrier::class,
			'fields' => [],
		]);

		$resolver->setAllowedTypes('fields', 'array');
	}

	private function fieldType(CarrierSettingField $field): string
	{
		return match ($field->type) {
			CarrierSettingField::TYPE_PASSWORD => PasswordType::class,
			CarrierSettingField::TYPE_TEXTAREA => TextareaType::class,
			default => TextType::class,
		};
	}
}
