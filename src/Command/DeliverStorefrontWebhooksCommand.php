<?php

namespace App\Command;

use App\Repository\StorefrontIntegrationRepository;
use App\Service\Storefront\Webhook\StorefrontWebhookDeliveryService;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
	name: 'app:storefront:webhook:deliver',
	description: 'Delivers pending storefront catalog-change webhook signals (cron).',
)]
class DeliverStorefrontWebhooksCommand extends Command
{
	private const CLAIM_LEASE_SECONDS = 300;

	public function __construct(
		private readonly StorefrontIntegrationRepository $integrations,
		private readonly StorefrontWebhookDeliveryService $deliveryService,
	) {
		parent::__construct();
	}

	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$io = new SymfonyStyle($input, $output);
		$now = new DateTimeImmutable();

		$delivered = 0;
		$failed = 0;
		$skipped = 0;

		foreach ($this->integrations->findActiveWithWebhookDue($now) as $integration) {
			$leaseUntil = $now->modify('+' . self::CLAIM_LEASE_SECONDS . ' seconds');
			if (!$this->integrations->claimWebhook((int) $integration->getId(), $leaseUntil, $now)) {
				// Another worker is delivering this integration.
				continue;
			}

			match ($this->deliveryService->deliver($integration, $now)) {
				StorefrontWebhookDeliveryService::RESULT_DELIVERED => $delivered++,
				StorefrontWebhookDeliveryService::RESULT_FAILED => $failed++,
				default => $skipped++,
			};
		}

		$io->success(sprintf('Webhook delivery finished: %d delivered, %d failed, %d skipped.', $delivered, $failed, $skipped));

		return Command::SUCCESS;
	}
}
