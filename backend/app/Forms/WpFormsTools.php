<?php

namespace NomiMCP\Forms;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * WPForms: forms, fields, notifications and confirmations, to read. Entries where WPForms stores them (paid versions).
 *
 * Its public helpers can be used by add-ons.
 */
final class WpFormsTools
{
    /**
     * Settings most field types take, as wpforms_edit_fields writes them.
     */
    private const COMMON_SETTINGS = [
        'label'             => 'Text shown with the field.',
        'description'       => 'Help text under the field.',
        'required'          => 'true to make the field required.',
        'size'              => 'small, medium or large.',
        'css'               => 'Extra CSS classes on the field wrapper.',
        'label_hide'        => '"1" hides the label.',
        'conditional_logic' => '"1" shows or hides the field by rules (paid versions).',
        'conditional_type'  => 'show or hide.',
        'conditionals'      => '[[{"field": "3", "operator": "==", "value": "Yes"}]]: rules in an inner list must all match, any inner list may match.',
    ];

    /**
     * Extra settings of the common field types. Other types: copy from a field of the same type.
     */
    private const TYPE_SETTINGS = [
        'text' => [
            'placeholder'   => 'Hint inside the empty box.',
            'default_value' => 'Prefilled value; smart tags work.',
            'limit_enabled' => '"1" limits the length.',
            'limit_count'   => 'The limit.',
            'limit_mode'    => 'characters or words.',
            'input_mask'    => 'Pattern such as (999) 999-9999.',
        ],
        'textarea' => [
            'placeholder'   => 'Hint inside the empty box.',
            'default_value' => 'Prefilled value.',
            'limit_enabled' => '"1" limits the length.',
            'limit_count'   => 'The limit.',
            'limit_mode'    => 'characters or words.',
        ],
        'email' => [
            'placeholder'   => 'Hint inside the empty box.',
            'default_value' => 'Prefilled value.',
            'confirmation'  => '"1" asks for the address twice.',
            'filter_type'   => 'allowlist or denylist.',
            'allowlist'     => 'Allowed addresses or domains, comma separated.',
            'denylist'      => 'Refused addresses or domains, comma separated.',
        ],
        'name' => [
            'format' => 'simple, first-last or first-middle-last.',
        ],
        'number' => [
            'placeholder'   => 'Hint inside the empty box.',
            'default_value' => 'Prefilled number.',
        ],
        'number-slider' => [
            'min'           => 'Lowest value.',
            'max'           => 'Highest value.',
            'step'          => 'Step between values.',
            'default_value' => 'Starting value.',
        ],
        'phone' => [
            'format'      => 'smart (any country), us or international.',
            'placeholder' => 'Hint inside the empty box.',
        ],
        'url' => [
            'placeholder'   => 'Hint inside the empty box.',
            'default_value' => 'Prefilled address.',
        ],
        'hidden' => [
            'default_value' => 'The value sent; smart tags such as {page_id} work.',
        ],
        'select' => [
            'choices'     => '["A", "B"] or [{"label": "A", "value": "a"}].',
            'multiple'    => '"1" lets visitors pick several.',
            'style'       => 'classic or modern.',
            'placeholder' => 'Text of the empty first option.',
        ],
        'radio' => [
            'choices'        => '["A", "B"] or [{"label": "A", "value": "a", "image": "https://…"}].',
            'choices_images' => '"1" shows the choice images.',
            'input_columns'  => 'Empty for one column, "2", "3" or "inline".',
        ],
        'checkbox' => [
            'choices'        => '["A", "B"] or [{"label": "A", "value": "a", "image": "https://…"}].',
            'choices_images' => '"1" shows the choice images.',
            'input_columns'  => 'Empty for one column, "2", "3" or "inline".',
            'choice_limit'   => 'Most choices a visitor may tick.',
        ],
        'gdpr-checkbox' => [
            'choices' => 'One choice: the agreement text.',
        ],
        'address' => [
            'scheme' => 'us or international.',
        ],
        'date-time' => [
            'format'    => 'date-time, date or time.',
            'date_type' => 'datepicker or dropdown.',
        ],
        'file-upload' => [
            'extensions'      => 'Allowed extensions, comma separated, such as jpg,png,pdf.',
            'max_size'        => 'Largest file in MB.',
            'max_file_number' => 'Most files per entry.',
            'style'           => 'modern or classic.',
        ],
        'html' => [
            'code' => 'The HTML to show.',
        ],
        'rating' => [
            'scale' => 'How many icons.',
            'icon'  => 'star, heart, thumb or smiley.',
        ],
    ];

