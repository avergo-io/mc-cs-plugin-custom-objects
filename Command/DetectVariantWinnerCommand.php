<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\EmailBundle\Entity\Email;
use Mautic\EmailBundle\Entity\EmailRepository;
use Mautic\EmailBundle\Entity\Stat;
use Mautic\EmailBundle\Entity\StatRepository;
use MauticPlugin\CustomObjectsBundle\Service\StatisticalAnalyzer;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Command to detect statistically significant A/B test winners.
 * Should be run via cron (hourly recommended).
 */
class DetectVariantWinnerCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StatisticalAnalyzer $statisticalAnalyzer,
        private int $minSampleSize = 100,
        private float $confidenceThreshold = 0.05
    ) {
        parent::__construct();
    }

    public static function getDefaultName(): string
    {
        return 'mautic:custom-objects:detect-variant-winner';
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Detect statistically significant A/B test winners for email variants')
            ->setHelp('This command analyzes active email variants and determines winners based on statistical significance.')
            ->addOption(
                'dry-run',
                null,
                InputOption::VALUE_NONE,
                'Run analysis without marking winners'
            )
            ->addOption(
                'min-sample-size',
                null,
                InputOption::VALUE_REQUIRED,
                'Minimum number of sends per variant',
                (string) $this->minSampleSize
            )
            ->addOption(
                'confidence',
                null,
                InputOption::VALUE_REQUIRED,
                'Required confidence level (0.01-0.10, lower = stricter)',
                (string) $this->confidenceThreshold
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io     = new SymfonyStyle($input, $output);
        $dryRun = $input->getOption('dry-run');

        $minSampleSize       = (int) $input->getOption('min-sample-size');
        $confidenceThreshold = (float) $input->getOption('confidence');

        $io->title('Detecting Email Variant Winners');

        if ($dryRun) {
            $io->warning('DRY RUN MODE - No changes will be saved');
        }

        /** @var EmailRepository $emailRepository */
        $emailRepository = $this->entityManager->getRepository(Email::class);

        /** @var StatRepository $statRepository */
        $statRepository = $this->entityManager->getRepository(Stat::class);

        // Find all emails with variants that don't have a winner yet
        $qb = $emailRepository->createQueryBuilder('e');
        $qb->where('e.variantParent IS NULL') // Only get parent emails
            ->andWhere('e.isPublished = 1')
            ->andWhere('e.variantStartDate IS NOT NULL') // A/B test has started
            ->andWhere(
                $qb->expr()->orX(
                    "JSON_EXTRACT(e.variantSettings, '$.winner_declared') IS NULL",
                    "JSON_EXTRACT(e.variantSettings, '$.winner_declared') = 0"
                )
            );

        $parentEmails = $qb->getQuery()->getResult();

        $io->section(sprintf('Found %d active A/B tests to analyze', count($parentEmails)));

        $winnersFound = 0;
        $analyzed     = 0;

        foreach ($parentEmails as $parentEmail) {
            $variants = $parentEmail->getVariantChildren();

            if ($variants->count() === 0) {
                continue;
            }

            ++$analyzed;

            $io->writeln(sprintf(
                'Analyzing: <info>%s</info> (ID: %d) with %d variants',
                $parentEmail->getName(),
                $parentEmail->getId(),
                $variants->count()
            ));

            // Get stats for parent and all published children
            $allVariants = [$parentEmail];
            foreach ($variants as $variant) {
                if ($variant->isPublished()) {
                    $allVariants[] = $variant;
                }
            }

            if (count($allVariants) < 2) {
                $io->writeln('  <comment>Skipped: Less than 2 published variants</comment>');
                continue;
            }

            // Collect stats for each variant
            $variantStats = [];
            foreach ($allVariants as $variant) {
                $stats = $this->getVariantStats($statRepository, $variant, $parentEmail->getVariantStartDate());

                $variantStats[] = [
                    'email'       => $variant,
                    'sends'       => $stats['sends'],
                    'opens'       => $stats['opens'],
                    'clicks'      => $stats['clicks'],
                    'open_rate'   => $stats['sends'] > 0 ? ($stats['opens'] / $stats['sends']) * 100 : 0,
                    'click_rate'  => $stats['opens'] > 0 ? ($stats['clicks'] / $stats['opens']) * 100 : 0,
                ];

                $io->writeln(sprintf(
                    '  - %s: %d sends, %d opens (%.1f%%), %d clicks (%.1f%%)',
                    $variant->getName(),
                    $stats['sends'],
                    $stats['opens'],
                    $stats['sends'] > 0 ? ($stats['opens'] / $stats['sends']) * 100 : 0,
                    $stats['clicks'],
                    $stats['opens'] > 0 ? ($stats['clicks'] / $stats['opens']) * 100 : 0
                ));
            }

            // Sort by performance (open rate, then click rate)
            usort($variantStats, function ($a, $b) {
                if ($a['open_rate'] !== $b['open_rate']) {
                    return $b['open_rate'] <=> $a['open_rate'];
                }

                return $b['click_rate'] <=> $a['click_rate'];
            });

            $topTwo = array_slice($variantStats, 0, 2);

            // Check minimum sample size
            if (!$this->statisticalAnalyzer->meetsMinimumSampleSize(
                $topTwo[0]['sends'],
                $topTwo[1]['sends'],
                $minSampleSize
            )) {
                $io->writeln(sprintf(
                    '  <comment>Skipped: Insufficient data (need %d sends per variant, got %d and %d)</comment>',
                    $minSampleSize,
                    $topTwo[0]['sends'],
                    $topTwo[1]['sends']
                ));
                continue;
            }

            // Calculate statistical significance based on winner criteria
            $winnerCriteria = $parentEmail->getVariantSettings()['winnerCriteria'] ?? 'email.openrate';

            if ('email.openrate' === $winnerCriteria) {
                $pValue = $this->statisticalAnalyzer->calculatePValue(
                    $topTwo[0]['opens'],
                    $topTwo[0]['sends'],
                    $topTwo[1]['opens'],
                    $topTwo[1]['sends']
                );
            } else { // email.clickthrough
                $pValue = $this->statisticalAnalyzer->calculatePValue(
                    $topTwo[0]['clicks'],
                    $topTwo[0]['opens'],
                    $topTwo[1]['clicks'],
                    $topTwo[1]['opens']
                );
            }

            $confidenceLevel = $this->statisticalAnalyzer->calculateConfidenceLevel($pValue);
            $isSignificant   = $this->statisticalAnalyzer->isStatisticallySignificant($pValue, $confidenceThreshold);

            $io->writeln(sprintf(
                '  Statistical Analysis: p-value=%.4f, confidence=%.1f%%, significant=%s',
                $pValue,
                $confidenceLevel,
                $isSignificant ? 'YES' : 'NO'
            ));

            if ($isSignificant) {
                $winner = $topTwo[0]['email'];

                $io->success(sprintf(
                    'Winner detected: %s (confidence: %.1f%%)',
                    $winner->getName(),
                    $confidenceLevel
                ));

                if (!$dryRun) {
                    // Mark winner in variant settings
                    $settings                     = $parentEmail->getVariantSettings();
                    $settings['winner_declared']  = true;
                    $settings['winner_id']        = $winner->getId();
                    $settings['winner_confidence']= $confidenceLevel;
                    $settings['winner_p_value']   = $pValue;
                    $settings['winner_date']      = (new \DateTime())->format('Y-m-d H:i:s');

                    $parentEmail->setVariantSettings($settings);

                    $this->entityManager->persist($parentEmail);
                    $this->entityManager->flush();

                    $io->writeln('  <info>Winner marked in database</info>');
                }

                ++$winnersFound;
            } else {
                $io->writeln('  <comment>No statistically significant winner yet</comment>');
            }

            $io->newLine();
        }

        $io->section('Summary');
        $io->listing([
            sprintf('A/B tests analyzed: %d', $analyzed),
            sprintf('Winners found: %d', $winnersFound),
        ]);

        return Command::SUCCESS;
    }

    /**
     * Get statistics for a variant email.
     *
     * @param StatRepository           $statRepository
     * @param Email                    $email
     * @param \DateTimeInterface|null $startDate
     *
     * @return array{sends: int, opens: int, clicks: int}
     */
    private function getVariantStats(
        StatRepository $statRepository,
        Email $email,
        ?\DateTimeInterface $startDate
    ): array {
        $qb = $statRepository->createQueryBuilder('s');
        $qb->select('COUNT(s.id) as sends')
            ->addSelect('SUM(CASE WHEN s.isRead = 1 THEN 1 ELSE 0 END) as opens')
            ->addSelect('SUM(s.clickCount) as clicks')
            ->where('s.email = :email')
            ->setParameter('email', $email->getId());

        if ($startDate) {
            $qb->andWhere('s.dateSent >= :startDate')
                ->setParameter('startDate', $startDate);
        }

        $result = $qb->getQuery()->getSingleResult();

        return [
            'sends'  => (int) ($result['sends'] ?? 0),
            'opens'  => (int) ($result['opens'] ?? 0),
            'clicks' => (int) ($result['clicks'] ?? 0),
        ];
    }
}
