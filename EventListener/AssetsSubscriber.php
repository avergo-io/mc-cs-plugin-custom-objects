<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Twig\Helper\AssetsHelper;
use MauticPlugin\CustomObjectsBundle\Provider\ConfigProvider;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class AssetsSubscriber implements EventSubscriberInterface
{
    /**
     * @var AssetsHelper
     */
    private $assetHelper;

    /**
     * @var ConfigProvider
     */
    private $configProvider;

    /**
     * @var CoreParametersHelper
     */
    private $coreParametersHelper;

    public function __construct(
        AssetsHelper $assetHelper,
        ConfigProvider $configProvider,
        CoreParametersHelper $coreParametersHelper
    ) {
        $this->assetHelper          = $assetHelper;
        $this->configProvider       = $configProvider;
        $this->coreParametersHelper = $coreParametersHelper;
    }

    /**
     * @return mixed[]
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['loadAssets', -255],
        ];
    }

    public function loadAssets(RequestEvent $event): void
    {
        if ($this->configProvider->pluginIsEnabled() && $event->isMainRequest() && $this->isMauticAdministrationPage($event->getRequest())) {
            $this->assetHelper->addScript('plugins/CustomObjectsBundle/Assets/js/custom-objects.js');
            $this->assetHelper->addScript('plugins/CustomObjectsBundle/Assets/js/co-form.js');
            $this->assetHelper->addScript('plugins/CustomObjectsBundle/Assets/js/grapesjs-custom-objects.min.js');
            $this->assetHelper->addStylesheet('plugins/CustomObjectsBundle/Assets/css/custom-objects.css');
            $this->assetHelper->addStylesheet('plugins/CustomObjectsBundle/Assets/css/grapesjs-custom-objects.css');

            // Inject GrapesJS block management config for client-side filtering
            $this->injectGrapesJsConfig();
        }
    }

    private function injectGrapesJsConfig(): void
    {
        $enabledCategories = $this->coreParametersHelper->get('custom_objects_grapesjs_enabled_categories', '[]');
        $disabledBlocks = $this->coreParametersHelper->get('custom_objects_grapesjs_disabled_blocks', '[]');
        $categoryMapping = $this->coreParametersHelper->get('custom_objects_grapesjs_category_mapping', '{}');

        // Validate JSON — fall back to defaults on parse error
        // Empty array = show ALL categories (no filtering)
        $enabledCats = @json_decode((string) $enabledCategories, true);
        if (!is_array($enabledCats)) {
            $enabledCats = [];
        }

        $disabled = @json_decode((string) $disabledBlocks, true);
        if (!is_array($disabled)) {
            $disabled = [];
        }

        $mapping = @json_decode((string) $categoryMapping, true);
        if (!is_array($mapping)) {
            $mapping = new \stdClass();
        }

        $configJson = json_encode([
            'enabledCategories' => $enabledCats,
            'disabledBlocks' => $disabled,
            'categoryMapping' => $mapping,
        ], JSON_UNESCAPED_SLASHES);

        $this->assetHelper->addCustomDeclaration(
            '<script>window.__coGrapesJsConfig = '.$configJson.';</script>'
        );
    }

    /**
     * Returns true for routes that starts with /s/.
     */
    private function isMauticAdministrationPage(Request $request): bool
    {
        return preg_match('/^\/s\//', $request->getPathInfo()) >= 1;
    }
}
