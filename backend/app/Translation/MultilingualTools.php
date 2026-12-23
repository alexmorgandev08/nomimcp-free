<?php

namespace NomiMCP\Translation;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * Multilingual sites with Polylang or WPML, to read: languages, which posts and terms are translations
 * of each other, and what is still missing. Both plugins are used through their public APIs.
 * Its public helpers can be used by add-ons.
 */
final class MultilingualTools
{
    public static function plugin(): ?string
    {
        if (\function_exists('pll_languages_list') && \function_exists('pll_save_post_translations')) {
            return 'polylang';
        }

        return \defined('ICL_SITEPRESS_VERSION') ? 'wpml' : null;
    }

    public static function tools(): array
    {
        $base = ['group' => 'Translation', 'cap' => 'edit_posts'];
        $post = ['post_id' => ['type' => 'integer']];

        return [
            $base + ['name' => 'i18n_list_languages', 'label' => 'List languages', 'description' => 'List the languages of this multilingual site and which is the default (with WPML, also which are hidden). With WPML, include_inactive lists every language WPML offers, to find the code to enable.', 'risk' => 'read', 'idempotent' => true, 'input' => ['include_inactive' => ['type' => 'boolean', 'default' => false, 'description' => 'WPML only: also the languages that are not active.'], 'search' => ['type' => 'string', 'description' => 'Only languages whose code, name or locale contains this.']], 'handler' => [self::class, 'languages']],
            $base + ['name' => 'i18n_get_translations', 'label' => 'Get translations', 'description' => 'Get the language of a post, page or term (term_id with its taxonomy) and its translations in the other languages, which one is the original, and which languages are still missing. With WPML, a duplicate that still follows the original is marked.', 'risk' => 'read', 'input' => $post + ['term_id' => ['type' => 'integer'], 'taxonomy' => ['type' => 'string']], 'handler' => [self::class, 'translations']],
            $base + ['name' => 'i18n_list_untranslated', 'label' => 'List untranslated content', 'description' => 'List posts or pages (published ones unless post_status says otherwise), or the terms of a taxonomy, in the default language (or source_language) that have no translation in a given language. Page through with offset.', 'risk' => 'read', 'idempotent' => true, 'input' => ['language' => ['type' => 'string', 'description' => 'Language code, for example "fr".'], 'post_type' => ['type' => 'string', 'default' => 'post'], 'taxonomy' => ['type' => 'string', 'description' => 'List terms of this taxonomy instead of posts.'], 'source_language' => ['type' => 'string', 'description' => 'The language the content is written in. Default: the default language.'], 'post_status' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Post statuses to include, such as ["publish", "draft"], or ["any"]. Default: publish.'], 'per_page' => ['type' => 'integer', 'maximum' => 50, 'default' => 20], 'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Untranslated items to skip, for the next page.']], 'required' => ['language'], 'handler' => [self::class, 'untranslated']],
        ];
    }

    public static function languages(array $in = []): array
    {
        if (self::plugin() === 'polylang') {
            $default = pll_default_language();
            $rows    = array_map(static fn ($lang) => ['code' => $lang->slug, 'name' => $lang->name, 'locale' => $lang->locale, 'default' => $lang->slug === $default], (array) pll_languages_list(['fields' => '']));
            $out     = ['plugin' => 'Polylang', 'languages' => self::search($rows, (string) ($in['search'] ?? ''))];

            return empty($in['include_inactive']) ? $out : $out + ['note' => 'Polylang has no list of inactive languages: add one in Languages → Languages.'];
        }

        global $sitepress;

        $default = apply_filters('wpml_default_language', null);
        $hidden  = \is_object($sitepress) && method_exists($sitepress, 'get_setting') ? array_map('strval', (array) $sitepress->get_setting('hidden_languages', [])) : [];
        $all     = !empty($in['include_inactive']) && \is_object($sitepress) && method_exists($sitepress, 'get_languages');
        $list    = $all ? (array) $sitepress->get_languages() : (array) apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);
        $rows    = [];

        foreach ($list as $code => $lang) {
            $lang   = (array) $lang;
            $code   = (string) ($lang['code'] ?? $code);
            $row    = ['code' => $code, 'name' => (string) ($lang['native_name'] ?? ($lang['display_name'] ?? ($lang['translated_name'] ?? $code))), 'locale' => (string) ($lang['default_locale'] ?? ''), 'default' => $code === $default];
            $rows[] = $row + ($all ? ['english_name' => (string) ($lang['english_name'] ?? ''), 'active' => !empty($lang['active'])] : []) + (\in_array($code, $hidden, true) ? ['hidden' => true] : []);
        }

        return ['plugin' => 'WPML', 'languages' => self::search($rows, (string) ($in['search'] ?? ''))];
    }

    private static function search(array $rows, string $search): array
    {
        if ($search === '') {
            return array_values($rows);
        }

        return array_values(array_filter($rows, static fn ($row) => stripos(implode(' ', array_filter($row, 'is_string')), $search) !== false));
    }

    public static function translations(array $in)
    {
        if (empty($in['post_id']) && !empty($in['term_id'])) {
            return self::termTranslations($in);
        }

        $post = get_post((int) ($in['post_id'] ?? 0));

        if (!$post || !current_user_can('edit_post', $post->ID)) {
            return new WP_Error('nomimcp_not_found', __('Post not found, or your role may not edit it.', 'nomimcp'));
        }

        $map    = self::map($post);
        $codes  = array_column(self::languages()['languages'], 'code');
        $others = array_filter(array_diff_key($map, [self::languageOf($post) => 1]), static fn ($id) => ($other = get_post((int) $id)) && self::mayList($other));

        return [
            'post_id'      => $post->ID,
            'language'     => self::languageOf($post),
            'original'     => self::originalOf($post, $map),
            'translations' => array_map(static fn ($id) => array_filter(['post_id' => (int) $id, 'title' => get_the_title($id), 'status' => get_post_status($id), 'link' => get_permalink($id), 'duplicate_of' => (int) get_post_meta($id, '_icl_lang_duplicate_of', true) ?: null], static fn ($v) => $v !== null), $others),
            'missing'      => array_values(array_diff($codes, array_keys($map))),
        ];
    }

    private static function termTranslations(array $in)
    {
        $term = get_term((int) $in['term_id'], (string) ($in['taxonomy'] ?? ''));

        if (!$term || is_wp_error($term) || !self::mayListTaxonomy($term->taxonomy)) {
            return new WP_Error('nomimcp_not_found', __('No term with this ID. Send its taxonomy too.', 'nomimcp'));
        }

        $map   = self::termMap($term);
        $own   = (string) (array_search($term->term_id, $map, true) ?: '');
        $codes = array_column(self::languages()['languages'], 'code');
        $rows  = [];

        foreach ($map as $code => $id) {
            if ($code !== $own && ($other = get_term($id, $term->taxonomy)) && !is_wp_error($other)) {
                $rows[$code] = ['term_id' => $other->term_id, 'name' => $other->name, 'slug' => $other->slug];
            }
        }

        return ['term_id' => $term->term_id, 'taxonomy' => $term->taxonomy, 'language' => $own, 'translations' => (object) $rows, 'missing' => array_values(array_diff($codes, array_keys($map)))];
    }

    /**
     * @return array<string,int> Language code => term ID, for the term and its translations.
     */
    private static function termMap(\WP_Term $term): array
    {
        if (self::plugin() === 'polylang') {
            return \function_exists('pll_get_term_translations') ? array_map('intval', (array) pll_get_term_translations($term->term_id)) : [];
        }

        $type = 'tax_' . $term->taxonomy;
        $trid = apply_filters('wpml_element_trid', null, $term->term_taxonomy_id, $type);
        $map  = [];

        foreach ((array) apply_filters('wpml_get_element_translations', null, $trid, $type) as $code => $row) {
            // WPML addresses terms by their term_taxonomy_id.
            if (!empty($row->term_id)) {
                $map[$code] = (int) $row->term_id;
            } elseif (($found = get_term_by('term_taxonomy_id', (int) $row->element_id)) && !is_wp_error($found)) {
                $map[$code] = (int) $found->term_id;
            }
        }

        if (!$map) {
            $details = (array) apply_filters('wpml_element_language_details', null, ['element_id' => $term->term_taxonomy_id, 'element_type' => $term->taxonomy]); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals

            if (!empty($details['language_code'])) {
                $map[(string) $details['language_code']] = $term->term_id;
            }
        }

        return $map;
    }

    private static function originalOf(\WP_Post $post, array $map): ?int
    {
        if (self::plugin() === 'polylang') {
            return null;
        }

        $details = (array) apply_filters('wpml_element_language_details', null, ['element_id' => $post->ID, 'element_type' => $post->post_type]); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
        $source  = (string) ($details['source_language_code'] ?? '');

        return $source === '' ? $post->ID : ($map[$source] ?? null);
    }

    public static function untranslated(array $in)
    {
        $language = sanitize_key((string) $in['language']);
        $type     = sanitize_key((string) ($in['post_type'] ?? 'post'));
        $limit    = min(50, max(1, (int) ($in['per_page'] ?? 20)));
        $skip     = max(0, (int) ($in['offset'] ?? 0));
        $codes    = array_column(self::languages()['languages'], 'code');
        $default  = current(array_filter(self::languages()['languages'], static fn ($l) => $l['default']))['code'] ?? '';
        $from     = empty($in['source_language']) ? $default : sanitize_key((string) $in['source_language']);

        if (!\in_array($from, $codes, true) || !\in_array($language, $codes, true) || $from === $language) {
            return new WP_Error('nomimcp_i18n_language', __('Give two different languages of the site. Use i18n_list_languages.', 'nomimcp'));
        }

        $out     = [];
        $skipped = 0;

        // Collects an untranslated item; false once the page is full.
        $collect = static function (array $row) use (&$out, &$skipped, $skip, $limit): bool {
            if ($skipped < $skip) {
                ++$skipped;

                return true;
            }

            $out[] = $row;

            return \count($out) < $limit;
        };

        if (self::plugin() !== 'polylang') {
            do_action('wpml_switch_language', $from); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
        }

        if (!empty($in['taxonomy'])) {
            $taxonomy = sanitize_key((string) $in['taxonomy']);

            if (!self::mayListTaxonomy($taxonomy)) {
                self::switchBack();

                return new WP_Error('nomimcp_not_found', __('This taxonomy does not exist, or your role may not see it.', 'nomimcp'));
            }

            $termArgs = ['taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => 1000];

            if (self::plugin() === 'polylang') {
                $termArgs['lang'] = $from;
            }

            $terms = get_terms($termArgs);

            self::switchBack();

            foreach (is_wp_error($terms) ? [] : $terms as $term) {
                if (!isset(self::termMap($term)[$language]) && !$collect(['term_id' => $term->term_id, 'name' => $term->name, 'slug' => $term->slug])) {
                    break;
                }
            }

            return ['language' => $language, 'from' => $from, 'taxonomy' => $taxonomy, 'items' => $out, 'offset' => $skip, 'more' => \count($out) >= $limit];
        }

        $typeObject = get_post_type_object($type);

        // Internal post types, which other plugins use to store their data, are not content to translate.
        if (!$typeObject || (!is_post_type_viewable($typeObject) && !$typeObject->show_ui)) {
            self::switchBack();

            return new WP_Error('nomimcp_not_found', __('There is no content of this post type.', 'nomimcp'));
        }

        $statuses = array_values(array_filter(array_map('sanitize_key', (array) ($in['post_status'] ?? ['publish']))));
        $statuses = \in_array('any', $statuses, true) ? 'any' : array_values(array_intersect($statuses, array_keys(get_post_stati())));
        $args     = ['post_type' => $type, 'post_status' => $statuses ?: 'publish', 'posts_per_page' => 200, 'orderby' => 'date', 'order' => 'DESC', 'suppress_filters' => false];

        if (self::plugin() === 'polylang') {
            $args['lang'] = $from;
        }

        $full = false;

        // Read the posts a page at a time, up to 2,000, until the page of results is full.
        for ($page = 1; $page <= 10 && !$full; ++$page) {
            $posts = get_posts($args + ['paged' => $page]);

            foreach ($posts as $post) {
                if (self::mayList($post) && !isset(self::map($post)[$language]) && !$collect(['post_id' => $post->ID, 'title' => $post->post_title, 'status' => $post->post_status, 'link' => get_permalink($post)])) {
                    $full = true;

                    break;
                }
            }

            if (\count($posts) < 200) {
                break;
            }
        }

        self::switchBack();

        return ['language' => $language, 'from' => $from, 'items' => $out, 'offset' => $skip, 'more' => $full];
    }

    /**
     * What anyone can open on the site, or what the user may edit. A draft, a private post or a post of a type
     * without public pages is listed only to those who may edit it.
     */
    private static function mayList(\WP_Post $post): bool
    {
        return is_post_publicly_viewable($post) || current_user_can('edit_post', $post->ID);
    }

    private static function mayListTaxonomy(string $taxonomy): bool
    {
        $object = get_taxonomy($taxonomy);

        return $object && (is_taxonomy_viewable($object) || current_user_can($object->cap->manage_terms));
    }

    private static function switchBack(): void
    {
        if (self::plugin() !== 'polylang') {
            do_action('wpml_switch_language', null); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
        }
    }

    /**
     * @return array<string,int> Language code => post ID, for the post and its translations.
     */
    public static function map(\WP_Post $post): array
    {
        if (self::plugin() === 'polylang') {
            return array_map('intval', (array) pll_get_post_translations($post->ID));
        }

        $trid = apply_filters('wpml_element_trid', null, $post->ID, 'post_' . $post->post_type);
        $map  = [];

        foreach ((array) apply_filters('wpml_get_element_translations', null, $trid, 'post_' . $post->post_type) as $code => $row) {
            $map[$code] = (int) $row->element_id;
        }

        return $map;
    }

    public static function languageOf(\WP_Post $post): string
    {
        if (self::plugin() === 'polylang') {
            return (string) pll_get_post_language($post->ID);
        }

        $details = apply_filters('wpml_post_language_details', null, $post->ID);

        return (string) ($details['language_code'] ?? '');
    }
}
