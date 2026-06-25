<?php

namespace App\Command;

use App\Service\Observability\SentryBreadcrumbRecorder;
use Sentry\SentrySdk;
use Sentry\Severity;
use Sentry\State\Scope;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function Sentry\captureMessage;

/**
 * Verifies the Sentry integration without touching business flows: sends a test breadcrumb +
 * message to the configured DSN. Intended for local/stage verification — it is a console
 * command (not an HTTP route) and is a no-op with a clear warning when no DSN is configured
 * (dev/test or unset), so it can never emit noise from a misconfigured environment.
 */
#[AsCommand(
	name: 'app:sentry:test',
	description: 'Sends a test event to Sentry to verify the error-monitoring integration.',
)]
class SentryTestCommand extends Command
{
	public function __construct(
		private readonly SentryBreadcrumbRecorder $breadcrumbRecorder,
	)
	{
		parent::__construct();
	}

	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$io = new SymfonyStyle($input, $output);
		$hub = SentrySdk::getCurrentHub();
		$client = $hub->getClient();

		// The bundle always builds a client; events are only delivered when a DSN is configured.
		if ($client === null || $client->getOptions()->getDsn() === null) {
			$io->warning('Sentry is not active (no DSN, or dev/test environment). Nothing was sent.');

			return Command::SUCCESS;
		}

		$this->breadcrumbRecorder->record('test', 'Sentry test command invoked');

		$hub->configureScope(static function (Scope $scope): void {
			$scope->setTag('test', 'true');
		});

		$eventId = captureMessage('Sentry integration test', Severity::info());
		$hub->getClient()?->flush();

		if ($eventId === null) {
			$io->warning('Event was not captured (it may have been filtered). Check the Sentry configuration.');

			return Command::FAILURE;
		}

		$io->success(sprintf('Test event sent to Sentry. Event ID: %s', (string) $eventId));

		return Command::SUCCESS;
	}
}
