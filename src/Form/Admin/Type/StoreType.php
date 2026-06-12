<?php

namespace App\Form\Admin\Type;

use App\Entity\Currency;
use App\Entity\LegalEntity;
use App\Entity\Store;
use App\Enum\ActiveStatusEnum;
use App\Enum\CostingMethodEnum;
use App\Manager\StoreManager;
use App\Repository\LegalEntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

class StoreType extends AbstractType
{
	public function __construct(private readonly StoreManager $storeManager)
	{
	}

	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		/** @var Store $store */
		$store = $builder->getData();
		$builder
			->add('avatar', FileType::class, [
				'required' => false,
				'mapped' => false,
				'data' => $this->storeManager->getAvatar($store),
				'constraints' => [
					new File([
						'mimeTypes' => ['image/jpeg', 'image/png'],
					]),
				],
			])
			->add('name')
			->add('slug')
			->add('phone')
			->add('email')
			->add('description')
			->add('status', EnumType::class, [
				'class' => ActiveStatusEnum::class,
				'choices' => ActiveStatusEnum::userSelectableCases(),
			])
			->add('costingMethod', EnumType::class, [
				'class' => CostingMethodEnum::class,
			])
			->add('allowBackorders');

		if ($options['manage_markup']) {
			$builder
				->add('defaultMarkupPercent', NumberType::class, [
					'required' => false,
					'scale' => 4,
					'html5' => true,
					'attr' => ['min' => 0, 'step' => '0.0001'],
					'help' => 'admin.store.help.default_markup',
				])
				->add('autoPriceRoundingStep', NumberType::class, [
					'scale' => 4,
					'html5' => true,
					'attr' => ['min' => 0, 'step' => '0.0001'],
					'help' => 'admin.store.help.auto_price_rounding_step',
				]);
		}

		$builder
			->add('baseCurrency', EntityType::class, [
				'class' => Currency::class,
				'choice_label' => 'code',
				'required' => true,
				'attr' => ['class' => 'select2'],
			])
			->add('legalEntity', EntityType::class, [
				'class' => LegalEntity::class,
				'query_builder' => static fn (LegalEntityRepository $repository)
					=> $repository->createQueryBuilder('legal_entity')
						->andWhere('legal_entity.deletedAt IS NULL')
						->orderBy('legal_entity.name', 'ASC'),
				'choice_label' => static fn (LegalEntity $legalEntity): string => (string) $legalEntity,
				'required' => false,
				'placeholder' => 'admin.legal_entity.fields.store_placeholder',
				'label' => 'admin.legal_entity.fields.legal_entity',
				'attr' => ['class' => 'select2'],
			])
			->setMethod($options['method']);
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults([
			'data_class' => Store::class,
			'manage_markup' => false,
		]);
		$resolver->setAllowedTypes('manage_markup', 'bool');
	}
}
