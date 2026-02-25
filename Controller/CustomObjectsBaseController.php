<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller;

use Doctrine\Persistence\ManagerRegistry;
use Mautic\CoreBundle\Controller\CommonController;
use Mautic\CoreBundle\CoreEvents;
use Mautic\CoreBundle\Event\CustomTemplateEvent;
use Mautic\CoreBundle\Factory\ModelFactory;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\InputHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\CoreBundle\Service\FlashBag;
use Mautic\CoreBundle\Translation\Translator;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * Base controller for Custom Objects plugin.
 *
 * This class serves as an intermediary between CommonController and plugin controllers.
 * It handles the initialization of CommonController's required dependencies (9 total)
 * which are now injected via constructor in Mautic 7 (Symfony 6.4).
 *
 * In Mautic 7, CommonController moved from setter injection to constructor injection
 * with typed properties. All child controllers MUST call parent::__construct() with
 * these 9 dependencies, or CommonController's typed properties remain uninitialized
 * causing fatal errors when methods like delegateView() or getCurrentRequest() are called.
 *
 * HOTFIX-5/6/14: This class overrides delegateView(), eventAwareRenderView(), getFlashContent(),
 * and getNotificationContent() to use direct Twig rendering because AbstractController methods
 * fail in plugin context (Twig not in service locator).
 *
 * @see https://github.com/Torn-Marketing/mc-cs-plugin-custom-objects/blob/custom/main/plans/CONTROLLER_DEPENDENCY_FIX_PLAN.md
 * @see https://github.com/Torn-Marketing/mc-cs-plugin-custom-objects/blob/custom/main/plans/HOTFIX-5-8_DELEGATEVIEW_FIX_SPEC.md
 * @see https://github.com/Torn-Marketing/mc-cs-plugin-custom-objects/blob/custom/main/plans/HOTFIX-14_DEEP_SCOPE_ANALYSIS.md
 */
abstract class CustomObjectsBaseController extends CommonController
{
    /**
     * Twig environment for template rendering.
     * Injected via setTwig() because AbstractController::render() fails in plugin context.
     */
    protected ?Environment $twig = null;

    /**
     * Constructor that initializes CommonController's required dependencies.
     *
     * @param ManagerRegistry           $doctrine                 Doctrine registry for entity management
     * @param ModelFactory              $modelFactory             Factory for creating Mautic models
     * @param UserHelper                $userHelper               Helper for user operations
     * @param CoreParametersHelper      $coreParametersHelper     Helper for core parameters
     * @param EventDispatcherInterface  $dispatcher               Event dispatcher
     * @param Translator                $translator               Translator service
     * @param FlashBag                  $flashBag                 Flash message bag
     * @param RequestStack              $requestStack             Request stack for current request
     * @param CorePermissions|null      $security                 Security/permissions service
     */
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
     * Set Twig environment for template rendering.
     * Required because AbstractController::render() is unavailable in plugin context.
     */
    public function setTwig(Environment $twig): void
    {
        $this->twig = $twig;
    }

