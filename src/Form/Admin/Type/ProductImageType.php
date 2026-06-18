<?php

namespace App\Form\Admin\Type;

use App\Entity\ProductImage;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ProductImageType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder
			->add('alt', TextType::class, [
				'required' => false,
				'label' => 'admin.product.images.alt',
			])
			->add('sortOrder', IntegerType::class, [
				'required' => true,
				'label' => 'admin.product.images.sort_order',
				'attr' => ['min' => 0],
			])
			->add('remove', CheckboxType::class, [
				'required' => false,
				'mapped' => false,
				'label' => 'admin.product.images.remove',
			]);
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults([
			'data_class' => ProductImage::class,
		]);
	}
}
