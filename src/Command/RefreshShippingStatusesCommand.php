<?php

namespace App\Command;

use App\Service\Delivery\ShippingStatusUpdater;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Polls carriers for shipment status updates on trackable declarations.
 * Intended to run periodically (cron). Each declaration is refreshed
 * independently; carrier/network errors on one do not abort the batch.
 */
#[AsCommand(
	name: 'app:delivery:refresh-statuses',
	description: 'Refreshes carrier-side status for trackable shipping declarations.',
)]
class RefreshShippingStatusesCommand extends Command
{
	public function __construct(private readonly ShippingStatusUpdater $statusUpdater)
	{
		parent::__construct();
	}

	protected function configure(): void
	{
		$this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum number of declarations to poll in this run.', '100');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$io = new SymfonyStyle($input, $output);
		$limit = max(1, (int) $input->getOption('limit'));

		$changed = $this->statusUpdater->refreshTrackable($limit);

		$io->success(sprintf('Refreshed shipping declarations; %d changed status.', $changed));

		return Command::SUCCESS;
	}
}
