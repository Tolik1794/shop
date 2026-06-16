<?php

namespace App\Form\Admin\Type;

use App\Entity\Delivery\CarrierContact;
use App\Entity\Delivery\CarrierSendingPoint;
use App\Entity\Warehouse;
use App\Enum\ActiveStatusEnum;
use App\Enum\CarrierSendingPointType as SendingPointTypeEnum;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Carrier sending point form: maps a store {@see Warehouse} to the carrier account with
 * the carrier-side city/warehouse references and the default sender contact. The physical
 * address is reused from the warehouse (its dispatch location), never duplicated here.
 */
class CarrierSendingPointType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder
			->add('warehouse', EntityType::class, [
				'class' => Warehouse::class,
				'choices' => $options['warehouses'],
				'choice_label' => 'name',
				'label' => 'delivery.sending_point.field.warehouse',
			])
			->add('type', EnumType::class, [
				'class' => SendingPointTypeEnum::class,
				'choice_label' => static fn (SendingPointTypeEnum $type): string => 'delivery.sending_point.type.' . $type->value,
				'label' => 'delivery.sending_point.field.type',
			])
			->add('externalCityRef', HiddenType::class, [
				'required' => false,
			])
			->add('externalAddressRef', TextType::class, [
				'required' => false,
				'label' => 'delivery.sending_point.field.address_ref',
				'help' => 'delivery.sending_point.help.pickup_address_ref',
			])
			->add('defaultContact', EntityType::class, [
				'required' => false,
				'class' => CarrierContact::class,
				'choices' => $options['contacts'],
				'choice_label' => static fn (CarrierContact $contact): string => sprintf('%s (%s)', $contact->getName(), $contact->getPhone()),
				'placeholder' => 'delivery.sending_point.field.default_contact_placeholder',
				'label' => 'delivery.sending_point.field.default_contact',
			])
			->add('enabled', CheckboxType::class, [
				'required' => false,
				'label' => 'delivery.field.enabled',
			])
			->add('status', EnumType::class, [
				'class' => ActiveStatusEnum::class,
				'choices' => ActiveStatusEnum::userSelectableCases(),
				'choice_label' => static fn (ActiveStatusEnum $status): string => 'delivery.status.' . $status->value,
				'expanded' => true,
				'label' => 'delivery.sending_point.field.status',
			]);
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults([
			'data_class' => CarrierSendingPoint::class,
			'warehouses' => [],
			'contacts' => [],
		]);

		$resolver->setAllowedTypes('warehouses', 'array');
		$resolver->setAllowedTypes('contacts', 'array');
	}
}
