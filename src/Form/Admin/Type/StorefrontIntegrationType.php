<?php

namespace App\Form\Admin\Type;

use App\Entity\StorefrontIntegration;
use App\Enum\StorefrontIntegrationStatus;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class StorefrontIntegrationType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		/** @var StorefrontIntegration|null $integration */
		$integration = $builder->getData();

		$builder
			->add('version', HiddenType::class, [
				'mapped' => false,
				'data' => (string) ($integration?->getVersion() ?? 1),
			])
			->add('name', TextType::class, [
				'label' => 'storefront.integration.field.name',
			])
			->add('status', EnumType::class, [
				'class' => StorefrontIntegrationStatus::class,
				'choices' => StorefrontIntegrationStatus::editableCases(),
				'choice_label' => static fn (StorefrontIntegrationStatus $status): string => 'storefront.integration.status.' . $status->value,
				'label' => 'storefront.integration.field.status',
			])
			->add('webhookUrl', TextType::class, [
				'required' => false,
				'label' => 'storefront.integration.field.webhook_url',
				'help' => 'storefront.integration.help.webhook_url',
			])
			->add('allowedIpsText', TextareaType::class, [
				'mapped' => false,
				'required' => false,
				'data' => implode("\n", $integration?->getAllowedIps() ?? []),
				'label' => 'storefront.integration.field.allowed_ips',
				'help' => 'storefront.integration.help.allowed_ips',
			])
			->add('allowedOriginsText', TextareaType::class, [
				'mapped' => false,
				'required' => false,
				'data' => implode("\n", $integration?->getAllowedOrigins() ?? []),
				'label' => 'storefront.integration.field.allowed_origins',
				'help' => 'storefront.integration.help.allowed_origins',
			]);

		$builder->addEventListener(FormEvents::POST_SET_DATA, static function (FormEvent $event): void {
			$data = $event->getData();
			if ($data instanceof StorefrontIntegration && $event->getForm()->has('version')) {
				$event->getForm()->get('version')->setData((string) $data->getVersion());
			}
		});
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults(['data_class' => StorefrontIntegration::class]);
	}
}
