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
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

class SaveController extends CustomObjectsBaseController
{
    private RequestStack $requestStack;
    private FlashBag $flashBag;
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

        $this->requestStack      = $requestStack;
        $this->flashBag          = $flashBag;
        $this->formFactory       = $formFactory;
        $this->dataFeedModel     = $dataFeedModel;
        $this->permissionProvider = $permissionProvider;
        $this->routeProvider     = $routeProvider;
    }

    public function saveAction(?int $feedId = null): Response
    {
        try {
            $entity = $feedId ? $this->dataFeedModel->fetchEntity($feedId) : new DataFeed();
            if (null === $feedId) {
                $this->permissionProvider->canCreate();
            } else {
                $this->permissionProvider->canEdit($entity);
            }
        } catch (NotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ForbiddenException $e) {
            return $this->accessDenied(false, $e->getMessage());
        }

        $request  = $this->requestStack->getCurrentRequest();
        $action   = $this->routeProvider->buildSaveRoute($feedId);
        $form     = $this->formFactory->create(
            DataFeedType::class,
            $entity,
            ['action' => $action]
        );

        $postData = $request->request->all('data_feed') ?: $request->request->all();

        $form->submit($postData, false);

        if ($form->isValid()) {
            // Auto-generate alias if empty
            if (empty($entity->getAlias()) && !empty($entity->getName())) {
                $entity->setAlias($this->dataFeedModel->generateAlias($entity->getName()));
            }

            $this->dataFeedModel->save($entity);

            $this->flashBag->add(
                $feedId ? 'mautic.core.notice.updated' : 'mautic.core.notice.created',
                [
                    '%name%' => $entity->getName(),
                    '%url%'  => $this->routeProvider->buildEditRoute($entity->getId()),
                ]
            );

            if ($form->get('buttons')->get('save')->isClicked()) {
                $route = $this->routeProvider->buildListRoute();
            } else {
                $route = $this->routeProvider->buildEditRoute($entity->getId());
            }

            return $this->redirectWithCompletePageRefresh($request, $route);
        }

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
                    'route'         => $feedId
                        ? $this->routeProvider->buildEditRoute($entity->getId())
                        : $this->routeProvider->buildNewRoute(),
                ],
            ]
        );
    }

    private function redirectWithCompletePageRefresh(Request $request, string $url): Response
    {
        return $request->isXmlHttpRequest() ? new JsonResponse(['redirect' => $url]) : $this->redirect($url);
    }
}
