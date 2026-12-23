<?php

namespace NomiMCP\Integrations;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Mcp\Settings;
use NomiMCP\Seo\SeoTools;

/**
 * Integrations with WordPress features, plugins and themes.
 *
 * An integration contributes tools only while the thing it works with is active, at a version it
 * supports, and the site owner has not switched it off. A site with one page builder never loads
 * the tools of the others, which keeps the tool list an AI app has to read short.
 *
 * An integration is an array:
 *   id          string    Unique, lowercase with dashes.
 *   label       string
 *   description string    One sentence for the admin page.
 *   category    string    Group on the admin page: WordPress, SEO, Page builders, Forms, …
 *   detect      callable  fn(): bool — is the plugin, theme or feature active?
 *   version     callable  fn(): string — installed version, optional.
 *   min_version string    Lowest supported version, optional.
 *   tools       string[]  Classes with a static tools(): array method.
 *   requires    string    What must be installed, shown when it is not active.
 */
final class Registry
{
    private static ?array $integrations = null;

    /**
     * @return array<string,array> Integration definitions keyed by ID.
     */
    public static function all(): array
    {
        if (self::$integrations === null) {
            $integrations = [];

            foreach (self::builtIn() as $integration) {
                $integrations[$integration['id']] = $integration;
            }

            /**
             * Add integrations. Add-ons register theirs here.
             *
             * @param array<string,array> $integrations
             */
            self::$integrations = (array) apply_filters('nomimcp_integrations', $integrations);
        }

        return self::$integrations;
    }

    /**
     * Where an integration stands on this site.
     *
     * @return array{state:string,version:string,reason:string} state: active | off | missing | outdated
     */
    public static function status(array $integration): array
    {
        $detected = false;

        try {
            $detected = (bool) \call_user_func($integration['detect']);
        } catch (\Throwable $e) {
            $detected = false;
        }

        if (!$detected) {
            return ['state' => 'missing', 'version' => '', 'reason' => $integration['requires'] ?? ''];
        }

        $version = '';

        if (isset($integration['version'])) {
            try {
                $version = (string) \call_user_func($integration['version']);
            } catch (\Throwable $e) {
                $version = '';
            }
        }

        if ($version !== '' && !empty($integration['min_version']) && version_compare($version, $integration['min_version'], '<')) {
            /* translators: %s: version number */
            return ['state' => 'outdated', 'version' => $version, 'reason' => sprintf(__('Needs version %s or newer.', 'nomimcp'), $integration['min_version'])];
        }

        if (\in_array($integration['id'], (array) Settings::get('disabled_integrations'), true)) {
            return ['state' => 'off', 'version' => $version, 'reason' => ''];
        }

        return ['state' => 'active', 'version' => $version, 'reason' => ''];
    }

    /**
     * Tools of every active integration, each tagged with the integration it came from.
     *
     * @return array<string,array>
     */
    public static function tools(): array
    {
        $tools = [];

        foreach (self::all() as $integration) {
            if (self::status($integration)['state'] !== 'active') {
                continue;
            }

            foreach (self::toolsOf($integration) as $tool) {
                // Two integrations can share a tool, such as SEO meta for Yoast SEO and Rank Math.
                $tools[$tool['name']] ??= $tool + ['integration' => $integration['id']];
            }
        }

        return $tools;
    }

    /**
     * @return array[]
     */
    public static function toolsOf(array $integration): array
    {
        $tools = [];

        foreach ((array) ($integration['tools'] ?? []) as $provider) {
            // [class, "variant"] calls class::variantTools(), for a class that serves several integrations.
            if (\is_array($provider)) {
                $method = [$provider[0], $provider[1] . 'Tools'];

                foreach (\is_callable($method) ? (array) \call_user_func($method) : [] as $tool) {
                    $tools[] = $tool;
                }

                continue;
            }

            if (\is_callable([$provider, 'tools'])) {
                foreach ((array) $provider::tools() as $tool) {
                    $tools[] = $tool;
                }
            }
        }

        return $tools;
    }

    /**
     * Everything the admin page shows about integrations.
     */
    public static function describe(): array
    {
        $list = [];

        foreach (self::all() as $integration) {
            $status = self::status($integration);
            $list[] = [
                'id'          => $integration['id'],
                'label'       => $integration['label'],
                'description' => $integration['description'] ?? '',
                'category'    => $integration['category'] ?? '',
                'state'       => $status['state'],
                'version'     => $status['version'],
                'reason'      => $status['reason'],
                // Counting tools means loading them, so only do it for integrations that can run here.
                'tools'       => $status['state'] === 'missing' ? null : \count(self::toolsOf($integration)),
            ];
        }

        return $list;
    }

