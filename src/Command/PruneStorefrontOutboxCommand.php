<?php

namespace App\Command;

use App\Repository\StorefrontOutboxEventRepository;
use App\Repository\StoreRepository;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
	name: 'app:storefront:outbox:prune',
	description: 'Removes storefront outbox events older than the retention period (cron).',
)]
class PruneStorefrontOutboxCommand extends Command
{
	private const DEFAULT_RETENTION_DAYS = 30;

	public function __construct(
		private readonly StorefrontOutboxEventRepository $outboxEvents,
		private readonly StoreRepository $stores,
	) {
		parent::__construct();
	}

	protected function configure(): void
	{
		$this->addOption('days', null, InputOption::VALUE_REQUIRED, 'Retention period in days.', (string) self::DEFAULT_RETENTION_DAYS);
	}

	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$io = new SymfonyStyle($input, $output);
		$days = max(1, (int) $input->getOption('days'));
		$threshold = (new DateTimeImmutable())->modify("-{$days} days");

		// Advance each store's prune watermark before deleting, so clients behind it get 410.
		foreach ($this->outboxEvents->maxPrunedSeqPerStore($threshold) as $storeId => $maxSeq) {
			$this->stores->bumpStorefrontPrunedSeq($storeId, $maxSeq);
		}

		$deleted = $this->outboxEvents->pruneOlderThan($threshold);

		$io->success(sprintf('Pruned %d storefront outbox event(s) older than %d day(s).', $deleted, $days));

		return Command::SUCCESS;
	}
}
