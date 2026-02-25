<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

use MauticPlugin\CustomObjectsBundle\EventSubscriber\ConfigSubscriber;
use MauticPlugin\CustomObjectsBundle\EventSubscriber\PluginGateSubscriber;
use MauticPlugin\CustomObjectsBundle\Form\Type\ConfigType;
use MauticPlugin\CustomObjectsBundle\Integration\CustomObjectsIntegration;
use MauticPlugin\CustomObjectsBundle\Provider\ConfigProvider;
use MauticPlugin\CustomObjectsBundle\Provider\CustomFieldRouteProvider;
use MauticPlugin\CustomObjectsBundle\Provider\CustomItemRouteProvider;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectRouteProvider;
use MauticPlugin\CustomObjectsBundle\Provider\DataFeedRouteProvider;
use MauticPlugin\CustomObjectsBundle\Provider\GrapesJsApiRouteProvider;
use MauticPlugin\CustomObjectsBundle\Service\ApiRateLimitService;
use MauticPlugin\CustomObjectsBundle\EventSubscriber\ApiRateLimitSubscriber;

$coParams = [
    'name'        => 'Custom Objects',
    'description' => 'Adds custom objects and fields features to Mautic'
        . "\n---\n"
        . 'Extended, enhanced & maintained by <a href="https://avergo.io/mautic?utm_source=custom-objects" target="_blank" rel="noopener noreferrer">the team at Avergo</a>'
        . '<br><br>Original source code: <a href="https://github.com/acquia/mc-cs-plugin-custom-objects" target="_blank" rel="noopener noreferrer">github.com/acquia/mc-cs-plugin-custom-objects</a>',
    'version'     => '0.0.29',
    'author'      => 'Mautic, Inc.',

    'routes' => [
        'main' => [
            // Custom Fields
            CustomFieldRouteProvider::ROUTE_FORM => [
                'path'       => '/custom/field/edit',
                'controller' => 'custom_field.form_controller::renderFormAction',
                'method'     => 'GET',
            ],
            CustomFieldRouteProvider::ROUTE_SAVE => [
                'path'       => '/custom/field/save/{fieldType}',
                'controller' => 'custom_field.save_controller::saveAction',
                'method'     => 'POST',
                'defaults'   => [
                    'fieldId' => null,
                ],
            ],

            // Custom Items
            CustomItemRouteProvider::ROUTE_LIST => [
                'path'       => '/custom/object/{objectId}/item/{page}',
                'controller' => 'custom_item.list_controller::listAction',
                'method'     => 'GET|POST',
                'defaults'   => [
                    'page' => 1,
                ],
            ],
            CustomItemRouteProvider::ROUTE_VIEW => [
                'path'       => '/custom/object/{objectId}/item/view/{itemId}',
                'controller' => 'custom_item.view_controller::viewAction',
                'method'     => 'GET|POST',
            ],
            CustomItemRouteProvider::ROUTE_NEW => [
                'path'       => '/custom/object/{objectId}/item/new',
                'controller' => 'custom_item.form_controller::newAction',
                'method'     => 'GET',
            ],
            CustomItemRouteProvider::ROUTE_NEW_REDIRECT_TO_CONTACT => [
                'path'       => '/custom/object/{objectId}/contact/{contactId}/item/new',
                'controller' => 'custom_item.form_controller::newWithRedirectToContactAction',
                'method'     => 'GET',
            ],
            CustomItemRouteProvider::ROUTE_EDIT => [
                'path'       => '/custom/object/{objectId}/item/edit/{itemId}',
                'controller' => 'custom_item.form_controller::editAction',
                'method'     => 'GET',
            ],
            CustomItemRouteProvider::ROUTE_EDIT_REDIRECT_TO_CONTACT => [
                'path'       => '/custom/object/{objectId}/item/edit/{itemId}/contact/{contactId}',
                'controller' => 'custom_item.form_controller::editWithRedirectToContactAction',
                'method'     => 'GET',
            ],
            CustomItemRouteProvider::ROUTE_CLONE => [
                'path'       => '/custom/object/{objectId}/item/clone/{itemId}',
                'controller' => 'custom_item.form_controller::cloneAction',
                'method'     => 'GET',
            ],
            CustomItemRouteProvider::ROUTE_CANCEL => [
                'path'       => '/custom/object/{objectId}/item/cancel/{itemId}',
                'controller' => 'custom_item.cancel_controller::cancelAction',
                'method'     => 'POST',
                'defaults'   => [
                    'itemId' => null,
                ],
            ],
            CustomItemRouteProvider::ROUTE_SAVE => [
                'path'       => '/custom/object/{objectId}/item/save/{itemId}',
                'controller' => 'custom_item.save_controller::saveAction',
                'method'     => 'POST',
                'defaults'   => [
                    'itemId' => null,
                ],
            ],
            CustomItemRouteProvider::ROUTE_DELETE => [
                'path'       => '/custom/object/{objectId}/item/delete/{itemId}',
                'controller' => 'custom_item.delete_controller::deleteAction',
                'method'     => 'GET|POST',
            ],
            CustomItemRouteProvider::ROUTE_BATCH_DELETE => [
                'path'       => '/custom/object/{objectId}/item/batch/delete',
                'controller' => 'custom_item.batch_delete_controller::deleteAction',
                'method'     => 'POST',
            ],
            CustomItemRouteProvider::ROUTE_LOOKUP => [
                'path'       => '/custom/object/{objectId}/item/lookup.json',
                'controller' => 'custom_item.lookup_controller::listAction',
                'method'     => 'GET',
            ],
            CustomItemRouteProvider::ROUTE_LINK => [
                'path'       => '/custom/item/{itemId}/link/{entityType}/{entityId}.json',
                'controller' => 'custom_item.link_controller::saveAction',
                'method'     => 'POST',
            ],
            CustomItemRouteProvider::ROUTE_LINK_FORM => [
                'path'       => '/custom/item/{itemId}/link-form/{entityType}/{entityId}',
                'controller' => 'custom_item.link_form_controller::formAction',
                'method'     => 'GET',
            ],
            CustomItemRouteProvider::ROUTE_LINK_FORM_SAVE => [
                'path'       => '/custom/item/{itemId}/link-form/{entityType}/{entityId}',
                'controller' => 'custom_item.link_form_controller::saveAction',
                'method'     => 'POST',
            ],
            CustomItemRouteProvider::ROUTE_UNLINK => [
                'path'       => '/custom/item/{itemId}/unlink/{entityType}/{entityId}.json',
                'controller' => 'custom_item.unlink_controller::saveAction',
                'method'     => 'POST',
            ],
            CustomItemRouteProvider::ROUTE_CONTACT_LIST => [
                'path'       => '/custom/item/{objectId}/contact/{page}',
                'controller' => 'custom_item.contact_list_controller::listAction',
            ],
            CustomItemRouteProvider::ROUTE_EXPORT_ACTION => [
                'path'       => 'custom/object/{object}/export',
                'controller' => 'custom_item.export_controller::exportAction',
                'method'     => 'POST',
            ],
            CustomItemRouteProvider::ROUTE_EXPORT_DOWNLOAD_ACTION => [
                'path'       => '/custom/item/export/download/{fileName}',
                'controller' => 'custom_item.export_controller::downloadExportAction',
            ],

            // Custom Objects
            CustomObjectRouteProvider::ROUTE_LIST => [
                'path'       => '/custom/object/{page}',
                'controller' => 'custom_object.list_controller::listAction',
                'method'     => 'GET|POST',
                'defaults'   => [
                    'page' => 1,
                ],
            ],
            CustomObjectRouteProvider::ROUTE_VIEW => [
                'path'       => '/custom/object/view/{objectId}',
                'controller' => 'custom_object.view_controller::viewAction',
                'method'     => 'GET|POST',
            ],
            CustomObjectRouteProvider::ROUTE_NEW => [
                'path'       => '/custom/object/new',
                'controller' => 'custom_object.form_controller::newAction',
                'method'     => 'GET',
            ],
            CustomObjectRouteProvider::ROUTE_EDIT => [
                'path'       => '/custom/object/edit/{objectId}',
                'controller' => 'custom_object.form_controller::editAction',
                'method'     => 'GET',
            ],
            CustomObjectRouteProvider::ROUTE_CLONE => [
                'path'       => '/custom/object/clone/{objectId}',
                'controller' => 'custom_object.form_controller::cloneAction',
                'method'     => 'GET',
            ],
            CustomObjectRouteProvider::ROUTE_CANCEL => [
                'path'       => '/custom/object/cancel/{objectId}',
                'controller' => 'custom_object.cancel_controller::cancelAction',
                'method'     => 'POST',
                'defaults'   => [
                    'objectId' => null,
                ],
            ],
            CustomObjectRouteProvider::ROUTE_SAVE => [
                'path'       => '/custom/object/save/{objectId}',
                'controller' => 'custom_object.save_controller::saveAction',
                'method'     => 'POST',
                'defaults'   => [
                    'objectId' => null,
                ],
            ],
            CustomObjectRouteProvider::ROUTE_DELETE => [
                'path'       => '/custom/object/delete/{objectId}',
                'controller' => 'custom_object.delete_controller::deleteAction',
                'method'     => 'GET|POST',
            ],

            // Data Feeds
            DataFeedRouteProvider::ROUTE_LIST => [
                'path'       => '/custom/data-feed/{page}',
                'controller' => 'data_feed.list_controller::listAction',
                'method'     => 'GET|POST',
                'defaults'   => [
                    'page' => 1,
                ],
            ],
            DataFeedRouteProvider::ROUTE_NEW => [
                'path'       => '/custom/data-feed/new',
                'controller' => 'data_feed.form_controller::newAction',
                'method'     => 'GET',
            ],
            DataFeedRouteProvider::ROUTE_EDIT => [
                'path'       => '/custom/data-feed/edit/{feedId}',
                'controller' => 'data_feed.form_controller::editAction',
                'method'     => 'GET',
            ],
            DataFeedRouteProvider::ROUTE_CANCEL => [
                'path'       => '/custom/data-feed/cancel',
                'controller' => 'data_feed.cancel_controller::cancelAction',
                'method'     => 'GET',
            ],
            DataFeedRouteProvider::ROUTE_SAVE => [
                'path'       => '/custom/data-feed/save/{feedId}',
                'controller' => 'data_feed.save_controller::saveAction',
                'method'     => 'POST',
                'defaults'   => [
                    'feedId' => null,
                ],
            ],
            DataFeedRouteProvider::ROUTE_DELETE => [
                'path'       => '/custom/data-feed/delete/{feedId}',
                'controller' => 'data_feed.delete_controller::deleteAction',
                'method'     => 'GET|POST',
            ],

            // GrapesJS API Routes
            GrapesJsApiRouteProvider::ROUTE_OBJECTS_LIST => [
                'path'       => '/custom-objects/grapesjs-api/objects.json',
                'controller' => 'custom_objects.grapesjs_api.object_list_controller::listAction',
                'method'     => 'GET',
            ],
            GrapesJsApiRouteProvider::ROUTE_FIELDS_LIST => [
                'path'       => '/custom-objects/grapesjs-api/objects/{alias}/fields.json',
                'controller' => 'custom_objects.grapesjs_api.field_list_controller::listAction',
                'method'     => 'GET',
            ],
            GrapesJsApiRouteProvider::ROUTE_TOKEN_PREVIEW => [
                'path'       => '/custom-objects/grapesjs-api/preview.json',
                'controller' => 'custom_objects.grapesjs_api.token_preview_controller::previewAction',
                'method'     => 'POST',
            ],
            GrapesJsApiRouteProvider::ROUTE_TOKEN_VALIDATE => [
                'path'       => '/custom-objects/grapesjs-api/validate-token.json',
                'controller' => 'custom_objects.grapesjs_api.token_validation_controller::validateAction',
                'method'     => 'POST',
            ],
            GrapesJsApiRouteProvider::ROUTE_ITEM_COUNT => [
                'path'       => '/custom-objects/grapesjs-api/count.json',
                'controller' => 'custom_objects.grapesjs_api.item_count_controller::countAction',
                'method'     => 'POST',
            ],
            GrapesJsApiRouteProvider::ROUTE_CONTACT_SEARCH => [
                'path'       => '/custom-objects/grapesjs-api/contacts/search.json',
                'controller' => 'custom_objects.grapesjs_api.contact_search_controller::searchAction',
                'method'     => 'GET',
            ],
            GrapesJsApiRouteProvider::ROUTE_EXTERNAL_CONTENT_PREVIEW => [
                'path'       => '/custom-objects/grapesjs-api/external-content/preview.json',
                'controller' => 'custom_objects.grapesjs_api.external_content_controller::previewAction',
                'method'     => 'GET',
            ],
            GrapesJsApiRouteProvider::ROUTE_DATA_FEEDS_LIST => [
                'path'       => '/custom-objects/grapesjs-api/data-feeds.json',
                'controller' => 'custom_objects.grapesjs_api.data_feed_controller::listAction',
                'method'     => 'GET',
            ],
            GrapesJsApiRouteProvider::ROUTE_DATA_FEEDS_FIELDS => [
                'path'       => '/custom-objects/grapesjs-api/data-feeds/{alias}/fields.json',
                'controller' => 'custom_objects.grapesjs_api.data_feed_controller::fieldsAction',
                'method'     => 'GET',
            ],
            GrapesJsApiRouteProvider::ROUTE_DATA_FEEDS_PREVIEW => [
                'path'       => '/custom-objects/grapesjs-api/data-feeds/{alias}/preview.json',
                'controller' => 'custom_objects.grapesjs_api.data_feed_controller::previewAction',
                'method'     => 'GET',
            ],

            // Health Check
            GrapesJsApiRouteProvider::ROUTE_HEALTH_CHECK => [
                'path'       => '/custom-objects/grapesjs-api/health.json',
                'controller' => 'custom_objects.grapesjs_api.health_check_controller::checkAction',
                'method'     => 'GET',
            ],

            // Subscriber Preview
            GrapesJsApiRouteProvider::ROUTE_SUBSCRIBER_PREVIEW => [
                'path'       => '/custom-objects/grapesjs-api/preview-subscriber.json',
                'controller' => 'custom_objects.grapesjs_api.subscriber_preview_controller::previewAction',
                'method'     => 'POST',
            ],
            GrapesJsApiRouteProvider::ROUTE_VALIDATE_EMAIL => [
                'path'       => '/custom-objects/grapesjs-api/validate-email.json',
                'controller' => 'custom_objects.grapesjs_api.subscriber_preview_controller::validateEmailAction',
                'method'     => 'POST',
            ],

            // GDPR
            GrapesJsApiRouteProvider::ROUTE_GDPR_EXPORT => [
                'path'       => '/custom-objects/grapesjs-api/gdpr/export/{contactId}.json',
                'controller' => 'custom_objects.grapesjs_api.gdpr_controller::exportAction',
                'method'     => 'GET',
            ],
            GrapesJsApiRouteProvider::ROUTE_GDPR_ERASE => [
                'path'       => '/custom-objects/grapesjs-api/gdpr/erase/{contactId}.json',
                'controller' => 'custom_objects.grapesjs_api.gdpr_controller::eraseAction',
                'method'     => 'POST',
            ],
            GrapesJsApiRouteProvider::ROUTE_GDPR_INVENTORY => [
                'path'       => '/custom-objects/grapesjs-api/gdpr/inventory.json',
                'controller' => 'custom_objects.grapesjs_api.gdpr_controller::inventoryAction',
                'method'     => 'GET',
            ],

            // AI Assistant
            GrapesJsApiRouteProvider::ROUTE_AI_SUGGESTIONS => [
                'path'       => '/custom-objects/grapesjs-api/ai/suggestions.json',
                'controller' => 'custom_objects.grapesjs_api.ai_assistant_controller::suggestionsAction',
                'method'     => 'GET',
            ],
            GrapesJsApiRouteProvider::ROUTE_AI_VALIDATE => [
                'path'       => '/custom-objects/grapesjs-api/ai/validate.json',
                'controller' => 'custom_objects.grapesjs_api.ai_assistant_controller::validateAction',
                'method'     => 'POST',
            ],
            GrapesJsApiRouteProvider::ROUTE_AI_ANALYZE => [
                'path'       => '/custom-objects/grapesjs-api/ai/analyze.json',
                'controller' => 'custom_objects.grapesjs_api.ai_assistant_controller::analyzeAction',
                'method'     => 'POST',
            ],
            GrapesJsApiRouteProvider::ROUTE_AI_SUBJECTS => [
                'path'       => '/custom-objects/grapesjs-api/ai/subjects.json',
                'controller' => 'custom_objects.grapesjs_api.ai_assistant_controller::subjectsAction',
                'method'     => 'GET',
            ],

            // BI Connector
            GrapesJsApiRouteProvider::ROUTE_BI_METRICS => [
                'path'       => '/custom-objects/grapesjs-api/bi/metrics',
                'controller' => 'custom_objects.grapesjs_api.bi_connector_controller::metricsAction',
                'method'     => 'GET',
            ],
            GrapesJsApiRouteProvider::ROUTE_BI_EXPORT => [
                'path'       => '/custom-objects/grapesjs-api/bi/export.json',
                'controller' => 'custom_objects.grapesjs_api.bi_connector_controller::exportAction',
                'method'     => 'GET',
            ],
            GrapesJsApiRouteProvider::ROUTE_BI_ANALYTICS => [
                'path'       => '/custom-objects/grapesjs-api/bi/analytics.json',
                'controller' => 'custom_objects.grapesjs_api.bi_connector_controller::analyticsAction',
                'method'     => 'GET',
            ],

            // Module Preview
            GrapesJsApiRouteProvider::ROUTE_MODULE_PREVIEW => [
                'path'       => '/custom-objects/grapesjs-api/modules/preview.json',
                'controller' => 'custom_objects.grapesjs_api.module_preview_controller::previewAction',
                'method'     => 'POST',
            ],

            // Saved Module Templates
            'mautic_co_grapesjs_module_templates_list' => [
                'path'       => '/custom-objects/grapesjs-api/module-templates.json',
                'controller' => 'custom_objects.grapesjs_api.saved_template_controller::listAction',
                'method'     => 'GET',
            ],
            'mautic_co_grapesjs_module_templates_create' => [
                'path'       => '/custom-objects/grapesjs-api/module-templates.json',
                'controller' => 'custom_objects.grapesjs_api.saved_template_controller::createAction',
                'method'     => 'POST',
            ],
            'mautic_co_grapesjs_module_templates_delete' => [
                'path'       => '/custom-objects/grapesjs-api/module-templates/{id}.json',
                'controller' => 'custom_objects.grapesjs_api.saved_template_controller::deleteAction',
                'method'     => 'DELETE',
            ],

            // A/B Testing Routes (Session 50)
            'custom_objects_variant_dashboard' => [
                'path'       => '/custom-objects/variant-dashboard',
                'controller' => 'custom_objects.controller.variant_dashboard::widgetAction',
                'method'     => 'GET',
            ],
            'custom_objects_variant_dashboard_data' => [
                'path'       => '/custom-objects/variant-dashboard/data.json',
                'controller' => 'custom_objects.controller.variant_dashboard::widgetDataAction',
                'method'     => 'GET',
            ],

        ],
    ],

    'services' => [
        'controllers' => [
            // Custom Fields
            'custom_field.form_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomField\FormController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via CustomObjectsBaseController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'form.factory',
                    'mautic.custom.model.field',
                    'custom_object.custom_field_factory',
                    'custom_field.permission.provider',
                    'custom_field.route.provider',
                    'mautic.custom.model.object',
                    'custom_object.route.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_field.save_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomField\SaveController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via CustomObjectsBaseController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies (twig now via setTwig from ControllerContainerPass)
                    'form.factory',
                    'mautic.custom.model.field',
                    'custom_object.custom_field_factory',
                    'custom_field.permission.provider',
                    'custom_field.route.provider',
                    'mautic.custom.model.object',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],

            // Custom Items
            'custom_item.list_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomItem\ListController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via CustomObjectsBaseController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'custom_object.session.provider_factory',
                    'mautic.custom.model.item',
                    'mautic.custom.model.object',
                    'custom_item.permission.provider',
                    'custom_item.route.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_item.view_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomItem\ViewController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via CustomObjectsBaseController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'form.factory',
                    'mautic.custom.model.item',
                    'mautic.custom.model.import.xref.contact',
                    'mautic.core.model.auditlog',
                    'custom_item.permission.provider',
                    'custom_item.route.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_item.form_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomItem\FormController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via AbstractFormController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'form.factory',
                    'mautic.custom.model.object',
                    'mautic.custom.model.item',
                    'custom_item.permission.provider',
                    'custom_item.route.provider',
                    'custom_object.lock_flash_message.helper',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_item.save_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomItem\SaveController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via AbstractFormController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'form.factory',
                    'mautic.custom.model.item',
                    'mautic.custom.model.object',
                    'custom_item.permission.provider',
                    'custom_item.route.provider',
                    'custom_object.lock_flash_message.helper',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_item.delete_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomItem\DeleteController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via CustomObjectsBaseController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'mautic.custom.model.item',
                    'custom_object.session.provider_factory',
                    'custom_item.permission.provider',
                    'custom_item.route.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_item.batch_delete_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomItem\BatchDeleteController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via CustomObjectsBaseController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'mautic.custom.model.item',
                    'custom_object.session.provider_factory',
                    'custom_item.permission.provider',
                    'custom_item.route.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_item.cancel_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomItem\CancelController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via CustomObjectsBaseController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'custom_object.session.provider_factory',
                    'custom_item.route.provider',
                    'mautic.custom.model.item',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_item.lookup_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomItem\LookupController::class,
                'arguments' => [
                    'request_stack',
                    'mautic.custom.model.item',
                    'custom_item.permission.provider',
                    'mautic.core.service.flashbag',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'custom_item.link_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomItem\LinkController::class,
                'arguments' => [
                    'mautic.custom.model.item',
                    'custom_item.permission.provider',
                    'mautic.core.service.flashbag',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'custom_item.link_form_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomItem\LinkFormController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via AbstractFormController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'form.factory',
                    'mautic.custom.model.item',
                    'custom_item.permission.provider',
                    'custom_item.route.provider',
                    'twig',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_item.unlink_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomItem\UnlinkController::class,
                'arguments' => [
                    'mautic.custom.model.item',
                    'custom_item.permission.provider',
                    'mautic.core.service.flashbag',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'custom_item.contact_list_controller' => [
                'class' => \MauticPlugin\CustomObjectsBundle\Controller\CustomItem\ContactListController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via CustomObjectsBaseController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_item.export_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomItem\ExportController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via AbstractFormController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'custom_item.permission.provider',
                    'mautic.custom.model.export_scheduler',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],

            // Custom Objects
            'custom_object.list_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomObject\ListController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via CustomObjectsBaseController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'custom_object.session.provider_factory',
                    'mautic.custom.model.object',
                    'custom_object.permission.provider',
                    'custom_object.route.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_object.view_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomObject\ViewController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via CustomObjectsBaseController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'form.factory',
                    'mautic.custom.model.object',
                    'mautic.core.model.auditlog',
                    'custom_object.permission.provider',
                    'custom_object.route.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_object.form_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomObject\FormController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via AbstractFormController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'form.factory',
                    'mautic.custom.model.object',
                    'mautic.custom.model.field',
                    'custom_object.permission.provider',
                    'custom_object.route.provider',
                    'custom_field.type.provider',
                    'custom_object.lock_flash_message.helper',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_object.save_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomObject\SaveController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via CustomObjectsBaseController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'form.factory',
                    'mautic.custom.model.object',
                    'mautic.custom.model.field',
                    'custom_object.permission.provider',
                    'custom_object.route.provider',
                    'custom_field.type.provider',
                    'custom_field.field.params.to.string.transformer',
                    'custom_field.field.options.to.string.transformer',
                    'custom_object.lock_flash_message.helper',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_object.delete_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomObject\DeleteController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via CustomObjectsBaseController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'mautic.custom.model.object',
                    'custom_object.session.provider_factory',
                    'custom_object.permission.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_object.cancel_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\CustomObject\CancelController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via CustomObjectsBaseController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'custom_object.session.provider_factory',
                    'custom_object.route.provider',
                    'mautic.custom.model.object',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],

            // GrapesJS API Controllers
            'custom_objects.grapesjs_api.object_list_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\ObjectListController::class,
                'arguments' => [
                    'mautic.custom.model.object',
                    'custom_object.permission.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'custom_objects.grapesjs_api.field_list_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\FieldListController::class,
                'arguments' => [
                    'mautic.custom.model.object',
                    'custom_object.permission.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'custom_objects.grapesjs_api.token_preview_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\TokenPreviewController::class,
                'arguments' => [
                    'request_stack',
                    'custom_object.token.parser',
                    'custom_object.permission.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'custom_objects.grapesjs_api.token_validation_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\TokenValidationController::class,
                'arguments' => [
                    'request_stack',
                    'custom_object.token.parser',
                    'mautic.custom.model.object',
                    'custom_object.permission.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'custom_objects.grapesjs_api.item_count_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\ItemCountController::class,
                'arguments' => [
                    'mautic.custom.model.object',
                    'custom_item.repository',
                    'custom_object.permission.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'custom_objects.grapesjs_api.contact_search_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\ContactSearchController::class,
                'arguments' => [
                    'mautic.lead.model.lead',
                    'custom_object.permission.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'custom_objects.grapesjs_api.external_content_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\ExternalContentController::class,
                'arguments' => [
                    'request_stack',
                    'custom_object.permission.provider',
                    'custom_object.service.secure_http_client',
                    'custom_object.service.content_cache',
                    'custom_object.service.html_sanitizer',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'custom_objects.grapesjs_api.data_feed_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\DataFeedController::class,
                'arguments' => [
                    'request_stack',
                    'custom_object.permission.provider',
                    'custom_object.model.data_feed',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'custom_objects.grapesjs_api.health_check_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\HealthCheckController::class,
                'arguments' => [
                    'doctrine.dbal.default_connection',
                    '%kernel.cache_dir%',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_objects.grapesjs_api.subscriber_preview_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\SubscriberPreviewController::class,
                'arguments' => [
                    'request_stack',
                    'mautic.lead.model.lead',
                    'event_dispatcher',
                    'custom_object.permission.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_objects.grapesjs_api.gdpr_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\GdprController::class,
                'arguments' => [
                    'request_stack',
                    'custom_object.permission.provider',
                    'custom_object.service.gdpr_compliance',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_objects.grapesjs_api.ai_assistant_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\AiAssistantController::class,
                'arguments' => [
                    'request_stack',
                    'custom_object.permission.provider',
                    'custom_object.service.ai_content_assistant',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_objects.grapesjs_api.bi_connector_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\BiConnectorController::class,
                'arguments' => [
                    'request_stack',
                    'custom_object.permission.provider',
                    'custom_object.service.bi_connector',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
            'custom_objects.grapesjs_api.module_preview_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\ModulePreviewController::class,
                'arguments' => [
                    'request_stack',
                    'mautic.custom.model.object',
                    'mautic.custom.model.item',
                    'custom_object.permission.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'custom_objects.grapesjs_api.saved_template_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\SavedModuleTemplateController::class,
                'arguments' => [
                    'request_stack',
                    'doctrine.orm.entity_manager',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],
        ],
        'models' => [
            'mautic.custom.model.field' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Model\CustomFieldModel::class,
                'arguments' => [
                    // Parent dependencies (AbstractCommonModel)
                    'doctrine.orm.entity_manager',
                    'mautic.security',
                    'event_dispatcher',
                    'router',
                    'translator',
                    'mautic.helper.user',
                    'monolog.logger.mautic',
                    'mautic.helper.core_parameters',
                    // Model-specific dependencies
                    'custom_field.repository',
                    'custom_field.permission.provider',
                ],
            ],
            'mautic.custom.model.field.value' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Model\CustomFieldValueModel::class,
                'arguments' => [
                    'doctrine.orm.entity_manager',
                    'validator',
                ],
            ],
            'mautic.custom.model.item' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Model\CustomItemModel::class,
                'arguments' => [
                    // Parent dependencies (AbstractCommonModel)
                    'doctrine.orm.entity_manager',
                    'mautic.security',
                    'event_dispatcher',
                    'router',
                    'translator',
                    'mautic.helper.user',
                    'monolog.logger.mautic',
                    'mautic.helper.core_parameters',
                    // Model-specific dependencies
                    'custom_item.repository',
                    'custom_item.permission.provider',
                    'mautic.custom.model.field.value',
                    'validator',
                ],
            ],
            'mautic.custom.model.import.item' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Model\CustomItemImportModel::class,
                'arguments' => [
                    // Parent dependencies (AbstractCommonModel)
                    'doctrine.orm.entity_manager',
                    'mautic.security',
                    'event_dispatcher',
                    'router',
                    'translator',
                    'mautic.helper.user',
                    'monolog.logger.mautic',
                    'mautic.helper.core_parameters',
                    // Model-specific dependencies
                    'mautic.custom.model.item',
                    'mautic.helper.twig.formatter',
                    'custom_objects.service.memory_monitor',
                    'custom_objects.service.circuit_breaker',
                    'custom_objects.service.query_performance_logger',
                    '%mautic.custom_objects_import_batch_size%',
                ],
            ],
            'mautic.custom.model.import.xref.contact' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Model\CustomItemXrefContactModel::class,
                'arguments' => [
                    // Parent dependencies (AbstractCommonModel)
                    'doctrine.orm.entity_manager',
                    'mautic.security',
                    'event_dispatcher',
                    'router',
                    'translator',
                    'mautic.helper.user',
                    'monolog.logger.mautic',
                    'mautic.helper.core_parameters',
                ],
            ],
            'mautic.custom.model.field.option' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Model\CustomFieldOptionModel::class,
                'arguments' => [
                    'doctrine.orm.entity_manager',
                ],
            ],
            'mautic.custom.model.object' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel::class,
                'arguments' => [
                    // Parent dependencies (AbstractCommonModel)
                    'doctrine.orm.entity_manager',
                    'mautic.security',
                    'event_dispatcher',
                    'router',
                    'translator',
                    'mautic.helper.user',
                    'monolog.logger.mautic',
                    'mautic.helper.core_parameters',
                    // Model-specific dependencies
                    'custom_object.repository',
                    'custom_object.permission.provider',
                    'mautic.custom.model.field',
                    'mautic.lead.model.list',
                ],
            ],
            'custom_object.model.data_feed' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Model\DataFeedModel::class,
                'arguments' => [
                    'custom_object.data_feed.repository',
                    'custom_object.service.secure_http_client',
                    'doctrine.orm.entity_manager',
                    'monolog.logger.mautic',
                ],
            ],
            'mautic.custom.model.export_scheduler' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Model\CustomItemExportSchedulerModel::class,
                'arguments' => [
                    // Parent dependencies (AbstractCommonModel)
                    'doctrine.orm.entity_manager',
                    'mautic.security',
                    'event_dispatcher',
                    'router',
                    'translator',
                    'mautic.helper.user',
                    'monolog.logger.mautic',
                    'mautic.helper.core_parameters',
                    // Model-specific dependencies
                    'mautic.helper.export',
                    'mautic.helper.mailer',
                    'mautic.custom.model.field.value',
                    'custom_item.route.provider',
                    'custom_item.xref.contact.repository',
                    'custom_item.repository',
                ],
            ],
        ],
        'permissions' => [
            'custom_object.permissions' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Security\Permissions\CustomObjectPermissions::class,
                'arguments' => [
                    'mautic.helper.core_parameters',
                    'mautic.custom.model.object',
                    'custom_object.config.provider',
                    'translator',
                    'cache.app',
                ],
            ],
        ],
        'repositories' => [
            'custom_field.repository' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Repository\CustomFieldRepository::class,
                'arguments' => [
                    '@doctrine',
                    \MauticPlugin\CustomObjectsBundle\Entity\CustomField::class,
                ],
            ],
            'custom_item.repository' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Repository\CustomItemRepository::class,
                'arguments' => [
                    '@doctrine',
                    \MauticPlugin\CustomObjectsBundle\Entity\CustomItem::class,
                ],
            ],
            'custom_object.repository' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Repository\CustomObjectRepository::class,
                'arguments' => [
                    '@doctrine',
                    \MauticPlugin\CustomObjectsBundle\Entity\CustomObject::class,
                ],
            ],
            'custom_item.xref.contact.repository' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Repository\CustomItemXrefContactRepository::class,
                'arguments' => [
                    '@doctrine',
                    \MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefContact::class,
                ],
            ],
            'custom_item.xref.custom_item.repository' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Repository\CustomItemXrefCustomItemRepository::class,
                'arguments' => [
                    '@doctrine',
                    \MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefCustomItem::class,
                ],
            ],
            'custom_object.segment_decorator_multiselect' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Segment\Decorator\MultiselectDecorator::class,
                'arguments' => [
                    'mautic.lead.model.lead_segment_filter_operator',
                    'mautic.lead.repository.lead_segment_filter_descriptor',
                ],
            ],
            'custom_object.data_feed.repository' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Entity\DataFeedRepository::class,
                'arguments' => [
                    '@doctrine',
                ],
            ],
        ],
        'events' => [
            'custom_object.api.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\ApiSubscriber::class,
                'arguments' => [
                    'custom_object.config.provider',
                    'mautic.custom.model.object',
                    'mautic.custom.model.item',
                ],
            ],
            'custom_object.assets.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\AssetsSubscriber::class,
                'arguments' => [
                    'twig.helper.assets',
                    'custom_object.config.provider',
                    'mautic.helper.core_parameters',
                ],
            ],
            'custom_object.menu.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\MenuSubscriber::class,
                'arguments' => [
                    'mautic.custom.model.object',
                    'custom_object.config.provider',
                ],
            ],
            'custom_object.contact.tab.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\ContactTabSubscriber::class,
                'arguments' => [
                    'mautic.custom.model.object',
                    'custom_item.repository',
                    'custom_object.config.provider',
                    'translator',
                    'custom_item.route.provider',
                    'custom_object.session.provider_factory',
                ],
            ],
            'custom_object.custom_item.tab.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CustomItemTabSubscriber::class,
                'arguments' => [
                    'mautic.custom.model.object',
                    'custom_item.repository',
                    'translator',
                    'custom_item.route.provider',
                    'custom_object.session.provider_factory',
                ],
            ],
            'custom_field.post_load.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CustomFieldPostLoadSubscriber::class,
                'arguments' => [
                    'custom_field.type.provider',
                ],
                'tag'          => 'doctrine.event_listener',
                'tagArguments' => [
                    'event' => 'postLoad',
                    'lazy'  => true,
                ],
            ],
            'custom_object.report.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\ReportSubscriber::class,
                'arguments' => [
                    'custom_object.repository',
                    'mautic.lead.reportbundle.fields_builder',
                    'mautic.lead.model.company_report_data',
                    'mautic.report.helper.report',
                    'translator',
                ],
            ],
            // There's a problem with multiple tags and arguments definition using array.
            // So subscriber above should contain subscriber method below. But it is not possible now.
            'custom_field.pre_save.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CustomFieldPreSaveSubscriber::class,
                'arguments' => [
                    'mautic.custom.model.field.option',
                ],
            ],
            'custom_item.button.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CustomItemButtonSubscriber::class,
                'arguments' => [
                    'custom_item.permission.provider',
                    'custom_item.route.provider',
                    'translator',
                ],
            ],
            'custom_item.xref_contact.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CustomItemXrefContactSubscriber::class,
                'arguments' => [
                    'doctrine.orm.entity_manager',
                    'mautic.helper.user',
                    'custom_item.repository',
                ],
            ],
            'custom_item.export.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CustomItemScheduledExportSubscriber::class,
                'arguments' => [
                    'mautic.custom.model.export_scheduler',
                ],
            ],
            'custom_item.xref_item.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CustomItemXrefCustomItemSubscriber::class,
                'arguments' => [
                    'doctrine.orm.entity_manager',
                    'custom_item.repository',
                ],
            ],
            'custom_item.import.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\ImportSubscriber::class,
                'arguments' => [
                    'mautic.custom.model.object',
                    'mautic.custom.model.import.item',
                    'custom_object.config.provider',
                    'custom_item.permission.provider',
                    'custom_field.repository',
                    'translator',
                ],
            ],
            'custom_item.contact.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\ContactSubscriber::class,
                'arguments' => [
                    'doctrine.orm.entity_manager',
                    'translator',
                    'custom_item.route.provider',
                    'mautic.custom.model.item',
                    'custom_object.config.provider',
                    'custom_item.xref.contact.repository',
                ],
            ],
            'custom_item.post_save.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CustomItemPostSaveSubscriber::class,
                'arguments' => [
                    'mautic.custom.model.item',
                    'request_stack',
                ],
            ],
            'custom_item.post_delete.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CustomItemPostDeleteSubscriber::class,
                'arguments' => [
                    'custom_item.xref.custom_item.repository',
                    'custom_item.xref.contact.repository',
                ],
            ],
            'custom_object.audit.log.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\AuditLogSubscriber::class,
                'arguments' => [
                    'mautic.core.model.auditlog',
                    'mautic.helper.ip_lookup',
                ],
            ],
            'custom_object.filter.operator.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\FilterOperatorSubscriber::class,
                'arguments' => [
                    'mautic.custom.model.object',
                ],
            ],
            'custom_object.button.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CustomObjectButtonSubscriber::class,
                'arguments' => [
                    'custom_object.permission.provider',
                    'custom_object.route.provider',
                    'custom_item.permission.provider',
                    'custom_item.route.provider',
                    'translator',
                ],
            ],
            'custom_item.campaign.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CampaignSubscriber::class,
                'arguments' => [
                    'mautic.custom.model.field',
                    'mautic.custom.model.object',
                    'mautic.custom.model.item',
                    'translator',
                    'custom_object.config.provider',
                    'custom_object.query.filter.helper',
                    'custom_object.query.filter.factory',
                    'database_connection',
                ],
            ],
            'custom_object.segments.filters_generate.subscriber'   => [
                'class'    => \MauticPlugin\CustomObjectsBundle\EventListener\SegmentFiltersChoicesGenerateSubscriber::class,
                'arguments'=> [
                    'custom_object.repository',
                    'translator',
                    'custom_object.config.provider',
                    'custom_field.type.provider',
                    'mautic.lead.provider.typeOperator',
                ],
            ],
            'custom_object.segments.filters_dictionary.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\SegmentFiltersDictionarySubscriber::class,
                'arguments' => [
                    'doctrine',
                    'custom_object.config.provider',
                ],
            ],
            'custom_object.segments.filters_merge.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\SegmentFiltersMergeSubscriber::class,
                'arguments' => [
                    'custom_object.config.provider',
                ],
            ],
            'custom_object.dynamic_content.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\DynamicContentSubscriber::class,
                'arguments' => [
                    'custom_object.query.filter.factory',
                    'custom_object.config.provider',
                    'custom_object.helper.contact_filter_matcher',
                ],
            ],
            'custom_object.serializer.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\SerializerSubscriber::class,
                'arguments' => [
                    'custom_object.config.provider',
                    'custom_item.xref.contact.repository',
                    'mautic.custom.model.item',
                    'request_stack',
                ],
                'tag'          => 'jms_serializer.event_subscriber',
                'tagArguments' => [
                    'event' => \JMS\Serializer\EventDispatcher\Events::POST_SERIALIZE,
                ],
            ],
            'custom_object.emailtoken.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\TokenSubscriber::class,
                'arguments' => [
                    'custom_object.config.provider',
                    'custom_object.query.filter.helper',
                    'custom_object.query.filter.factory',
                    'mautic.custom.model.object',
                    'mautic.custom.model.item',
                    'custom_object.token.parser',
                    'mautic.campaign.model.event',
                    'event_dispatcher',
                    'custom_object.helper.token_formatter',
                    'custom_object.helper.contact_filter_matcher',
                    'custom_object.helper.conditional_block_parser',
                ],
            ],
            'custom_object.segments.decorator_delegate.subscriber'   => [
                'class'    => \MauticPlugin\CustomObjectsBundle\EventListener\SegmentFilterDecoratorDelegateSubscriber::class,
                'arguments'=> [
                    'custom_object.segment_decorator_multiselect',
                ],
            ],
            'custom_object.tokens.list_format.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CustomObjectListFormatSubscriber::class,
                'arguments' => [
                    'custom_object.helper.token_formatter',
                ],
            ],
            'custom_object.post_save.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CustomObjectPostSaveSubscriber::class,
                'arguments' => [
                    'mautic.custom.model.object',
                    'custom_object.permissions',
                ],
            ],
            'custom_object.pre_delete.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CustomObjectPreDeleteSubscriber::class,
                'arguments' => [
                    'mautic.custom.model.object',
                    'translator',
                ],
            ],
            'custom_object.cache_invalidation.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\CacheInvalidationSubscriber::class,
                'arguments' => [
                    'custom_objects.service.cache_manager',
                ],
            ],
            'custom_object.external_content.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\ExternalContentSubscriber::class,
                'arguments' => [
                    'custom_object.service.secure_http_client',
                    'custom_object.service.content_cache',
                    'custom_object.service.html_sanitizer',
                    '%mautic.custom_objects_external_content_max_tokens%',
                    '%mautic.custom_objects_external_content_default_cache_ttl%',
                ],
            ],
            'custom_object.data_feed_token.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\DataFeedTokenSubscriber::class,
                'arguments' => [
                    'custom_object.model.data_feed',
                    'custom_object.helper.token_formatter',
                ],
            ],
            'custom_object.connected_content.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\ConnectedContentSubscriber::class,
                'arguments' => [
                    'custom_object.service.connected_content_resolver',
                    '%mautic.custom_objects_connected_content_max_tokens%',
                    '%mautic.custom_objects_connected_content_max_timeout%',
                    '%mautic.custom_objects_connected_content_default_cache_ttl%',
                ],
            ],
            'custom_object.api_rate_limit.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\ApiRateLimitSubscriber::class,
                'arguments' => [
                    'custom_object.service.api_rate_limiter',
                ],
            ],
            // Global API Token Bucket Rate Limiter (EventSubscriber)
            'mautic.custom_objects.api_rate_limit_token.subscriber' => [
                'class'     => ApiRateLimitSubscriber::class,
                'arguments' => [
                    'mautic.custom_objects.service.api_rate_limit',
                    'mautic.security',
                ],
            ],
            'custom_object.image_url_fix.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\ImageUrlFixSubscriber::class,
                'arguments' => [
                    'custom_object.config.provider',
                    'mautic.helper.core_parameters',
                ],
                'tags' => ['kernel.event_subscriber'],
            ],
            'custom_object.token_audit_log.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\TokenAuditLogSubscriber::class,
                'arguments' => [
                    'monolog.logger.mautic',
                    '%mautic.custom_objects_audit_logging_enabled%',
                ],
            ],
            'custom_object.gdpr_cache_purge.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\GdprCachePurgeSubscriber::class,
                'arguments' => [
                    'custom_object.service.content_cache',
                    'monolog.logger.mautic',
                ],
            ],
            'custom_object.content_repeat.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\ContentRepeatSubscriber::class,
                'arguments' => [
                    'mautic.custom.model.object',
                    'mautic.custom.model.item',
                    'monolog.logger.mautic',
                ],
            ],
            'custom_object.event_token.subscriber' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventListener\EventTokenSubscriber::class,
                'arguments' => [
                    'doctrine.dbal.default_connection',
                    'monolog.logger.mautic',
                ],
            ],
            'custom_object.security_headers.subscriber' => [
                'class' => \MauticPlugin\CustomObjectsBundle\EventListener\SecurityHeadersSubscriber::class,
            ],
            'plugin.customobjects.config_subscriber' => [
                'class' => ConfigSubscriber::class,
                'tag'   => 'kernel.event_subscriber',
            ],
            'mautic.custom.objects.subscriber.segment_filter' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventSubscriber\SegmentFilterSubscriber::class,
                'arguments' => ['database_connection'],
            ],
            'mautic.custom.objects.subscriber.segment_choice' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventSubscriber\SegmentChoiceSubscriber::class,
                'arguments' => ['database_connection'],
            ],
            'mautic.custom.objects.subscriber.plugin_gate' => [
                'class'     => PluginGateSubscriber::class,
                'arguments' => [
                    'mautic.integrations.helper',
                    'router',
                ],
                'tag' => 'kernel.event_subscriber',
            ],
        ],
        'integrations' => [
            'mautic.integration.customobjects' => [
                'class' => CustomObjectsIntegration::class,
                'tags'  => ['mautic.basic_integration', 'mautic.config_integration'],
            ],
        ],
        'forms' => [
            'plugin.customobjects.form.config' => [
                'class' => ConfigType::class,
                'tags'  => ['form.type'],
            ],
            'custom_item.item.form' => [
                'class' => \MauticPlugin\CustomObjectsBundle\Form\Type\CustomItemType::class,
            ],
            'custom_field.field.form' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Form\Type\CustomFieldType::class,
                'arguments' => [
                    'custom_object.repository',
                    'custom_field.type.provider',
                    'custom_field.field.params.to.string.transformer',
                    'custom_field.field.options.to.string.transformer',
                    'custom_object.custom_field_factory',
                ],
                'tag' => 'form.type',
            ],
            'custom_field.field.params.to.string.transformer' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Form\DataTransformer\ParamsToStringTransformer::class,
                'arguments' => [
                    'jms_serializer',
                ],
            ],
            'custom_field.field.options.to.string.transformer' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Form\DataTransformer\OptionsToStringTransformer::class,
                'arguments' => [
                    'jms_serializer',
                    'mautic.custom.model.field',
                ],
            ],
            'custom_object.object.form' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Form\Type\CustomObjectType::class,
                'arguments' => [
                    'doctrine.orm.entity_manager',
                    'custom_field.type.provider',
                    'custom_object.repository',
                ],
                'tag' => 'form.type',
            ],
            'custom_field.field.value.form' => [
                'class' => \MauticPlugin\CustomObjectsBundle\Form\Type\CustomFieldValueType::class,
            ],
            'custom_item.campaign.link.form' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Form\Type\CampaignActionLinkType::class,
                'arguments' => [
                    'custom_item.route.provider',
                    'translator',
                ],
            ],
            'custom_item.campaign.field.value.form' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Form\Type\CampaignConditionFieldValueType::class,
                'arguments' => [
                    'mautic.custom.model.field',
                    'custom_item.route.provider',
                    'translator',
                ],
            ],
        ],
        'commands' => [
            'custom_object.command.generate_sample_data' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Command\GenerateSampleDataCommand::class,
                'arguments' => [
                    'doctrine.orm.entity_manager',
                    'custom_object.random.helper',
                ],
                'tag' => 'console.command',
            ],
            'custom_object.command.disable_segments' => [
                'class' => \MauticPlugin\CustomObjectsBundle\Command\DisableSegmentsCommand::class,
                'tag'   => 'console.command',
            ],
            'custom_object.command.enable_segments' => [
                'class' => \MauticPlugin\CustomObjectsBundle\Command\EnableSegmentsCommand::class,
                'tag'   => 'console.command',
            ],
            'custom_object.command.clean_orphans' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Command\CleanOrphanRecordsCommand::class,
                'arguments' => [
                    'database_connection',
                ],
                'tag'       => 'console.command',
            ],
            'custom_object.command.detect_orphans' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Command\DetectOrphanRecordsCommand::class,
                'arguments' => [
                    'database_connection',
                ],
                'tag'       => 'console.command',
            ],
            'custom_object.command.refresh_feeds' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Command\RefreshDataFeedsCommand::class,
                'arguments' => [
                    'custom_object.model.data_feed',
                ],
                'tag'       => 'console.command',
            ],
            'custom_object.command.benchmark_tokens' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Command\BenchmarkTokensCommand::class,
                'arguments' => [
                    'doctrine.orm.entity_manager',
                    'custom_object.emailtoken.subscriber',
                    'mautic.custom.model.object',
                    'mautic.custom.model.item',
                ],
                'tag'       => 'console.command',
            ],
        ],
        'fieldTypes' => [
            'custom.field.type.country' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\CustomFieldType\CountryType::class,
                'arguments' => ['translator', 'mautic.lead.provider.fillterOperator'],
                'tag'       => 'custom.field.type',
            ],
            'custom.field.type.date' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\CustomFieldType\DateType::class,
                'arguments' => ['translator', 'mautic.lead.provider.fillterOperator'],
                'tag'       => 'custom.field.type',
            ],
            'custom.field.type.datetime' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\CustomFieldType\DateTimeType::class,
                'arguments' => ['translator', 'mautic.lead.provider.fillterOperator'],
                'tag'       => 'custom.field.type',
            ],
            'custom.field.type.email' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\CustomFieldType\EmailType::class,
                'arguments' => ['translator', 'mautic.lead.provider.fillterOperator'],
                'tag'       => 'custom.field.type',
            ],
            'custom.field.type.hidden' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\CustomFieldType\HiddenType::class,
                'arguments' => ['translator', 'mautic.lead.provider.fillterOperator'],
                'tag'       => 'custom.field.type',
            ],
            'custom.field.type.int' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\CustomFieldType\IntType::class,
                'arguments' => ['translator', 'mautic.lead.provider.fillterOperator'],
                'tag'       => 'custom.field.type',
            ],
            'custom.field.type.phone' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\CustomFieldType\PhoneType::class,
                'arguments' => ['translator', 'mautic.lead.provider.fillterOperator'],
                'tag'       => 'custom.field.type',
            ],
            'custom.field.type.select' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\CustomFieldType\SelectType::class,
                'arguments' => ['translator', 'mautic.lead.provider.fillterOperator'],
                'tag'       => 'custom.field.type',
            ],
            'custom.field.type.multiselect' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\CustomFieldType\MultiselectType::class,
                'arguments' => ['translator', 'mautic.lead.provider.fillterOperator', 'custom_object.csv.helper'],
                'tag'       => 'custom.field.type',
            ],
            'custom.field.type.text' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\CustomFieldType\TextType::class,
                'arguments' => ['translator', 'mautic.lead.provider.fillterOperator'],
                'tag'       => 'custom.field.type',
            ],
            'custom.field.type.textarea' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\CustomFieldType\TextareaType::class,
                'arguments' => ['translator', 'mautic.lead.provider.fillterOperator'],
                'tag'       => 'custom.field.type',
            ],
            'custom.field.type.url' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\CustomFieldType\UrlType::class,
                'arguments' => ['translator', 'mautic.lead.provider.fillterOperator'],
                'tag'       => 'custom.field.type',
            ],
            // Hiding these as they duplicate the select and multiselect field type functionality.
            // Remove these field types if no one will miss them.
            // 'custom.field.type.checkbox_group' => [
            //     'class'     => \MauticPlugin\CustomObjectsBundle\CustomFieldType\CheckboxGroupType::class,
            //     'arguments' => ['translator', 'mautic.lead.provider.fillterOperator', 'custom_object.csv.helper'],
            //     'tag'       => 'custom.field.type',
            // ],
            // 'custom.field.type.radio_group' => [
            //     'class'     => \MauticPlugin\CustomObjectsBundle\CustomFieldType\RadioGroupType::class,
            //     'arguments' => ['translator', 'mautic.lead.provider.fillterOperator'],
            //     'tag'       => 'custom.field.type',
            // ],
        ],
        'other' => [
            'custom_object.config.provider' => [
                'class'     => ConfigProvider::class,
                'arguments' => [
                    'mautic.helper.core_parameters',
                ],
            ],
            'custom_field.type.provider' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Provider\CustomFieldTypeProvider::class,
                'arguments' => [
                    'event_dispatcher',
                ],
            ],
            'custom_field.permission.provider' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Provider\CustomFieldPermissionProvider::class,
                'arguments' => [
                    'mautic.security',
                ],
            ],
            'custom_field.route.provider' => [
                'class'     => CustomFieldRouteProvider::class,
                'arguments' => [
                    'router',
                ],
            ],
            'custom_item.route.provider' => [
                'class'     => CustomItemRouteProvider::class,
                'arguments' => [
                    'router',
                ],
            ],
            'custom_item.permission.provider' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Provider\CustomItemPermissionProvider::class,
                'arguments' => [
                    'mautic.security',
                ],
            ],
            'custom_object.session.provider_factory' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Provider\SessionProviderFactory::class,
                'arguments' => [
                    'request_stack',
                    'mautic.helper.core_parameters',
                ],
            ],
            'custom_object.route.provider' => [
                'class'     => CustomObjectRouteProvider::class,
                'arguments' => [
                    'router',
                ],
            ],
            'custom_object.permission.provider'            => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider::class,
                'arguments' => [
                    'mautic.security',
                ],
            ],

            // Data Feed Admin CRUD services
            'data_feed.route.provider' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Provider\DataFeedRouteProvider::class,
                'arguments' => [
                    'router',
                ],
            ],
            'data_feed.permission.provider' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Provider\DataFeedPermissionProvider::class,
                'arguments' => [
                    'mautic.security',
                ],
            ],
            'data_feed.form.type' => [
                'class' => \MauticPlugin\CustomObjectsBundle\Form\Type\DataFeedType::class,
                'tags'  => ['form.type'],
            ],
            'data_feed.list_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\DataFeed\ListController::class,
                'arguments' => [
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    'custom_object.session.provider_factory',
                    'custom_object.model.data_feed',
                    'data_feed.permission.provider',
                    'data_feed.route.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'data_feed.form_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\DataFeed\FormController::class,
                'arguments' => [
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    'form.factory',
                    'custom_object.model.data_feed',
                    'data_feed.permission.provider',
                    'data_feed.route.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'data_feed.save_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\DataFeed\SaveController::class,
                'arguments' => [
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    'form.factory',
                    'custom_object.model.data_feed',
                    'data_feed.permission.provider',
                    'data_feed.route.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'data_feed.delete_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\DataFeed\DeleteController::class,
                'arguments' => [
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    'custom_object.model.data_feed',
                    'custom_object.session.provider_factory',
                    'data_feed.permission.provider',
                    'data_feed.route.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],
            'data_feed.cancel_controller' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\DataFeed\CancelController::class,
                'arguments' => [
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    'custom_object.session.provider_factory',
                    'data_feed.route.provider',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                    'setTwig'      => ['@twig'],
                ],
            ],

            'custom_object.lock_flash_message.helper' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Helper\LockFlashMessageHelper::class,
                'arguments' => [
                    'mautic.helper.core_parameters',
                    'translator',
                    'mautic.core.service.flashbag',
                    'router',
                ],
            ],
            'custom_object.csv.helper'                  => [
                'class' => \MauticPlugin\CustomObjectsBundle\Helper\CsvHelper::class,
            ],
            'custom_object.token.parser'                  => [
                'class' => \MauticPlugin\CustomObjectsBundle\Helper\TokenParser::class,
            ],
            'custom_object.random.helper'                  => [
                'class' => \MauticPlugin\CustomObjectsBundle\Helper\RandomHelper::class,
            ],
            'custom_object.custom_field_factory'           => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Entity\CustomFieldFactory::class,
                'arguments' => ['custom_field.type.provider'],
            ],
            'mautic.lead.query.builder.custom_field.value' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Segment\Query\Filter\CustomFieldFilterQueryBuilder::class,
                'arguments' => [
                    'mautic.lead.model.random_parameter_name',
                    'event_dispatcher',
                    'custom_object.query.filter.helper',
                ],
            ],
            'mautic.lead.query.builder.custom_item.value'  => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Segment\Query\Filter\CustomItemNameFilterQueryBuilder::class,
                'arguments' => [
                    'mautic.lead.model.random_parameter_name',
                    'custom_object.query.filter.helper',
                    'event_dispatcher',
                ],
            ],
            'mautic.lead.query.builder.custom_object.merged.value' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Segment\Query\Filter\CustomObjectMergedFilterQueryBuilder::class,
                'arguments' => [
                    'mautic.lead.model.random_parameter_name',
                    'event_dispatcher',
                    'custom_object.query.filter.helper',
                    'custom_objects.service.circuit_breaker',
                ],
            ],
            'custom_object.query.filter.factory' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Segment\Query\Filter\QueryFilterFactory::class,
                'arguments' => [
                    'mautic.lead.model.lead_segment_filter_factory',
                    'custom_object.query.filter.helper',
                ],
            ],
            'query_filter_factory_calculator' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Helper\QueryFilterFactory\Calculator::class,
            ],
            'query_filter_factory' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Helper\QueryFilterFactory::class,
                'arguments' => [
                    'doctrine.orm.entity_manager',
                    'custom_field.type.provider',
                    'custom_field.repository',
                    'query_filter_factory_calculator',
                    '%mautic.'.ConfigProvider::CONFIG_PARAM_ITEM_VALUE_TO_CONTACT_RELATION_LIMIT.'%',
                ],
            ],
            'custom_object.query.filter.helper'            => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Helper\QueryFilterHelper::class,
                'arguments' => [
                    'doctrine.orm.entity_manager',
                    'query_filter_factory',
                    'mautic.lead.model.random_parameter_name',
                    'custom_objects.service.query_performance_logger',
                ],
            ],
            'custom_object.helper.token_formatter' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Helper\TokenFormatter::class,
            ],
            'custom_object.helper.conditional_block_parser' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Helper\ConditionalBlockParser::class,
            ],
            'custom_object.service.secure_http_client' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\SecureHttpClient::class,
                'arguments' => [
                    'http_client',
                    'monolog.logger.mautic',
                ],
            ],
            'custom_object.service.content_cache' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\ContentCache::class,
                'arguments' => [
                    '%kernel.cache_dir%',
                ],
            ],
            'custom_object.service.html_sanitizer' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\HtmlSanitizer::class,
            ],
            'custom_object.service.connected_content_resolver' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\ConnectedContentResolver::class,
                'arguments' => [
                    'custom_object.service.secure_http_client',
                    'custom_object.service.content_cache',
                ],
            ],
            'custom_object.service.api_rate_limiter' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\ApiRateLimiter::class,
                'arguments' => [
                    '%kernel.cache_dir%',
                    'request_stack',
                    '%mautic.custom_objects_api_rate_limit_per_minute%',
                    '%mautic.custom_objects_api_rate_limit_per_hour%',
                ],
            ],
            'custom_object.service.gdpr_compliance' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\GdprComplianceService::class,
                'arguments' => [
                    'doctrine.dbal.default_connection',
                    'custom_object.service.content_cache',
                    'monolog.logger.mautic',
                ],
            ],
            'custom_object.service.multi_language_resolver' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\MultiLanguageTokenResolver::class,
                'arguments' => [
                    'doctrine.dbal.default_connection',
                ],
            ],
            'custom_object.service.performance_optimizer' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\PerformanceOptimizer::class,
                'arguments' => [
                    'doctrine.dbal.default_connection',
                    'custom_object.service.content_cache',
                    'monolog.logger.mautic',
                    '%mautic.custom_objects_cache_result_ttl%',
                ],
            ],
            'custom_object.service.ai_content_assistant' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\AiContentAssistant::class,
                'arguments' => [
                    'doctrine.dbal.default_connection',
                    'monolog.logger.mautic',
                ],
            ],
            'custom_object.service.crm_integration' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\CrmIntegrationService::class,
                'arguments' => [
                    'custom_object.service.secure_http_client',
                    'custom_object.service.content_cache',
                    'monolog.logger.mautic',
                ],
            ],
            'custom_object.service.bi_connector' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\BiConnectorService::class,
                'arguments' => [
                    'doctrine.dbal.default_connection',
                    'monolog.logger.mautic',
                ],
            ],
            'custom_object.data_persister.custom_item' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\DataPersister\CustomItemDataPersister::class,
                'tag'       => 'api_platform.data_persister',
                'arguments' => [
                    'mautic.custom.model.item',
                ],
            ],
            'custom_object.helper.contact_filter_matcher' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Helper\ContactFilterMatcher::class,
                'arguments' => [
                    'mautic.custom.model.field',
                    'mautic.custom.model.object',
                    'mautic.custom.model.item',
                    'mautic.lead.repository.lead_list',
                    'mautic.lead.repository.company',
                    'doctrine.dbal.default_connection',
                    '%mautic.custom_item_fetch_limit_per_lead%',
                ],
            ],
            'custom_objects.service.circuit_breaker' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\CircuitBreaker::class,
                'arguments' => [
                    'cache.app',
                    'monolog.logger.mautic',
                    '%mautic.custom_objects_circuit_breaker_failure_threshold%',
                    '%mautic.custom_objects_circuit_breaker_timeout%',
                    '%mautic.custom_objects_circuit_breaker_retry_timeout%',
                ],
            ],
            'custom_objects.service.query_timeout_helper' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Helper\QueryTimeoutHelper::class,
                'arguments' => [
                    'mautic.helper.core_parameters',
                    'monolog.logger.mautic',
                ],
            ],
            'custom_objects.service.query_performance_logger' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\QueryPerformanceLogger::class,
                'arguments' => [
                    'monolog.logger.mautic',
                    '%mautic.custom_objects_query_slow_threshold_ms%',
                    '%mautic.custom_objects_query_performance_logging_enabled%',
                ],
            ],
            'custom_objects.service.memory_monitor' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\MemoryMonitor::class,
                'arguments' => [
                    'monolog.logger.mautic',
                    '%mautic.custom_objects_import_memory_limit_mb%',
                    '%mautic.custom_objects_import_memory_warning_threshold%',
                    '%mautic.custom_objects_import_memory_check_interval%',
                ],
            ],
            'custom_objects.service.cache_manager' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\CacheManager::class,
                'arguments' => [
                    'cache.app',
                    'monolog.logger.mautic',
                ],
            ],
            // NOTE: SilentFailureDetector service available but not registered
            // Class exists at Service/SilentFailureDetector.php for future integration
            // Uncomment below to enable silent failure detection logging:
            // 'custom_objects.service.silent_failure_detector' => [
            //     'class'     => \MauticPlugin\CustomObjectsBundle\Service\SilentFailureDetector::class,
            //     'arguments' => [
            //         'monolog.logger.mautic',
            //     ],
            // ],

            // A/B Testing Services (Session 50)
            'custom_objects.service.statistical_analyzer' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Service\StatisticalAnalyzer::class,
                'arguments' => [],
            ],
            'custom_objects.subscriber.email_variant_enhancement' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\EventSubscriber\EmailVariantEnhancementSubscriber::class,
                'arguments' => [
                    'custom_objects.service.statistical_analyzer',
                    'translator',
                    '%mautic.custom_objects_abtest_min_sample_size%',
                    '%mautic.custom_objects_abtest_confidence_threshold%',
                ],
                'tags' => [
                    'kernel.event_subscriber',
                ],
            ],
            'custom_objects.command.detect_variant_winner' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Command\DetectVariantWinnerCommand::class,
                'arguments' => [
                    'doctrine.orm.entity_manager',
                    'custom_objects.service.statistical_analyzer',
                    '%mautic.custom_objects_abtest_min_sample_size%',
                    '%mautic.custom_objects_abtest_confidence_threshold%',
                ],
                'tags' => [
                    'console.command',
                ],
            ],
            'custom_objects.controller.variant_dashboard' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Controller\VariantDashboardController::class,
                'arguments' => [
                    // Parent dependencies (CommonController via CustomObjectsBaseController)
                    'doctrine',
                    'mautic.model.factory',
                    'mautic.helper.user',
                    'mautic.helper.core_parameters',
                    'event_dispatcher',
                    'translator',
                    'mautic.core.service.flashbag',
                    'request_stack',
                    'mautic.security',
                    // Controller-specific dependencies
                    'doctrine.orm.entity_manager',
                    'custom_objects.service.statistical_analyzer',
                    '%mautic.custom_objects_abtest_min_sample_size%',
                ],
                'tags' => [
                    'controller.service_arguments',
                ],
                'methodCalls' => [
                    'setContainer' => ['@service_container'],
                ],
            ],

            // Global API Token Bucket Rate Limit Service
            'mautic.custom_objects.service.api_rate_limit' => [
                'class'     => ApiRateLimitService::class,
                'arguments' => [
                    'doctrine.dbal.default_connection',
                    'mautic.helper.core_parameters',
                    'monolog.logger.mautic',
                ],
            ],
        ],
        'validators' => [
            'custom_object.allow.unique_identifier.validator' => [
                'class'     => \MauticPlugin\CustomObjectsBundle\Form\Validator\Constraints\AllowUniqueIdentifierValidator::class,
                'arguments' => [
                    'mautic.custom.model.item',
                    'translator',
                ],
                'tag' => 'validator.constraint_validator',
            ],
        ],
    ],
    'parameters' => [
        ConfigProvider::CONFIG_PARAM_ENABLED                                           => true,
        ConfigProvider::CONFIG_PARAM_ITEM_VALUE_TO_CONTACT_RELATION_LIMIT              => ConfigProvider::CONFIG_PARAM_ITEM_VALUE_TO_CONTACT_RELATION_DEFAULT_LIMIT,
        'custom_item_export_dir'                                                       => '%kernel.project_dir%/media/files/temp',
        'custom_object_merge_filter'                                                   => false,
        'custom_item_fetch_limit_per_lead'                                             => 15,
        'custom_objects_circuit_breaker_failure_threshold'                             => 5,
        'custom_objects_circuit_breaker_timeout'                                       => 30,
        'custom_objects_circuit_breaker_retry_timeout'                                 => 60,
        'custom_objects_query_max_execution_time'                                      => 30000,
        'custom_objects_query_timeout_handler'                                         => 'fail_fast',
        'custom_objects_segments_enabled'                                              => true,
        
        // Performance Optimization - Result Cache Settings (PERF-003)
        'custom_objects_cache_result_ttl'                                              => 300,
        'custom_objects_cache_entity_ttl'                                              => 3600,
        'custom_objects_cache_token_ttl'                                               => 60,
        'custom_objects_cache_segment_ttl'                                             => 300,
        
        // Import Performance Optimization Settings
        'custom_objects_import_batch_size'                                             => 100,
        'custom_objects_import_memory_limit_mb'                                        => 512,
        'custom_objects_import_memory_warning_threshold'                               => 0.8,
        'custom_objects_import_memory_check_interval'                                  => 100,
        'custom_objects_import_progress_log_interval'                                  => 1000,
        'custom_objects_import_slow_batch_threshold_seconds'                           => 5.0,
        'custom_objects_import_circuit_breaker_enabled'                                => true,
        'custom_objects_import_circuit_breaker_threshold'                              => 10,
        'custom_objects_import_circuit_breaker_timeout'                                => 60,
        'custom_objects_import_circuit_breaker_retry'                                  => 300,
        'custom_objects_import_bulk_insert_batch_size'                                 => 50,
        'custom_objects_import_adaptive_batch_sizing_enabled'                          => true,
        
        // Query Performance Logging (FINDING-015 Fix)
        'custom_objects_query_slow_threshold_ms'                                       => 1000,
        'custom_objects_query_performance_logging_enabled'                             => false,

        // Audit Logging
        'custom_objects_audit_logging_enabled'                                         => true,

        // External Content Limits (env: MAUTIC_CUSTOM_OBJECTS_EXTERNAL_CONTENT_MAX_TOKENS)
        'custom_objects_external_content_max_tokens'                                   => (int) ($_ENV['MAUTIC_CUSTOM_OBJECTS_EXTERNAL_CONTENT_MAX_TOKENS'] ?? 5),
        'custom_objects_external_content_default_cache_ttl'                            => (int) ($_ENV['MAUTIC_CUSTOM_OBJECTS_EXTERNAL_CONTENT_CACHE_TTL'] ?? 3600),

        // Connected Content Limits (env: MAUTIC_CUSTOM_OBJECTS_CONNECTED_CONTENT_MAX_TOKENS)
        'custom_objects_connected_content_max_tokens'                                  => (int) ($_ENV['MAUTIC_CUSTOM_OBJECTS_CONNECTED_CONTENT_MAX_TOKENS'] ?? 3),
        'custom_objects_connected_content_max_timeout'                                 => (int) ($_ENV['MAUTIC_CUSTOM_OBJECTS_CONNECTED_CONTENT_MAX_TIMEOUT'] ?? 5),
        'custom_objects_connected_content_default_cache_ttl'                           => (int) ($_ENV['MAUTIC_CUSTOM_OBJECTS_CONNECTED_CONTENT_CACHE_TTL'] ?? 300),

        // API Rate Limiting — file-based (GrapesJS endpoints)
        'custom_objects_api_rate_limit_per_minute'                                     => (int) ($_ENV['MAUTIC_CUSTOM_OBJECTS_API_RATE_LIMIT_PER_MINUTE'] ?? 60),
        'custom_objects_api_rate_limit_per_hour'                                       => (int) ($_ENV['MAUTIC_CUSTOM_OBJECTS_API_RATE_LIMIT_PER_HOUR'] ?? 600),

        // API Rate Limiting — token bucket (global /api/ endpoints)
        'api_rate_limit_per_minute'                                                    => (int) ($_ENV['MAUTIC_API_RATE_LIMIT_PER_MINUTE'] ?? 60),
        'api_rate_limit_burst'                                                         => (int) ($_ENV['MAUTIC_API_RATE_LIMIT_BURST'] ?? 10),
        'api_rate_limit_enabled'                                                       => (bool) ($_ENV['MAUTIC_API_RATE_LIMIT_ENABLED'] ?? true),

        // GrapesJS Block Management
        'custom_objects_grapesjs_enabled_categories'                                   => '[]',
        'custom_objects_grapesjs_disabled_blocks'                                      => '[]',
        'custom_objects_grapesjs_category_mapping'                                     => '{}',

        // A/B Testing (Session 50)
        'custom_objects_abtest_min_sample_size'                                        => (int) ($_ENV['MAUTIC_CUSTOM_OBJECTS_ABTEST_MIN_SAMPLE_SIZE'] ?? 100),
        'custom_objects_abtest_confidence_threshold'                                   => (float) ($_ENV['MAUTIC_CUSTOM_OBJECTS_ABTEST_CONFIDENCE_THRESHOLD'] ?? 0.05),
    ],
];

