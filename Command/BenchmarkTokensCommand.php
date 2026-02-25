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
use Mautic\EmailBundle\Event\EmailSendEvent;
use Mautic\LeadBundle\Entity\Lead;
use MauticPlugin\CustomObjectsBundle\EventListener\TokenSubscriber;
use MauticPlugin\CustomObjectsBundle\Model\CustomItemModel;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'mautic:customobjects:benchmark-tokens',
    description: 'Benchmark Custom Object token resolution performance for bulk email sends'
)]
class BenchmarkTokensCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TokenSubscriber $tokenSubscriber,
        private readonly CustomObjectModel $customObjectModel,
        private readonly CustomItemModel $customItemModel
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            '--contacts',
            '-c',
            InputOption::VALUE_OPTIONAL,
            'Number of contacts to simulate (default: 1000)',
            1000
        )->addOption(
            '--warmup',
            '-w',
            InputOption::VALUE_OPTIONAL,
            'Run warmup iterations before benchmark (0 or 1, default: 1)',
            1
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $contactCount = (int) $input->getOption('contacts');
        $warmup = (bool) (int) $input->getOption('warmup');

        $io->title('Custom Object Token Resolution Benchmark');
        $io->text([
            'This benchmark measures token resolution performance for bulk email sends.',
            'It simulates sending an email with Custom Object tokens to multiple contacts.',
        ]);

        // Validate prerequisites
        $customObjects = $this->customObjectModel->fetchAllPublishedEntities();
        if (empty($customObjects)) {
            $io->error('No Custom Objects found. Please create at least one Custom Object with items first.');
            return Command::FAILURE;
        }

        $customObject = $customObjects[0];
        $io->info("Using Custom Object: {$customObject->getName()} (alias: {$customObject->getAlias()})");

        // Create test email with tokens
        $testEmail = $this->createTestEmail($customObject->getAlias());
        $io->text("Email content: {$testEmail->getCustomHtml()}");

        // Fetch real contacts from database
        $contacts = $this->fetchContacts($contactCount);
        $actualContactCount = count($contacts);

        if ($actualContactCount === 0) {
            $io->error('No contacts found in database. Please add contacts first.');
            return Command::FAILURE;
        }

        if ($actualContactCount < $contactCount) {
            $io->warning("Only {$actualContactCount} contacts available (requested {$contactCount})");
        }

        $io->section('Running Benchmark');

        // Warmup run (optional)
        if ($warmup) {
            $io->text('Running warmup iteration...');
            $this->runBenchmark($testEmail, array_slice($contacts, 0, min(10, $actualContactCount)), false);
        }

        // Test 1: WITHOUT cache (baseline)
        $io->text("\n1. Testing WITHOUT bulk send optimization (baseline)...");
        $resultsWithoutCache = $this->runBenchmark($testEmail, $contacts, false);

        // Reset subscriber state between tests
        // This is a limitation - we can't easily reset the subscriber
        // In production, each bulk send would create a new subscriber instance

        // Test 2: WITH cache (optimized)
        $io->text("\n2. Testing WITH bulk send optimization (cached)...");
        $resultsWithCache = $this->runBenchmark($testEmail, $contacts, true);

        // Display results
        $this->displayResults($io, $resultsWithoutCache, $resultsWithCache, $actualContactCount);

        return Command::SUCCESS;
    }

    /**
     * Run benchmark test.
     *
     * @param Email $email
     * @param array<Lead> $contacts
     * @param bool $simulateBulkSend
     * @return array{duration: float, emails_processed: int, tokens_resolved: int}
     */
    private function runBenchmark(Email $email, array $contacts, bool $simulateBulkSend): array
    {
        $startTime = microtime(true);
        $tokensResolved = 0;

        foreach ($contacts as $contact) {
            // Create email send event
            $event = new EmailSendEvent(null, [
                'content' => $email->getCustomHtml(),
                'email' => $email,
                'lead' => [
                    'id' => $contact->getId(),
                    'email' => $contact->getEmail(),
                    'firstname' => $contact->getFirstname(),
                    'lastname' => $contact->getLastname(),
                ],
                'source' => $simulateBulkSend ? ['campaign.event', 1] : ['email.send', $email->getId()],
            ]);

            // Trigger token resolution
            $this->tokenSubscriber->decodeTokens($event);

            // Count tokens in output
            $content = $event->getContent();
            $tokensResolved += $this->countResolvedTokens($content);
        }

        $duration = microtime(true) - $startTime;

        return [
            'duration' => $duration,
            'emails_processed' => count($contacts),
            'tokens_resolved' => $tokensResolved,
        ];
    }

    /**
     * Create a test email with Custom Object tokens.
     */
    private function createTestEmail(string $objectAlias): Email
    {
        $email = new Email();
        $email->setName('Token Benchmark Test Email');
        $email->setSubject('Test Subject');
        $email->setEmailType('template');

        // Create email with multiple tokens to stress-test resolution
        $html = <<<HTML
        <html>
        <body>
            <h1>Product Recommendations</h1>
            <p>Latest product: {custom-object={$objectAlias}:name:limit=1:order=latest}</p>
            <p>Product price: {custom-object={$objectAlias}:price:limit=1:order=latest}</p>
            <p>All products: {custom-object={$objectAlias}:name:limit=5:order=latest:format=list}</p>
        </body>
        </html>
        HTML;

        $email->setCustomHtml($html);

        return $email;
    }

    /**
     * Fetch real contacts from database.
     *
     * @return array<Lead>
     */
    private function fetchContacts(int $limit): array
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('l')
            ->from(Lead::class, 'l')
            ->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    /**
     * Count number of resolved tokens in content.
     */
    private function countResolvedTokens(string $content): int
    {
        // Count tokens that were NOT resolved (still have {custom-object= pattern)
        $unresolvedCount = substr_count($content, '{custom-object=');

        // Assuming 3 tokens per email, count resolved
        return 3 - $unresolvedCount;
    }

    /**
     * Display benchmark results in a formatted table.
     */
    private function displayResults(
        SymfonyStyle $io,
        array $resultsWithoutCache,
        array $resultsWithCache,
        int $contactCount
    ): void {
        $io->section('Benchmark Results');

        $table = new Table($io);
        $table->setHeaders(['Metric', 'WITHOUT Cache', 'WITH Cache', 'Improvement']);

        $durationWithout = $resultsWithoutCache['duration'];
        $durationWith = $resultsWithCache['duration'];
        $speedup = $durationWithout > 0 ? $durationWithout / $durationWith : 1;
        $timeSaved = $durationWithout - $durationWith;
        $percentImprovement = $durationWithout > 0 ? (($timeSaved / $durationWithout) * 100) : 0;

        $table->addRows([
            [
                'Contacts Processed',
                $contactCount,
                $contactCount,
                '-',
            ],
            [
                'Total Duration',
                sprintf('%.2f sec', $durationWithout),
                sprintf('%.2f sec', $durationWith),
                sprintf('%.2fx faster', $speedup),
            ],
            [
                'Per-Email Avg',
                sprintf('%.0f ms', ($durationWithout / $contactCount) * 1000),
                sprintf('%.0f ms', ($durationWith / $contactCount) * 1000),
                sprintf('-%d%%', (int) $percentImprovement),
            ],
            [
                'Throughput',
                sprintf('%.0f emails/sec', $contactCount / max($durationWithout, 0.001)),
                sprintf('%.0f emails/sec', $contactCount / max($durationWith, 0.001)),
                sprintf('+%d%%', (int) ($percentImprovement)),
            ],
        ]);

        $table->render();

        // Get performance metrics from subscriber (if available)
        $metrics = $this->tokenSubscriber->getPerformanceMetrics();
        if (!empty($metrics)) {
            $io->section('Cache Statistics');
            $io->listing([
                "Cache Hits: {$metrics['cache_hits']}",
                "Cache Misses: {$metrics['cache_misses']}",
                "Hit Rate: {$metrics['hit_rate_percent']}%",
                "Cached Objects: {$metrics['cached_objects']}",
            ]);
        }

        // Recommendations
        $io->section('Recommendations');
        if ($speedup >= 5) {
            $io->success("Excellent performance! {$speedup}x speedup for bulk sends.");
        } elseif ($speedup >= 2) {
            $io->info("Good performance. {$speedup}x speedup achieved.");
        } else {
            $io->warning("Limited improvement. Cache may not be utilized effectively.");
        }

        // Extrapolate to 10,000 contacts
        $projected10k = ($durationWith / $contactCount) * 10000;
        $io->text(sprintf(
            "Projected time for 10,000 contacts: %.2f seconds (%.2f minutes)",
            $projected10k,
            $projected10k / 60
        ));
    }
}
