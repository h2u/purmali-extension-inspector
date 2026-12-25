<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Tests;

use PHPUnit\Framework\TestCase;
use Purmali\ExtensionInspector\Inspector;
use Purmali\ExtensionInspector\Tests\Support\Zips;

final class RegistrarWalkerTest extends TestCase
{
    private const FIXTURES = __DIR__.'/fixtures/';

    public function test_every_vocabulary_method_produces_its_entry(): void
    {
        $manifest = (new Inspector)->directory(self::FIXTURES.'registrar')->manifest();
        $label = fn (string $key) => ['label' => 'acme/kit::'.$key];
        $expected = [
            ['attribute', "page\nmood", []], ['attribute', "page\ntone", []],
            ['attribute_entity', 'acme.records', []],
            ['attribute_entity', 'acme/kit:types.*', []], ['user_group_source', 'acme.kit:members', []],
            ['text_entity', 'acme_notes', []],
            ['form', 'acme/kit/contact', $label('contact')],
            ['form_action', 'acme.thing', $label('thing')],
            ['form_protection', 'acme.thing', $label('thing')],
            ['form_blocklist', 'acme/kit', []],
            ['submission_exporter', 'acme.thing', $label('thing')],
            ['notification_channel', 'acme.thing', $label('thing')],
            ['notification_event', 'acme.kit:order', $label('order')],
            ['notification_rule', 'acme.kit:alert', $label('alert')],
            ['webhook_event', 'acme.kit:OnOrderPaid', []], ['webhook_fields', 'OnPagePublish@acme.kit', []],
            ['placeholder_source', 'acme.thing', $label('thing')],
            ['saved_reply', 'acme.kit:thanks', []],
            ['environment_variable', 'ACME.KIT.API_KEY', ['kind' => 'plain', 'label' => 'acme/kit::env.key']],
            ['environment_variable', 'ACME.KIT.TOKEN', ['kind' => 'encrypted', 'label' => 'acme/kit::env.token']],
            ['point_contribution', 'acme/core:cards#acme.kit.news', ['label' => 'acme/kit::cards.news', 'point' => 'acme/core:cards']],
            ['point_contribution', 'acme/core:cards#acme.kit.weather', ['label' => 'acme/kit::cards.weather', 'point' => 'acme/core:cards']],
            ['storage_provider', 'acme/kit/bucket', $label('bucket')],
            ['pdf_driver', 'acme.thing', $label('orders')], ['pdf_font', 'Kit Sans', []],
            ['email_provider', 'acme/kit/mailer', $label('mailer')],
            ['ai_action', 'acme/kit/summarize', []],
            ['email_message', 'acme.kit.welcome', []], ['email_layout', 'acme.kit.frame', []], ['email_contract', 'acme.kit.signup', []],
            ['media_collection', 'acme/kit:photos', []],
            ['file_usage', 'acme/kit', []],
            ['route', 'acme.kit:feed', $label('feed')],
            ['service', 'Acme\\Kit\\Clock', []], ['service', 'Acme\\Kit\\Contract', []],
            ['template', 'acme.kit.page', []], ['chunk', 'acme.kit.card', []], ['snippet', 'acme.kit.badge', []], ['handler', 'acme.kit.publish', []],
            ['php_class', 'Acme\\Kit\\Helper', []], ['event', 'Acme\\Kit\\Saved', []],
            ['resource_type', 'acme.thing', []], ['sign_in_method', 'acme.thing', []], ['social_provider', 'acme.thing', []], ['second_factor', 'acme.thing', []],
            ['markdown_exposure', 'chunks:acme.kit.card', []], ['markdown_directive', 'callout', []],
            ['schedule_action', 'acme.kit:cleanup', []],
            ['operation', 'acme.kit:rebuild', []],
            ['log_channel', 'acme.kit:jobs', $label('log.jobs')],
            ['api_area', 'acme.kit', []], ['api_operation', 'acme.kit.list', []],
            ['pylon_schedule', 'acme.kit:sync', []],
            ['health_check', 'acme.kit:queue', $label('health.queue')],
            ['pii_detector', 'acme.kit:iban', []],
            ['user_data_provider', 'acme.kit:orders', $label('orders')],
            ['consent_purpose', 'acme.kit:stats', $label('stats')], ['consent_use', 'Acme\\Kit\\Things', []],
            ['ai_knowledge_source', 'acme.kit:docs', []],
            ['content_security_source', 'acme/kit/script-src/https://cdn.example', []],
            ['content_security_source', 'acme/kit/script-src/https://js.example', []],
            ['robots_rule', 'acme/kit.private', $label('robots')], ['llms_section', 'acme/kit.about', $label('llms')],
            ['sitemap_urls', 'acme/kit.products', $label('sitemap')],
            ['page', 'acme/kit/Dashboard', ['label' => 'acme/kit::page.dashboard', 'permission' => 'acme.kit.view']],
            ['page', 'acme/kit/Reports', ['label' => 'acme/kit::page.reports', 'permission' => 'acme.kit.view']],
            ['navigation_group', 'acme/kit/Menu', ['label' => 'acme/kit::name']],
            ['settings_page', 'acme/kit', []],
            ['dashboard_section', 'acme/kit/Stats', ['label' => 'acme/kit::stats', 'permission' => 'acme.kit.view']],
            ['skynet_panel', 'acme/kit/Info', ['label' => 'acme/kit::info', 'permission' => 'acme.kit.view']],
            ['mount', 'acme/kit/portal', $label('portal')],
            ['editor_module', 'acme/kit', []],
            ['field_type', 'acme.color', []],
            ['ai_provider', 'acme/kit/brain', ['label' => 'acme/kit::ai.brain']],
            ['settings', 'acme/kit', ['count' => 0]],
        ];
        usort($expected, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        self::assertSame($expected, array_map(fn (array $e) => [$e['kind'], $e['id'], $e['facts']], $manifest['contributions']));
        self::assertTrue($manifest['removes']['uninstall_callback']);
        self::assertSame([], $manifest['notes']);
    }

    public function test_setup_adds_one_entry_per_inline_and_class_step(): void
    {
        $manifest = $this->inspect([
            'register' => "\$package->setup([\n Step::make('storage')->required()->title('x::storage')->description('x::help')->fields(['disk']),\n PaymentStep::class,\n Step::make('region')->recommended()->required()->fields(['region', 'zone']),\n StoragePathStep::class,\n]);",
            'classes' => [
                'PaymentStep' => "use Purmali\\SDK\\Setup\\SetupStep;\nuse Purmali\\SDK\\Setup\\StepBuilder;\nfinal class PaymentStep implements SetupStep\n{\n public function define(StepBuilder \$step): void\n {\n \$step->recommended()->title('x::payment');\n \$step->fields(['token', 'currency']);\n }\n public function check(array \$values): array\n {\n return [];\n }\n}",
                'StoragePathStep' => "use Purmali\\SDK\\Setup\\SetupStep;\nuse Purmali\\SDK\\Setup\\StepBuilder;\nfinal class StoragePathStep implements SetupStep\n{\n public function define(StepBuilder \$step): void\n {\n \$step->required()->fields(['path']);\n }\n public function check(array \$values): array\n {\n return [];\n }\n}",
            ],
            'methods' => '',
        ], steps: true);

        $setup = array_values(array_filter($manifest['contributions'], fn (array $e) => $e['kind'] === 'setup'));

        self::assertSame([
            ['acme/x/payment', ['fields' => 'token,currency', 'label' => 'x::payment', 'required' => false]],
            ['acme/x/region', ['fields' => 'region,zone', 'required' => true]],
            ['acme/x/storage', ['fields' => 'disk', 'label' => 'x::storage', 'required' => true]],
            ['acme/x/storage_path', ['fields' => 'path', 'required' => true]],
        ], array_map(fn (array $e) => [$e['id'], $e['facts']], $setup));
        self::assertSame('settings', $setup[0]['group']);
        self::assertSame([], $manifest['notes']);
    }

    public function test_setup_that_cannot_be_read_is_partial(): void
    {
        $manifest = $this->inspect(['register' => '$package->setup($this->steps());', 'methods' => 'private function steps(): array { return []; }'], steps: true);

        self::assertSame([], array_filter($manifest['contributions'], fn (array $e) => $e['kind'] === 'setup'));
        self::assertSame(['inspection_partial'], $manifest['notes']);
    }

    public function test_first_page_adds_menu_group_and_settings_page(): void
    {
        $manifest = $this->inspect(['register' => "\$package->page('One', 'acme/x::one', 'one', 'acme.view');"], label: null);

        self::assertContains(['kind' => 'navigation_group', 'group' => 'skynet', 'id' => 'acme/x/Menu', 'facts' => ['label' => 'acme/x::one']], $manifest['contributions']);
        self::assertContains(['kind' => 'settings_page', 'group' => 'skynet', 'id' => 'acme/x', 'facts' => []], $manifest['contributions']);
    }

    public function test_helpers_variables_and_fluent_chains_are_followed(): void
    {
        $manifest = $this->inspect([
            'register' => <<<'PHP'
                $this->pages($package);
                (new Elements)($package->elements());
                (new Markdown)->register($package->markdown());
                $package->emailProviders()->register(Provider::definition());
                $routes = $package->routes();
                $routes->route(self::FEED, [], null, 'acme/x::feed');
                foreach (['a', 'b'] as $name) {
                    $package->piiDetectors()->add($name, null);
                }
                PHP,
            'methods' => <<<'PHP'
                public const FEED = 'feed';

                private function pages(PackageRegistrar $registrar): void
                {
                    $registrar->page(Names::PAGE, 'acme/x::page', 'page', 'acme.view');
                }
                PHP,
            'classes' => [
                'Names' => "final class Names { public const PAGE = 'Home'; }",
                'Elements' => "final class Elements { public function __invoke(\$elements): void { \$elements->chunk('acme.x.card', []); } }",
                'Markdown' => "final class Markdown { public function register(\$markdown): void { \$markdown->exposeElement(\\Purmali\\Contracts\\ElementType::Snippets->value, 'acme.x.tip'); } }",
                'Provider' => "final class Provider { public static function definition(): \\Purmali\\Mail\\Delivery\\EmailProvider { return new \\Purmali\\Mail\\Delivery\\EmailProvider('acme/x', 'post', 'acme/x::post', [], null, null); } }",
            ],
        ]);

        $ids = array_map(fn (array $e) => $e['kind'].' '.$e['id'], $manifest['contributions']);
        foreach (['page acme/x/Home', 'chunk acme.x.card', 'markdown_exposure snippets:acme.x.tip', 'email_provider acme/x/post', 'route acme.x:feed', 'pii_detector acme.x:a', 'pii_detector acme.x:b'] as $id) {
            self::assertContains($id, $ids);
        }
        self::assertSame([], $manifest['notes']);
    }

    public function test_dynamic_ids_are_left_out_with_partial_note(): void
    {
        $manifest = $this->inspect(['register' => <<<'PHP'
            $package->routes()->route($this->name(), [], null, 'acme/x::feed');
            $package->elements()->chunk(sprintf('acme.x.%s', 'card'), []);
            $package->mount('portal', $label, null);
            PHP]);

        $kinds = array_column($manifest['contributions'], 'kind');
        self::assertNotContains('route', $kinds);
        self::assertNotContains('chunk', $kinds);
        self::assertContains(['kind' => 'mount', 'group' => 'website', 'id' => 'acme/x/portal', 'facts' => []], $manifest['contributions']);
        self::assertContains('inspection_partial', $manifest['notes']);
    }

    public function test_broken_entry_class_falls_back_to_manifest_entries(): void
    {
        foreach ([
            'syntax error' => ['src/XExtension.php' => '<?php namespace Acme\\X; final class XExtension {'],
            'missing class' => [],
            'no register method' => ['src/XExtension.php' => '<?php namespace Acme\\X; final class XExtension {}'],
        ] as $case => $files) {
            $manifest = (new Inspector)->archive(Zips::make(['extension.json' => $this->manifestJson(), ...$files]))->manifest();

            self::assertSame([], $manifest['contributions'], $case);
            self::assertSame(['recording_failed'], $manifest['notes'], $case);
            self::assertIsString($manifest['error'] ?? null, $case);
            self::assertStringNotContainsString('/tmp', $manifest['error'], $case);
        }
    }

    public function test_uninstall_callback_is_reported(): void
    {
        self::assertTrue($this->inspect(['register' => '$package->uninstall(null);'])['removes']['uninstall_callback']);
        self::assertFalse($this->inspect(['register' => ''])['removes']['uninstall_callback']);
    }

    /**
     * @param  array{register: string, methods?: string, classes?: array<string, string>}  $code
     * @return array<string, mixed>
     */
    private function inspect(array $code, ?string $label = 'acme/x::name', bool $steps = false): array
    {
        $entry = "<?php\nnamespace Acme\\X;\nuse Purmali\\SDK\\Registration\\PackageRegistrar;".($steps ? "\nuse Purmali\\SDK\\Setup\\Step;" : '')."\nfinal class XExtension\n{\n".($code['methods'] ?? '')."\npublic function register(PackageRegistrar \$package): void\n{\n".$code['register']."\n}\n}\n";
        $files = ['extension.json' => $this->manifestJson($label), 'src/XExtension.php' => $entry];
        foreach ($code['classes'] ?? [] as $class => $body) {
            $files["src/$class.php"] = "<?php\nnamespace Acme\\X;\n$body\n";
        }

        return (new Inspector)->archive(Zips::make($files))->manifest();
    }

    private function manifestJson(?string $label = 'acme/x::name'): string
    {
        return (string) json_encode(['id' => 'acme/x', 'version' => '1.0.0', 'entry' => 'Acme\\X\\XExtension', 'autoload' => ['Acme\\X\\' => 'src/'], ...($label === null ? [] : ['label' => $label])]);
    }
}
