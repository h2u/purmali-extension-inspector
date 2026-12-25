<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector;

use Closure;
use Purmali\ExtensionInspector\Code\RuleContext as C;

/**
 * What each registration method of the Purmali SDK adds, copied from the CMS (PackageRegistrar, its Stages* traits
 * and the builders they return). The CMS tests that every public method of these classes is listed here, so a new
 * registration method cannot ship without a rule.
 */
final class Vocabulary
{
    /** Receiver short name => CMS class. */
    public const RECEIVERS = [
        'PackageRegistrar' => 'Purmali\\SDK\\Registration\\PackageRegistrar',
        'PackagePointContributions' => 'Purmali\\SDK\\Points\\PackagePointContributions',
        'PackageStorageProviders' => 'Purmali\\Storage\\PackageStorageProviders',
        'PackageEmailProviders' => 'Purmali\\Mail\\Delivery\\PackageEmailProviders',
        'PackageAiActions' => 'Purmali\\Ai\\PackageAiActions',
        'PackageEmailMessages' => 'Purmali\\Mail\\PackageEmailMessages',
        'PackageMediaCollections' => 'Purmali\\Media\\PackageMediaCollections',
        'PackageRoutes' => 'Purmali\\Routing\\Registry\\PackageRoutes',
        'PackageServices' => 'Purmali\\SDK\\Registration\\PackageServices',
        'PackageElements' => 'Purmali\\Elements\\PackageElements',
        'PackageMarkdown' => 'Purmali\\SDK\\Registration\\PackageMarkdown',
        'StagedScheduledActions' => 'Purmali\\SDK\\Registration\\StagedScheduledActions',
        'PackageOperations' => 'Purmali\\Pylon\\PackageOperations',
        'PackageApi' => 'Purmali\\Rest\\PackageApi',
        'PackagePylon' => 'Purmali\\Pylon\\PackagePylon',
        'PackageCacheParts' => 'Purmali\\Caching\\PackageCacheParts',
        'PackageSessionScopes' => 'Purmali\\Sessions\\PackageSessionScopes',
        'PackageLogChannels' => 'Purmali\\Logging\\PackageLogChannels',
        'PylonSchedule' => 'Purmali\\Pylon\\PylonSchedule',
        'PackageHealthChecks' => 'Purmali\\Health\\PackageHealthChecks',
        'PackagePiiDetectors' => 'Purmali\\Ai\\Privacy\\PackagePiiDetectors',
        'PackageAiKnowledge' => 'Purmali\\Ai\\Knowledge\\PackageAiKnowledge',
        'PackageContentSecurity' => 'Purmali\\Security\\PackageContentSecurity',
        'PackageSeo' => 'Purmali\\Seo\\PackageSeo',
        'PackagePdfDrivers' => 'Purmali\\Pdf\\PackagePdfDrivers',
        'PackageUserData' => 'Purmali\\Users\\Data\\PackageUserData',
        'PackageConsent' => 'Purmali\\Consent\\PackageConsent',
    ];

    /** Methods that add nothing; `Receiver::*` covers every method of a receiver. */
    public const INERT = [
        'PackageRegistrar::package', 'PackageRegistrar::root', 'PackageRegistrar::providerSecrets',
        'PackageRoutes::prefix', 'PackageElements::prefix', 'PackageHealthChecks::prefix', 'PackagePiiDetectors::prefix', 'PackageAiKnowledge::prefix',
        'PackageSeo::id', 'PylonSchedule::*',
    ];

    /** Backing values of CMS enums that appear in ids and facts: class => case => value. */
    public const ENUMS = [
        'Purmali\\Contracts\\ElementType' => [
            'Templates' => 'templates', 'Chunks' => 'chunks', 'Snippets' => 'snippets', 'EmailTemplates' => 'email_templates',
            'EmailMessages' => 'email_messages', 'Handlers' => 'handlers', 'ScheduledActions' => 'scheduled_actions',
        ],
        'Purmali\\Contracts\\EnvironmentVariableKind' => ['Plain' => 'plain', 'Secret' => 'encrypted'],
        'Purmali\\Security\\ContentSecurityDirective' => [
            'Script' => 'script-src', 'Style' => 'style-src', 'Image' => 'img-src', 'Font' => 'font-src',
            'Connect' => 'connect-src', 'Frame' => 'frame-src', 'FormAction' => 'form-action',
        ],
    ];

