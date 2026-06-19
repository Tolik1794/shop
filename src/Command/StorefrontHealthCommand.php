<?php

namespace App\Command;

use App\Repository\StorefrontIntegrationRepository;
use App\Repository\StorefrontOutboxEventRepository;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Reports Storefront sync health metrics (webhook backlog, sync lag and webhook failure state)
 * and alerts when a threshold is exceeded. Read-only: no locks, transactions or schema changes.
 *
 * Alerting is delivery-free by design: on a threshold breach the command logs a `critical` event
 * on the `storefront` channel and exits non-zero, so the host cron/monitoring escalates. Run it
 * from cron alongside app:storefront:webhook:deliver / :outbox:prune.
 */
#[AsCommand(
	name: 'app:storefront:health',
	description: 'Reports storefront webhook backlog, sync lag and webhook failures; non-zero exit on threshold breach (cron).',
)]
class StorefrontHealthCommand extends Command
{
	private const DEFAULT_MAX_BACKLOG = 500;
	private const DEFAULT_MAX_LAG_SECONDS = 900;
	private const DEFAULT_MAX_WEBHOOK_ATTEMPTS = 5;

	public function __construct(
		private readonly StorefrontIntegrationRepository $integrations,
		private readonly StorefrontOutboxEventRepository $outboxEvents,
		private readonly LoggerInterface $storefrontLogger,
	) {
		parent::__construct();
	}

	protected function configure(): void
	{
		$this
			->addOption('max-backlog', null, InputOption::VALUE_REQUIRED, 'Undelivered webhook events before alerting.', self::DEFAULT_MAX_BACKLOG)
			->addOption('max-lag-seconds', null, InputOption::VALUE_REQUIRED, 'Sync lag in seconds before alerting.', self::DEFAULT_MAX_LAG_SECONDS)
			->addOption('max-webhook-attempts', null, InputOption::VALUE_REQUIRED, 'Failed webhook attempts before alerting.', self::DEFAULT_MAX_WEBHOOK_ATTEMPTS)
			->addOption('json', null, InputOption::VALUE_NONE, 'Output metrics as JSON for machine consumption.');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$io = new SymfonyStyle($input, $output);
		$now = new DateTimeImmutable();

		$maxBacklog = (int) $input->getOption('max-backlog');
		$maxLagSeconds = (int) $input->getOption('max-lag-seconds');
		$maxAttempts = (int) $input->getOption('max-webhook-attempts');

		$metrics = [];
		$breaches = [];

		foreach ($this->integrations->findActiveWithWebhook() as $integration) {
			$store = $integration->getStore();
			if ($store === null) {
				continue;
			}

			$deliveredSeq = $integration->getWebhookDeliveredSeq();
			$backlog = $this->outboxEvents->countAfterForStore($store, $deliveredSeq);
			$oldest = $backlog > 0 ? $this->outboxEvents->oldestUndeliveredOccurredAtForStore($store, $deliveredSeq) : null;
			$lagSeconds = $oldest !== null ? max(0, $now->getTimestamp() - $oldest->getTimestamp()) : 0;
			$failedAttempts = $integration->getWebhookFailedAttempts();

			$integrationBreaches = [];
			if ($backlog > $maxBacklog) {
				$integrationBreaches[] = 'backlog';
			}
			if ($lagSeconds > $maxLagSeconds) {
				$integrationBreaches[] = 'lag';
			}
			if ($failedAttempts > $maxAttempts) {
				$integrationBreaches[] = 'webhook_failures';
			}

			$metric = [
				'integration' => $integration->getPublicId(),
				'store' => $store->getPublicId(),
				'backlog' => $backlog,
				'lagSeconds' => $lagSeconds,
				'webhookFailedAttempts' => $failedAttempts,
				'webhookNextAttemptAt' => $integration->getWebhookNextAttemptAt()?->format(DATE_ATOM),
				'breaches' => $integrationBreaches,
			];
			$metrics[] = $metric;

			if ($integrationBreaches !== []) {
				$breaches[] = $metric;
			}
		}

		if ($breaches !== []) {
			// Alert: surface every breached integration on the storefront log stream so the host
			// cron/monitoring escalates. Context is a whitelist — no token, secret or PII.
			foreach ($breaches as $breach) {
				$this->storefrontLogger->critical('Storefront health threshold breached', [
					'event' => 'health.threshold_breach',
					'integration' => $breach['integration'],
					'store' => $breach['store'],
					'backlog' => $breach['backlog'],
					'lagSeconds' => $breach['lagSeconds'],
					'webhookFailedAttempts' => $breach['webhookFailedAttempts'],
					'breaches' => $breach['breaches'],
				]);
			}
		}

		if ($input->getOption('json')) {
			$output->writeln((string) json_encode([
				'checkedAt' => $now->format(DATE_ATOM),
				'thresholds' => ['backlog' => $maxBacklog, 'lagSeconds' => $maxLagSeconds, 'webhookAttempts' => $maxAttempts],
				'metrics' => $metrics,
				'breached' => $breaches !== [],
			], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

			return $breaches === [] ? Command::SUCCESS : Command::FAILURE;
		}

		if ($metrics === []) {
			$io->success('No active webhook integrations to check.');

			return Command::SUCCESS;
		}

		$io->table(
			['Integration', 'Store', 'Backlog', 'Lag (s)', 'Webhook fails', 'Next attempt', 'Breaches'],
			array_map(static fn (array $m): array => [
				$m['integration'],
				$m['store'],
				(string) $m['backlog'],
				(string) $m['lagSeconds'],
				(string) $m['webhookFailedAttempts'],
				$m['webhookNextAttemptAt'] ?? '-',
				$m['breaches'] === [] ? 'ok' : implode(',', $m['breaches']),
			], $metrics),
		);

		if ($breaches !== []) {
			$io->error(sprintf('%d integration(s) breached health thresholds.', count($breaches)));

			return Command::FAILURE;
		}

		$io->success(sprintf('All %d webhook integration(s) within thresholds.', count($metrics)));

		return Command::SUCCESS;
	}
}
