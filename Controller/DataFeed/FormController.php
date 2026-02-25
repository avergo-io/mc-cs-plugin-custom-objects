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
use MauticPlugin\CustomObjectsBundle\Entity\DataFeed;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Form\Type\DataFeedType;
use MauticPlugin\CustomObjectsBundle\Model\DataFeedModel;
use MauticPlugin\CustomObjectsBundle\Provider\DataFeedPermissionProvider;
use MauticPlugin\CustomObjectsBundle\Provider\DataFeedRouteProvider;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

class FormController extends CustomObjectsBaseController
{
    private FormFactoryInterface $formFactory;
    private DataFeedModel $dataFeedModel;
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
        FormFactoryInterface $formFactory,
        DataFeedModel $dataFeedModel,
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

        $this->formFactory       = $formFactory;
        $this->dataFeedModel     = $dataFeedModel;
        $this->permissionProvider = $permissionProvider;
        $this->routeProvider     = $routeProvider;
    }

    public function newAction(): Response
    {
        try {
            $this->permissionProvider->canCreate();
        } catch (ForbiddenException $e) {
            return $this->accessDenied(false, $e->getMessage());
        }

        $entity = new DataFeed();

        return $this->renderDataFeedForm($entity, $this->routeProvider->buildNewRoute());
    }

    public function editAction(int $feedId): Response
    {
        try {
            $entity = $this->dataFeedModel->fetchEntity($feedId);
            $this->permissionProvider->canEdit($entity);
        } catch (NotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ForbiddenException $e) {
            return $this->accessDenied(false, $e->getMessage());
        }

        return $this->renderDataFeedForm($entity, $this->routeProvider->buildEditRoute($feedId));
    }

    private function renderDataFeedForm(DataFeed $entity, string $route): Response
    {
        $form = $this->formFactory->create(
            DataFeedType::class,
            $entity,
            ['action' => $this->routeProvider->buildSaveRoute($entity->getId())]
        );

        return $this->delegateView(
            [
                'returnUrl'      => $this->routeProvider->buildListRoute(),
                'viewParameters' => [
                    'dataFeed' => $entity,
                    'form'     => $form->createView(),
                ],
                'contentTemplate' => '@MauticCustomObjects/DataFeed/form.html.twig',
                'passthroughVars' => [
                    'mauticContent' => 'dataFeed',
                    'route'         => $route,
                ],
            ]
        );
    }
}
