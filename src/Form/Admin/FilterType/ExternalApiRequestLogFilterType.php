<?php

namespace App\Form\Admin\FilterType;

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ExternalApiRequestLogFilterType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder
			->add('dateFrom', DateType::class, [
				'label' => 'external_api_request.filter.date_from',
				'required' => false,
				'mapped' => false,
				'widget' => 'single_text',
				'query_callback' => function (QueryBuilder $qb, mixed $value): void {
					if ($value instanceof DateTimeInterface) {
						$rootAlias = current($qb->getRootAliases());
						$date = DateTimeImmutable::createFromInterface($value)->setTime(0, 0);
						$qb->andWhere(sprintf('%s.occurredAt >= :apiRequestDateFrom', $rootAlias))
							->setParameter('apiRequestDateFrom', $date);
					}
				},
			])
			->add('dateTo', DateType::class, [
				'label' => 'external_api_request.filter.date_to',
				'required' => false,
				'mapped' => false,
				'widget' => 'single_text',
				'query_callback' => function (QueryBuilder $qb, mixed $value): void {
					if ($value instanceof DateTimeInterface) {
						$rootAlias = current($qb->getRootAliases());
						$date = DateTimeImmutable::createFromInterface($value)->setTime(0, 0)->modify('+1 day');
						$qb->andWhere(sprintf('%s.occurredAt < :apiRequestDateTo', $rootAlias))
							->setParameter('apiRequestDateTo', $date);
					}
				},
			])
			->add('integration', ChoiceType::class, [
				'label' => 'external_api_request.filter.integration',
				'required' => false,
				'mapped' => false,
				'choices' => [
					'Nova Poshta' => 'nova_poshta',
					'Ukrposhta' => 'ukrposhta',
					'Meest' => 'meest',
					'NBU' => 'nbu',
					'Payment services' => 'payment',
				],
				'query_callback' => function (QueryBuilder $qb, mixed $value): void {
					if (is_string($value) && $value !== '') {
						$rootAlias = current($qb->getRootAliases());
						$qb->andWhere(sprintf('%s.integration = :apiRequestIntegration', $rootAlias))
							->setParameter('apiRequestIntegration', $value);
					}
				},
			])
			->add('status', ChoiceType::class, [
				'label' => 'external_api_request.filter.status',
				'required' => false,
				'mapped' => false,
				'choices' => [
					'external_api_request.status.all' => '',
					'external_api_request.status.success' => 'success',
					'external_api_request.status.error' => 'error',
				],
				'query_callback' => function (QueryBuilder $qb, mixed $value): void {
					if ($value === 'success' || $value === 'error') {
						$rootAlias = current($qb->getRootAliases());
						$qb->andWhere(sprintf('%s.success = :apiRequestSuccess', $rootAlias))
							->setParameter('apiRequestSuccess', $value === 'success');
					}
				},
			])
			->add('httpStatusCode', IntegerType::class, [
				'label' => 'external_api_request.filter.http_status_code',
				'required' => false,
				'mapped' => false,
				'query_callback' => function (QueryBuilder $qb, mixed $value): void {
					if ($value !== null && $value !== '') {
						$rootAlias = current($qb->getRootAliases());
						$qb->andWhere(sprintf('%s.httpStatusCode = :apiRequestHttpStatusCode', $rootAlias))
							->setParameter('apiRequestHttpStatusCode', (int) $value);
					}
				},
			])
			->add('apiMethod', TextType::class, [
				'label' => 'external_api_request.filter.api_method',
				'required' => false,
				'mapped' => false,
				'query_callback' => function (QueryBuilder $qb, mixed $value): void {
					if (is_string($value) && trim($value) !== '') {
						$rootAlias = current($qb->getRootAliases());
						$qb->andWhere(sprintf('(%1$s.endpoint LIKE :apiRequestApiMethod OR %1$s.apiMethod LIKE :apiRequestApiMethod)', $rootAlias))
							->setParameter('apiRequestApiMethod', '%' . trim($value) . '%');
					}
				},
			])
			->add('search', SearchType::class, [
				'label' => 'external_api_request.filter.search',
				'required' => false,
				'mapped' => false,
				'query_callback' => function (QueryBuilder $qb, mixed $value): void {
					if (is_string($value) && trim($value) !== '') {
						$rootAlias = current($qb->getRootAliases());
						$qb->andWhere(sprintf('(%1$s.requestBody LIKE :apiRequestSearch OR %1$s.responseBody LIKE :apiRequestSearch OR %1$s.errorMessage LIKE :apiRequestSearch)', $rootAlias))
							->setParameter('apiRequestSearch', '%' . trim($value) . '%');
					}
				},
			])
			->add('relatedEntity', TextType::class, [
				'label' => 'external_api_request.filter.related_entity',
				'required' => false,
				'mapped' => false,
				'query_callback' => function (QueryBuilder $qb, mixed $value): void {
					if (is_string($value) && trim($value) !== '') {
						$rootAlias = current($qb->getRootAliases());
						$qb->andWhere(sprintf('(%1$s.relatedEntityType LIKE :apiRequestRelatedEntity OR %1$s.relatedEntityLabel LIKE :apiRequestRelatedEntity OR %1$s.relatedEntityId = :apiRequestRelatedEntityId)', $rootAlias))
							->setParameter('apiRequestRelatedEntity', '%' . trim($value) . '%')
							->setParameter('apiRequestRelatedEntityId', ctype_digit(trim($value)) ? (int) trim($value) : 0);
					}
				},
			])
			->add('quick', HiddenType::class, [
				'label' => false,
				'required' => false,
				'mapped' => false,
				'query_callback' => function (QueryBuilder $qb, mixed $value): void {
					if (!is_string($value) || $value === '') {
						return;
					}

					$rootAlias = current($qb->getRootAliases());

					match ($value) {
						'error' => $qb
							->andWhere(sprintf('%s.success = :apiRequestQuickError', $rootAlias))
							->setParameter('apiRequestQuickError', false),
						'success' => $qb
							->andWhere(sprintf('%s.success = :apiRequestQuickSuccess', $rootAlias))
							->setParameter('apiRequestQuickSuccess', true),
						'slow' => $qb
							->andWhere(sprintf('%s.durationMs > :apiRequestQuickSlow', $rootAlias))
							->setParameter('apiRequestQuickSlow', 2000),
						'today' => $qb
							->andWhere(sprintf('%s.occurredAt >= :apiRequestQuickTodayFrom', $rootAlias))
							->andWhere(sprintf('%s.occurredAt < :apiRequestQuickTodayTo', $rootAlias))
							->setParameter('apiRequestQuickTodayFrom', new DateTimeImmutable('today'))
							->setParameter('apiRequestQuickTodayTo', new DateTimeImmutable('tomorrow')),
						default => null,
					};
				},
			])
			->setMethod('GET');
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults([
			'csrf_protection' => false,
		]);
	}
}
