<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventSubscriber;

use Mautic\CoreBundle\CoreEvents;
use Mautic\CoreBundle\Event\MenuEvent;
use Mautic\IntegrationsBundle\Helper\IntegrationsHelper;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RouterInterface;

/**
 * Hides menus and redirects routes for inactive (unpublished) plugins.
 *
 * When a plugin's integration is set to Active=No on /s/plugins,
 * this subscriber ensures its menu items disappear and its routes
 * redirect to the dashboard.
 */
class PluginGateSubscriber implements EventSubscriberInterface
{
    /**
     * Controller namespace → integration name.
     * Used to gate routes for inactive plugins.
     */
    private const CONTROLLER_INTEGRATION_MAP = [
        'MauticPlugin\\MauticMediaBundle\\'                  => 'MauticMedia',
        'MauticPlugin\\MauticMultiDomainBundle\\'             => 'MauticMultiDomain',
        'MauticPlugin\\MauticWebhookIntegrationBundle\\'      => 'MauticWebhookIntegration',
        'MauticPlugin\\MauticWebConsoleBundle\\'               => 'WebConsole',
        'MauticPlugin\\MauticAiAssistantBundle\\'              => 'MauticAiAssistant',
        'MauticPlugin\\MauticVideoEmailBundle\\'               => 'MauticVideoEmail',
        'MauticPlugin\\MauticCollaborationBundle\\'            => 'MauticCollaboration',
        'MauticPlugin\\MauticDataManagementBundle\\'           => 'MauticDataManagement',
        'MauticPlugin\\MauticSalesforceObjectSyncBundle\\'     => 'MauticSalesforceObjectSync',
        'MauticPlugin\\CustomObjectsEventsBundle\\'            => 'CustomObjectsEvents',
        'MauticPlugin\\CustomNavigationLinksBundle\\'          => 'NavLinks',
        'MauticPlugin\\WhiteLabelBundle\\'                     => 'WhiteLabel',
        'MauticPlugin\\CookiePolicyBundle\\'                   => 'CookiePolicy',
        // CustomObjectsBundle is never gated — it hosts this subscriber
    ];

    /**
     * Menu item key → integration name.
     * Exact match on the array key used in config.php 'menu' registration.
     */
    private const MENU_INTEGRATION_MAP = [
        // MauticMediaBundle
        'mautic.media.menu.library'              => 'MauticMedia',
        // MauticMultiDomainBundle
        'mautic.multidomain.menu'                => 'MauticMultiDomain',
        // MauticWebhookIntegrationBundle
        'mautic.webhook.menu'                    => 'MauticWebhookIntegration',
        // MauticWebConsoleBundle
        'mautic.webconsole.menu'                 => 'WebConsole',
        // MauticAiAssistantBundle
        'mautic.ai_assistant.menu.title'         => 'MauticAiAssistant',
        // MauticVideoEmailBundle
        'mautic.video_email.menu.library'        => 'MauticVideoEmail',
        'mautic.video_email.menu.credentials'    => 'MauticVideoEmail',
        // MauticCollaborationBundle
        'mautic.collaboration.menu.approvals'    => 'MauticCollaboration',
        // MauticDataManagementBundle
        'mautic.datamanagement.menu'             => 'MauticDataManagement',
        // CustomObjectsEventsBundle
        'mautic.custom_events.menu'              => 'CustomObjectsEvents',
        'mautic.custom_events.accounts'          => 'CustomObjectsEvents',
        // CustomNavigationLinksBundle
        'mautic.navlinks'                        => 'NavLinks',
        // MauticSalesforceObjectSyncBundle
        'mautic.sf_sync.menu.title'              => 'MauticSalesforceObjectSync',
    ];

    /** @var array<string, bool> */
    private array $cache = [];

    public function __construct(
        private IntegrationsHelper $integrationsHelper,
        private RouterInterface $router,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CoreEvents::BUILD_MENU     => ['onBuildMenu', -100],
            KernelEvents::CONTROLLER   => ['onKernelController', -10],
        ];
    }

    /**
     * Remove menu items for inactive plugins.
     */
    public function onBuildMenu(MenuEvent $event): void
    {
        $items = $event->getMenuItems();
        if (isset($items['children']) && $this->filterItems($items['children'])) {
            $event->setMenuItems($items);
        }
    }

    /**
     * Redirect to dashboard when accessing an inactive plugin's routes.
     */
    public function onKernelController(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $pathInfo = $request->getPathInfo();

        // Only gate admin routes
        if (!str_contains($pathInfo, '/s/')) {
            return;
        }

        // Don't gate the plugins config page itself — users need it to re-enable
        if (str_contains($pathInfo, '/s/plugins')) {
            return;
        }

        $controller = $event->getController();
        $controllerClass = null;
        if (\is_array($controller) && isset($controller[0]) && \is_object($controller[0])) {
            $controllerClass = \get_class($controller[0]);
        } elseif (\is_object($controller) && !$controller instanceof \Closure) {
            $controllerClass = \get_class($controller);
        }

        if (null === $controllerClass) {
            return;
        }

        foreach (self::CONTROLLER_INTEGRATION_MAP as $namespace => $integrationName) {
            if (str_starts_with($controllerClass, $namespace)) {
                if (!$this->isPublished($integrationName)) {
                    $dashboardUrl = $this->router->generate('mautic_dashboard_index');
                    $event->setController(static function () use ($dashboardUrl): RedirectResponse {
                        return new RedirectResponse($dashboardUrl);
                    });
                }
                return;
            }
        }
    }

    /**
     * Check if an integration is published (cached per request).
     */
    private function isPublished(string $integrationName): bool
    {
        if (isset($this->cache[$integrationName])) {
            return $this->cache[$integrationName];
        }

        try {
            $integration = $this->integrationsHelper->getIntegration($integrationName);
            $config = $integration->getIntegrationConfiguration();
            $published = (bool) $config->getIsPublished();
        } catch (\Throwable) {
            // Not found or error — default to published (don't block unknown)
            $published = true;
        }

        $this->cache[$integrationName] = $published;

        return $published;
    }

    /**
     * Recursively filter menu items by integration published status.
     *
     * @param array<string, mixed> $items
     */
    private function filterItems(array &$items): bool
    {
        $changed = false;

        foreach ($items as $key => &$item) {
            $integrationName = self::MENU_INTEGRATION_MAP[$key] ?? null;

            if (null !== $integrationName && !$this->isPublished($integrationName)) {
                unset($items[$key]);
                $changed = true;
                continue;
            }

            // Recurse into children
            if (isset($item['children']) && \is_array($item['children'])) {
                if ($this->filterItems($item['children'])) {
                    $changed = true;
                }
                // Remove parent if all children were removed
                if (empty($item['children'])) {
                    unset($items[$key]);
                    $changed = true;
                }
            }
        }

        return $changed;
    }
}