    public static function tools(): array
    {
        $id = ['id' => ['type' => 'integer', 'description' => 'Form ID.']];

        return [
            [
                'name'        => 'wpforms_check_setup',
                'label'       => 'Check WPForms setup',
                'description' => 'Check WPForms before working with it: version, free or paid edition and licence, whether entries are stored on this site, how many forms there are (and in the trash), how many entries, how many field types are available or locked, and which WPForms permissions you have.',
                'group'       => 'WPForms',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => [],
                'handler'     => [self::class, 'checkSetup'],
            ],
            [
                'name'        => 'wpforms_list_forms',
                'label'       => 'List WPForms forms',
                'description' => 'List WPForms forms, last changed first, with their shortcode and how many entries each has stored (null where WPForms does not store entries). "status": "trash" lists trashed forms, to restore or delete them. "search" looks in the title. Paged with "per_page" (max 100) and "page"; "total" counts every match.',
                'group'       => 'WPForms',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => [
                    'status'   => ['type' => 'string', 'enum' => ['publish', 'trash', 'any'], 'default' => 'publish'],
                    'search'   => ['type' => 'string', 'description' => 'Part of the form title.'],
                    'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50],
                    'page'     => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                ],
                'handler'     => [self::class, 'list'],
            ],
            ['name' => 'wpforms_get_form', 'label' => 'Get WPForms form', 'description' => 'Get a form: fields, settings, notifications and confirmations.', 'group' => 'WPForms', 'risk' => 'read', 'cap' => 'edit_posts', 'input' => $id, 'required' => ['id'], 'handler' => [self::class, 'get']],
            [
                'name'        => 'wpforms_list_entries',
                'label'       => 'List WPForms entries',
                'description' => 'List the entries of a form, newest first, 50 at most per page, with the total. Narrow down with "status", "read", "starred", "search" (text in any answer) and "from"/"to" dates (YYYY-MM-DD, site time). Needs a paid WPForms version; the free one does not store entries.',
                'group'       => 'WPForms',
                'risk'        => 'read',
                'cap'         => 'manage_options',
                'input'       => $id + [
                    'status'   => [
                        'type'        => 'string',
                        'enum'        => ['active', 'spam', 'trash', 'partial', 'any'],
                        'default'     => 'active',
                        'description' => '"partial" is entries saved but not submitted.',
                    ],
                    'read'     => ['type' => 'boolean'],
                    'starred'  => ['type' => 'boolean'],
                    'search'   => ['type' => 'string'],
                    'from'     => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'to'       => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
                    'page'     => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                ],
                'required'    => ['id'],
                'handler'     => [self::class, 'entries'],
            ],
            [
                'name'        => 'wpforms_list_field_types',
                'label'       => 'List WPForms field types',
                'description' => 'List the field types this WPForms version has, with the settings each one takes.',
                'group'       => 'WPForms',
                'risk'        => 'read',
                'cap'         => self::hasOwnCaps() ? 'wpforms_edit_forms' : 'manage_options',
                'input'       => [],
                'required'    => [],
                'handler'     => [self::class, 'fieldTypes'],
            ],
            [
                'name'        => 'wpforms_get_field_type',
                'label'       => 'Get WPForms field type',
                'description' => 'Show how to set up one field type before adding it: its name and group, whether this edition has it, the settings it takes, and a field of that type copied from a form on this site when there is one.',
                'group'       => 'WPForms',
                'risk'        => 'read',
                'cap'         => self::hasOwnCaps() ? 'wpforms_edit_forms' : 'manage_options',
                'input'       => ['type' => ['type' => 'string', 'description' => 'A type from wpforms_list_field_types, such as "select" or "file-upload".']],
                'required'    => ['type'],
                'handler'     => [self::class, 'fieldType'],
            ],
            [
                'name'        => 'wpforms_get_entry',
                'label'       => 'Get WPForms entry',
                'description' => 'Read one entry with every value. "include_notes" adds the notes your team wrote on it. The visitor\'s IP address and browser are not returned. Needs a paid WPForms version.',
                'group'       => 'WPForms',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => ['entry_id' => ['type' => 'integer'], 'include_notes' => ['type' => 'boolean', 'default' => false]],
                'required'    => ['entry_id'],
                'handler'     => [self::class, 'getEntry'],
            ],
        ];
    }