    private static function seo(string $id, string $label, callable $version, string $min): array
    {
        return [
            'id'          => $id,
            'label'       => $label,
            'description' => __('SEO title, meta description, focus keyword, canonical URL and noindex of content and terms, one at a time or in bulk; schema; and redirects where the plugin has them.', 'nomimcp'),
            'category'    => 'SEO',
            'detect'      => static fn () => $version() !== '',
            'version'     => $version,
            'min_version' => $min,
            /* translators: %s: plugin name */
            'requires'    => sprintf(__('Install and activate %s.', 'nomimcp'), $label),
            'tools'       => [SeoTools::class, \NomiMCP\Seo\RedirectTools::class],
            'skills'      => [\dirname(__DIR__, 2) . '/skills/integrations/seo.md'],
        ];
    }

    /**
     * @return array[]
     */
    private static function builtIn(): array
    {
        return [
            [
                'id'          => 'block-editor',
                'label'       => __('Block editor', 'nomimcp'),
                'description' => __('Read and change content block by block, use patterns, and edit templates, navigation and global styles.', 'nomimcp'),
                'category'    => 'WordPress',
                'detect'      => static fn () => \function_exists('parse_blocks'),
                'version'     => static fn () => get_bloginfo('version'),
                'tools'       => [\NomiMCP\Blocks\BlockTools::class, \NomiMCP\Blocks\SiteEditorTools::class],
            ],
            [
                'id'          => 'woocommerce',
                'label'       => 'WooCommerce',
                'description' => __('Read products, variations, categories, attributes, orders, customers, coupons, store settings, and sales and stock reports.', 'nomimcp'),
                'category'    => 'eCommerce',
                'detect'      => static fn () => class_exists('WooCommerce'),
                'version'     => static fn () => \defined('WC_VERSION') ? WC_VERSION : '',
                'min_version' => '8.0',
                'requires'    => __('Install and activate WooCommerce.', 'nomimcp'),
                'tools'       => [\NomiMCP\WooCommerce\ProductTools::class, \NomiMCP\WooCommerce\StoreTools::class],
                'skills'      => [\dirname(__DIR__, 2) . '/skills/integrations/woocommerce.md'],
            ],
            [
                'id'          => 'elementor',
                'label'       => 'Elementor',
                'description' => __('Read Elementor pages element by element, templates, and global colours and fonts.', 'nomimcp'),
                'category'    => 'Page builders',
                'detect'      => static fn () => \defined('ELEMENTOR_VERSION') && class_exists('\Elementor\Plugin'),
                'version'     => static fn () => \defined('ELEMENTOR_VERSION') ? ELEMENTOR_VERSION : '',
                'min_version' => '3.20',
                'requires'    => __('Install and activate Elementor.', 'nomimcp'),
                'tools'       => [\NomiMCP\Elementor\ElementorTools::class, \NomiMCP\Elementor\ElementorDesignTools::class],
                'skills'      => [\dirname(__DIR__, 2) . '/skills/integrations/elementor.md'],
            ],
            [
                'id'          => 'contact-form-7',
                'label'       => 'Contact Form 7',
                'description' => __('Read forms, their mail settings and messages.', 'nomimcp'),
                'category'    => 'Forms',
                'detect'      => static fn () => class_exists('WPCF7_ContactForm'),
                'version'     => static fn () => \defined('WPCF7_VERSION') ? WPCF7_VERSION : '',
                'min_version' => '5.8',
                'requires'    => __('Install and activate Contact Form 7.', 'nomimcp'),
                'tools'       => [\NomiMCP\Forms\ContactForm7Tools::class],
                'skills'      => [\dirname(__DIR__, 2) . '/skills/integrations/contact-form-7.md'],
            ],
            [
                'id'          => 'wpforms',
                'label'       => 'WPForms',
                'description' => __('Read forms, fields, notifications, confirmations and, on paid versions, entries.', 'nomimcp'),
                'category'    => 'Forms',
                'detect'      => static fn () => \function_exists('wpforms') && \defined('WPFORMS_VERSION'),
                'version'     => static fn () => \defined('WPFORMS_VERSION') ? WPFORMS_VERSION : '',
                'min_version' => '1.8.8',
                'requires'    => __('Install and activate WPForms.', 'nomimcp'),
                'tools'       => [\NomiMCP\Forms\WpFormsTools::class],
                'skills'      => [\dirname(__DIR__, 2) . '/skills/integrations/wpforms.md'],
            ],
            [
                'id'          => 'fluent-forms',
                'label'       => 'Fluent Forms',
                'description' => __('Read forms, fields and submitted entries.', 'nomimcp'),
                'category'    => 'Forms',
                'detect'      => static fn () => \defined('FLUENTFORM_VERSION'),
                'version'     => static fn () => \defined('FLUENTFORM_VERSION') ? FLUENTFORM_VERSION : '',
                'min_version' => '5.0',
                'requires'    => __('Install and activate Fluent Forms.', 'nomimcp'),
                'tools'       => [\NomiMCP\Forms\FluentFormsTools::class],
                'skills'      => [\dirname(__DIR__, 2) . '/skills/integrations/fluent-forms.md'],
            ],
            [
                'id'          => 'acf',
                'label'       => 'Advanced Custom Fields',
                'description' => __('Read field groups, field values, and custom post types and taxonomies registered with ACF.', 'nomimcp'),
                'category'    => 'Custom fields',
                'detect'      => static fn () => class_exists('ACF') && \function_exists('acf_get_field_groups'),
                'version'     => static fn () => \defined('ACF_VERSION') ? ACF_VERSION : '',
                'min_version' => '6.0',
                'requires'    => __('Install and activate Advanced Custom Fields.', 'nomimcp'),
                'tools'       => [\NomiMCP\Fields\AcfTools::class],
                'skills'      => [\dirname(__DIR__, 2) . '/skills/integrations/acf.md'],
            ],
            [
                'id'          => 'meta-box',
                'label'       => 'Meta Box',
                'description' => __('Read Meta Box post types, taxonomies, field groups, settings pages, relationships and field values.', 'nomimcp'),
                'category'    => 'Custom fields',
                'detect'      => static fn () => \function_exists('rwmb_meta') && \function_exists('rwmb_get_registry'),
                'version'     => static fn () => \defined('RWMB_VER') ? RWMB_VER : '',
                'min_version' => '5.6',
                'requires'    => __('Install and activate Meta Box.', 'nomimcp'),
                'tools'       => [\NomiMCP\Fields\MetaBoxTools::class],
                'skills'      => [\dirname(__DIR__, 2) . '/skills/integrations/meta-box.md'],
            ],
            [
                'id'          => 'astra',
                'label'       => 'Astra',
                'description' => __('Read the Astra colour palette, settings per page, and header and footer layout.', 'nomimcp'),
                'category'    => 'Themes',
                'detect'      => static fn () => get_template() === 'astra',
                'version'     => static fn () => (string) wp_get_theme(get_template())->get('Version'),
                'requires'    => __('Activate the Astra theme, or a child theme of it.', 'nomimcp'),
                'tools'       => [\NomiMCP\Themes\AstraTools::class],
                'skills'      => [\dirname(__DIR__, 2) . '/skills/integrations/astra.md'],
            ],
            [
                'id'          => 'multilingual',
                'label'       => __('Polylang and WPML', 'nomimcp'),
                'description' => __('Read languages, translation links and untranslated content.', 'nomimcp'),
                'category'    => 'Translation',
                'detect'      => static fn () => \NomiMCP\Translation\MultilingualTools::plugin() !== null,
                'version'     => static fn () => \defined('POLYLANG_VERSION') ? POLYLANG_VERSION : (\defined('ICL_SITEPRESS_VERSION') ? ICL_SITEPRESS_VERSION : ''),
                'requires'    => __('Install and activate Polylang or WPML.', 'nomimcp'),
                'tools'       => [\NomiMCP\Translation\MultilingualTools::class],
                'skills'      => [\dirname(__DIR__, 2) . '/skills/integrations/multilingual.md'],
            ],
            self::seo('yoast-seo', 'Yoast SEO', static fn () => \defined('WPSEO_VERSION') ? WPSEO_VERSION : '', '20.0'),
            self::seo('rank-math', 'Rank Math', static fn () => \defined('RANK_MATH_VERSION') ? RANK_MATH_VERSION : '', '1.0.200'),
            self::seo('seopress', 'SEOPress', static fn () => \defined('SEOPRESS_VERSION') ? SEOPRESS_VERSION : '', '7.0'),
            self::seo('aioseo', 'All in One SEO', static fn () => \defined('AIOSEO_VERSION') ? AIOSEO_VERSION : '', '4.5'),
        ];
    }
}
