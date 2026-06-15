<?php

namespace App\Form\Admin\Type;

use App\Entity\User\User;
use App\Entity\Warehouse;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class WarehouseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name')
            ->add('city', TextType::class, [
                'required' => false,
                'label' => 'delivery.sending_point.field.city_ref',
            ])
            ->add('address', TextareaType::class, [
                'required' => false,
                'label' => 'delivery.dispatch.address',
            ])
            ->add('responsibles', EntityType::class, [
                'class' => User::class,
                'choices' => $options['managers'],
                'choice_label' => static fn (User $user): string => trim(($user->getFirstName() ?? '') . ' ' . ($user->getLastName() ?? '')) ?: (string) $user->getEmail(),
                'multiple' => true,
                'required' => false,
                'by_reference' => false,
                'label' => 'delivery.dispatch.responsibles',
                'attr' => ['class' => 'select2'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Warehouse::class,
            'managers' => [],
        ]);
        $resolver->setAllowedTypes('managers', 'array');
    }
}
