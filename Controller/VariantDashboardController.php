<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Mautic\CoreBundle\Factory\ModelFactory;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\CoreBundle\Service\FlashBag;
use Mautic\CoreBundle\Translation\Translator;
use Mautic\EmailBundle\Entity\Email;
use Mautic\EmailBundle\Entity\EmailRepository;
use Mautic\EmailBundle\Entity\Stat;
use Mautic\EmailBundle\Entity\StatRepository;
use MauticPlugin\CustomObjectsBundle\Service\StatisticalAnalyzer;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dashboard widget for A/B testing analytics.
 */
class VariantDashboardController extends CustomObjectsBaseController
{
    private EntityManagerInterface $entityManager;
    private StatisticalAnalyzer $statisticalAnalyzer;
    private int $minSampleSize;

    public function __construct(
        ManagerRegistry $doctrine,
        ModelFactory $modelFactory,
        UserHelper $userHelper,
        CoreParametersHelper $coreParametersHelper,
        EventDispatcherInterface $dispatcher,
        Translator $translator,
        FlashBag $flashBag,
        RequestStack $requestStack,
        ?CorePermissions $security,
        EntityManagerInterface $entityManager,
        StatisticalAnalyzer $statisticalAnalyzer,
        int $minSampleSize = 100
    ) {
        parent::__construct(
            $doctrine,
            $modelFactory,
            $userHelper,
            $coreParametersHelper,
            $dispatcher,
            $translator,
            $flashBag,
            $requestStack,
            $security
        );

        $this->entityManager = $entityManager;
        $this->statisticalAnalyzer = $statisticalAnalyzer;
        $this->minSampleSize = $minSampleSize;
    }

    /**
     * Dashboard widget showing active A/B tests.
     */
    public function widgetAction(): Response
    {
        if (!$this->security->isGranted('email:emails:viewown')) {
            return $this->accessDenied();
        }

        /** @var EmailRepository $emailRepository */
        $emailRepository = $this->entityManager->getRepository(Email::class);

        /** @var StatRepository $statRepository */
        $statRepository = $this->entityManager->getRepository(Stat::class);

        // Find all emails with active variants
        $qb = $emailRepository->createQueryBuilder('e');
        $qb->where('e.variantParent IS NULL')
            ->andWhere('e.isPublished = 1')
            ->andWhere('e.variantStartDate IS NOT NULL')
            ->orderBy('e.variantStartDate', 'DESC')
            ->setMaxResults(10);

        $parentEmails = $qb->getQuery()->getResult();

        $tests = [];

        foreach ($parentEmails as $parentEmail) {
            $variants = $parentEmail->getVariantChildren();

            if ($variants->count() === 0) {
                continue;
            }

            $testData = [
                'id'             => $parentEmail->getId(),
                'name'           => $parentEmail->getName(),
                'started'        => $parentEmail->getVariantStartDate(),
                'winner_criteria'=> $parentEmail->getVariantSettings()['winnerCriteria'] ?? 'email.openrate',
                'winner_declared'=> $parentEmail->getVariantSettings()['winner_declared'] ?? false,
                'winner_id'      => $parentEmail->getVariantSettings()['winner_id'] ?? null,
                'variants'       => [],
            ];

            // Get stats for parent
            $parentStats = $this->getVariantStats($statRepository, $parentEmail, $parentEmail->getVariantStartDate());
            $testData['variants'][] = [
                'id'         => $parentEmail->getId(),
                'name'       => $parentEmail->getName(),
                'sends'      => $parentStats['sends'],
                'opens'      => $parentStats['opens'],
                'clicks'     => $parentStats['clicks'],
                'open_rate'  => $parentStats['sends'] > 0 ? round(($parentStats['opens'] / $parentStats['sends']) * 100, 2) : 0,
                'click_rate' => $parentStats['opens'] > 0 ? round(($parentStats['clicks'] / $parentStats['opens']) * 100, 2) : 0,
            ];

            // Get stats for children
            foreach ($variants as $variant) {
                if (!$variant->isPublished()) {
                    continue;
                }

                $variantStats = $this->getVariantStats($statRepository, $variant, $parentEmail->getVariantStartDate());
                $testData['variants'][] = [
                    'id'         => $variant->getId(),
                    'name'       => $variant->getName(),
                    'sends'      => $variantStats['sends'],
                    'opens'      => $variantStats['opens'],
                    'clicks'     => $variantStats['clicks'],
                    'open_rate'  => $variantStats['sends'] > 0 ? round(($variantStats['opens'] / $variantStats['sends']) * 100, 2) : 0,
                    'click_rate' => $variantStats['opens'] > 0 ? round(($variantStats['clicks'] / $variantStats['opens']) * 100, 2) : 0,
                ];
            }

            // Calculate statistical significance for top 2 performers
            if (count($testData['variants']) >= 2) {
                usort($testData['variants'], function ($a, $b) {
                    return $b['open_rate'] <=> $a['open_rate'];
                });

                $topTwo = array_slice($testData['variants'], 0, 2);

                $hasMinimumSample = $this->statisticalAnalyzer->meetsMinimumSampleSize(
                    $topTwo[0]['sends'],
                    $topTwo[1]['sends'],
                    $this->minSampleSize
                );

                if ($hasMinimumSample) {
                    $pValue = $this->statisticalAnalyzer->calculatePValue(
                        $topTwo[0]['opens'],
                        $topTwo[0]['sends'],
                        $topTwo[1]['opens'],
                        $topTwo[1]['sends']
                    );

                    $testData['statistical'] = [
                        'p_value'          => round($pValue, 4),
                        'confidence_level' => round($this->statisticalAnalyzer->calculateConfidenceLevel($pValue), 1),
                        'is_significant'   => $this->statisticalAnalyzer->isStatisticallySignificant($pValue),
                        'leader_id'        => $topTwo[0]['id'],
                    ];
                } else {
                    $testData['statistical'] = [
                        'insufficient_data' => true,
                        'min_sample_size'   => $this->minSampleSize,
                    ];
                }
            }

            $tests[] = $testData;
        }

        if (null === $this->twig) {
            throw new \LogicException('Twig environment not injected. Call setTwig() before widgetAction().');
        }

        return new Response(
            $this->twig->render(
                '@CustomObjects/VariantDashboard/widget.html.twig',
                [
                    'tests'           => $tests,
                    'min_sample_size' => $this->minSampleSize,
                ]
            )
        );
    }

    /**
     * API endpoint for widget data (JSON).
     */
    public function widgetDataAction(): JsonResponse
    {
        if (!$this->security->isGranted('email:emails:viewown')) {
            return new JsonResponse(['error' => 'Access denied'], 403);
        }

        // Reuse widget logic but return JSON
        $response = $this->widgetAction();

        if ($response instanceof Response && !$response instanceof JsonResponse) {
            $content = $response->getContent();

            // Extract data from rendered HTML (not ideal, but works for now)
            // Better: refactor common logic into a service
            return new JsonResponse(['html' => $content]);
        }

        return new JsonResponse(['error' => 'Invalid response'], 500);
    }

    /**
     * Get statistics for a variant email.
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
