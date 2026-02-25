<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Command;

use MauticPlugin\CustomObjectsBundle\Model\DataFeedModel;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'mautic:custom-objects:refresh-feeds',
    description: 'Refresh data feeds that are due for update'
)]
class RefreshDataFeedsCommand extends Command
{
    private DataFeedModel $dataFeedModel;

    public function __construct(DataFeedModel $dataFeedModel)
    {
        parent::__construct();
        $this->dataFeedModel = $dataFeedModel;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $feeds = $this->dataFeedModel->findDueForRefresh();

        if (empty($feeds)) {
            $output->writeln('No feeds due for refresh.');

            return Command::SUCCESS;
        }

        $output->writeln(sprintf('Found %d feed(s) due for refresh.', count($feeds)));

        $refreshed = 0;
        $errors    = 0;

        foreach ($feeds as $feed) {
            $output->write(sprintf('  Refreshing "%s" (%s)... ', $feed->getName(), $feed->getUrl()));

            if ($this->dataFeedModel->refreshFeed($feed)) {
                $output->writeln('OK');
                ++$refreshed;
            } else {
                $output->writeln('FAILED');
                ++$errors;
            }
        }

        $output->writeln(sprintf("\nDone: %d refreshed, %d errors.", $refreshed, $errors));

        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
