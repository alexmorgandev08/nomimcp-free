<?php

namespace NomiMCP\Seo;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * What the active SEO plugin can do on this site, and its site-wide settings, to read.
 *
 * Settings are read from the plugin's own options, with anything that looks like a secret (licence
 * keys, API keys, tokens) left out. They are not written here: title templates and the like are
 * changed in the plugin's settings screens.
 */
final class SetupTools
{
    /** Option names per plugin and part of the settings. */
    private const OPTIONS = [
        'yoast'     => ['general' => 'wpseo', 'titles' => 'wpseo_titles', 'social' => 'wpseo_social'],
        'rank_math' => ['general' => 'rank-math-options-general', 'titles' => 'rank-math-options-titles', 'sitemap' => 'rank-math-options-sitemap'],
        'seopress'  => ['titles' => 'seopress_titles_option_name', 'social' => 'seopress_social_option_name', 'sitemap' => 'seopress_xml_sitemap_option_name', 'advanced' => 'seopress_advanced_option_name', 'analytics' => 'seopress_google_analytics_option_name'],
        'aioseo'    => ['general' => 'searchAppearance', 'titles' => 'dynamic', 'social' => 'social', 'sitemap' => 'sitemap', 'advanced' => 'advanced'],
    ];

    /** Keys whose values are never returned. */
    private const SECRET = '/licen[cs]e|api_?key|apikey|token|secret|passw(or)?d|credential|private_?key|access_?key|(?<![a-z])o?auth(?!or(?:[^i]|$))/i';

    private const MAX_SIZE = 60000;

    public static function tools(): array
    {
        $plugin = Providers::active();

        if ($plugin === null) {
            return [];
        }

        $label  = Providers::label($plugin);
        $scopes = array_keys(self::OPTIONS[$plugin]);

        return [
            [
                'name'        => 'get_seo_setup',
                'label'       => 'Get SEO setup',
                'description' => "What {$label} can do here: version and edition (free or paid), the modules that are on, whether redirects, term SEO and plugin schema work, the XML sitemap, the post types and taxonomies it handles, and which Nomi MCP SEO tools apply. Call it before other SEO work.",
                'group'       => 'SEO',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => [],
                'handler'     => [self::class, 'setup'],
            ],
            [
                'name'        => 'get_seo_settings',
                'label'       => 'Get SEO settings',
                'description' => "Read the site-wide settings of {$label} as it stores them: title and description templates of the home page, post types and taxonomies, noindex defaults, separator, social and knowledge graph settings, sitemap and more. Secrets such as licence or API keys are left out. \"filter\" keeps only keys containing a word, such as \"product\".",
                'group'       => 'SEO',
                'risk'        => 'read',
                'cap'         => 'manage_options',
                'input'       => [
                    'scope'  => ['type' => 'string', 'enum' => $scopes, 'default' => $scopes[0], 'description' => 'Which part of the settings.'],
                    'filter' => ['type' => 'string', 'description' => 'Keep only keys that contain this text, such as a post type name.'],
                ],
                'handler'     => [self::class, 'settings'],
            ],
        ];
    }

    public static function setup()
    {
        $plugin = Providers::active();

        if ($plugin === null) {
            return new WP_Error('nomimcp_seo_none', __('No supported SEO plugin is active.', 'nomimcp'));
        }

        $schemaTools = array_column(SchemaTools::tools(), 'name');
        $termSeo     = $plugin !== 'aioseo' || self::aioseoTerms();
        $out         = [
            'plugin'      => Providers::label($plugin),
            'version'     => self::version($plugin),
            'edition'     => self::paid($plugin) ? 'paid' : 'free',
            'modules'     => self::modules($plugin),
            'features'    => [
                'redirects'     => RedirectTools::available(),
                'term_seo'      => $termSeo,
                'plugin_schema' => \in_array('set_schema_type', $schemaTools, true),
            ],
            'sitemap'     => self::sitemap($plugin),
            'post_types'  => array_values(get_post_types(['public' => true])),
            'taxonomies'  => array_values(array_diff(get_taxonomies(['public' => true]), ['post_format'])),
            'tools'       => array_values(array_filter([
                'get_seo_meta, set_seo_meta, bulk_set_seo_meta',
                $termSeo ? 'get_term_seo_meta, set_term_seo_meta' : null,
                RedirectTools::available() ? 'list_redirects, create_redirect, update_redirect, delete_redirect' : null,
                implode(', ', $schemaTools),
                'get_seo_settings',
            ])),
        ];

        $issues = [];

        if (!RedirectTools::available()) {
            $issues[] = sprintf(/* translators: %s: plugin name */ __('Redirects are not available with this edition of %s.', 'nomimcp'), $out['plugin']);
        }

        if (!$termSeo) {
            $issues[] = __('Term SEO needs All in One SEO Pro.', 'nomimcp');
        }

        if ($plugin === 'rank_math' && \is_array($out['modules']) && !\in_array('rich-snippet', $out['modules'], true)) {
            $issues[] = __('Rank Math\'s Schema module is off, so the schema it stores is not printed.', 'nomimcp');
        }

        return $out + ['issues' => $issues];
    }