    /**
     * Override delegateView to use direct Twig rendering.
     *
     * CommonController::delegateView() calls AbstractController::render() which
     * throws LogicException in plugin context because Twig is not in the service locator.
     * This override replicates the logic but uses direct Twig rendering.
     *
     * @param array|string $args View configuration or template name
     *
     * @return Response
     */
    public function delegateView($args): Response
    {
        $request = $this->getCurrentRequest();
        $bundle  = $request->query->get('bundle');
        $bundle  = $bundle ? strtolower(InputHelper::alphanum($bundle)) : '';

        // Used for error handling
        defined('MAUTIC_DELEGATE_VIEW') || define('MAUTIC_DELEGATE_VIEW', 1);

        if (!is_array($args)) {
            $args = [
                'contentTemplate' => $args,
                'passthroughVars' => [
                    'mauticContent' => $bundle,
                ],
            ];
        }

        if (!isset($args['viewParameters']['currentRoute']) && isset($args['passthroughVars']['route'])) {
            $args['viewParameters']['currentRoute'] = $args['passthroughVars']['route'];
        }

        if (!isset($args['passthroughVars']['inBuilder']) && $inBuilder = $request->get('inBuilder')) {
            $args['passthroughVars']['inBuilder'] = (bool) $inBuilder;
        }

        if (!isset($args['viewParameters']['mauticContent'])) {
            if (isset($args['passthroughVars']['mauticContent'])) {
                $mauticContent = $args['passthroughVars']['mauticContent'];
            } else {
                $mauticContent = $bundle;
            }
            $args['viewParameters']['mauticContent'] = $mauticContent;
        }

        if ($request->isXmlHttpRequest() && !$request->get('ignoreAjax', false)) {
            return $this->ajaxAction($request, $args);
        }

        $parameters = $args['viewParameters'] ?? [];
        $template   = $args['contentTemplate'];

        $code     = $args['responseCode'] ?? 200;
        $response = new Response('', $code);

        if ($this->dispatcher->hasListeners(CoreEvents::VIEW_INJECT_CUSTOM_TEMPLATE)) {
            $event = $this->dispatcher->dispatch(
                new CustomTemplateEvent($request, $template, $parameters),
                CoreEvents::VIEW_INJECT_CUSTOM_TEMPLATE
            );

            $template   = $event->getTemplate();
            $parameters = $event->getVars();
        }

        $parameters['mauticTemplate']     = $template;
        $parameters['mauticTemplateVars'] = $parameters;

        // Use direct Twig rendering instead of AbstractController::render()
        // This bypasses the service locator check that fails for plugin controllers
        if (null === $this->twig) {
            throw new \LogicException('Twig environment not injected. Call setTwig() before delegateView().');
        }

        $content = $this->twig->render($template, $parameters);
        $response->setContent($content);

        return $response;
    }

    /**
     * Override eventAwareRenderView to use direct Twig rendering.
     *
     * CommonController::eventAwareRenderView() calls AbstractController::renderView() which
     * throws LogicException in plugin context. This is called by ajaxAction() for AJAX requests.
     *
     * @param string               $contentTemplate Template path
     * @param array<string,string> $parameters      Template parameters
     * @param Request|null         $request         Current request
     *
     * @return string Rendered template content
     */
    public function eventAwareRenderView(string &$contentTemplate, array &$parameters, ?Request $request = null): string
    {
        if ($this->dispatcher->hasListeners(CoreEvents::VIEW_INJECT_CUSTOM_TEMPLATE)) {
            $event = $this->dispatcher->dispatch(
                new CustomTemplateEvent($request, $contentTemplate, $parameters),
                CoreEvents::VIEW_INJECT_CUSTOM_TEMPLATE
            );

            $contentTemplate = $event->getTemplate();
            $parameters      = $event->getVars();
        }

        // Use direct Twig rendering instead of AbstractController::renderView()
        if (null === $this->twig) {
            throw new \LogicException('Twig environment not injected. Call setTwig() before eventAwareRenderView().');
        }

        return $this->twig->render($contentTemplate, $parameters);
    }

    /**
     * Override getFlashContent to use direct Twig rendering.
     *
     * CommonController::getFlashContent() calls AbstractController::renderView().
     * This method is used by ExportController and potentially other controllers.
     *
     * @return string Rendered flash messages HTML
     */
    protected function getFlashContent(): string
    {
        if (null === $this->twig) {
            throw new \LogicException('Twig environment not injected. Call setTwig() before getFlashContent().');
        }

        return $this->twig->render('@MauticCore/Notification/flash_messages.html.twig');
    }

    /**
     * Override getNotificationContent to use direct Twig rendering.
     *
     * CommonController::getNotificationContent() calls AbstractController::renderView().
     * This is a defensive override to prevent future errors.
     *
     * @param Request|null $request Current request
     *
     * @return array{content: string, lastId: string, hasNewNotifications: bool} Notification data
     */
    protected function getNotificationContent(?Request $request = null): array
    {
        $request = $request ?? $this->getCurrentRequest();

        /** @var \Mautic\CoreBundle\Model\NotificationModel $model */
        $model = $this->getModel('core.notification');

        [$notifications, $showNewIndicator, $updateMessage] = $model->getNotificationContent(null, true, $request->get('maxId'));

        if (null === $this->twig) {
            throw new \LogicException('Twig environment not injected. Call setTwig() before getNotificationContent().');
        }

        return [
            'content'             => ($notifications || $updateMessage) ? $this->twig->render('@MauticCore/Notification/notification_messages.html.twig', [
                'notifications' => $notifications,
                'updateMessage' => $updateMessage,
            ]) : '',
            'lastId'              => $showNewIndicator,
            'hasNewNotifications' => $showNewIndicator ? true : false,
        ];
    }
}
