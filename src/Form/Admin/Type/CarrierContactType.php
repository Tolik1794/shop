<?php

namespace App\Form\Admin\Type;

use App\Entity\Delivery\CarrierContact;
use App\Entity\User\User;
use App\Enum\ActiveStatusEnum;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Carrier sender contact form. {@see sourceManager} is an optional prefill hint (a store
 * manager whose details seed a new contact); it is never an identity link, so the contact
 * keeps its own name/phone and carrier {@see CarrierContact::$externalRef}.
 */
class CarrierContactType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder
			->add('name', TextType::class, [
				'label' => 'delivery.contact.field.name',
			])
			->add('phone', TextType::class, [
				'label' => 'delivery.contact.field.phone',
			])
			->add('externalRef', TextType::class, [
				'required' => false,
				'label' => 'delivery.contact.field.external_ref',
				'help' => 'delivery.contact.field.external_ref_help',
			])
			->add('sourceManager', EntityType::class, [
				'required' => false,
				'class' => User::class,
				'choices' => $options['managers'],
				'choice_label' => static fn (User $user): string => trim(($user->getFirstName() ?? '') . ' ' . ($user->getLastName() ?? '')) ?: (string) $user->getEmail(),
				'placeholder' => 'delivery.contact.field.source_manager_placeholder',
				'label' => 'delivery.contact.field.source_manager',
				'help' => 'delivery.contact.field.source_manager_help',
			])
			->add('status', EnumType::class, [
				'class' => ActiveStatusEnum::class,
				'choices' => ActiveStatusEnum::userSelectableCases(),
				'choice_label' => static fn (ActiveStatusEnum $status): string => 'delivery.status.' . $status->value,
				'expanded' => true,
				'label' => 'delivery.contact.field.status',
			]);
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults([
			'data_class' => CarrierContact::class,
			'managers' => [],
		]);

		$resolver->setAllowedTypes('managers', 'array');
	}
}