    public static function settings(array $in)
    {
        $plugin = Providers::active();

        if ($plugin === null) {
            return new WP_Error('nomimcp_seo_none', __('No supported SEO plugin is active.', 'nomimcp'));
        }

        $scopes = self::OPTIONS[$plugin];
        $scope  = (string) ($in['scope'] ?? array_key_first($scopes));

        if (!isset($scopes[$scope])) {
            /* translators: %s: scope names */
            return new WP_Error('nomimcp_seo_scope', sprintf(__('"scope" is one of: %s.', 'nomimcp'), implode(', ', array_keys($scopes))));
        }

        $settings = $plugin === 'aioseo' ? self::aioseoSettings($scopes[$scope]) : get_option($scopes[$scope], []);
        $settings = self::redact(\is_array($settings) ? $settings : []);
        $filter   = trim((string) ($in['filter'] ?? ''));

        if ($filter !== '') {
            $settings = self::prune($settings, $filter);
        }

        $json = (string) wp_json_encode($settings);

        // A site with many post types has long title settings; send the keys and ask for a filter.
        if (\strlen($json) > self::MAX_SIZE) {
            return ['plugin' => Providers::label($plugin), 'scope' => $scope, 'too_large' => true, 'keys' => \array_slice(array_keys($settings), 0, 300), 'note' => 'These settings are too long to send at once. Call again with "filter", such as a post type name or one of these keys.'];
        }

        return ['plugin' => Providers::label($plugin), 'scope' => $scope, 'option' => $plugin === 'aioseo' ? null : $scopes[$scope], 'settings' => (object) $settings, 'note' => self::note($plugin)];
    }

    private static function version(string $plugin): string
    {
        $constant = ['yoast' => 'WPSEO_VERSION', 'rank_math' => 'RANK_MATH_VERSION', 'seopress' => 'SEOPRESS_VERSION', 'aioseo' => 'AIOSEO_VERSION'][$plugin];

        return \defined($constant) ? (string) \constant($constant) : '';
    }

    private static function paid(string $plugin): bool
    {
        switch ($plugin) {
            case 'yoast':
                return \defined('WPSEO_PREMIUM_VERSION') || class_exists('\WPSEO_Premium');

            case 'rank_math':
                return \defined('RANK_MATH_PRO_VERSION');

            case 'seopress':
                return \defined('SEOPRESS_PRO_VERSION');

            default:
                return \function_exists('aioseo') && !empty(aioseo()->pro);
        }
    }

    /**
     * @return string[]|array<string,bool>|null Modules that are on, or each module's state.
     */
    private static function modules(string $plugin)
    {
        if ($plugin === 'rank_math') {
            return array_values(array_map('strval', (array) get_option('rank_math_modules', [])));
        }

        if ($plugin === 'seopress') {
            $toggles = (array) get_option('seopress_toggle', []);
            $out     = [];

            foreach ($toggles as $key => $value) {
                $out[preg_replace('/^toggle-/', '', (string) $key)] = (string) $value === '1';
            }

            return $out;
        }

        if ($plugin === 'yoast') {
            $wpseo = (array) get_option('wpseo', []);
            $keys  = ['enable_xml_sitemap', 'keyword_analysis_active', 'content_analysis_active', 'enable_cornerstone_content', 'enable_text_link_counter', 'enable_metabox_insights', 'enable_link_suggestions', 'enable_admin_bar_menu', 'enable_headless_rest_endpoints', 'enable_llms_txt'];

            return array_map('boolval', array_intersect_key($wpseo, array_flip($keys)));
        }

        return null;
    }

