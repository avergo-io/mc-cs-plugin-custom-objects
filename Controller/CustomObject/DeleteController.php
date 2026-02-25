<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\CustomObject;

use Doctrine\Persistence\ManagerRegistry;
use Mautic\CoreBundle\Factory\ModelFactory;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\CoreBundle\Service\FlashBag;
use Mautic\CoreBundle\Translation\Translator;
use MauticPlugin\CustomObjectsBundle\Controller\CustomObject\ListController;
use MauticPlugin\CustomObjectsBundle\Controller\CustomObjectsBaseController;
use MauticPlugin\CustomObjectsBundle\CustomObjectEvents;
use MauticPlugin\CustomObjectsBundle\Event\CustomObjectEvent;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\InUseException;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use MauticPlugin\CustomObjectsBundle\Provider\SessionProviderFactory;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

class DeleteController extends CustomObjectsBaseController
{
    /**
     * @var CustomObjectModel
     */
    private $customObjectModel;

    /**
     * @var SessionProviderFactory
     */
    private $sessionProviderFactory;

    /**
     * @var FlashBag
     */
    private $flashBag;

    /**
     * @var CustomObjectPermissionProvider
     */
    private $permissionProvider;

    /**
     * @var EventDispatcherInterface
     */
    private $eventDispatcher;

    public function __construct(
        // Parent dependencies (CommonController via CustomObjectsBaseController)
        ManagerRegistry $doctrine,
        ModelFactory $modelFactory,
        UserHelper $userHelper,
        CoreParametersHelper $coreParametersHelper,
        EventDispatcherInterface $dispatcher,
        Translator $translator,
        FlashBag $flashBag,
        RequestStack $requestStack,
        ?CorePermissions $security,
        // Controller-specific dependencies
        CustomObjectModel $customObjectModel,
        SessionProviderFactory $sessionProviderFactory,
        CustomObjectPermissionProvider $permissionProvider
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
        
        $this->customObjectModel      = $customObjectModel;
        $this->sessionProviderFactory = $sessionProviderFactory;
        $this->flashBag               = $flashBag;
        $this->permissionProvider     = $permissionProvider;
        $this->eventDispatcher        = $dispatcher; // Use parent's dispatcher
    }

    public function deleteAction(int $objectId): Response
    {
        $controller = ListController::class.'::listAction';
        $page       = [
            'page' => $this->sessionProviderFactory->createObjectProvider()->getPage(),
        ];

        try {
            $customObject          = $this->customObjectModel->fetchEntity($objectId);
            $translationParameters = [
                '%name%' => $customObject->getName(),
                '%id%'   => $customObject->getId(),
            ];

            $this->permissionProvider->canDelete($customObject);
            $this->customObjectModel->checkIfTheCustomObjectIsUsedInSegmentFilters($customObject);
        } catch (NotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ForbiddenException $e) {
            return $this->accessDenied(false, $e->getMessage());
        } catch (InUseException $exception) {
            $segments = [];
            foreach ($exception->getSegmentList() as $relatedSegment) {
                $segments[] = sprintf('"%s" (%d)', $relatedSegment->getName(), $relatedSegment->getId());
            }

            $translationParameters['%segments%'] = implode(', ', $segments);
            $this->flashBag->add('custom.object.error.used.in.segments', $translationParameters, FlashBag::LEVEL_ERROR);

            return $this->forward(
                $controller,
                $page
            );
        }

        $customObjectEvent = new CustomObjectEvent($customObject);
        $customObjectEvent->setFlashBag($this->flashBag);
        $this->eventDispatcher->dispatch($customObjectEvent, CustomObjectEvents::ON_CUSTOM_OBJECT_USER_PRE_DELETE);

        return $this->forward(
            $controller,
            $page
        );
    }
}
