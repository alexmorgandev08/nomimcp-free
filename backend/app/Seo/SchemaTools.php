<?php

namespace NomiMCP\Seo;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;
use WP_Error;

/**
 * Schema (structured data).
 *
 * On every site: read the JSON-LD a page really outputs, and add JSON-LD blocks of your own to a
 * post, which Nomi MCP prints in the page head. With an SEO plugin, also the plugin's own schema:
 * the type and fields in Rank Math and SEOPress Pro, and the default graph in All in One SEO.
 */
final class SchemaTools
{
    public const CUSTOM_META = '_nomimcp_schema';

    private const MAX_CUSTOM = 20 * KB_IN_BYTES;

    private const SP_ROWS = '_seopress_pro_schemas_manual';

    private const SP_TYPE = '_seopress_pro_rich_snippets_type';

    private const SP_TYPES = ['none', 'articles', 'localbusiness', 'faq', 'howto', 'courses', 'recipes', 'jobs', 'videos', 'events', 'products', 'softwareapp', 'services', 'review'];

    /**
     * The fields of each SEOPress schema type: the key stem, then what follows it. Each field is
     * stored as "_seopress_pro_rich_snippets_<stem><name>".
     */
    private const SP_FIELDS = [
        'articles'      => ['article_', 'type title desc author img img_width img_height speakable_css_selector coverage_start_date coverage_start_time coverage_end_date coverage_end_time'],
        'localbusiness' => ['lb_', 'type name img street_addr city state pc country tel website price lat lon opening_hours cuisine menu accepts_reservations'],
        'faq'           => ['', 'faq'],
        'howto'         => ['', 'how_to how_to_name how_to_desc how_to_img how_to_total_time how_to_cost how_to_currency'],
        'courses'       => ['courses_', 'title desc school website offers instances'],
        'recipes'       => ['recipes_', 'name desc img cat cuisine keywords yield calories prep_time cook_time ingredient instructions video'],
        'jobs'          => ['jobs_', 'name desc employment_type date_posted valid_through hiring_organization hiring_same_as hiring_logo hiring_logo_width hiring_logo_height address_street address_locality address_region postal_code country salary salary_currency salary_unit remote location_requirement direct_apply identifier_name identifier_value'],
        'videos'        => ['videos_', 'name description img url date_posted duration'],
        'events'        => ['events_', 'type name desc img status attendance_mode start_date start_time start_date_timezone end_date end_time previous_start_date previous_start_time location_name location_address location_url performer organizer_name organizer_url offers_name offers_cat offers_price offers_price_currency offers_availability offers_valid_from_date offers_valid_from_time offers_url'],
        'products'      => ['product_', 'name description img brand sku global_ids global_ids_value condition energy_consumption price price_currency price_valid_date availability positive_notes negative_notes'],
        'softwareapp'   => ['softwareapp_', 'name os cat price currency rating max_rating'],
        'services'      => ['service_', 'type name description slogan img lb_img price area provider_name provider_mobility street_addr city state pc country tel lat lon'],
        'review'        => ['review_', 'item item_type img body rating max_rating'],
    ];

    /** SEOPress fields that hold a list rather than one value. */
    private const SP_LISTS = ['faq', 'how_to', 'courses_offers', 'courses_instances', 'product_positive_notes', 'product_negative_notes'];

