<?php

namespace App\Form\Admin\Type;

use App\Dto\SalesChannelInput;
use App\Enum\ActiveStatusEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SalesChannelType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder
			->add('name', TextType::class, ['label' => 'sales_channel.field.name'])
			->add('status', ChoiceType::class, [
				'label' => 'sales_channel.field.status',
				'choices' => [
					'sales_channel.status.inactive' => ActiveStatusEnum::INACTIVE,
					'sales_channel.status.active' => ActiveStatusEnum::ACTIVE,
				],
				'choice_value' => static fn (?ActiveStatusEnum $status): string => $status?->value ?? '',
			])
			->add('version', HiddenType::class, ['mapped' => false, 'data' => (string) $options['version']]);

		if ($options['can_manage_credentials']) {
			$builder->add('token', PasswordType::class, [
				'label' => 'sales_channel.field.token',
				'help' => 'sales_channel.help.token',
				'required' => false,
				'always_empty' => true,
				'attr' => ['autocomplete' => 'new-password'],
			]);
		}
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults(['data_class' => SalesChannelInput::class, 'version' => 1, 'can_manage_credentials' => false]);
		$resolver->setAllowedTypes('can_manage_credentials', 'bool');
	}
}
