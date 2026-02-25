<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\CustomItem;

use Doctrine\Persistence\ManagerRegistry;
use Mautic\CoreBundle\Controller\AbstractFormController;
use Mautic\CoreBundle\Factory\ModelFactory;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\CoreBundle\Service\FlashBag;
use Mautic\CoreBundle\Translation\Translator;
use MauticPlugin\CustomObjectsBundle\CustomItemEvents;
use MauticPlugin\CustomObjectsBundle\Event\CustomItemExportSchedulerEvent;
use MauticPlugin\CustomObjectsBundle\Model\CustomItemExportSchedulerModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomItemPermissionProvider;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileNotFoundException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

class ExportController extends AbstractFormController
{
    private CustomItemPermissionProvider $permissionProvider;

    private CustomItemExportSchedulerModel $model;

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
        CustomItemPermissionProvider $permissionProvider,
        CustomItemExportSchedulerModel $model
    ) {
        parent::__construct($doctrine, $modelFactory, $userHelper, $coreParametersHelper, $dispatcher, $translator, $flashBag, $requestStack, $security);
        $this->permissionProvider = $permissionProvider;
        $this->model              = $model;
    }

    /**
     * @throws \Doctrine\ORM\ORMException
     * @throws \Doctrine\ORM\OptimisticLockException
     * @throws \MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException
     */
    public function exportAction(int $object): Response
    {
        $this->permissionProvider->canCreate($object);

        $customItemExportScheduler = $this->model->saveEntity($object);

        $this->dispatcher->dispatch(
            new CustomItemExportSchedulerEvent($customItemExportScheduler),
            CustomItemEvents::ON_CUSTOM_ITEM_SCHEDULE_EXPORT
        );

        $this->addFlash('custom.item.export.being.prepared', ['%user_email%' => $this->user->getEmail()]);
        $response['message'] = 'Custom Item export scheduled.';
        $response['flashes'] = $this->getFlashContent();

        return new JsonResponse($response);
    }

    public function downloadExportAction(string $fileName): Response
    {
        try {
            return $this->model->getExportFileToDownload($fileName);
        } catch (FileNotFoundException $exception) {
            return $this->notFound();
        }
    }
}
