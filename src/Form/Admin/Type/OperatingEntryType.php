<?php

namespace App\Form\Admin\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{ChoiceType,DateType,IntegerType,NumberType,TextType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class OperatingEntryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('category', TextType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Length(max: 80)]])
            ->add('accruedOn', DateType::class, ['label' => 'Accrual date', 'input' => 'datetime_immutable', 'constraints' => [new Assert\NotNull()]])
            ->add('kind', ChoiceType::class, ['label' => 'Entry type', 'choices' => [
                'Fixed expense' => 'fixed', 'Variable expense' => 'variable', 'One-time expense' => 'once',
                'Hourly work' => 'hourly', 'Own labor' => 'own'], 'constraints' => [new Assert\NotBlank()]])
            ->add('paidOn', DateType::class, ['label' => 'Payment date (empty if unpaid)', 'required' => false, 'input' => 'datetime_immutable']);
        foreach (['amount' => 'Expense amount', 'hourlyRate' => 'Hourly rate'] as $name => $label) {
            $builder->add($name, NumberType::class, ['label' => $label, 'required' => false, 'scale' => 2,
                'constraints' => [new Assert\Range(min: 0, max: 999999999999.99)]]);
        }
        foreach (['plannedMinutes' => 'Planned active minutes', 'actualMinutes' => 'Actual active minutes',
            'sale' => 'Order ID', 'batch' => 'Stock batch ID'] as $name => $label) {
            $builder->add($name, IntegerType::class, ['label' => $label, 'required' => false,
                'constraints' => [new Assert\Range(min: 0, max: 2147483647)]]);
        }
    }
}
