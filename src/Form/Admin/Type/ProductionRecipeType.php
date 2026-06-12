<?php

namespace App\Form\Admin\Type;

use App\Entity\Product;
use App\Entity\ProductionRecipe;
use App\Entity\Store;
use App\Enum\ActiveStatusEnum;
use App\Enum\ProductKindEnum;
use App\Repository\ProductRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ProductionRecipeType extends AbstractType
{
	public function __construct(private readonly ProductRepository $productRepository)
	{
	}

	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder
			->add('name')
			->add('isDefault')
			->add('status', EnumType::class, [
				'class' => ActiveStatusEnum::class,
				'choices' => ActiveStatusEnum::userSelectableCases(),
				'choice_label' => fn (ActiveStatusEnum $choice): string => $choice->value,
			])
			->add('items', CollectionType::class, [
				'entry_type' => ProductionRecipeItemType::class,
				'entry_options' => [
					'label' => false,
					'store' => $options['store'],
					'material_ajax_url' => $options['material_ajax_url'],
				],
				'allow_add' => true,
				'allow_delete' => true,
				'by_reference' => false,
				'label' => false,
			]);

		/** @var ProductionRecipe|null $recipe */
		$recipe = $builder->getData();
		$this->addProductField($builder, $options, $recipe?->getProduct());

		$builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($options): void {
			$data = $event->getData();
			if (!is_array($data) || empty($data['product']) || !$options['store'] instanceof Store) {
				return;
			}

			$product = $this->productRepository->findOneBy([
				'id' => $data['product'],
				'store' => $options['store'],
				'canBeManufactured' => true,
			]);

			if ($product instanceof Product && $product->getProductKind() !== ProductKindEnum::SERVICE) {
				$this->addProductField($event->getForm(), $options, $product);
			}
		});
	}

	private function addProductField(FormBuilderInterface|FormInterface $form, array $options, ?Product $selectedProduct = null): void
	{
		$form->add('product', EntityType::class, [
			'class' => Product::class,
			'choices' => $selectedProduct ? [$selectedProduct] : [],
			'choice_label' => fn (Product $product): string => sprintf('%s (%s)', $product->getName(), $product->getCode()),
			'placeholder' => 'Select product',
			'attr' => [
				'class' => 'select2',
				'data-select2-ajax-url' => $options['product_ajax_url'],
				'data-select2-minimum-input-length' => 3,
			],
		]);
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults([
			'data_class' => ProductionRecipe::class,
			'store' => null,
			'product_ajax_url' => null,
			'material_ajax_url' => null,
		]);

		$resolver->setAllowedTypes('store', ['null', Store::class]);
		$resolver->setAllowedTypes('product_ajax_url', ['null', 'string']);
		$resolver->setAllowedTypes('material_ajax_url', ['null', 'string']);
	}
}
