<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Controller;

use Mautic\CoreBundle\Controller\CommonController;
use Mautic\CoreBundle\Controller\MauticController;
use Mautic\CoreBundle\Factory\ModelFactory;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Model\NotificationModel;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\CoreBundle\Translation\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\Routing\Router;
use Symfony\Component\Routing\RouterInterface;
use Twig\Environment;

/**
 * Even though we use nice controllers with defined dependencies, when we call some method like
 * `forward` or `postActionRedirect` it use container and all that nasty stuff. This trait should
 * take care of it.
 */
class ControllerTestCase extends \PHPUnit\Framework\TestCase
{
    protected $requestStack;
    protected $request;
    protected $session;

    /**
     * @var Router
     */
    protected $router;

    /**
     * @var ContainerInterface
     */
    protected $container;

    /**
     * @var UserHelper
     */
    protected $userHelper;

    protected function addSymfonyDependencies(AbstractController $controller): void
    {
        $requestStack = empty($this->requestStack) ? $this->createMock(RequestStack::class) : $this->requestStack;
        $request      = empty($this->request) ? $this->createMock(Request::class) : $this->request;
        $session      = empty($this->session) ? $this->createMock(Session::class) : $this->session;

        $this->container   = $this->createMock(ContainerInterface::class);
        $httpKernel        = $this->createMock(HttpKernel::class);
        $response          = $this->createMock(Response::class);
        $twig              = $this->createMock(Environment::class);
        $modelFactory      = $this->createMock(ModelFactory::class);
        $notificationModel = $this->createMock(NotificationModel::class);
        $security          = $this->createMock(CorePermissions::class);
        $translator        = $this->createMock(Translator::class);
        $this->router      = $this->createMock(RouterInterface::class);
        $this->userHelper  = $this->createMock(UserHelper::class);

        $this->container->method('get')->willReturnMap([
            ['request_stack', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $requestStack],
            ['http_kernel', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $httpKernel],
            ['twig', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $twig],
            ['mautic.model.factory', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $modelFactory],
            ['session', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $session],
            ['mautic.security', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $security],
            ['router', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $this->router],
            ['mautic.helper.user', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $this->userHelper],
            ['translator', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $translator],
        ]);

        $twig->method('render')->willReturn('<html></html>');

        $this->container->method('has')->willReturnMap([
            ['templating', false], // PhpEngine removed in Mautic 7/Symfony 6
            ['twig', true],
            ['translator', true],
        ]);

        $modelFactory->method('getModel')->willReturnMap([
            ['core.notification', $notificationModel],
        ]);

        $request->query   = new InputBag();
        $request->headers = new HeaderBag();

        if (method_exists($request, 'method')) { // This is terrible, we should not mock Request at all. Damn you old me!
            $request->method('duplicate')->willReturnSelf();
        }

        $httpKernel->method('handle')->willReturn($response);
        $notificationModel->method('getNotificationContent')->willReturn([[], '', '']);
        $requestStack->method('getCurrentRequest')->willReturn($request);

        $controller->setContainer($this->container);

        if ($controller instanceof MauticController) {
            // setRequest() removed in Symfony 6/Mautic 7 - Request injected via RequestStack
            // setTranslator() removed in Symfony 6/Mautic 7 - Translator injected via container
            // Translator is now available via $this->container->get('translator')
        }

        // Note: setCoreParametersHelper() does not exist in Mautic 7
        // CommonController dependencies are now injected via constructor or accessed from container
    }
}