    public static function tools(): array
    {
        $post   = ['post_id' => ['type' => 'integer']];
        $base   = ['group' => 'SEO'];
        $plugin = Providers::active();
        $tools  = [
            $base + ['name' => 'get_page_schema', 'label' => 'Get page schema', 'description' => 'Read the structured data (JSON-LD) a published page really outputs, from every source: SEO plugin, theme, other plugins and Nomi MCP. Shows the types found and problems such as broken JSON.', 'risk' => 'read', 'cap' => 'edit_posts', 'input' => $post + ['url' => ['type' => 'string', 'description' => 'Instead of post_id: an address on this site, such as the home page.']], 'handler' => [self::class, 'page']],
            $base + ['name' => 'get_schema', 'label' => 'Get schema settings', 'description' => 'Read the schema set for one post: what the SEO plugin stores for it, and the JSON-LD blocks added with Nomi MCP.', 'risk' => 'read', 'cap' => 'edit_posts', 'input' => $post, 'required' => ['post_id'], 'handler' => [self::class, 'get']],
            $base + ['name' => 'save_custom_schema', 'label' => 'Save custom schema', 'description' => 'Add a JSON-LD block to a post, or replace one by its id. Nomi MCP prints it in the page head. Use it for what the SEO plugin does not make, such as FAQPage, HowTo, Event or Product details; do not repeat a type the plugin already outputs.', 'risk' => 'write', 'cap' => 'edit_posts', 'input' => $post + ['id' => ['type' => 'string', 'description' => 'ID of the block to replace. Leave out to add one.'], 'schema' => ['type' => 'object', 'description' => 'One schema.org object, such as {"@type": "FAQPage", "mainEntity": [ … ]}. "@context" is added when missing.']], 'required' => ['post_id', 'schema'], 'handler' => [self::class, 'saveCustom']],
            $base + ['name' => 'remove_custom_schema', 'label' => 'Remove custom schema', 'description' => 'Remove a JSON-LD block that was added with Nomi MCP.', 'risk' => 'write', 'cap' => 'edit_posts', 'input' => $post + ['id' => ['type' => 'string']], 'required' => ['post_id', 'id'], 'handler' => [self::class, 'removeCustom']],
        ];

        if (\in_array($plugin, ['rank_math', 'aioseo', 'seopress'], true) && self::pluginReady($plugin)) {
            $label = Providers::label($plugin);
            $types = $plugin === 'aioseo' ? ['default', 'off'] : ($plugin === 'seopress' ? self::SP_TYPES : null);

            $tools[] = $base + ['name' => 'set_schema_type', 'label' => 'Set schema type', 'description' => $plugin === 'aioseo' ? 'Switch All in One SEO\'s default schema for a post on ("default") or off. Its type comes from the post type\'s settings in All in One SEO.' : "Set the schema type {$label} outputs for a post. \"off\" (Rank Math) or \"none\" (SEOPress) takes the post's own schema away.", 'risk' => 'write', 'cap' => 'edit_posts', 'input' => $post + ['type' => ['type' => 'string', 'description' => $plugin === 'rank_math' ? 'A schema.org type Rank Math has, such as Article, BlogPosting, NewsArticle, Product, Recipe, Event, Course, JobPosting, Service, Book, Person, VideoObject, SoftwareApplication, or "off".' : 'The type.'] + ($types ? ['enum' => $types] : []), 'row' => ['type' => 'integer', 'minimum' => 0, 'description' => 'SEOPress: which of the post\'s schemas, from 0. Leave out for a new one.']], 'required' => ['post_id', 'type'], 'handler' => [self::class, 'setType']];

            if ($plugin !== 'aioseo') {
                $tools[] = $base + ['name' => 'update_schema_fields', 'label' => 'Update schema fields', 'description' => "Fill in the fields of a post's schema in {$label}, such as headline, price or event dates. What you send is merged in. Copy field names from find_schema_examples.", 'risk' => 'write', 'cap' => 'edit_posts', 'input' => $post + ['fields' => ['type' => 'object'], 'type' => ['type' => 'string', 'description' => 'Rank Math: which of the post\'s schemas, by type. Leave out for the main one.'], 'row' => ['type' => 'integer', 'minimum' => 0, 'description' => 'SEOPress: which schema, from 0.']], 'required' => ['post_id', 'fields'], 'handler' => [self::class, 'setFields']];
                if ($plugin === 'seopress') {
                    $tools[] = $base + ['name' => 'list_schema_fields', 'label' => 'List schema fields', 'description' => 'List every field one SEOPress schema type has, with the kind of value each takes (text, number, date as YYYY-MM-DD, time as HH:MM, url, image URL, list), to use with update_schema_fields. The names differ from the type: "articles" fields start with article_, "products" with product_.', 'risk' => 'read', 'cap' => 'edit_posts', 'input' => ['type' => ['type' => 'string', 'enum' => array_keys(self::SP_FIELDS)]], 'required' => ['type'], 'handler' => [self::class, 'fields']];
                }

                $tools[] = $base + ['name' => 'find_schema_examples', 'label' => 'Find schema examples', 'description' => "Find posts that already have a schema of one type in {$label}, and show what is stored, so the same field names can be used.", 'risk' => 'read', 'cap' => 'edit_posts', 'input' => ['type' => ['type' => 'string'], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5, 'default' => 2]], 'required' => ['type'], 'handler' => [self::class, 'examples']];
            }

            $tools[] = $base + ['name' => 'list_schema_templates', 'label' => 'List schema templates', 'description' => "List the schema templates of {$label} that apply to many posts at once, and the default schema type of each post type.", 'risk' => 'read', 'cap' => 'edit_posts', 'input' => [], 'handler' => [self::class, 'templates']];
        }

