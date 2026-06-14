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
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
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
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults(['data_class' => DispatchLocation::class, 'contact_profiles' => []]);
		$resolver->setRequired('store');
		$resolver->setAllowedTypes('store', Store::class);
		$resolver->setAllowedTypes('contact_profiles', 'array');
	}
}
