<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventSubscriber;

use Mautic\CoreBundle\Event\DetermineWinnerEvent;
use Mautic\EmailBundle\EmailEvents;
use Mautic\EmailBundle\Entity\Email;
use MauticPlugin\CustomObjectsBundle\Service\StatisticalAnalyzer;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Enhances Mautic's email variant winner determination with statistical significance testing.
 */
class EmailVariantEnhancementSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private StatisticalAnalyzer $statisticalAnalyzer,
        private TranslatorInterface $translator,
        private int $minSampleSize = 100,
        private float $confidenceThreshold = 0.05
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            EmailEvents::ON_DETERMINE_OPEN_RATE_WINNER         => ['onEnhanceOpenRateWinner', -10], // Run after core subscriber
            EmailEvents::ON_DETERMINE_CLICKTHROUGH_RATE_WINNER => ['onEnhanceClickthroughRateWinner', -10],
        ];
    }

    /**
     * Enhance open rate winner determination with statistical significance.
     */
    public function onEnhanceOpenRateWinner(DetermineWinnerEvent $event): void
    {
        $results = $event->getAbTestResults();

        // Only enhance if core subscriber found winners
        if (empty($results) || empty($results['support'])) {
            return;
        }

        $parameters = $event->getParameters();
        /** @var Email $parent */
        $parent   = $parameters['parent'];
        $children = $parameters['children'];

        // Get stats for parent and best performing child
        $stats = $this->extractStatsFromSupport($results['support']);

        if (count($stats) < 2) {
            return; // Need at least 2 variants to compare
        }

        // Find the two best performing variants
        arsort($stats);
        $topTwo = array_slice($stats, 0, 2, true);
        $ids    = array_keys($topTwo);

        if (count($ids) !== 2) {
            return;
        }

        // Get detailed stats for comparison
        $statsA = $this->getDetailedStats($ids[0], $parent, $children, $results['support']);
        $statsB = $this->getDetailedStats($ids[1], $parent, $children, $results['support']);

        if (!$statsA || !$statsB) {
            return;
        }

        // Check minimum sample size
        if (!$this->statisticalAnalyzer->meetsMinimumSampleSize($statsA['sent'], $statsB['sent'], $this->minSampleSize)) {
            $results['statistical_significance'] = [
                'has_minimum_sample' => false,
                'min_sample_size'    => $this->minSampleSize,
                'message'            => $this->translator->trans('mautic.custom_objects.abtest.insufficient_data', [
                    '%min%' => $this->minSampleSize,
                ]),
            ];
            $event->setAbTestResults($results);

            return;
        }

        // Calculate statistical significance
        $pValue = $this->statisticalAnalyzer->calculatePValue(
            $statsA['opened'],
            $statsA['sent'],
            $statsB['opened'],
            $statsB['sent']
        );

        $isSignificant   = $this->statisticalAnalyzer->isStatisticallySignificant($pValue, $this->confidenceThreshold);
        $confidenceLevel = $this->statisticalAnalyzer->calculateConfidenceLevel($pValue);

        // Add statistical data to results
        $results['statistical_significance'] = [
            'has_minimum_sample' => true,
            'p_value'            => $pValue,
            'confidence_level'   => $confidenceLevel,
            'is_significant'     => $isSignificant,
            'threshold'          => $this->confidenceThreshold,
            'message'            => $isSignificant
                ? $this->translator->trans('mautic.custom_objects.abtest.statistically_significant', [
                    '%confidence%' => number_format($confidenceLevel, 1),
                ])
                : $this->translator->trans('mautic.custom_objects.abtest.not_statistically_significant', [
                    '%confidence%' => number_format($confidenceLevel, 1),
                ]),
        ];

        // If not significant, clear winners
        if (!$isSignificant) {
            $results['winners'] = [];
        }

        $event->setAbTestResults($results);
    }

    /**
     * Enhance clickthrough rate winner determination with statistical significance.
     */
    public function onEnhanceClickthroughRateWinner(DetermineWinnerEvent $event): void
    {
        $results = $event->getAbTestResults();

        // Only enhance if core subscriber found winners
        if (empty($results) || empty($results['support'])) {
            return;
        }

        $parameters = $event->getParameters();
        /** @var Email $parent */
        $parent   = $parameters['parent'];
        $children = $parameters['children'];

        // Get stats for parent and best performing child
        $stats = $this->extractStatsFromSupport($results['support']);

        if (count($stats) < 2) {
            return;
        }

        // Find the two best performing variants
        arsort($stats);
        $topTwo = array_slice($stats, 0, 2, true);
        $ids    = array_keys($topTwo);

        if (count($ids) !== 2) {
            return;
        }

        // Get detailed stats for comparison
        $statsA = $this->getDetailedClickthroughStats($ids[0], $parent, $children, $results['support']);
        $statsB = $this->getDetailedClickthroughStats($ids[1], $parent, $children, $results['support']);

        if (!$statsA || !$statsB) {
            return;
        }

        // Check minimum sample size
        if (!$this->statisticalAnalyzer->meetsMinimumSampleSize($statsA['opened'], $statsB['opened'], $this->minSampleSize)) {
            $results['statistical_significance'] = [
                'has_minimum_sample' => false,
                'min_sample_size'    => $this->minSampleSize,
                'message'            => $this->translator->trans('mautic.custom_objects.abtest.insufficient_data', [
                    '%min%' => $this->minSampleSize,
                ]),
            ];
            $event->setAbTestResults($results);

            return;
        }

        // Calculate statistical significance
        $pValue = $this->statisticalAnalyzer->calculatePValue(
            $statsA['clickthrough'],
            $statsA['opened'],
            $statsB['clickthrough'],
            $statsB['opened']
        );

        $isSignificant   = $this->statisticalAnalyzer->isStatisticallySignificant($pValue, $this->confidenceThreshold);
        $confidenceLevel = $this->statisticalAnalyzer->calculateConfidenceLevel($pValue);

        // Add statistical data to results
        $results['statistical_significance'] = [
            'has_minimum_sample' => true,
            'p_value'            => $pValue,
            'confidence_level'   => $confidenceLevel,
            'is_significant'     => $isSignificant,
            'threshold'          => $this->confidenceThreshold,
            'message'            => $isSignificant
                ? $this->translator->trans('mautic.custom_objects.abtest.statistically_significant', [
                    '%confidence%' => number_format($confidenceLevel, 1),
                ])
                : $this->translator->trans('mautic.custom_objects.abtest.not_statistically_significant', [
                    '%confidence%' => number_format($confidenceLevel, 1),
                ]),
        ];

        // If not significant, clear winners
        if (!$isSignificant) {
            $results['winners'] = [];
        }

        $event->setAbTestResults($results);
    }

    /**
     * Extract conversion rates from support data.
     *
     * @param array<mixed> $support Support data from core subscriber
     *
     * @return array<int, float> Email ID => conversion rate
     */
    private function extractStatsFromSupport(array $support): array
    {
        if (empty($support['labels'])) {
            return [];
        }

        $stats = [];

        foreach ($support['labels'] as $label) {
            // Label format: "Email Name (XX.XX%)"
            if (preg_match('/\(([0-9.]+)%\)/', $label, $matches)) {
                $rate = (float) $matches[1];
                // Extract ID from label if possible (requires enhancement to core subscriber)
                // For now, use array index as proxy
                $stats[] = $rate;
            }
        }

        return $stats;
    }

    /**
     * Get detailed stats for open rate comparison.
     *
     * @param int          $id       Email ID
     * @param Email        $parent   Parent email
     * @param array<mixed> $children Child emails
     * @param array<mixed> $support  Support data
     *
     * @return array{opened: int, sent: int}|null
     */
    private function getDetailedStats(int $id, Email $parent, array $children, array $support): ?array
    {
        $data = $support['data'] ?? [];

        // Find the index for this email
        $index = null;
        $names = $support['labels'] ?? [];

        foreach ($names as $i => $label) {
            $emailName = $id === $parent->getId() ? $parent->getName() : ($children[$id]->getName() ?? null);

            if ($emailName && str_contains($label, $emailName)) {
                $index = $i;
                break;
            }
        }

        if (null === $index) {
            return null;
        }

        $opened = $data[$this->translator->trans('mautic.email.abtest.label.opened')][$index] ?? 0;
        $sent   = $data[$this->translator->trans('mautic.email.abtest.label.sent')][$index] ?? 0;

        return [
            'opened' => (int) $opened,
            'sent'   => (int) $sent,
        ];
    }

    /**
     * Get detailed stats for clickthrough rate comparison.
     *
     * @param int          $id       Email ID
     * @param Email        $parent   Parent email
     * @param array<mixed> $children Child emails
     * @param array<mixed> $support  Support data
     *
     * @return array{clickthrough: int, opened: int}|null
     */
    private function getDetailedClickthroughStats(int $id, Email $parent, array $children, array $support): ?array
    {
        $data = $support['data'] ?? [];

        // Find the index for this email
        $index = null;
        $names = $support['labels'] ?? [];

        foreach ($names as $i => $label) {
            $emailName = $id === $parent->getId() ? $parent->getName() : ($children[$id]->getName() ?? null);

            if ($emailName && str_contains($label, $emailName)) {
                $index = $i;
                break;
            }
        }

        if (null === $index) {
            return null;
        }

        $clickthrough = $data[$this->translator->trans('mautic.email.abtest.label.clickthrough')][$index] ?? 0;
        $opened       = $data[$this->translator->trans('mautic.email.abtest.label.opened')][$index] ?? 0;

        return [
            'clickthrough' => (int) $clickthrough,
            'opened'       => (int) $opened,
        ];
    }
}