    public static function checkSetup(): array
    {
        global $wpdb;

        $wpforms = wpforms();
        $pro     = method_exists($wpforms, 'is_pro') && $wpforms->is_pro();
        $counts  = wp_count_posts('wpforms');
        $stores  = self::storesEntries();
        $types   = self::fieldTypes()['field_types'];
        $user    = wp_get_current_user();
        $caps    = array_keys(array_filter((array) $user->allcaps));
        $total   = $stores ? (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $wpdb->prefix . 'wpforms_entries')) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery

        return [
            'active'              => true,
            'version'             => \defined('WPFORMS_VERSION') ? (string) WPFORMS_VERSION : '',
            'edition'             => $pro ? 'pro' : 'lite',
            'license'             => \function_exists('wpforms_get_license_type') ? (string) wpforms_get_license_type() : '',
            'stores_entries'      => $stores,
            'forms'               => ['published' => (int) ($counts->publish ?? 0), 'trash' => (int) ($counts->trash ?? 0)],
            'entries_stored'      => $total,
            'field_types'         => \count($types),
            'locked_field_types'  => array_values(array_map(static fn ($type) => $type['type'], array_filter($types, static fn ($type) => !empty($type['pro'])))),
            'own_capabilities'    => self::hasOwnCaps(),
            'your_wpforms_caps'   => array_values(array_filter($caps, static fn ($cap) => strpos((string) $cap, 'wpforms_') === 0)),
            'note'                => $stores ? 'Entries are stored here: use the wpforms_*_entry tools.' : 'Entries are not stored on this site; they are only emailed. The entry tools will refuse.',
        ];
    }

    public static function list(array $in = []): array
    {
        global $wpdb;

        $status  = \in_array($in['status'] ?? '', ['trash', 'any'], true) ? (string) $in['status'] : 'publish';
        $perPage = min(100, max(1, (int) ($in['per_page'] ?? 50)));
        $args    = [
            'post_type'              => 'wpforms',
            'post_status'            => $status === 'any' ? ['publish', 'draft', 'pending', 'private', 'trash'] : $status,
            's'                      => sanitize_text_field((string) ($in['search'] ?? '')),
            'search_columns'         => ['post_title'],
            'posts_per_page'         => $perPage,
            'paged'                  => max(1, (int) ($in['page'] ?? 1)),
            'orderby'                => 'modified',
            'order'                  => 'DESC',
            'update_post_term_cache' => false,
        ];
        $query   = new \WP_Query($args);
        $forms   = (array) $query->posts;

        // When WPForms limits who sees which forms, follow it.
        if (\function_exists('wpforms_current_user_can')) {
            $forms = array_values(array_filter($forms, static fn ($form) => wpforms_current_user_can('view_form_single', $form->ID)));
        }

        $stores = self::storesEntries();
        $counts = [];

        if ($forms && $stores) {
            $ids  = array_map(static fn ($form) => (int) $form->ID, $forms);
            $sql  = 'SELECT form_id, COUNT(*) AS n FROM %i WHERE form_id IN (' . implode(',', array_fill(0, \count($ids), '%d')) . ") AND status NOT IN ('spam', 'trash', 'partial', 'abandoned') GROUP BY form_id";
            $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge([$wpdb->prefix . 'wpforms_entries'], $ids))); // phpcs:ignore WordPress.DB

            foreach ((array) $rows as $row) {
                $counts[(int) $row->form_id] = (int) $row->n;
            }
        }

        $list = [];

        foreach ($forms as $form) {
            $list[] = [
                'id'        => (int) $form->ID,
                'title'     => $form->post_title,
                'status'    => $form->post_status,
                'shortcode' => '[wpforms id="' . $form->ID . '"]',
                'modified'  => $form->post_modified,
                'entries'   => $stores ? ($counts[(int) $form->ID] ?? 0) : null,
            ];
        }

        return ['forms' => $list, 'total' => (int) $query->found_posts];
    }

    public static function get(array $in)
    {
        $data = wpforms()->obj('form')->get((int) ($in['id'] ?? 0), ['content_only' => true]);

        if (!$data) {
            return new WP_Error('nomimcp_not_found', __('Form not found. Use wpforms_list_forms.', 'nomimcp'));
        }

        return ['id' => (int) $in['id'], 'title' => get_the_title((int) $in['id']), 'shortcode' => '[wpforms id="' . (int) $in['id'] . '"]', 'fields' => array_values((array) ($data['fields'] ?? [])), 'settings' => $data['settings'] ?? []];
    }

    public static function entries(array $in)
    {
        global $wpdb;

        if (!self::storesEntries()) {
            return new WP_Error('nomimcp_wpforms_lite', __('This WPForms version does not store entries. Entries are emailed only.', 'nomimcp'));
        }

        $formId = (int) ($in['id'] ?? 0);

        if (get_post_type($formId) !== 'wpforms') {
            return new WP_Error('nomimcp_not_found', __('Form not found. Use wpforms_list_forms.', 'nomimcp'));
        }

        $where = ['form_id = %d'];
        $args  = [$formId];

        // WPForms keeps normal entries with an empty status; payment entries carry the payment status.
        switch ((string) ($in['status'] ?? 'active')) {
            case 'spam':
            case 'trash':
                $where[] = 'status = %s';
                $args[]  = (string) $in['status'];
                break;
            case 'partial':
                $where[] = "status IN ('partial', 'abandoned')";
                break;
            case 'any':
                break;
            default:
                $where[] = "status NOT IN ('spam', 'trash', 'partial', 'abandoned')";
        }

        foreach (['read' => 'viewed', 'starred' => 'starred'] as $key => $column) {
            if (isset($in[$key])) {
                $where[] = $column . ' = %d';
                $args[]  = (int) (bool) $in[$key];
            }
        }

        foreach (['from' => ' 00:00:00', 'to' => ' 23:59:59'] as $key => $time) {
            if (empty($in[$key])) {
                continue;
            }

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $in[$key])) {
                /* translators: %s: input name */
                return new WP_Error('nomimcp_wpf_date', sprintf(__('"%s" must be a date like 2026-01-31.', 'nomimcp'), $key));
            }

            // Entry dates are stored in UTC; the dates given are in the site's time zone.
            $where[] = $key === 'from' ? 'date >= %s' : 'date <= %s';
            $args[]  = get_gmt_from_date($in[$key] . $time);
        }

        if (isset($in['search']) && trim((string) $in['search']) !== '') {
            $where[] = 'entry_id IN (SELECT entry_id FROM %i WHERE form_id = %d AND value LIKE %s)';
            array_push($args, $wpdb->prefix . 'wpforms_entry_fields', $formId, '%' . $wpdb->esc_like(trim((string) $in['search'])) . '%');
        }

        $perPage = min(50, max(1, (int) ($in['per_page'] ?? 20)));
        $offset  = (max(1, (int) ($in['page'] ?? 1)) - 1) * $perPage;
        $table   = $wpdb->prefix . 'wpforms_entries';
        $sql     = implode(' AND ', $where);
        $total   = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE {$sql}", $table, ...$args)); // phpcs:ignore WordPress.DB
        $query   = "SELECT entry_id, date, status, viewed, starred, fields FROM %i WHERE {$sql} ORDER BY entry_id DESC LIMIT %d OFFSET %d";
        $rows    = $wpdb->get_results($wpdb->prepare($query, $table, ...array_merge($args, [$perPage, $offset]))); // phpcs:ignore WordPress.DB
        $entries = [];

        foreach ((array) $rows as $row) {
            $fields = [];

            foreach ((array) json_decode((string) $row->fields, true) as $field) {
                $fields[$field['name'] ?? ('field_' . ($field['id'] ?? ''))] = $field['value'] ?? '';
            }

            $entries[] = [
                'entry_id' => (int) $row->entry_id,
                'date'     => $row->date,
                'status'   => (string) $row->status ?: 'active',
                'read'     => !empty($row->viewed),
                'starred'  => !empty($row->starred),
                'fields'   => $fields,
            ];
        }

        return ['entries' => $entries, 'total' => $total, 'page' => (int) ($offset / $perPage) + 1, 'per_page' => $perPage];
    }

    /**
     * WPForms adds its own capabilities only in some versions; without them, admins manage forms.
     */
    public static function hasOwnCaps(): bool
    {
        $role = get_role('administrator');

        return $role && $role->has_cap('wpforms_edit_forms');
    }

    public static function fieldTypes(): array
    {
        $types = [];

        // The builder's own list of field buttons, grouped as standard, fancy and payment fields.
        foreach ((array) apply_filters('wpforms_builder_fields_buttons', []) as $group => $data) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
            foreach ((array) ($data['fields'] ?? []) as $field) {
                $types[] = ['type' => (string) ($field['type'] ?? ''), 'name' => wp_strip_all_tags((string) ($field['name'] ?? '')), 'group' => (string) $group, 'pro' => !empty($field['class']) && strpos((string) $field['class'], 'upgrade') !== false];
            }
        }

        return ['field_types' => array_values(array_filter($types, static fn ($type) => $type['type'] !== '')) ?: array_map(static fn ($type) => ['type' => $type], ['text', 'textarea', 'select', 'radio', 'checkbox', 'gdpr-checkbox', 'email', 'name', 'number', 'number-slider', 'phone', 'address', 'date-time', 'url', 'file-upload', 'password', 'richtext', 'layout', 'pagebreak', 'divider', 'html', 'content', 'entry-preview', 'rating', 'likert_scale', 'net_promoter_score', 'hidden', 'captcha', 'signature', 'payment-single', 'payment-multiple', 'payment-checkbox', 'payment-select', 'payment-total', 'stripe-credit-card']), 'settings' => 'Most fields take label, description, required ("1"), size (small, medium, large), placeholder, default_value and css. Choice fields take choices. Copy other settings from a field of the same type in wpforms_get_form.'];
    }

    public static function fieldType(array $in)
    {
        $type  = sanitize_key((string) ($in['type'] ?? ''));
        $known = null;

        foreach (self::fieldTypes()['field_types'] as $row) {
            if ($row['type'] === $type) {
                $known = $row;
                break;
            }
        }

        if (!$known) {
            /* translators: %s: field type */
            return new WP_Error('nomimcp_wpf_type', sprintf(__('WPForms has no field type "%s" here. Use wpforms_list_field_types.', 'nomimcp'), $type));
        }

        // The settings a field of this type really uses, learned from the forms on this site.
        $keys    = [];
        $example = null;
        $forms   = get_posts(['post_type' => 'wpforms', 'post_status' => ['publish', 'draft', 'private'], 'posts_per_page' => 100, 'orderby' => 'modified', 'order' => 'DESC']);

        foreach ($forms as $form) {
            $data = json_decode((string) $form->post_content, true);

            foreach ((array) ($data['fields'] ?? []) as $field) {
                if (!\is_array($field) || ($field['type'] ?? '') !== $type) {
                    continue;
                }

                $keys     = array_merge($keys, array_keys($field));
                $example ??= ['form_id' => (int) $form->ID, 'field' => $field];
            }
        }

        return [
            'type'          => $type,
            'name'          => $known['name'] ?? $type,
            'group'         => $known['group'] ?? '',
            'available'     => empty($known['pro']),
            'settings'      => self::COMMON_SETTINGS + (self::TYPE_SETTINGS[$type] ?? []),
            'settings_used' => array_values(array_diff(array_unique($keys), ['id', 'type'])),
            'example'       => $example,
            'note'          => empty($known['pro']) ? 'Add it with wpforms_edit_fields. Copy settings not listed here from "example".' : 'This type needs a higher WPForms licence.',
        ];
    }

    public static function getEntry(array $in)
    {
        $entry = self::entry((int) ($in['entry_id'] ?? 0));

        if (is_wp_error($entry)) {
            return $entry;
        }

        $fields = [];

        foreach ((array) json_decode((string) $entry->fields, true) as $id => $field) {
            $fields[] = ['id' => (int) ($field['id'] ?? $id), 'name' => (string) ($field['name'] ?? ''), 'type' => (string) ($field['type'] ?? ''), 'value' => $field['value'] ?? ''];
        }

        $out = [
            'entry_id' => (int) $entry->entry_id,
            'form_id'  => (int) $entry->form_id,
            'date'     => (string) $entry->date,
            'status'   => (string) $entry->status ?: 'active',
            'read'     => !empty($entry->viewed),
            'starred'  => !empty($entry->starred),
            'fields'   => $fields,
        ];

        if (!empty($in['include_notes'])) {
            $out['notes'] = self::notes((int) $entry->entry_id);
        }

        return $out;
    }

    /**
     * Notes written on an entry in the WPForms admin, oldest first.
     */
    private static function notes(int $entryId): array
    {
        global $wpdb;

        $table = $wpdb->prefix . 'wpforms_entry_meta';

        if (!self::tableExists($table)) {
            return [];
        }

        $rows  = $wpdb->get_results($wpdb->prepare("SELECT id, user_id, data, date FROM %i WHERE entry_id = %d AND type = 'note' ORDER BY id ASC", $table, $entryId)); // phpcs:ignore WordPress.DB
        $notes = [];

        foreach ((array) $rows as $row) {
            $user    = get_userdata((int) $row->user_id);
            $notes[] = ['id' => (int) $row->id, 'date' => (string) $row->date, 'author' => $user ? $user->display_name : '', 'note' => wp_strip_all_tags((string) $row->data)];
        }

        return $notes;
    }

    /**
     * @return object|WP_Error
     */
    public static function entry(int $id)
    {
        $handler = wpforms()->obj('entry');

        if (!$handler || !method_exists($handler, 'get')) {
            return new WP_Error('nomimcp_wpforms_lite', __('This WPForms version does not store entries. Entries are emailed only.', 'nomimcp'));
        }

        $entry = $handler->get($id, ['cap' => false]);

        return $entry && !empty($entry->entry_id) ? $entry : new WP_Error('nomimcp_not_found', __('Entry not found.', 'nomimcp'));
    }

    /**
     * Paid versions keep entries in their own tables; the free one only emails them.
     */
    private static function storesEntries(): bool
    {
        global $wpdb;

        $handler = wpforms()->obj('entry');

        return $handler && \is_callable([$handler, 'get_entries']) && self::tableExists($wpdb->prefix . 'wpforms_entries');
    }

    public static function tableExists(string $table): bool
    {
        global $wpdb;

        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }
}
