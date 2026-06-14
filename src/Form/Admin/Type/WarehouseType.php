<?php

namespace App\Form\Admin\Type;

use App\Entity\Warehouse;
use App\Entity\Delivery\DispatchLocation;
use App\Entity\Store;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class WarehouseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name')
            ->add('dispatchLocation', EntityType::class, [
	            'class' => DispatchLocation::class,
	            'choices' => $options['dispatch_locations'],
	            'required' => false,
	            'placeholder' => 'delivery.dispatch.location_placeholder',
	            'label' => 'delivery.dispatch.primary_location',
	            'attr' => ['class' => 'select2'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Warehouse::class,
	        'dispatch_locations' => [],
        ]);
	    $resolver->setAllowedTypes('dispatch_locations', 'array');
    }
}