    /** @var array<string, array{params: list<string>, kind: ?string, id: ?Closure, facts: ?Closure, returns: ?string}>|null */
    private static ?array $rules = null;

    /**
     * @return array{params: list<string>, kind: ?string, id: ?Closure, facts: ?Closure, returns: ?string}|null
     *                                                                                                          `params`: parameter names in order, a variadic one prefixed with `...`; `id`: C => string|list<string>|null;
     *                                                                                                          `facts`: C => array (a null fact is unknown); `returns`: receiver short name, `self`, or null
     */
    public static function rule(string $receiver, string $method): ?array
    {
        return self::rules()[$receiver.'::'.$method] ?? null;
    }

    /** @return list<string> every `Receiver::method` with a rule or listed as inert */
    public static function methods(): array
    {
        return array_values(array_unique([...array_keys(self::rules()), ...self::INERT]));
    }

    /** @return array<string, array{params: list<string>, kind: ?string, id: ?Closure, facts: ?Closure, returns: ?string}> */
    private static function rules(): array
    {
        if (self::$rules !== null) {
            return self::$rules;
        }
        $label = fn (string $param) => fn (C $c) => ['label' => $c->string($param)];
        $access = fn (C $c) => ['label' => $c->string('label'), 'permission' => $c->string('permission')];
        $same = fn (string $param) => fn (C $c) => $c->string($param);
        $packaged = fn (string $param, string $separator) => fn (C $c) => ($v = $c->string($param)) === null ? null : $c->package.$separator.$v;
        $dotted = fn (string $param) => fn (C $c) => ($v = $c->string($param)) === null ? null : $c->dotted().':'.$v;
        $owned = fn (string $param) => fn (C $c) => ($owner = $c->constructed($param, 0, 'owner')) === null || ($name = $c->constructed($param, 1, 'name')) === null ? null : $owner.'/'.$name;
        $builder = fn (string $returns) => self::make([], returns: $returns);

        $rules = [
            'PackageRegistrar::uninstall' => self::make(['callback']),
            // One entry per step, read from the `steps` argument by SetupSteps.
            'PackageRegistrar::setup' => self::make(['steps']),
            'PackageRegistrar::fieldType' => self::make(['type', 'editor'], 'field_type', fn (C $c) => $c->method('type', 'key')),
            'PackageRegistrar::attributeEntity' => self::make(['entity'], 'attribute_entity', fn (C $c) => $c->constructed('entity', 0, 'key')),
            'PackageRegistrar::attribute' => self::make(['entity', 'definition'], 'attribute', fn (C $c) => ($e = $c->string('entity')) === null || ! is_array($d = $c->value('definition')) || ! is_string($k = $d['key'] ?? null) ? null : $e."\n".$k),
            'PackageRegistrar::attributeEntityFamily' => self::make(['name', 'ability', 'entities'], 'attribute_entity', fn (C $c) => ($n = $c->string('name')) === null ? null : $c->package.':'.$n.'.*'),
            'PackageRegistrar::userGroupSource' => self::make(['name', 'class'], 'user_group_source', $dotted('name')),
            'PackageRegistrar::textEntity' => self::make(['name', 'audience'], 'text_entity', fn (C $c) => ($n = $c->string('name')) === null || preg_match('#^([a-z][a-z0-9]*)/#', $c->package, $m) !== 1 ? null : $m[1].'_'.$n),
            'PackageRegistrar::form' => self::make(['schema'], 'form', fn (C $c) => ($n = $c->constructed('schema', 0, 'name')) === null ? null : $c->package.'/'.$n, fn (C $c) => ['label' => $c->constructed('schema', 1, 'titleKey')]),
            'PackageRegistrar::formAction' => self::make(['action'], 'form_action', fn (C $c) => $c->method('action', 'key'), fn (C $c) => ['label' => $c->method('action', 'labelKey')]),
            'PackageRegistrar::formProtection' => self::make(['protection'], 'form_protection', fn (C $c) => $c->method('protection', 'key'), fn (C $c) => ['label' => $c->method('protection', 'labelKey')]),
            'PackageRegistrar::formBlocklist' => self::make(['domains', 'words'], 'form_blocklist', fn (C $c) => $c->package),
            'PackageRegistrar::notificationChannel' => self::make(['channel'], 'notification_channel', fn (C $c) => $c->method('channel', 'key'), fn (C $c) => ['label' => $c->method('channel', 'labelKey')]),
            'PackageRegistrar::notificationEvent' => self::make(['event'], 'notification_event', fn (C $c) => $c->constructed('event', 0, 'key'), fn (C $c) => ['label' => $c->constructed('event', 1, 'labelKey')]),
            'PackageRegistrar::notificationRule' => self::make(['preset'], 'notification_rule', fn (C $c) => $c->constructed('preset', 0, 'key'), fn (C $c) => ['label' => $c->constructed('preset', 1, 'nameKey')]),
            'PackageRegistrar::webhookEvent' => self::make(['event'], 'webhook_event', fn (C $c) => $c->constructedMethod('event', 0, 'event', 'eventName')),
            'PackageRegistrar::webhookFields' => self::make(['fields'], 'webhook_fields', fn (C $c) => ($event = $c->constructed('fields', 0, 'event')) === null ? null : $event.'@'.$c->dotted()),
            'PackageRegistrar::savedReply' => self::make(['name', 'definition'], 'saved_reply', fn (C $c) => ($n = $c->string('name')) === null ? null : str_replace('/', '.', $c->package).':'.$n),
            'PackageRegistrar::placeholderSource' => self::make(['source'], 'placeholder_source', fn (C $c) => $c->method('source', 'key'), fn (C $c) => ['label' => $c->method('source', 'labelKey')]),
            'PackageRegistrar::submissionExporter' => self::make(['exporter'], 'submission_exporter', fn (C $c) => $c->method('exporter', 'key'), fn (C $c) => ['label' => $c->method('exporter', 'labelKey')]),
            'PackageRegistrar::environmentVariable' => self::make(['name', 'label', 'kind'], 'environment_variable',
                fn (C $c) => ($n = $c->string('name')) === null ? null : strtoupper(str_replace(['/', '-'], ['.', '_'], $c->package)).'.'.$n,
                fn (C $c) => ['label' => $c->string('label'), 'kind' => $c->enum('kind', 'encrypted')]),
            'PackageRegistrar::point' => self::make(['key'], returns: 'PackagePointContributions'),
            'PackagePointContributions::add' => self::make(['name', 'label', 'implementation'], 'point_contribution', null, $label('label'), 'self'),
            'PackageRegistrar::storageProviders' => $builder('PackageStorageProviders'),
            'PackageStorageProviders::register' => self::make(['provider'], 'storage_provider', $owned('provider'), fn (C $c) => ['label' => $c->constructed('provider', 2, 'label')]),
            'PackageRegistrar::emailProviders' => $builder('PackageEmailProviders'),
            'PackageEmailProviders::register' => self::make(['provider'], 'email_provider', $owned('provider'), fn (C $c) => ['label' => $c->constructed('provider', 2, 'label')]),
            'PackageRegistrar::pdfDrivers' => $builder('PackagePdfDrivers'),
            'PackagePdfDrivers::register' => self::make(['driver'], 'pdf_driver', fn (C $c) => $c->method('driver', 'key'), fn (C $c) => ['label' => $c->method('driver', 'label')]),
            'PackagePdfDrivers::font' => self::make(['family', 'directory'], 'pdf_font', $same('family')),
            'PackageRegistrar::aiActions' => $builder('PackageAiActions'),
            'PackageAiActions::register' => self::make(['action'], 'ai_action', $owned('action')),
            'PackageRegistrar::emails' => $builder('PackageEmailMessages'),
            'PackageEmailMessages::message' => self::make(['id', 'declaration'], 'email_message', $same('id')),
            'PackageEmailMessages::layout' => self::make(['id', 'declaration'], 'email_layout', $same('id')),
            'PackageEmailMessages::contract' => self::make(['id', 'declaration'], 'email_contract', $same('id')),
            'PackageRegistrar::mediaCollections' => $builder('PackageMediaCollections'),
            'PackageMediaCollections::collection' => self::make(['name', 'label', 'disk', 'mimes', 'maxBytes', 'showInFiles', 'usage'], 'media_collection', $packaged('name', ':')),
            'PackageRegistrar::fileUsage' => self::make(['count'], 'file_usage', fn (C $c) => $c->package),
            'PackageRegistrar::routes' => $builder('PackageRoutes'),
            'PackageRoutes::route' => self::make(['name', 'paths', 'handler', 'label', 'methods', 'constraints', 'available', 'private', 'honeypot'], 'route', $dotted('name'), $label('label')),
            'PackageRegistrar::services' => $builder('PackageServices'),
            'PackageServices::bind' => self::make(['abstract', 'concrete'], 'service', $same('abstract')),
            'PackageServices::singleton' => self::make(['abstract', 'concrete'], 'service', $same('abstract')),
            'PackageRegistrar::elements' => $builder('PackageElements'),
            'PackageElements::template' => self::make(['name', 'declaration'], 'template', $same('name')),
            'PackageElements::chunk' => self::make(['name', 'declaration'], 'chunk', $same('name')),
            'PackageElements::snippet' => self::make(['name', 'declaration'], 'snippet', $same('name')),
            'PackageElements::handler' => self::make(['name', 'declaration'], 'handler', $same('name')),
            'PackageElements::phpClass' => self::make(['class'], 'php_class', $same('class')),
            'PackageElements::event' => self::make(['class'], 'event', $same('class')),
            'PackageElements::resourceType' => self::make(['type'], 'resource_type', fn (C $c) => $c->method('type', 'key')),
            'PackageElements::signInMethod' => self::make(['method', '...sides'], 'sign_in_method', fn (C $c) => $c->method('method', 'key')),
            'PackageElements::socialProvider' => self::make(['provider', '...sides'], 'social_provider', fn (C $c) => $c->method('provider', 'key')),
            'PackageElements::secondFactor' => self::make(['factor', '...sides'], 'second_factor', fn (C $c) => $c->method('factor', 'key')),
            'PackageRegistrar::markdown' => $builder('PackageMarkdown'),
            'PackageMarkdown::exposeElement' => self::make(['type', 'name', 'inputs'], 'markdown_exposure', fn (C $c) => ($t = $c->string('type')) === null || ($n = $c->string('name')) === null ? null : $t.':'.$n),
            'PackageMarkdown::register' => self::make(['name', 'kind', 'label', 'inputs', 'renderer', 'authoringDefinition'], 'markdown_directive', $same('name')),
            'PackageRegistrar::schedule' => $builder('StagedScheduledActions'),
            'StagedScheduledActions::register' => self::make(['id', 'label', 'handle', 'validate', 'defaultExpression', 'defaultTimezone', 'defaultParameters'], 'schedule_action', $dotted('id')),
            'PackageRegistrar::operations' => $builder('PackageOperations'),
            'PackageOperations::register' => self::make(['id', 'operation'], 'operation', $dotted('id')),
            'PackageRegistrar::cacheParts' => $builder('PackageCacheParts'),
            'PackageCacheParts::register' => self::make(['id', 'part'], 'cache_part', $dotted('id')),
            'PackageRegistrar::sessionScopes' => $builder('PackageSessionScopes'),
            'PackageSessionScopes::register' => self::make(['id', 'scope'], 'session_scope', $dotted('id')),
            'PackageRegistrar::logChannels' => $builder('PackageLogChannels'),
            'PackageLogChannels::register' => self::make(['id', 'label', 'description'], 'log_channel', $dotted('id'), $label('label')),
            'PackageRegistrar::api' => $builder('PackageApi'),
            'PackageApi::area' => self::make(['area'], 'api_area', fn (C $c) => $c->constructed('area', 0, 'key')),
            'PackageApi::operation' => self::make(['operation'], 'api_operation', fn (C $c) => $c->constructed('operation', 0, 'id')),
            'PackageRegistrar::pylon' => $builder('PackagePylon'),
            'PackagePylon::schedule' => self::make(['id', 'callback'], 'pylon_schedule', $dotted('id'), null, 'PylonSchedule'),
            'PackageRegistrar::health' => $builder('PackageHealthChecks'),
            'PackageHealthChecks::check' => self::make(['name', 'label', 'kind', 'run', 'group'], 'health_check', $dotted('name'), $label('label')),
            'PackageRegistrar::piiDetectors' => $builder('PackagePiiDetectors'),
            'PackagePiiDetectors::add' => self::make(['name', 'detector'], 'pii_detector', $dotted('name')),
            'PackageRegistrar::userData' => $builder('PackageUserData'),
            'PackageUserData::provider' => self::make(['name', 'provider'], 'user_data_provider', $dotted('name'), fn (C $c) => ['label' => $c->method('provider', 'label')]),
            'PackageRegistrar::consent' => $builder('PackageConsent'),
            'PackageConsent::purpose' => self::make(['name', 'label', 'description'], 'consent_purpose', $dotted('name'), $label('label')),
            'PackageConsent::use' => self::make(['purpose', 'use'], 'consent_use', $same('use')),
            'PackageRegistrar::aiKnowledge' => $builder('PackageAiKnowledge'),
            'PackageAiKnowledge::source' => self::make(['source'], 'ai_knowledge_source', fn (C $c) => $c->method('source', 'id')),
            'PackageRegistrar::contentSecurity' => $builder('PackageContentSecurity'),
            'PackageContentSecurity::allow' => self::make(['directive', '...sources'], 'content_security_source',
                fn (C $c) => ($d = $c->enum('directive')) === null || ($s = $c->strings('sources')) === null ? null : array_map(fn (string $source) => $c->package.'/'.$d.'/'.$source, $s), null, 'self'),
            'PackageRegistrar::seo' => $builder('PackageSeo'),
            'PackageSeo::robots' => self::make(['name', 'label', 'rules'], 'robots_rule', $packaged('name', '.'), $label('label'), 'self'),
            'PackageSeo::llmsSection' => self::make(['name', 'label', 'section'], 'llms_section', $packaged('name', '.'), $label('label'), 'self'),
            'PackageSeo::sitemap' => self::make(['name', 'label', 'urls'], 'sitemap_urls', $packaged('name', '.'), $label('label'), 'self'),
            'PackageRegistrar::page' => self::make(['id', 'label', 'entry', 'permission', 'icon', 'handler', 'group', 'under'], 'page', $packaged('id', '/'), $access),
            'PackageRegistrar::dialog' => self::make(['id', 'label', 'entry', 'permission', 'icon', 'handler'], 'page', $packaged('id', '/'), $access),
            'PackageRegistrar::dashboardSection' => self::make(['id', 'label', 'entry', 'permission', 'sizes', 'defaultSize', 'handler'], 'dashboard_section', $packaged('id', '/'), $access),
            'PackageRegistrar::panel' => self::make(['slot', 'id', 'label', 'entry', 'permission', 'handler'], 'skynet_panel', $packaged('id', '/'), $access),
            'PackageRegistrar::mount' => self::make(['name', 'label', 'handler', 'kinds', 'defaultKind', 'defaultPath'], 'mount', $packaged('name', '/'), $label('label')),
            'PackageRegistrar::editorModule' => self::make(['entry'], 'editor_module', fn (C $c) => $c->package),
        ];
        // A point contribution's id and facts need the point's key, which the walker passes on as `point`.
        $rules['PackagePointContributions::add']['id'] = fn (C $c) => ($p = $c->string('point')) === null || ($n = $c->string('name')) === null ? null : $p.'#'.$c->dotted().'.'.$n;
        $rules['PackagePointContributions::add']['facts'] = fn (C $c) => ['label' => $c->string('label'), 'point' => $c->string('point')];

        return self::$rules = $rules;
    }

    /**
     * @param  list<string>  $params
     * @return array{params: list<string>, kind: ?string, id: ?Closure, facts: ?Closure, returns: ?string}
     */
    private static function make(array $params, ?string $kind = null, ?Closure $id = null, ?Closure $facts = null, ?string $returns = null): array
    {
        return ['params' => $params, 'kind' => $kind, 'id' => $id, 'facts' => $facts, 'returns' => $returns];
    }
}
