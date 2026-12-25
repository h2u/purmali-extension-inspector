<?php

namespace Acme\Kit;

use Purmali\Attributes\AttributeEntity;
use Purmali\Contracts\ElementType;
use Purmali\Contracts\EnvironmentVariableKind;
use Purmali\Herald\HeraldEvent;
use Purmali\Herald\Rules\HeraldRulePreset;
use Purmali\Mail\Delivery\EmailProvider;
use Purmali\Rest\ApiAbilityArea;
use Purmali\Rest\ApiOperation;
use Purmali\SDK\Forms\FormSchema;
use Purmali\SDK\Registration\PackageRegistrar;
use Purmali\Security\ContentSecurityDirective;
use Purmali\Storage\StorageProvider;
use Purmali\Ai\AiAction;
use Purmali\Webhooks\WebhookFieldType;
use Purmali\Webhooks\WebhookEvent;
use Purmali\Webhooks\WebhookEventFields;

final class KitExtension
{
    public function register(PackageRegistrar $package): void
    {
        $package->attributeEntity(new AttributeEntity('acme.records', 'acme/kit::records', 'manage', null));
        $package->attribute('page', ['key' => 'tone']);
        $package->textEntity('notes', null);
        $package->form(new FormSchema('contact', 'acme/kit::contact', []));
        $package->formAction(new Things);
        $package->formProtection(new Things);
        $package->formBlocklist(['spam.example'], ['casino']);
        $package->submissionExporter(new Things);
        $package->notificationChannel(new Things);
        $package->notificationEvent(new HeraldEvent('acme.kit:order', 'acme/kit::order'));
        $package->notificationRule(new HeraldRulePreset('acme.kit:alert', 'acme/kit::alert', 'acme.kit:order'));
        $package->webhookEvent(new WebhookEvent(OnOrderPaid::class, ['id' => WebhookFieldType::String], static fn (OnOrderPaid $event): array => ['id' => '1'], ['id' => '1']));
        $package->webhookFields(new WebhookEventFields('OnPagePublish', ['count' => WebhookFieldType::Integer], static fn (): array => ['count' => 1], ['count' => 1]));
        $package->placeholderSource(new Things);
        $package->savedReply('thanks', ['title' => ['en' => 'Thanks'], 'body' => ['en' => 'Thanks, {name}.']]);
        $package->environmentVariable('API_KEY', 'acme/kit::env.key', EnvironmentVariableKind::Plain);
        $package->environmentVariable('TOKEN', 'acme/kit::env.token');
        $package->point('acme/core:cards')->add('weather', 'acme/kit::cards.weather', null)->add('news', 'acme/kit::cards.news', null);
        $package->storageProviders()->register(new StorageProvider('acme/kit', 'bucket', 'acme/kit::bucket', [], null));
        $package->pdfDrivers()->register(new Things);
        $package->pdfDrivers()->font('Kit Sans', $package->root().'/fonts');
        $package->providerSecrets();
        $package->emailProviders()->register(new EmailProvider('acme/kit', 'mailer', 'acme/kit::mailer', [], null, null));
        $package->aiActions()->register(new AiAction('acme/kit', 'summarize', 'page', [], 'manage', null, null));
        $package->emails()->message('acme.kit.welcome', []);
        $package->emails()->layout('acme.kit.frame', []);
        $package->emails()->contract('acme.kit.signup', []);
        $package->mediaCollections()->collection('photos', 'acme/kit::photos', 'uploads', ['image/png']);
        $package->fileUsage(null);
        $package->routes()->route('feed', ['en' => 'feed'], null, 'acme/kit::feed');
        $package->services()->bind('Acme\\Kit\\Contract', 'Acme\\Kit\\Impl');
        $package->services()->singleton('Acme\\Kit\\Clock', 'Acme\\Kit\\Impl');
        $elements = $package->elements();
        $elements->template('acme.kit.page', []);
        $elements->chunk('acme.kit.card', []);
        $elements->snippet('acme.kit.badge', []);
        $elements->handler('acme.kit.publish', []);
        $elements->phpClass('Acme\\Kit\\Helper');
        $elements->event('Acme\\Kit\\Saved');
        $elements->resourceType(new Things);
        $elements->signInMethod(new Things);
        $elements->socialProvider(new Things);
        $elements->secondFactor(new Things);
        $package->markdown()->exposeElement(ElementType::Chunks->value, 'acme.kit.card');
        $package->markdown()->register('callout', 'block', 'acme/kit::callout', [], null);
        $package->schedule()->register('cleanup', 'acme/kit::cleanup', null);
        $package->operations()->register('rebuild', 'Acme\\Kit\\Rebuild');
        $package->logChannels()->register('jobs', 'acme/kit::log.jobs');
        $package->api()->area(new ApiAbilityArea('acme.kit', 'acme/kit::api', 'desc'));
        $package->api()->operation(new ApiOperation('acme.kit.list', null, '/items', 'acme.kit', 'manage', 'Acme\\Kit\\List', []));
        $package->pylon()->schedule('sync', null)->everyFiveMinutes();
        $package->health()->check('queue', 'acme/kit::health.queue', null, null);
        $package->piiDetectors()->add('iban', null);
        $package->userData()->provider('orders', Things::class);
        $package->userGroupSource('members', Things::class);
        $package->attributeEntityFamily('types', 'manage', null);
        $package->consent()->purpose('stats', 'acme/kit::stats', 'acme/kit::stats_about');
        $package->consent()->use('acme.kit:stats', Things::class);
        $package->aiKnowledge()->source(new Things);
        $package->contentSecurity()->allow(ContentSecurityDirective::Script, 'https://cdn.example', 'https://js.example');
        $package->seo()->robots('private', 'acme/kit::robots', [])->llmsSection('about', 'acme/kit::llms', null)
            ->sitemap('products', 'acme/kit::sitemap', []);
        $package->page('Dashboard', 'acme/kit::page.dashboard', 'dashboard', 'acme.kit.view');
        $package->page('Reports', 'acme/kit::page.reports', 'reports', 'acme.kit.view');
        $package->dashboardSection('Stats', 'acme/kit::stats', 'stats', 'acme.kit.view', [], null);
        $package->panel('sidebar', 'Info', 'acme/kit::info', 'info', 'acme.kit.view');
        $package->mount('portal', 'acme/kit::portal', null);
        $package->editorModule('editor');
        $package->uninstall(null);
        $package->package();
    }
}