    private static function sitemap(string $plugin): array
    {
        switch ($plugin) {
            case 'yoast':
                $on   = (bool) (((array) get_option('wpseo', []))['enable_xml_sitemap'] ?? true);
                $path = 'sitemap_index.xml';
                break;

            case 'rank_math':
                $on   = \in_array('sitemap', (array) get_option('rank_math_modules', []), true);
                $path = 'sitemap_index.xml';
                break;

            case 'seopress':
                $toggle = (array) get_option('seopress_toggle', []);
                $on     = (string) ($toggle['toggle-xml-sitemap'] ?? '0') === '1' && !empty(((array) get_option('seopress_xml_sitemap_option_name', []))['seopress_xml_sitemap_general_enable']);
                $path   = 'sitemaps.xml';
                break;

            default:
                $on   = (bool) self::aioseoValue(static fn () => aioseo()->options->sitemap->general->enable, true);
                $path = 'sitemap.xml';
        }

        return ['enabled' => $on, 'url' => $on ? home_url('/' . $path) : null];
    }

    private static function aioseoTerms(): bool
    {
        return class_exists('\AIOSEO\Plugin\Pro\Models\Term');
    }

    /**
     * All in One SEO keeps settings in an options object that merges defaults and translations.
     */
    private static function aioseoSettings(string $group): array
    {
        if ($group === 'dynamic') {
            $all = self::aioseoValue(static fn () => aioseo()->dynamicOptions->all(), null);
            $all = \is_array($all) ? $all : self::decode(get_option('aioseo_options_dynamic'));

            return (array) ($all['searchAppearance'] ?? $all);
        }

        $all = self::aioseoValue(static fn () => aioseo()->options->all(), null);
        $all = \is_array($all) ? $all : self::decode(get_option('aioseo_options'));

        if ($group === 'searchAppearance') {
            return (array) ($all['searchAppearance']['global'] ?? []) + ['advanced' => $all['searchAppearance']['advanced'] ?? null];
        }

        if ($group === 'advanced') {
            return ['advanced' => $all['advanced'] ?? null, 'webmasterTools' => $all['webmasterTools'] ?? null, 'breadcrumbs' => $all['breadcrumbs'] ?? null];
        }

        return (array) ($all[$group] ?? []);
    }

    /**
     * @param mixed $default
     *
     * @return mixed
     */
    private static function aioseoValue(callable $read, $default)
    {
        if (!\function_exists('aioseo')) {
            return $default;
        }

        try {
            return $read();
        } catch (\Throwable $e) {
            return $default;
        }
    }

    /**
     * @param mixed $raw
     */
    private static function decode($raw): array
    {
        if (\is_array($raw)) {
            return $raw;
        }

        $decoded = \is_string($raw) ? json_decode($raw, true) : null;

        return \is_array($decoded) ? $decoded : [];
    }

    private static function redact(array $settings): array
    {
        foreach ($settings as $key => $value) {
            if (preg_match(self::SECRET, (string) $key)) {
                unset($settings[$key]);
            } elseif (\is_array($value)) {
                $settings[$key] = self::redact($value);
            } elseif (\is_object($value)) {
                $settings[$key] = self::redact((array) json_decode((string) wp_json_encode($value), true));
            }
        }

        return $settings;
    }

    /**
     * Keep the keys that contain the filter, with everything under them, and the way to reach them.
     */
    private static function prune(array $settings, string $filter): array
    {
        $out = [];

        foreach ($settings as $key => $value) {
            if (stripos((string) $key, $filter) !== false) {
                $out[$key] = $value;
            } elseif (\is_array($value) && ($kept = self::prune($value, $filter))) {
                $out[$key] = $kept;
            }
        }

        return $out;
    }

    private static function note(string $plugin): string
    {
        switch ($plugin) {
            case 'yoast':
                return 'Templates use Yoast variables such as %%title%%, %%sep%% and %%sitename%%; "noindex-<post type>" true hides that type from search engines.';

            case 'rank_math':
                return 'Templates use Rank Math variables such as %title%, %sep% and %sitename%; pt_<post type>_* and tax_<taxonomy>_* are the settings of each type.';

            case 'seopress':
                return 'Templates use SEOPress variables such as %%post_title%% and %%sitetitle%%; per type settings are under seopress_titles_single_titles and seopress_titles_tax_titles.';

            default:
                return 'Templates use All in One SEO smart tags such as #post_title, #separator_sa and #site_title.';
        }
    }
}