// Disabled: API Platform serializers - Mautic 7 has partial API Platform support
// The IriConverter interface exists but the api_platform.iri_converter service does not.
// Re-enable when Mautic provides full API Platform 3.x support with all required services.
/*
if (interface_exists('ApiPlatform\\Api\\IriConverterInterface') ||
    interface_exists('ApiPlatform\\Core\\Api\\IriConverterInterface')) {
    $coParams['services']['other']['api_platform.custom_object.serializer.api_normalizer_jsonld'] = [
        'class'            => \MauticPlugin\CustomObjectsBundle\Serializer\ApiNormalizer::class,
        'decoratedService' => ['api_platform.jsonld.normalizer.item', 'api_platform.jsonld.normalizer.item.inner'],
        'arguments'        => [
            'api_platform.jsonld.normalizer.item.inner',
            'custom_field.type.provider',
            'mautic.custom.model.item',
            'api_platform.iri_converter',
            'doctrine.orm.entity_manager',
        ],
    ];
    $coParams['services']['other']['api_platform.custom_object.serializer.api_normalizer_json'] = [
        'class'            => \MauticPlugin\CustomObjectsBundle\Serializer\ApiNormalizer::class,
        'decoratedService' => ['api_platform.serializer.normalizer.item', 'api_platform.serializer.normalizer.item.inner'],
        'arguments'        => [
            'api_platform.serializer.normalizer.item.inner',
            'custom_field.type.provider',
            'mautic.custom.model.item',
            'api_platform.iri_converter',
            'doctrine.orm.entity_manager',
        ],
    ];
}
*/

return $coParams;
