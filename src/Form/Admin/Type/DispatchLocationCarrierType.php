<?php

namespace App\Form\Admin\Type;

use App\Entity\Delivery\DispatchLocationCarrier;
use App\Service\Delivery\Provider\CarrierSettingField;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class DispatchLocationCarrierType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder->add('enabled', CheckboxType::class, ['required' => false, 'label' => 'delivery.field.enabled']);
		foreach ($options['fields'] as $field) {
			$builder->add($field->key, TextType::class, ['mapped' => false, 'required' => $field->required, 'label' => $field->label, 'help' => $field->help]);
		}
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults(['data_class' => DispatchLocationCarrier::class, 'fields' => []]);
		$resolver->setAllowedTypes('fields', 'array');
	}
}