        return $tools;
    }

    // Any site.

    public static function page(array $in)
    {
        if (!empty($in['post_id'])) {
            $post = get_post((int) $in['post_id']);

            if (!$post || !current_user_can('read_post', $post->ID)) {
                return new WP_Error('nomimcp_not_found', __('Post not found.', 'nomimcp'));
            }

            if ($post->post_status !== 'publish' || $post->post_password !== '') {
                return new WP_Error('nomimcp_schema_private', __('Only a published page without a password can be read as visitors see it. Use get_schema for what is set.', 'nomimcp'));
            }

            $url = (string) get_permalink($post);
        } else {
            $url = trim((string) ($in['url'] ?? ''));
            $url = $url === '' ? home_url('/') : ($url[0] === '/' ? home_url($url) : $url);

            if (strpos($url, home_url()) !== 0) {
                return new WP_Error('nomimcp_schema_url', __('Only addresses on this site can be read.', 'nomimcp'));
            }
        }

        $response = wp_remote_get($url, ['timeout' => 15, 'sslverify' => apply_filters('https_local_ssl_verify', false), 'headers' => ['Cache-Control' => 'no-cache']]);

        if (is_wp_error($response)) {
            /* translators: %s: error */
            return new WP_Error('nomimcp_schema_fetch', sprintf(__('The page could not be loaded: %s', 'nomimcp'), $response->get_error_message()));
        }

        $html = (string) wp_remote_retrieve_body($response);

        preg_match_all('#<script\b[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $found);

        $blocks = [];
        $types  = [];
        $issues = [];

        foreach ($found[1] as $i => $json) {
            $data = json_decode(trim($json), true);

            if (!\is_array($data)) {
                /* translators: %d: block number */
                $issues[] = sprintf(__('Block %d is not valid JSON, so search engines ignore it.', 'nomimcp'), $i + 1);

                continue;
            }

            $own = self::types($data);

            if (empty($data['@context']) && empty($data[0]['@context'] ?? null)) {
                /* translators: %d: block number */
                $issues[] = sprintf(__('Block %d has no "@context".', 'nomimcp'), $i + 1);
            }

            $types    = array_merge($types, $own);
            $blocks[] = ['types' => $own, 'json' => \strlen($json) > 4000 ? mb_strcut(trim($json), 0, 4000) . '…' : json_decode(trim($json), true)];
        }

        $counts = array_count_values($types);

        foreach (['Organization', 'WebSite', 'BreadcrumbList', 'Article', 'Product', 'FAQPage', 'LocalBusiness'] as $single) {
            if (($counts[$single] ?? 0) > 1) {
                /* translators: %s: schema type */
                $issues[] = sprintf(__('%s is output more than once; two plugins may be adding it.', 'nomimcp'), $single);
            }
        }

        return ['url' => $url, 'status' => (int) wp_remote_retrieve_response_code($response), 'types' => array_values(array_unique($types)), 'blocks' => $blocks, 'issues' => $issues, 'seo_plugin' => Providers::label(Providers::active()) ?: null, 'note' => $blocks ? 'Google\'s Rich Results Test shows which of these can give rich results.' : 'This page outputs no structured data.'];
    }

    public static function get(array $in)
    {
        $post = self::post($in, false);

        if (is_wp_error($post)) {
            return $post;
        }

        $plugin = Providers::active();
        $out    = ['post_id' => $post->ID, 'seo_plugin' => Providers::label($plugin) ?: null];

        if ($plugin === 'rank_math') {
            $out['rank_math'] = ['schemas' => self::rmEntries($post->ID), 'default_type' => self::rmDefault($post->ID)];
        } elseif ($plugin === 'aioseo' && self::pluginReady('aioseo')) {
            $schema            = self::aioSchema($post->ID);
            $out['aioseo']     = ['default_enabled' => ($schema['default']['isEnabled'] ?? true) !== false, 'default_type' => self::aioDefaultType($post->post_type), 'custom_graphs' => array_values(array_map(static fn ($graph) => (string) ($graph['graphName'] ?? ($graph['type'] ?? '')), (array) ($schema['graphs'] ?? [])))];
        } elseif ($plugin === 'seopress') {
            $out['seopress'] = ['schemas' => self::spRows($post->ID), 'note' => 'Each schema is one row; its fields are stored under "_seopress_pro_rich_snippets_…" names.'];
        }

        $out['custom'] = self::custom($post->ID);

        return $out;
    }

    public static function saveCustom(array $in)
    {
        $post = self::post($in, true);

        if (is_wp_error($post)) {
            return $post;
        }

        $schema = self::validate((array) ($in['schema'] ?? []));

        if (is_wp_error($schema)) {
            return $schema;
        }

        $blocks = self::custom($post->ID);
        $id     = (string) ($in['id'] ?? '');

        if ($id !== '' && !\in_array($id, array_column($blocks, 'id'), true)) {
            return new WP_Error('nomimcp_not_found', __('No custom schema with this id on the post.', 'nomimcp'));
        }

        Recorder::snapshotMeta($post->ID, [self::CUSTOM_META]);

        if ($id === '') {
            $id       = substr(md5(uniqid('', true)), 0, 8);
            $blocks[] = ['id' => $id, 'schema' => $schema];
        } else {
            foreach ($blocks as $i => $block) {
                if ($block['id'] === $id) {
                    $blocks[$i]['schema'] = $schema;
                }
            }
        }

        update_post_meta($post->ID, self::CUSTOM_META, wp_slash(wp_json_encode(array_values($blocks))));

        return ['post_id' => $post->ID, 'id' => $id, 'types' => self::types($schema), 'note' => 'Check it with get_page_schema once the post is published.', '_summary' => sprintf('Saved %s schema on "%s"', implode(', ', self::types($schema)), $post->post_title)];
    }

    public static function removeCustom(array $in)
    {
        $post = self::post($in, true);

        if (is_wp_error($post)) {
            return $post;
        }

        $blocks = self::custom($post->ID);
        $left   = array_values(array_filter($blocks, static fn ($block) => $block['id'] !== (string) ($in['id'] ?? '')));

        if (\count($left) === \count($blocks)) {
            return new WP_Error('nomimcp_not_found', __('No custom schema with this id on the post.', 'nomimcp'));
        }

        Recorder::snapshotMeta($post->ID, [self::CUSTOM_META]);

        if ($left) {
            update_post_meta($post->ID, self::CUSTOM_META, wp_slash(wp_json_encode($left)));
        } else {
            delete_post_meta($post->ID, self::CUSTOM_META);
        }

        return ['post_id' => $post->ID, 'removed' => (string) $in['id'], '_summary' => sprintf('Removed custom schema from "%s"', $post->post_title)];
    }

    /**
     * Print the custom blocks of the page being shown.
     */
    public static function printCustom(): void
    {
        if (!is_singular()) {
            return;
        }

        foreach (self::custom((int) get_queried_object_id()) as $block) {
            // The flags keep "</script>" and HTML out of the output, whatever the values hold.
            echo "<script type=\"application/ld+json\" class=\"nomimcp-schema\">" . wp_json_encode($block['schema'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
    }

    // SEO plugins.

    public static function setType(array $in)
    {
        $post   = self::post($in, true);
        $plugin = Providers::active();
        $type   = trim((string) ($in['type'] ?? ''));

        if (is_wp_error($post)) {
            return $post;
        }

        if ($plugin === 'rank_math') {
            $keys = self::rmKeys($post->ID);

            if ($type === 'off') {
                Recorder::snapshotMeta($post->ID, array_merge($keys, ['rank_math_rich_snippet']));

                foreach ($keys as $key) {
                    delete_post_meta($post->ID, $key);
                }

                delete_post_meta($post->ID, 'rank_math_rich_snippet');
            } else {
                if (!preg_match('/^[A-Z][A-Za-z]+$/', $type)) {
                    return new WP_Error('nomimcp_schema_type', __('Give a schema.org type such as Article or Product, or "off".', 'nomimcp'));
                }

                $key = 'rank_math_schema_' . $type;

                Recorder::snapshotMeta($post->ID, array_unique(array_merge($keys, [$key])));

                // One main schema per post: the new type takes the place of the others.
                foreach ($keys as $old) {
                    if ($old !== $key && strpos($old, 'rank_math_schema_') === 0) {
                        delete_post_meta($post->ID, $old);
                    }
                }

                $entry = get_post_meta($post->ID, $key, true);
                $entry = \is_array($entry) ? $entry : [];

                update_post_meta($post->ID, $key, wp_slash(array_merge($entry, ['@type' => $type, 'metadata' => array_merge((array) ($entry['metadata'] ?? []), ['type' => 'template', 'title' => $type, 'isPrimary' => '1'])])));
            }

            return self::get(['post_id' => $post->ID]) + ['_summary' => sprintf('Set the Rank Math schema of "%s" to %s', $post->post_title, $type)];
        }

        if ($plugin === 'aioseo') {
            if (!\in_array($type, ['default', 'off'], true)) {
                return new WP_Error('nomimcp_schema_type', __('All in One SEO takes "default" or "off".', 'nomimcp'));
            }

            $schema = self::aioSchema($post->ID);

            Recorder::snapshot('aioseo_schema', $post->ID, 'update', ['schema' => $schema]);

            $schema['default']              = (array) ($schema['default'] ?? []);
            $schema['default']['isEnabled'] = $type !== 'off';

            $saved = self::aioSave($post->ID, $schema);

            return is_wp_error($saved) ? $saved : self::get(['post_id' => $post->ID]) + ['_summary' => sprintf('Switched the All in One SEO schema of "%s" %s', $post->post_title, $type === 'off' ? 'off' : 'on')];
        }

        if ($plugin === 'seopress') {
            if (!\in_array($type, self::SP_TYPES, true)) {
                /* translators: %s: types */
                return new WP_Error('nomimcp_schema_type', sprintf(__('SEOPress types are: %s.', 'nomimcp'), implode(', ', self::SP_TYPES)));
            }

            $rows = self::spRows($post->ID);
            $row  = isset($in['row']) ? (int) $in['row'] : \count($rows);

            Recorder::snapshotMeta($post->ID, [self::SP_ROWS, self::SP_TYPE]);

            if ($type === 'none') {
                if (isset($rows[$row])) {
                    array_splice($rows, $row, 1);
                }
            } elseif (isset($rows[$row])) {
                if (($rows[$row][self::SP_TYPE] ?? '') !== $type) {
                    $rows[$row] = [self::SP_TYPE => $type];
                }
            } else {
                $rows[] = [self::SP_TYPE => $type];
            }

            self::spStore($post->ID, $rows);

            return self::get(['post_id' => $post->ID]) + ['_summary' => sprintf('Set an SEOPress schema of "%s" to %s', $post->post_title, $type)];
        }

        return self::noPlugin();
    }

    public static function setFields(array $in)
    {
        $post   = self::post($in, true);
        $plugin = Providers::active();
        $fields = (array) ($in['fields'] ?? []);

        if (is_wp_error($post)) {
            return $post;
        }

        if (!$fields) {
            return new WP_Error('nomimcp_missing', __('Send the fields to fill in.', 'nomimcp'));
        }

        // Saved as post meta, which WordPress does not filter by itself.
        $fields = map_deep($fields, static fn ($value) => \is_string($value) ? wp_kses_post($value) : $value);

        if ($plugin === 'rank_math') {
            $keys = array_values(array_filter(self::rmKeys($post->ID), static fn ($key) => strpos($key, 'rank_math_schema_') === 0));
            $key  = !empty($in['type']) ? 'rank_math_schema_' . preg_replace('/[^A-Za-z]/', '', (string) $in['type']) : ($keys[0] ?? '');

            if ($key === '' || !\in_array($key, $keys, true)) {
                return new WP_Error('nomimcp_schema_none', __('The post has no Rank Math schema of this type. Set one with set_schema_type first.', 'nomimcp'));
            }

            Recorder::snapshotMeta($post->ID, [$key]);

            $entry = (array) get_post_meta($post->ID, $key, true);

            unset($fields['@type'], $fields['metadata']);

            update_post_meta($post->ID, $key, wp_slash(self::merge($entry, $fields)));

            return self::get(['post_id' => $post->ID]) + ['_summary' => sprintf('Filled in the Rank Math schema of "%s"', $post->post_title)];
        }

        if ($plugin === 'seopress') {
            $rows = self::spRows($post->ID);
            $row  = (int) ($in['row'] ?? 0);

            if (!isset($rows[$row])) {
                return new WP_Error('nomimcp_schema_none', __('The post has no SEOPress schema at this row. Set one with set_schema_type first.', 'nomimcp'));
            }

            Recorder::snapshotMeta($post->ID, [self::SP_ROWS, self::SP_TYPE]);

            foreach ($fields as $name => $value) {
                $name = (string) $name;
                $name = strpos($name, '_seopress_pro_rich_snippets_') === 0 ? $name : '_seopress_pro_rich_snippets_' . $name;

                // This one field holds a <script> element that SEOPress prints as it is.
                if ($name === '_seopress_pro_rich_snippets_custom') {
                    return new WP_Error('nomimcp_schema_fields', __('AI apps cannot write the custom script field of SEOPress. Use save_custom_schema instead.', 'nomimcp'));
                }

                if ($name !== self::SP_TYPE) {
                    $rows[$row][$name] = $value;
                }
            }

            self::spStore($post->ID, $rows);

            return self::get(['post_id' => $post->ID]) + ['_summary' => sprintf('Filled in an SEOPress schema of "%s"', $post->post_title)];
        }

        return new WP_Error('nomimcp_schema_fields', __('The active SEO plugin does not take schema fields here. Use save_custom_schema instead.', 'nomimcp'));
    }

    public static function fields(array $in)
    {
        $type = (string) ($in['type'] ?? '');

        if (!isset(self::SP_FIELDS[$type])) {
            /* translators: %s: type names */
            return new WP_Error('nomimcp_schema_type', sprintf(__('SEOPress types are: %s.', 'nomimcp'), implode(', ', array_keys(self::SP_FIELDS))));
        }

        [$stem, $names] = self::SP_FIELDS[$type];
        $fields         = [];

        foreach (explode(' ', $names) as $name) {
            $field    = $stem . $name;
            $fields[] = ['name' => $field, 'key' => '_seopress_pro_rich_snippets_' . $field, 'value' => self::spFormat($field)];
        }

        return ['type' => $type, 'fields' => $fields, 'note' => 'Set the type first with set_schema_type, then send fields by name or key to update_schema_fields. Lists (FAQ questions, how-to steps) are easier to check against find_schema_examples.'];
    }

    public static function examples(array $in)
    {
        global $wpdb;

        $plugin = Providers::active();
        $type   = trim((string) ($in['type'] ?? ''));
        $limit  = min(5, max(1, (int) ($in['limit'] ?? 2)));
        $out    = [];

        if ($plugin === 'rank_math') {
            $rows = $wpdb->get_results($wpdb->prepare("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY meta_id DESC LIMIT %d", 'rank_math_schema_' . preg_replace('/[^A-Za-z]/', '', $type), $limit * 3)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

            foreach ($rows as $row) {
                if (\count($out) < $limit && current_user_can('read_post', (int) $row->post_id)) {
                    $out[] = ['post_id' => (int) $row->post_id, 'title' => get_the_title((int) $row->post_id), 'schema' => maybe_unserialize($row->meta_value)];
                }
            }
        } elseif ($plugin === 'seopress') {
            $rows = $wpdb->get_results($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s ORDER BY meta_id DESC LIMIT %d", self::SP_ROWS, '%' . $wpdb->esc_like('"' . $type . '"') . '%', $limit * 3)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

            foreach ($rows as $row) {
                foreach (self::spRows((int) $row->post_id) as $schema) {
                    if (\count($out) < $limit && ($schema[self::SP_TYPE] ?? '') === $type && current_user_can('read_post', (int) $row->post_id)) {
                        $out[] = ['post_id' => (int) $row->post_id, 'title' => get_the_title((int) $row->post_id), 'schema' => array_filter($schema, static fn ($value) => $value !== '' && $value !== [])];
                    }
                }
            }
        } else {
            return self::noPlugin();
        }

        return ['type' => $type, 'examples' => $out, 'note' => $out ? 'Use the same field names, with this post\'s own values.' : 'No post has this schema type yet. Fill one in with the SEO plugin\'s schema box once, or use save_custom_schema with schema.org properties.'];
    }

    public static function templates()
    {
        $plugin = Providers::active();
        $types  = [];

        foreach (get_post_types(['public' => true], 'names') as $postType) {
            if ($postType === 'attachment') {
                continue;
            }

            if ($plugin === 'rank_math' && class_exists('\RankMath\Helper')) {
                $types[$postType] = (string) \RankMath\Helper::get_settings("titles.pt_{$postType}_default_rich_snippet");
            } elseif ($plugin === 'aioseo') {
                $types[$postType] = self::aioDefaultType($postType);
            }
        }

        $templates = [];
        $postType  = $plugin === 'seopress' ? 'seopress_schemas' : ($plugin === 'rank_math' ? 'rank_math_schema' : '');

        if ($postType !== '' && post_type_exists($postType)) {
            foreach (get_posts(['post_type' => $postType, 'post_status' => 'publish', 'numberposts' => 100]) as $template) {
                if (!current_user_can('edit_post', $template->ID)) {
                    continue;
                }

                $templates[] = ['id' => $template->ID, 'title' => $template->post_title, 'type' => (string) get_post_meta($template->ID, $plugin === 'seopress' ? '_seopress_pro_rich_snippets_type' : 'rank_math_schema_type', true)];
            }
        }

        return ['seo_plugin' => Providers::label($plugin), 'default_types' => (object) array_filter($types), 'templates' => $templates, 'note' => 'Defaults and templates are changed in the SEO plugin\'s settings; a post\'s own schema, set with set_schema_type, comes before them.'];
    }

    /**
     * @param null|true|WP_Error $result
     *
     * @return null|true|WP_Error
     */
    public static function revert($result, string $type, string $objectId, string $action, array $data)
    {
        if ($result !== null || $type !== 'aioseo_schema') {
            return $result;
        }

        return self::aioSave((int) $objectId, (array) $data['schema']);
    }

    // Shared.

    /**
     * @return \WP_Post|WP_Error
     */
    private static function post(array $in, bool $forWrite)
    {
        $post = get_post((int) ($in['post_id'] ?? 0));

        if (!$post || $post->post_status === 'trash' || !current_user_can($forWrite ? 'edit_post' : 'read_post', $post->ID)) {
            return new WP_Error('nomimcp_not_found', __('Post not found, or your role may not edit it.', 'nomimcp'));
        }

        return $post;
    }

    /**
     * @return array|WP_Error
     */
    private static function validate(array $schema)
    {
        if (empty($schema['@type']) && empty($schema['@graph'])) {
            return new WP_Error('nomimcp_schema_invalid', __('A schema needs "@type", such as FAQPage or Event.', 'nomimcp'));
        }

        foreach (self::types($schema) as $type) {
            if (!preg_match('/^[A-Z][A-Za-z]+$/', $type)) {
                /* translators: %s: type */
                return new WP_Error('nomimcp_schema_invalid', sprintf(__('"%s" is not a schema.org type name.', 'nomimcp'), $type));
            }
        }

        $schema = ['@context' => 'https://schema.org'] + $schema;

        if (\strlen((string) wp_json_encode($schema)) > self::MAX_CUSTOM) {
            return new WP_Error('nomimcp_schema_big', __('The schema is larger than 20 KB.', 'nomimcp'));
        }

        return $schema;
    }

    /**
     * @return string[] Every "@type" in a schema, at any depth.
     */
    private static function types(array $data): array
    {
        $types = [];

        foreach ($data as $key => $value) {
            if ($key === '@type') {
                $types = array_merge($types, array_map('strval', (array) $value));
            } elseif (\is_array($value)) {
                $types = array_merge($types, self::types($value));
            }
        }

        return array_values(array_unique($types));
    }

    /**
     * @return array<int,array{id:string,schema:array}>
     */
    private static function custom(int $postId): array
    {
        $raw    = get_post_meta($postId, self::CUSTOM_META, true);
        $blocks = \is_string($raw) ? json_decode($raw, true) : $raw;

        return \is_array($blocks) ? array_values(array_filter($blocks, static fn ($block) => \is_array($block) && isset($block['id'], $block['schema']) && \is_array($block['schema']))) : [];
    }

    private static function merge(array $base, array $changes): array
    {
        foreach ($changes as $key => $value) {
            if ($value === null) {
                unset($base[$key]);
            } elseif (\is_array($value) && !array_is_list($value) && isset($base[$key]) && \is_array($base[$key])) {
                $base[$key] = self::merge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    private static function pluginReady(string $plugin): bool
    {
        switch ($plugin) {
            case 'aioseo':
                return class_exists('\AIOSEO\Plugin\Common\Models\Post');

            case 'seopress':
                return \defined('SEOPRESS_PRO_VERSION');

            default:
                return \defined('RANK_MATH_VERSION');
        }
    }

    private static function noPlugin(): WP_Error
    {
        return new WP_Error('nomimcp_schema_plugin', __('The active SEO plugin has no schema tools here. Use save_custom_schema instead.', 'nomimcp'));
    }

    // Rank Math.

    /**
     * @return string[] The post's Rank Math schema meta keys.
     */
    private static function rmKeys(int $postId): array
    {
        return array_values(array_filter(array_keys((array) get_post_meta($postId)), static fn ($key) => \is_string($key) && (strpos($key, 'rank_math_schema_') === 0 || strpos($key, 'rank_math_shortcode_schema_') === 0)));
    }

    private static function rmEntries(int $postId): array
    {
        $out = [];

        foreach (self::rmKeys($postId) as $key) {
            $entry = get_post_meta($postId, $key, true);

            if (\is_array($entry)) {
                $out[] = ['type' => (string) ($entry['@type'] ?? substr($key, 17)), 'main' => !empty($entry['metadata']['isPrimary']), 'fields' => array_diff_key($entry, ['metadata' => true])];
            }
        }

        return $out;
    }

    private static function rmDefault(int $postId): string
    {
        try {
            return class_exists('\RankMath\Helper') && method_exists('\RankMath\Helper', 'get_default_schema_type') ? (string) \RankMath\Helper::get_default_schema_type($postId) : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    // All in One SEO.

    private static function aioSchema(int $postId): array
    {
        try {
            $model  = \AIOSEO\Plugin\Common\Models\Post::getPost($postId);
            $schema = \is_string($model->schema ?? null) ? json_decode($model->schema, true) : (array) ($model->schema ?? []);
        } catch (\Throwable $e) {
            $schema = [];
        }

        return \is_array($schema) ? json_decode((string) wp_json_encode($schema), true) : [];
    }

    /**
     * @return true|WP_Error
     */
    private static function aioSave(int $postId, array $schema)
    {
        try {
            $model = \AIOSEO\Plugin\Common\Models\Post::getPost($postId);

            if (empty($model->post_id)) {
                $model->post_id = $postId;
            }

            $model->schema = wp_json_encode($schema);
            $model->save();
        } catch (\Throwable $e) {
            return new WP_Error('nomimcp_schema_save', $e->getMessage());
        }

        return true;
    }

    private static function aioDefaultType(string $postType): string
    {
        try {
            return (string) aioseo()->dynamicOptions->searchAppearance->postTypes->{$postType}->schemaType;
        } catch (\Throwable $e) {
            return '';
        }
    }

    // SEOPress.

    private static function spFormat(string $field): string
    {
        if (\in_array($field, self::SP_LISTS, true)) {
            return 'list';
        }

        foreach (['_total_time' => 'duration', '_prep_time' => 'duration', '_cook_time' => 'duration', '_width' => 'number', '_height' => 'number', '_date' => 'date', '_time' => 'time', '_img' => 'image URL', '_logo' => 'image URL', '_date_posted' => 'date', '_valid_through' => 'date', '_url' => 'url', '_website' => 'url', '_menu' => 'url', '_same_as' => 'url', '_lat' => 'number', '_lon' => 'number'] as $end => $format) {
            if (substr($field, -\strlen($end)) === $end) {
                return $format;
            }
        }

        return 'text';
    }

    private static function spRows(int $postId): array
    {
        $rows = get_post_meta($postId, self::SP_ROWS, true);

        return \is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    private static function spStore(int $postId, array $rows): void
    {
        $rows = array_values($rows);

        if ($rows) {
            update_post_meta($postId, self::SP_ROWS, wp_slash($rows));
            // The first schema's type is also kept on its own, as SEOPress's schema box does.
            update_post_meta($postId, self::SP_TYPE, (string) ($rows[0][self::SP_TYPE] ?? 'none'));
        } else {
            delete_post_meta($postId, self::SP_ROWS);
            delete_post_meta($postId, self::SP_TYPE);
        }
    }
}
