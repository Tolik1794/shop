<?php

namespace App\Form\Admin\Type;

use App\Entity\Delivery\StoreContactProfile;
use App\Enum\ActiveStatusEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class StoreContactProfileType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder
			->add('name', null, ['label' => 'delivery.dispatch.contact_profile'])
			->add('contactName', null, ['required' => false, 'label' => 'delivery.dispatch.contact_name'])
			->add('phone', TelType::class, ['label' => 'admin.common.phone'])
			->add('email', EmailType::class, ['required' => false, 'label' => 'admin.common.email'])
			->add('status', EnumType::class, ['class' => ActiveStatusEnum::class, 'choices' => ActiveStatusEnum::userSelectableCases()]);
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults(['data_class' => StoreContactProfile::class]);
	}
}
