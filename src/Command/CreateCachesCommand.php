<?php

declare(strict_types=1);

namespace Infinispan\Symfony\Command;

use Infinispan\Client;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Creates the Infinispan caches the bundle's services use, so the
 * server's configuration needs no editing. Caches that exist are left as
 * they are.
 */
#[AsCommand(name: 'infinispan:caches', description: 'Create the Infinispan caches this application uses, if they are missing')]
final class CreateCachesCommand extends Command
{
    /** @param  list<string>  $names */
    public function __construct(
        private readonly Client $client,
        private readonly array $names,
        private readonly string $configuration,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('volatile', null, InputOption::VALUE_NONE, 'Do not keep the caches in the server configuration, so a restart removes them');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $admin = $this->client->admin();
        $existing = $admin->cacheNames();
        foreach (array_values(array_unique($this->names)) as $name) {
            if (in_array($name, $existing, true)) {
                $output->writeln("<comment>exists</comment>  $name");

                continue;
            }
            $admin->getOrCreateCache($name, configuration: $this->configuration, volatile: (bool) $input->getOption('volatile'));
            $output->writeln("<info>created</info> $name");
        }

        return Command::SUCCESS;
    }
}
