<?php

namespace App\Command;

use App\Entity\Delivery\DeliveryCarrier;
use App\Repository\Delivery\DeliveryCarrierRepository;
use App\Service\Delivery\CarrierReferenceSyncService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Refreshes the cached carrier city/warehouse directories from carrier APIs. Intended to
 * run periodically (cron) because the directories are large and rarely change; the order
 * address picker then reads the cache instead of querying the carrier per search.
 */
#[AsCommand(
	name: 'app:delivery:sync-references',
	description: 'Syncs cached carrier city/warehouse reference directories.',
)]
class SyncCarrierReferencesCommand extends Command
{
	public function __construct(
		private readonly CarrierReferenceSyncService $syncService,
		private readonly DeliveryCarrierRepository $carrierRepository,
	)
	{
		parent::__construct();
	}

	protected function configure(): void
	{
		$this->addOption('carrier', null, InputOption::VALUE_REQUIRED, 'Limit the sync to a single carrier code (e.g. nova_poshta).');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$io = new SymfonyStyle($input, $output);
		$code = $input->getOption('carrier');

		$carriers = $code !== null
			? array_filter([$this->carrierRepository->findOneBy(['code' => $code])])
			: $this->carrierRepository->findBy(['active' => true]);

		if ($carriers === []) {
			$io->warning('No matching carriers to sync.');

			return Command::SUCCESS;
		}

		foreach ($carriers as $carrier) {
			/** @var DeliveryCarrier $carrier */
			$io->writeln($this->syncService->sync($carrier));
		}

		$io->success('Carrier reference sync finished.');

		return Command::SUCCESS;
	}
}
