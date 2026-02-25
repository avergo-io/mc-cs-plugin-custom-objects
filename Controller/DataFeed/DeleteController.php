<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\DataFeed;

use Doctrine\Persistence\ManagerRegistry;
use Mautic\CoreBundle\Factory\ModelFactory;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\CoreBundle\Service\FlashBag;
use Mautic\CoreBundle\Translation\Translator;
use MauticPlugin\CustomObjectsBundle\Controller\CustomObjectsBaseController;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Model\DataFeedModel;
use MauticPlugin\CustomObjectsBundle\Provider\DataFeedPermissionProvider;
use MauticPlugin\CustomObjectsBundle\Provider\DataFeedRouteProvider;
use MauticPlugin\CustomObjectsBundle\Provider\SessionProviderFactory;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

class DeleteController extends CustomObjectsBaseController
{
    private DataFeedModel $dataFeedModel;
    private SessionProviderFactory $sessionProviderFactory;
    private FlashBag $flashBag;
    private DataFeedPermissionProvider $permissionProvider;
    private DataFeedRouteProvider $routeProvider;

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
        DataFeedModel $dataFeedModel,
        SessionProviderFactory $sessionProviderFactory,
        DataFeedPermissionProvider $permissionProvider,
        DataFeedRouteProvider $routeProvider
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

        $this->dataFeedModel          = $dataFeedModel;
        $this->sessionProviderFactory = $sessionProviderFactory;
        $this->flashBag               = $flashBag;
        $this->permissionProvider     = $permissionProvider;
        $this->routeProvider          = $routeProvider;
    }

    public function deleteAction(int $feedId): Response
    {
        $page = $this->sessionProviderFactory->createObjectProvider()->getPage();

        try {
            $entity = $this->dataFeedModel->fetchEntity($feedId);
            $this->permissionProvider->canDelete($entity);
        } catch (NotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ForbiddenException $e) {
            return $this->accessDenied(false, $e->getMessage());
        }

        $name = $entity->getName();
        $this->dataFeedModel->delete($entity);

        $this->flashBag->add(
            'custom.data_feed.notice.deleted',
            ['%name%' => $name]
        );

        return $this->forward(
            ListController::class . '::listAction',
            ['page' => $page]
        );
    }
}
