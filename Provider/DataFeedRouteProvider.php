<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Provider;

use Symfony\Component\Routing\RouterInterface;

class DataFeedRouteProvider
{
    public const ROUTE_LIST   = 'mautic_data_feed_list';

    public const ROUTE_NEW    = 'mautic_data_feed_new';

    public const ROUTE_EDIT   = 'mautic_data_feed_edit';

    public const ROUTE_DELETE = 'mautic_data_feed_delete';

    public const ROUTE_CANCEL = 'mautic_data_feed_cancel';

    public const ROUTE_SAVE   = 'mautic_data_feed_save';

    /**
     * @var RouterInterface
     */
    private $router;

    public function __construct(RouterInterface $router)
    {
        $this->router = $router;
    }

    public function buildListRoute(int $page = 1): string
    {
        return $this->router->generate(static::ROUTE_LIST, ['page' => $page]);
    }

    public function buildSaveRoute(?int $id = null): string
    {
        return $this->router->generate(static::ROUTE_SAVE, ['feedId' => $id]);
    }

    public function buildNewRoute(): string
    {
        return $this->router->generate(static::ROUTE_NEW);
    }

    public function buildEditRoute(?int $id = null): string
    {
        return $this->router->generate(static::ROUTE_EDIT, ['feedId' => $id]);
    }

    public function buildDeleteRoute(int $id): string
    {
        return $this->router->generate(static::ROUTE_DELETE, ['feedId' => $id]);
    }
}
