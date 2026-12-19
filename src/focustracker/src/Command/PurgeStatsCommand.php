<?php

namespace PrestaShop\Module\FocusTracker\Command;

use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * php bin/console focustracker:stats:purge [--days=30]
 *
 * one job, two ways to run it - this is the symfony way: a console command, registered as a service
 * with the "console.command" tag (config/services.yml). needs shell access, gives options, exit codes,
 * and works without a web server. the legacy way is controllers/front/cron.php (url + token).
 *
 * symfony code doesn't use the legacy Db class: the database comes in as an injected DBAL connection.
 */
class PurgeStatsCommand extends Command
{
    /** @var Connection */
    private $connection;

    /** @var string */
    private $dbPrefix;

    /** @var ConfigurationInterface */
    private $configuration;

    public function __construct(Connection $connection, $dbPrefix, ConfigurationInterface $configuration)
    {
        parent::__construct();
        $this->connection = $connection;
        $this->dbPrefix = $dbPrefix;
        $this->configuration = $configuration;
    }

    protected function configure()
    {
        $this
            ->setName('focustracker:stats:purge')
            ->setDescription('Deletes Focus Tracker stats older than the retention period')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Keep this many days (default: the module setting)');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $days = (int) ($input->getOption('days') ?: $this->configuration->get('FOCUSTRACKER_STATS_DAYS'));
        if ($days < 1) {
            $output->writeln('<error>--days must be at least 1</error>');

            return 1;
        }

        $deleted = $this->connection->executeUpdate(
            'DELETE FROM ' . $this->dbPrefix . 'focustracker_stat WHERE `date` < DATE_SUB(CURDATE(), INTERVAL :days DAY)',
            ['days' => $days]
        );

        $output->writeln(sprintf('Deleted %d stat rows older than %d days.', $deleted, $days));

        return 0;
    }
}
