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
use Mautic\CoreBundle\Helper\InputHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\CoreBundle\Service\FlashBag;
use Mautic\CoreBundle\Translation\Translator;
use MauticPlugin\CustomObjectsBundle\Controller\CustomObjectsBaseController;
use MauticPlugin\CustomObjectsBundle\DTO\TableConfig;
use MauticPlugin\CustomObjectsBundle\Entity\DataFeed;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Model\DataFeedModel;
use MauticPlugin\CustomObjectsBundle\Provider\DataFeedPermissionProvider;
use MauticPlugin\CustomObjectsBundle\Provider\DataFeedRouteProvider;
use MauticPlugin\CustomObjectsBundle\Provider\SessionProviderFactory;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

class ListController extends CustomObjectsBaseController
{
    private RequestStack $requestStack;
    private SessionProviderFactory $sessionProviderFactory;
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
        SessionProviderFactory $sessionProviderFactory,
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

        $this->requestStack           = $requestStack;
        $this->sessionProviderFactory = $sessionProviderFactory;
        $this->dataFeedModel          = $dataFeedModel;
        $this->permissionProvider     = $permissionProvider;
        $this->routeProvider          = $routeProvider;
    }

    public function listAction(int $page = 1): Response
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (ForbiddenException $e) {
            return $this->accessDenied(false, $e->getMessage());
        }

        $request         = $this->requestStack->getCurrentRequest();
        $sessionProvider = $this->sessionProviderFactory->createObjectProvider();
        $search          = InputHelper::clean($request->get('search', $sessionProvider->getFilter()));
        $limit           = (int) $request->get('limit', $sessionProvider->getPageLimit());
        $orderBy         = $sessionProvider->getOrderBy(DataFeed::TABLE_ALIAS . '.id');
        $orderByDir      = $sessionProvider->getOrderByDir('ASC');
        $route           = $this->routeProvider->buildListRoute($page);

        if ($request->query->has('orderby')) {
            $orderBy    = InputHelper::clean($request->query->get('orderby'), true);
            $orderByDir = 'ASC' === $orderByDir ? 'DESC' : 'ASC';
            $sessionProvider->setOrderBy($orderBy);
            $sessionProvider->setOrderByDir($orderByDir);
        }

        $tableConfig = new TableConfig($limit, $page, $orderBy, $orderByDir);
        $tableConfig->addParameter('search', $search);

        $sessionProvider->setPage($page);
        $sessionProvider->setPageLimit($limit);
        $sessionProvider->setFilter($search);

        return $this->delegateView(
            [
                'returnUrl'      => $route,
                'viewParameters' => [
                    'searchValue' => $search,
                    'items'       => $this->dataFeedModel->getTableData($tableConfig),
                    'count'       => $this->dataFeedModel->getCountForTable($tableConfig),
                    'page'        => $page,
                    'limit'       => $limit,
                    'tmpl'        => $request->isXmlHttpRequest() ? $request->get('tmpl', 'index') : 'index',
                    'sessionVar'  => $sessionProvider->getNamespace(),
                ],
                'contentTemplate' => '@MauticCustomObjects/DataFeed/list.html.twig',
                'passthroughVars' => [
                    'mauticContent' => 'dataFeed',
                    'route'         => $route,
                ],
            ]
        );
    }
}
