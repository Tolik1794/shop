<?php

namespace App\Form\Admin\Type;

use App\Entity\Delivery\StoreContactProfile;
use App\Entity\Delivery\DispatchLocation;
use App\Entity\Store;
use App\Entity\User\User;
use App\Enum\ActiveStatusEnum;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class DispatchLocationType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		/** @var Store $store */
		$store = $options['store'];
		$builder
			->add('name', null, ['label' => 'admin.common.name'])
			->add('city', null, ['required' => false, 'label' => 'delivery.dispatch.city'])
			->add('address', TextareaType::class, ['required' => false, 'label' => 'delivery.dispatch.address'])
			->add('contactProfile', EntityType::class, [
				'class' => StoreContactProfile::class,
				'choices' => $options['contact_profiles'],
				'required' => true,
				'label' => 'delivery.dispatch.contact_profile',
				'attr' => ['class' => 'select2'],
			])
			->add('responsibles', EntityType::class, [
				'class' => User::class,
				'choices' => $store->getManagers()->getValues(),
				'choice_label' => 'email',
				'multiple' => true,
				'required' => false,
				'label' => 'delivery.dispatch.responsibles',
				'attr' => ['class' => 'select2'],
			])
			->add('status', EnumType::class, ['class' => ActiveStatusEnum::class, 'choices' => ActiveStatusEnum::userSelectableCases()]);

		foreach ($options['carrier_configurations'] as $configuration) {
			$prefix = 'carrier_' . $configuration['storeCarrier']->getId() . '_';
			$builder->add($prefix . 'enabled', CheckboxType::class, [
				'mapped' => false,
				'required' => false,
				'data' => $configuration['mapping']->isEnabled(),
				'label' => 'delivery.field.enabled',
			]);
			foreach ($configuration['fields'] as $field) {
				$builder->add($prefix . $field->key, TextType::class, [
					'mapped' => false,
					'required' => false,
					'data' => ($configuration['mapping']->getSettings() ?? [])[$field->key] ?? null,
					'label' => $field->label,
					'help' => $field->help,
				]);
			}
		}
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults(['data_class' => DispatchLocation::class, 'contact_profiles' => [], 'carrier_configurations' => []]);
		$resolver->setRequired('store');
		$resolver->setAllowedTypes('store', Store::class);
		$resolver->setAllowedTypes('contact_profiles', 'array');
		$resolver->setAllowedTypes('carrier_configurations', 'array');
	}
}
