<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\CustomItem;

use Doctrine\Persistence\ManagerRegistry;
use Mautic\CoreBundle\Factory\ModelFactory;
use Mautic\CoreBundle\Factory\PageHelperFactoryInterface;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\CoreBundle\Service\FlashBag;
use Mautic\CoreBundle\Translation\Translator;
use Mautic\LeadBundle\Controller\EntityContactsTrait;
use MauticPlugin\CustomObjectsBundle\Controller\CustomObjectsBaseController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

class ContactListController extends CustomObjectsBaseController
{
    use EntityContactsTrait;

    public function __construct(
        ManagerRegistry $doctrine,
        ModelFactory $modelFactory,
        UserHelper $userHelper,
        CoreParametersHelper $coreParametersHelper,
        EventDispatcherInterface $dispatcher,
        Translator $translator,
        FlashBag $flashBag,
        RequestStack $requestStack,
        ?CorePermissions $security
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
    }

    /**
     * Generate contacts grid for a custom item.
     *
     * Updated for Mautic 7: EntityContactsTrait::generateContactsGrid() signature
     * now requires Request and PageHelperFactoryInterface as first two arguments.
     *
     * @codeCoverageIgnore as this just calls a Mautic core method
     */
    public function listAction(
        Request $request,
        PageHelperFactoryInterface $pageHelperFactory,
        int $objectId,
        int $page = 1
    ): Response {
        return $this->generateContactsGrid(
            $request,
            $pageHelperFactory,
            $objectId,
            $page,
            'lead:lists:viewother',
            'custom_item',
            'custom_item_xref_contact',
            null,
            'custom_item_id',
            [],
            [],
            'contact_id'
        );
    }
}
