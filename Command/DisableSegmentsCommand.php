<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'mautic:custom-objects:segments:disable',
    description: 'Emergency disable custom object segment evaluation',
)]
class DisableSegmentsCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setHelp('This command disables custom object segment evaluation immediately. Use in emergency situations to prevent system overload.');
    }
    
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        // Get the Mautic configuration file path (Mautic 6+ uses config/, older uses app/config/)
        $configFile = __DIR__ . '/../../../config/local.php';
        if (!file_exists($configFile)) {
            $configFile = __DIR__ . '/../../../../../../app/config/local.php';
        }

        if (!file_exists($configFile)) {
            $io->error('Configuration file not found at: ' . $configFile);
            return Command::FAILURE;
        }
        
        // Load current configuration (Mautic uses $parameters variable, not return)
        $parameters = [];
        include $configFile;

        if (!is_array($parameters)) {
            $io->error('Invalid configuration file format');
            return Command::FAILURE;
        }

        // Set the parameter
        $parameters['custom_objects_segments_enabled'] = false;

        // Write back in Mautic format
        $configContent = '<?php' . PHP_EOL . '$parameters = ' . var_export($parameters, true) . ';' . PHP_EOL;
        
        if (file_put_contents($configFile, $configContent) === false) {
            $io->error('Failed to write configuration file');
            return Command::FAILURE;
        }
        
        $io->success('Custom object segments disabled successfully');
        $io->warning('You must clear the cache for changes to take effect:');
        $io->text('  php bin/console cache:clear');
        
        return Command::SUCCESS;
    }
}
