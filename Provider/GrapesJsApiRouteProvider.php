<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Provider;

/**
 * Route constants for GrapesJS API endpoints.
 * These endpoints serve the GrapesJS companion plugin for Custom Objects integration.
 */
class GrapesJsApiRouteProvider
{
    public const ROUTE_OBJECTS_LIST = 'custom_objects_grapesjs_api_objects_list';
    public const ROUTE_FIELDS_LIST = 'custom_objects_grapesjs_api_fields_list';
    public const ROUTE_TOKEN_PREVIEW = 'custom_objects_grapesjs_api_token_preview';
    public const ROUTE_TOKEN_VALIDATE = 'custom_objects_grapesjs_api_token_validate';
    public const ROUTE_ITEM_COUNT = 'custom_objects_grapesjs_api_item_count';
    public const ROUTE_CONTACT_SEARCH = 'custom_objects_grapesjs_api_contact_search';
    public const ROUTE_EXTERNAL_CONTENT_PREVIEW = 'custom_objects_grapesjs_api_external_content_preview';
    public const ROUTE_DATA_FEEDS_LIST = 'custom_objects_grapesjs_api_data_feeds_list';
    public const ROUTE_DATA_FEEDS_FIELDS = 'custom_objects_grapesjs_api_data_feeds_fields';
    public const ROUTE_DATA_FEEDS_PREVIEW = 'custom_objects_grapesjs_api_data_feeds_preview';

    // Health check
    public const ROUTE_HEALTH_CHECK = 'custom_objects_grapesjs_api_health_check';

    // Subscriber preview
    public const ROUTE_SUBSCRIBER_PREVIEW = 'custom_objects_grapesjs_api_subscriber_preview';
    public const ROUTE_VALIDATE_EMAIL = 'custom_objects_grapesjs_api_validate_email';

    // GDPR
    public const ROUTE_GDPR_EXPORT = 'custom_objects_grapesjs_api_gdpr_export';
    public const ROUTE_GDPR_ERASE = 'custom_objects_grapesjs_api_gdpr_erase';
    public const ROUTE_GDPR_INVENTORY = 'custom_objects_grapesjs_api_gdpr_inventory';

    // AI Assistant
    public const ROUTE_AI_SUGGESTIONS = 'custom_objects_grapesjs_api_ai_suggestions';
    public const ROUTE_AI_VALIDATE = 'custom_objects_grapesjs_api_ai_validate';
    public const ROUTE_AI_ANALYZE = 'custom_objects_grapesjs_api_ai_analyze';
    public const ROUTE_AI_SUBJECTS = 'custom_objects_grapesjs_api_ai_subjects';

    // BI Connector
    public const ROUTE_BI_METRICS = 'custom_objects_grapesjs_api_bi_metrics';
    public const ROUTE_BI_EXPORT = 'custom_objects_grapesjs_api_bi_export';
    public const ROUTE_BI_ANALYTICS = 'custom_objects_grapesjs_api_bi_analytics';

    // Module Preview
    public const ROUTE_MODULE_PREVIEW = 'custom_objects_grapesjs_api_module_preview';
}
