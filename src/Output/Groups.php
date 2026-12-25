<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Output;

/** The group each contribution kind is listed under; a copy of the CMS ContributionCatalog::group(). */
final class Groups
{
    private const GROUPS = [
        'settings' => 'settings', 'environment_variable' => 'settings', 'setup' => 'settings',
        'permission' => 'access', 'sign_in_method' => 'access', 'social_provider' => 'access', 'second_factor' => 'access',
        'navigation_group' => 'skynet', 'page' => 'skynet', 'settings_page' => 'skynet', 'dashboard_section' => 'skynet', 'editor_module' => 'skynet', 'skynet_panel' => 'skynet',
        'route' => 'website', 'mount' => 'website', 'content_security_source' => 'website', 'robots_rule' => 'website', 'llms_section' => 'website', 'sitemap_urls' => 'website', 'consent_purpose' => 'website', 'consent_use' => 'website',
        'template' => 'elements', 'chunk' => 'elements', 'snippet' => 'elements', 'handler' => 'elements', 'event' => 'elements', 'php_class' => 'elements',
        'markdown_directive' => 'elements', 'markdown_exposure' => 'elements',
        'field_type' => 'data', 'attribute_entity' => 'data', 'attribute' => 'data', 'form' => 'data', 'resource_type' => 'data',
        'media_collection' => 'data', 'file_usage' => 'data', 'text_entity' => 'data', 'form_action' => 'data', 'form_protection' => 'data', 'form_blocklist' => 'data', 'submission_exporter' => 'data', 'notification_event' => 'data', 'notification_rule' => 'data', 'webhook_event' => 'data', 'webhook_fields' => 'data', 'saved_reply' => 'data', 'user_data_provider' => 'data', 'user_group_source' => 'data',
        'storage_provider' => 'providers', 'email_provider' => 'providers', 'ai_provider' => 'providers', 'ai_action' => 'providers',
        'ai_knowledge_source' => 'providers', 'pii_detector' => 'providers', 'point_contribution' => 'providers', 'notification_channel' => 'providers', 'placeholder_source' => 'providers', 'pdf_driver' => 'providers', 'pdf_font' => 'providers',
        'email_message' => 'email', 'email_layout' => 'email', 'email_contract' => 'email',
        'disk' => 'storage',
        'schedule_action' => 'automation', 'pylon_schedule' => 'automation', 'operation' => 'automation', 'health_check' => 'automation', 'cache_part' => 'automation', 'session_scope' => 'automation', 'log_channel' => 'automation',
        'api_area' => 'api', 'api_operation' => 'api',
        'translation' => 'technical', 'service' => 'technical', 'extension_point' => 'technical',
        'table' => 'data',
    ];

    public static function of(string $kind): string
    {
        return self::GROUPS[$kind] ?? 'data';
    }
}
