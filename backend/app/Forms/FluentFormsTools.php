<?php

namespace NomiMCP\Forms;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * Fluent Forms, to read: forms, their fields, settings, the confirmation, notifications, entries,
 * drafts, integration feeds, quizzes and payments.
 * Its public helpers can be used by add-ons.
 *
 * Settings and the confirmation sit in the "formSettings" row of the form-meta table; each
 * notification is a "notifications" row there.
 */
final class FluentFormsTools
{
    public static function tools(): array
    {
        $id = ['id' => ['type' => 'integer', 'description' => 'Form ID.']];

        return [
            [
                'name'        => 'fluentform_list_forms',
                'label'       => 'List Fluent Forms forms',
                'description' => 'List Fluent Forms forms, newest first, with status, shortcode and number of entries. Narrow down with "search" (title text) and "status"; 200 at most per page.',
                'group'       => 'Fluent Forms',
                'risk'        => 'read',
                'cap'         => 'manage_options',
                'idempotent'  => true,
                'input'       => [
                    'search'   => ['type' => 'string'],
                    'status'   => ['type' => 'string', 'enum' => ['published', 'unpublished']],
                    'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 200],
                    'page'     => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                ],
                'handler'     => [self::class, 'list'],
            ],
            ['name' => 'fluentform_get_form', 'label' => 'Get Fluent Forms form', 'description' => 'Get a form with its fields: element type, name, label, required, options. "raw": true also returns the full field definition for editing.', 'group' => 'Fluent Forms', 'risk' => 'read', 'cap' => 'manage_options', 'input' => $id + ['raw' => ['type' => 'boolean', 'default' => false]], 'required' => ['id'], 'handler' => [self::class, 'get']],
            [
                'name'        => 'fluentform_list_entries',
                'label'       => 'List Fluent Forms entries',
                'description' => implode(
                    ' ',
                    [
                        'List the entries of a form, newest first, 50 at most per page, with the total. Narrow down with "status", "starred", "payment_status", "search" (text in any answer)',
                        'and "from"/"to" dates; page through with "page" to read many. To copy out many entries, use fluentform_export_entries.',
                    ]
                ),
                'group'       => 'Fluent Forms',
                'risk'        => 'read',
                'cap'         => 'manage_options',
                'idempotent'  => true,
                'input'       => $id + self::entryFilters() + [
                    'per_page' => ['type' => 'integer', 'maximum' => 50, 'default' => 20],
                    'page'     => ['type' => 'integer', 'default' => 1],
                ],
                'required'    => ['id'],
                'handler'     => [self::class, 'entries'],
            ],
            self::tool('fluentform_get_settings', 'Get Fluent Forms settings', 'Read a form\'s settings: the confirmation, restrictions, schedule, entry limits and layout.', 'read', $id, ['id'], 'getSettings'),
            self::tool('fluentform_list_notifications', 'List Fluent Forms notifications', 'List the email notifications of a form.', 'read', $id, ['id'], 'listNotifications'),
            self::tool('fluentform_get_entry', 'Get Fluent Forms entry', 'Read one entry with every value.', 'read', ['entry_id' => ['type' => 'integer']], ['entry_id'], 'getEntry'),
            self::tool(
                'fluentform_list_payments',
                'List Fluent Forms payments',
                implode(
                    ' ',
                    [
                        'List payments or subscriptions recorded by Fluent Forms Pro, newest first, with the total. Narrow down with "form_id", "entry_id" and "status"',
                        '(such as paid, pending, failed, refunded; for subscriptions active, cancelled, completed); page through with "page".',
                        'Reading only: refunds and cancellations are made in the payment service.',
                    ]
                ),
                'read',
                [
                    'kind'     => ['type' => 'string', 'enum' => ['payments', 'subscriptions'], 'default' => 'payments'],
                    'form_id'  => ['type' => 'integer'],
                    'entry_id' => ['type' => 'integer'],
                    'status'   => ['type' => 'string'],
                    'limit'    => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
                    'page'     => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                ],
                [],
                'listPayments'
            ),
            self::tool('fluentform_get_payment', 'Get Fluent Forms payment', 'Read one payment (transaction) or subscription recorded by Fluent Forms Pro, by its id from fluentform_list_payments. A subscription comes with its payments. Reading only.', 'read', ['kind' => ['type' => 'string', 'enum' => ['payment', 'subscription'], 'default' => 'payment'], 'payment_id' => ['type' => 'integer']], ['payment_id'], 'getPayment'),
            self::tool('fluentform_list_field_types', 'List Fluent Forms field types', 'List Fluent Forms\' field elements, which ones need Fluent Forms Pro, and which ones fluentform_create_form and fluentform_edit_fields can build from a simple description.', 'read', [], [], 'fieldTypes'),
            self::tool('fluentform_list_drafts', 'List Fluent Forms drafts', 'List partly filled forms saved with Fluent Forms Pro\'s save-and-resume, newest first: id, form, user, step reached, page and dates. "with_values": true also returns what was typed in. 50 at most per page.', 'read', ['form_id' => ['type' => 'integer'], 'with_values' => ['type' => 'boolean', 'default' => false], 'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20], 'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1]], [], 'listDrafts', 'manage_options'),
            self::tool('fluentform_list_integrations', 'List Fluent Forms integrations', 'List the feeds that send a form\'s entries to other services (Mailchimp, webhooks, Google Sheets, Slack, CRMs and more): service, name, on or off, and their settings without keys, tokens or full URLs.', 'read', $id, ['id'], 'listIntegrations', 'manage_options'),
            self::tool('fluentform_get_quiz', 'Get Fluent Forms quiz', 'Read the quiz of a form made with Fluent Forms Pro\'s quiz module: each question with its correct answer and points. "report": true also scores the latest 1,000 entries (not trashed; or only "status") and returns, per question, how many answered right and wrong, and the average score.', 'read', $id + ['report' => ['type' => 'boolean', 'default' => false], 'status' => ['type' => 'string', 'description' => 'Only entries with this status, such as read.']], ['id'], 'getQuiz', 'manage_options'),
            self::tool(
                'fluentform_check_setup',
                'Check Fluent Forms setup',
                implode(
                    ' ',
                    [
                        'Check what this site has of Fluent Forms before other fluentform_ tools: free and Pro versions, which features can be used (payments, quiz, drafts, file uploads,',
                        'conversational forms, PDF), the integration modules switched on, how many forms and entries there are, and the current user\'s Fluent Forms permissions. Changes nothing.',
                    ]
                ),
                'read',
                [],
                [],
                'checkSetup'
            ) + ['idempotent' => true],
            self::tool(
                'fluentform_export_entries',
                'Export Fluent Forms entries',
                implode(
                    ' ',
                    [
                        'Copy out the entries of a form in batches of up to 100, oldest first, as rows or as CSV text with a header of field labels.',
                        'Takes the same filters as fluentform_list_entries,',
                        '"fields" to keep only some answers, and "max_chars" to shorten long answers. Pass "next_after_id" from one call as "after_id" in the next until it is null.',
                        'Entries hold personal data: share the export only with whom the user names. Changes nothing.',
                    ]
                ),
                'read',
                $id + self::entryFilters() + [
                    'fields'    => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Field names to keep. Default: all.'],
                    'format'    => ['type' => 'string', 'enum' => ['rows', 'csv'], 'default' => 'rows'],
                    'after_id'  => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
                    'limit'     => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50],
                    'max_chars' => ['type' => 'integer', 'minimum' => 0, 'default' => 2000, 'description' => 'Longest text kept per answer; 0 keeps everything.'],
                ],
                ['id'],
                'exportEntries'
            ) + ['idempotent' => true],
            self::tool(
                'fluentform_get_field_type',
                'Get Fluent Forms field type',
                implode(
                    ' ',
                    [
                        'Get a ready-to-use field definition for one Fluent Forms element (such as "address", "input_file", "repeater_field" or "phone") with the settings it takes.',
                        'Give it a new attributes.name and a label, then add it with fluentform_edit_fields as {"definition": {…}}. The definition comes from Fluent Forms itself when it is active,',
                        'else from a form on this site that has one. Changes nothing.',
                    ]
                ),
                'read',
                ['element' => ['type' => 'string', 'description' => 'Element from fluentform_list_field_types, such as "input_date".']],
                ['element'],
                'getFieldType'
            ) + ['idempotent' => true],
            self::tool(
                'fluentform_get_form_canonical',
                'Get Fluent Forms form in a portable shape',
                implode(
                    ' ',
                    [
                        'Read a form in a plugin-neutral shape for moving or comparing forms between form plugins: fields with common types (text, email, tel, select, file, consent, group…),',
                        'choices, validation and show/hide rules, the first active notification as mail_config and the others as notifications, the confirmation message, and "warnings"',
                        'for what has no neutral form (payments, steps, spam checks, layout). Field values in emails are written as [name]. Changes nothing.',
                    ]
                ),
                'read',
                $id + ['max_chars' => ['type' => 'integer', 'minimum' => 0, 'default' => 8000, 'description' => 'Longest email body kept; 0 keeps everything.']],
                ['id'],
                'getFormCanonical'
            ) + ['idempotent' => true],
        ];
    }

    public static function list(array $in = []): array
    {
        global $wpdb;

        $perPage = min(200, max(1, (int) ($in['per_page'] ?? 200)));
        $where   = '1 = 1';
        $where  .= !empty($in['search']) ? $wpdb->prepare(' AND f.title LIKE %s', '%' . $wpdb->esc_like((string) $in['search']) . '%') : '';
        $where  .= \in_array($in['status'] ?? '', ['published', 'unpublished'], true) ? $wpdb->prepare(' AND f.status = %s', (string) $in['status']) : '';
        $count   = "(SELECT COUNT(*) FROM %i s WHERE s.form_id = f.id AND s.status <> 'trashed')";
        $offset  = (max(1, (int) ($in['page'] ?? 1)) - 1) * $perPage;
        // $where is built from prepared pieces above.
        $sql     = "SELECT f.id, f.title, f.status, f.created_at, {$count} AS entries FROM %i f WHERE {$where} ORDER BY f.id DESC LIMIT %d OFFSET %d";
        $rows    = $wpdb->get_results($wpdb->prepare($sql, $wpdb->prefix . 'fluentform_submissions', $wpdb->prefix . 'fluentform_forms', $perPage, $offset)); // phpcs:ignore WordPress.DB
        $forms   = [];

        foreach ((array) $rows as $row) {
            $forms[] = ['id' => (int) $row->id, 'title' => $row->title, 'status' => $row->status, 'entries' => (int) $row->entries, 'shortcode' => '[fluentform id="' . (int) $row->id . '"]'];
        }

        return ['forms' => $forms, 'total' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i f WHERE {$where}", $wpdb->prefix . 'fluentform_forms'))]; // phpcs:ignore WordPress.DB
    }

    public static function get(array $in)
    {
        $row = self::row((int) ($in['id'] ?? 0));

        if (!$row) {
            return new WP_Error('nomimcp_not_found', __('Form not found. Use fluentform_list_forms.', 'nomimcp'));
        }

        $definition = json_decode((string) $row->form_fields, true) ?: [];
        $fields     = [];

        self::eachField(
            $definition['fields'] ?? [],
            static function (array $field) use (&$fields) {
                $fields[] = array_filter(
                    [
                        'element'     => $field['element'] ?? '',
                        'name'        => $field['attributes']['name'] ?? '',
                        'label'       => $field['settings']['label'] ?? '',
                        'required'    => !empty($field['settings']['validation_rules']['required']['value']),
                        'placeholder' => $field['attributes']['placeholder'] ?? '',
                        'options'     => isset($field['settings']['advanced_options']) ? array_column((array) $field['settings']['advanced_options'], 'label') : null,
                    ],
                    static fn ($v) => $v !== null && $v !== ''
                );

                    return $field;
            }
        );

        return ['id' => (int) $row->id, 'title' => $row->title, 'status' => $row->status, 'shortcode' => '[fluentform id="' . (int) $row->id . '"]', 'fields' => $fields] + (!empty($in['raw']) ? ['form_fields' => $definition] : []);
    }

    public static function entries(array $in): array
    {
        global $wpdb;

        $perPage = min(50, max(1, (int) ($in['per_page'] ?? 20)));
        $where   = self::entryWhere($in, (int) $in['id']);
        $rows    = $wpdb->get_results($wpdb->prepare("SELECT id, serial_number, response, status, created_at, user_id FROM %i WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $wpdb->prefix . 'fluentform_submissions', $perPage, (max(1, (int) ($in['page'] ?? 1)) - 1) * $perPage)); // phpcs:ignore WordPress.DB

        return [
            'entries' => array_map(static fn ($row) => ['entry_id' => (int) $row->id, 'number' => (int) $row->serial_number, 'date' => $row->created_at, 'status' => $row->status, 'fields' => array_diff_key((array) json_decode((string) $row->response, true), ['__fluent_form_embded_post_id' => 1, '_fluentform_' . (int) $in['id'] . '_fluentformnonce' => 1, '_wp_http_referer' => 1])], (array) $rows),
            'total'   => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE {$where}", $wpdb->prefix . 'fluentform_submissions')), // phpcs:ignore WordPress.DB
        ];
    }

    // Inputs that narrow down entries, shared by the list and the export.
    private static function entryFilters(): array
    {
        return [
            'status'         => ['type' => 'string', 'description' => 'unread, read, spam or trashed. Default: all but trashed.'],
            'starred'        => ['type' => 'boolean'],
            'payment_status' => ['type' => 'string', 'description' => 'Only entries with this payment status, such as paid or pending.'],
            'search'         => ['type' => 'string'],
            'from'           => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            'to'             => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
        ];
    }

    /**
     * The WHERE clause, already prepared, for the entries of a form narrowed down by entryFilters().
     */
    private static function entryWhere(array $in, int $formId): string
    {
        global $wpdb;

        $where  = $wpdb->prepare('form_id = %d', $formId);
        $where .= !empty($in['status']) ? $wpdb->prepare(' AND status = %s', (string) $in['status']) : " AND status <> 'trashed'";
        $where .= isset($in['starred']) ? $wpdb->prepare(' AND is_favourite = %d', (int) (bool) $in['starred']) : '';
        $where .= !empty($in['payment_status']) ? $wpdb->prepare(' AND payment_status = %s', (string) $in['payment_status']) : '';
        $where .= !empty($in['search']) ? $wpdb->prepare(' AND response LIKE %s', '%' . $wpdb->esc_like((string) $in['search']) . '%') : '';

        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            if (!empty($in[$key]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $in[$key])) {
                $where .= $wpdb->prepare(" AND created_at {$operator} %s", $in[$key] . ($key === 'from' ? ' 00:00:00' : ' 23:59:59')); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            }
        }

        return $where;
    }

    public static function row(int $id): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}fluentform_forms WHERE id = %d", $id)) ?: null; // phpcs:ignore WordPress.DB
    }

    /**
     * Apply $fn to every input field, including those inside column containers.
     */
    public static function eachField(array $fields, callable $fn): array
    {
        foreach ($fields as $i => $field) {
            if (!empty($field['columns']) && \is_array($field['columns'])) {
                foreach ($field['columns'] as $c => $column) {
                    $fields[$i]['columns'][$c]['fields'] = self::eachField((array) ($column['fields'] ?? []), $fn);
                }
            } else {
                $fields[$i] = $fn($field);
            }
        }

        return $fields;
    }

    public static function field(array $spec, int $index): array
    {
        $type  = sanitize_key($spec['type'] ?? 'text');
        $label = sanitize_text_field((string) ($spec['label'] ?? 'Field ' . $index));
        $name  = !empty($spec['name']) ? sanitize_key($spec['name']) : (str_replace('-', '_', sanitize_title($label)) ?: 'field_' . $index);
        $map   = [
            'text'     => ['input_text', 'text'], 'email' => ['input_email', 'email'], 'number' => ['input_number', 'number'], 'url' => ['input_url', 'url'],
            'phone'    => ['input_text', 'tel'], 'textarea' => ['textarea', null], 'select' => ['select', null], 'radio' => ['input_radio', 'radio'], 'checkbox' => ['input_checkbox', 'checkbox'],
        ];
        [$element, $inputType] = $map[$type] ?? $map['text'];

        $field = [
            'index'      => $index,
            'element'    => $element,
            'attributes' => array_filter(['type' => $inputType, 'name' => $name, 'value' => '', 'id' => '', 'class' => '', 'placeholder' => (string) ($spec['placeholder'] ?? '')], static fn ($v) => $v !== null),
            'settings'   => [
                'container_class'    => '',
                'label'              => $label,
                'label_placement'    => '',
                'admin_field_label'  => '',
                'help_message'       => (string) ($spec['description'] ?? ''),
                'validation_rules'   => ['required' => ['value' => !empty($spec['required']), 'message' => __('This field is required', 'nomimcp')]],
                'conditional_logics' => [],
            ],
            'editor_options' => ['title' => $label, 'icon_class' => '', 'template' => $element === 'textarea' ? 'inputTextarea' : (\in_array($element, ['select'], true) ? 'select' : (\in_array($element, ['input_radio', 'input_checkbox'], true) ? 'inputCheckable' : 'inputText'))],
            'uniqElKey'  => 'el_' . wp_generate_password(12, false),
        ];

        if ($element === 'input_email') {
            $field['settings']['validation_rules']['email'] = ['value' => true, 'message' => __('This field must contain a valid email', 'nomimcp')];
        }

        if (\in_array($element, ['select', 'input_radio', 'input_checkbox'], true)) {
            $field['settings']['advanced_options'] = self::options((array) ($spec['options'] ?? []));
        }

        if ($element === 'textarea') {
            $field['attributes'] = ['name' => $name, 'value' => '', 'id' => '', 'class' => '', 'placeholder' => (string) ($spec['placeholder'] ?? ''), 'rows' => 3, 'cols' => 2];
        }

        return $field;
    }

    public static function options(array $options): array
    {
        return array_map(static fn ($option) => \is_array($option) ? $option : ['label' => (string) $option, 'value' => (string) $option, 'calc_value' => ''], array_values($options));
    }

    private static function tool(string $name, string $label, string $description, string $risk, array $input, array $required, string $method, ?string $cap = null): array
    {
        return ['name' => $name, 'label' => $label, 'description' => $description, 'group' => 'Fluent Forms', 'risk' => $risk, 'cap' => $cap ?? (strpos($name, 'entr') === false && strpos($name, 'payment') === false ? 'edit_posts' : 'manage_options'), 'input' => $input, 'required' => $required, 'handler' => [self::class, $method]];
    }

    public static function getSettings(array $in)
    {
        $form = self::row((int) ($in['id'] ?? 0));

        return $form ? ['id' => (int) $form->id, 'settings' => (object) self::meta((int) $form->id, 'formSettings')] : self::missing();
    }

    public static function listNotifications(array $in)
    {
        global $wpdb;

        if (!self::row((int) ($in['id'] ?? 0))) {
            return self::missing();
        }

        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, value FROM {$wpdb->prefix}fluentform_form_meta WHERE form_id = %d AND meta_key = 'notifications' ORDER BY id", (int) $in['id'])); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

        return ['id' => (int) $in['id'], 'notifications' => array_map(static fn ($row) => ['notification_id' => (int) $row->id] + (array) json_decode((string) $row->value, true), (array) $rows)];
    }

    public static function getEntry(array $in)
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}fluentform_submissions WHERE id = %d", (int) ($in['entry_id'] ?? 0))); // phpcs:ignore WordPress.DB

        if (!$row) {
            return new WP_Error('nomimcp_not_found', __('Entry not found.', 'nomimcp'));
        }

        $values = array_filter((array) json_decode((string) $row->response, true), static fn ($key) => strpos((string) $key, '_') !== 0 && strpos((string) $key, '__') !== 0, ARRAY_FILTER_USE_KEY);

        return ['entry_id' => (int) $row->id, 'form_id' => (int) $row->form_id, 'number' => (int) $row->serial_number, 'date' => (string) $row->created_at, 'status' => (string) $row->status, 'starred' => !empty($row->is_favourite), 'values' => (object) $values];
    }

    public static function listPayments(array $in)
    {
        global $wpdb;

        $table = $wpdb->prefix . (($in['kind'] ?? 'payments') === 'subscriptions' ? 'fluentform_subscriptions' : 'fluentform_transactions');

        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return new WP_Error('nomimcp_ff_payments', __('Fluent Forms has recorded no payments on this site; payments need Fluent Forms Pro.', 'nomimcp'));
        }

        $limit  = min(100, max(1, (int) ($in['limit'] ?? 20)));
        $offset = (max(1, (int) ($in['page'] ?? 1)) - 1) * $limit;
        $where  = ' WHERE 1 = 1';
        $where .= !empty($in['form_id']) ? $wpdb->prepare(' AND form_id = %d', (int) $in['form_id']) : '';
        $where .= !empty($in['entry_id']) ? $wpdb->prepare(' AND submission_id = %d', (int) $in['entry_id']) : '';
        $where .= !empty($in['status']) ? $wpdb->prepare(' AND status = %s', sanitize_key((string) $in['status'])) : '';
        $rows   = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i{$where} ORDER BY id DESC LIMIT %d OFFSET %d", $table, $limit, $offset), ARRAY_A); // phpcs:ignore WordPress.DB

        return [
            ($in['kind'] ?? 'payments') => (array) $rows,
            'total'                     => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i{$where}", $table)), // phpcs:ignore WordPress.DB
            'note'                      => 'Refunds and cancellations are made in the payment service; this list only shows what Fluent Forms recorded.',
        ];
    }

    public static function meta(int $formId, string $key): array
    {
        global $wpdb;

        $raw = $wpdb->get_var($wpdb->prepare("SELECT value FROM {$wpdb->prefix}fluentform_form_meta WHERE form_id = %d AND meta_key = %s ORDER BY id DESC LIMIT 1", $formId, $key)); // phpcs:ignore WordPress.DB

        $value = $raw !== null ? json_decode((string) $raw, true) : [];

        return \is_array($value) ? $value : [];
    }

    // Fields.

    /**
 * Fluent Forms' field elements. "simple": what create_form and edit_fields build from a short description.
*/
    private const ELEMENTS = [
        'input_text' => ['Single-line text', 'general', false, 'text'], 'input_email' => ['Email', 'general', false, 'email'], 'textarea' => ['Multi-line text', 'general', false, 'textarea'],
        'input_number' => ['Number', 'general', false, 'number'], 'input_url' => ['Website address', 'general', false, 'url'], 'select' => ['Drop-down', 'general', false, 'select'],
        'input_radio' => ['Radio buttons', 'general', false, 'radio'], 'input_checkbox' => ['Check boxes', 'general', false, 'checkbox'], 'input_name' => ['Name, with first, middle and last parts', 'general', false, null],
        'address' => ['Address, with parts', 'general', false, null], 'select_country' => ['Country list', 'general', false, null], 'input_date' => ['Date and time', 'general', false, null],
        'custom_html' => ['HTML content', 'general', false, null], 'input_hidden' => ['Hidden value', 'advanced', false, null],
        'section_break' => ['Section heading', 'advanced', false, null], 'container' => ['Columns holding other fields', 'advanced', false, null], 'terms_and_condition' => ['Terms to accept', 'advanced', false, null],
        'gdpr_agreement' => ['GDPR consent', 'advanced', false, null], 'input_password' => ['Password', 'advanced', false, null], 'ratings' => ['Star rating', 'advanced', false, null],
        'tabular_grid' => ['Checkable grid', 'advanced', false, null], 'shortcode' => ['Shortcode output', 'advanced', false, null], 'action_hook' => ['Action hook for developers', 'advanced', false, null],
        'recaptcha' => ['reCAPTCHA', 'advanced', false, null], 'hcaptcha' => ['hCaptcha', 'advanced', false, null], 'turnstile' => ['Cloudflare Turnstile', 'advanced', false, null],
        'phone' => ['Phone with country code', 'pro', true, null], 'input_file' => ['File upload', 'pro', true, null], 'input_image' => ['Image upload', 'pro', true, null],
        'repeater_field' => ['Repeating rows of fields', 'pro', true, null], 'net_promoter_score' => ['Net Promoter Score', 'pro', true, null], 'rangeslider' => ['Range slider', 'pro', true, null],
        'chained_select' => ['Linked drop-downs', 'pro', true, null], 'color_picker' => ['Colour picker', 'pro', true, null], 'rich_text_input' => ['Rich text editor', 'pro', true, null],
        'form_step' => ['Step break of a multi-step form', 'pro', true, null], 'save_progress_button' => ['Save and resume button', 'pro', true, null], 'quiz_score' => ['Quiz score', 'pro', true, null],
        'multi_payment_component' => ['Payment item', 'payment', true, null], 'custom_payment_component' => ['Amount the visitor enters', 'payment', true, null], 'item_quantity_component' => ['Item quantity', 'payment', true, null],
        'payment_method' => ['Payment method', 'payment', true, null], 'payment_summary_component' => ['Payment summary', 'payment', true, null], 'payment_coupon' => ['Coupon', 'payment', true, null], 'subscription_payment_component' => ['Subscription', 'payment', true, null],
    ];

    public static function fieldTypes(): array
    {
        $pro = \defined('FLUENTFORMPRO');
        $out = [];

        foreach (self::ELEMENTS as $element => [$about, $group, $needsPro, $simple]) {
            $out[] = array_filter(['element' => $element, 'about' => $about, 'group' => $group, 'pro' => $needsPro, 'available' => !$needsPro || $pro, 'simple_type' => $simple], static fn ($value) => $value !== null);
        }

        $phone = ['element' => 'input_text', 'simple_type' => 'phone', 'about' => 'Phone as a plain text field (type "tel")'];

        return ['field_types' => array_merge($out, [$phone]), 'pro_active' => $pro, 'note' => 'Elements with a "simple_type" can be added as {"type": "<simple_type>", "label", "required", …}. For any other element, read a form that has one with fluentform_get_form and "raw": true, and add a copy as {"definition": {…}} with a new attributes.name.'];
    }

    // Drafts.

    public static function listDrafts(array $in)
    {
        global $wpdb;

        $table = self::proTable('fluentform_draft_submissions', __('Drafts need Fluent Forms Pro with save and resume switched on for a form.', 'nomimcp'));

        if (is_wp_error($table)) {
            return $table;
        }

        $perPage = min(50, max(1, (int) ($in['per_page'] ?? 20)));
        $where   = !empty($in['form_id']) ? $wpdb->prepare(' WHERE form_id = %d', (int) $in['form_id']) : '';
        $rows    = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i{$where} ORDER BY id DESC LIMIT %d OFFSET %d", $table, $perPage, (max(1, (int) ($in['page'] ?? 1)) - 1) * $perPage), ARRAY_A); // phpcs:ignore WordPress.DB

        $drafts = array_map(
            static function (array $row) use ($in) {
                $draft = array_intersect_key($row, array_flip(['id', 'form_id', 'user_id', 'step_completed', 'source_url', 'created_at', 'updated_at']));

                if (!empty($in['with_values'])) {
                    $draft['values'] = (object) array_filter((array) json_decode((string) ($row['response'] ?? ''), true), static fn ($key) => strpos((string) $key, '_') !== 0, ARRAY_FILTER_USE_KEY);
                }

                return $draft;
            },
            (array) $rows
        );

        return ['drafts' => $drafts, 'total' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i{$where}", $table))]; // phpcs:ignore WordPress.DB
    }

    // Payments.

    public static function getPayment(array $in)
    {
        global $wpdb;

        $subscription = ($in['kind'] ?? 'payment') === 'subscription';
        $table        = self::proTable($subscription ? 'fluentform_subscriptions' : 'fluentform_transactions', __('Fluent Forms has recorded no payments on this site; payments need Fluent Forms Pro.', 'nomimcp'));

        if (is_wp_error($table)) {
            return $table;
        }

        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $table, (int) ($in['payment_id'] ?? 0)), ARRAY_A); // phpcs:ignore WordPress.DB

        if (!$row) {
            return new WP_Error('nomimcp_not_found', __('Not found. Use fluentform_list_payments for the ids.', 'nomimcp'));
        }

        $out = [$subscription ? 'subscription' : 'payment' => $row];

        if ($subscription) {
            $out['payments'] = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}fluentform_transactions WHERE subscription_id = %d ORDER BY id DESC LIMIT 50", (int) $row['id']), ARRAY_A); // phpcs:ignore WordPress.DB
        }

        return $out + ['note' => 'Reading only: refunds and cancellations are made in the payment service.'];
    }

    // Integrations.

    public static function listIntegrations(array $in)
    {
        global $wpdb;

        $form = self::row((int) ($in['id'] ?? 0));

        if (!$form) {
            return self::missing();
        }

        // Each feed is a form-meta row whose key names the service, such as "mailchimp_feeds" or "fluentform_webhook_feed".
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, meta_key, value FROM {$wpdb->prefix}fluentform_form_meta WHERE form_id = %d AND meta_key LIKE %s ORDER BY id", (int) $form->id, '%feed%')); // phpcs:ignore WordPress.DB
        $out  = [];

        foreach ((array) $rows as $row) {
            $feed    = json_decode((string) $row->value, true);
            $feed    = \is_array($feed) ? $feed : [];
            $enabled = $feed['enabled'] ?? true;
            $service = preg_replace('/(_notification)?_feeds?(_settings)?$/i', '', preg_replace('/^fluentform_/', '', (string) $row->meta_key));

            $out[] = ['feed_id' => (int) $row->id, 'service' => strtolower((string) $service), 'meta_key' => (string) $row->meta_key, 'name' => (string) ($feed['name'] ?? $service), 'enabled' => \in_array($enabled, [true, 1, '1', 'true', 'yes'], true), 'settings' => (object) self::safeSettings($feed)];
        }

        return ['id' => (int) $form->id, 'integrations' => $out, 'note' => $out ? 'Keys, tokens and full URLs are left out; URLs show only their host. Change feeds in Fluent Forms > Settings & Integrations.' : 'This form sends its entries to no other service.'];
    }

    /**
     * Feed settings without what could hold a secret: keys, tokens and passwords are left out, and
     * URLs are cut down to their host.
     */
    private static function safeSettings(array $feed): array
    {
        $secret = '/key|token|secret|pass|auth|signature|credential|cookie/i';

        // A name-value pair, such as a webhook header {"key": "Authorization", "value": "Bearer …"}: the name is
        // kept, and the value is hidden when the name says it holds a secret. Otherwise "key" would be dropped as a
        // secret-looking setting and the token in "value" would be shown.
        if (isset($feed['key'], $feed['value']) && \is_string($feed['key']) && \is_scalar($feed['value'])) {
            return ['key' => $feed['key'], 'value' => preg_match($secret, $feed['key']) ? '[redacted]' : self::safeSettings(['value' => $feed['value']])['value']];
        }

        $out = [];

        foreach ($feed as $key => $value) {
            $key = (string) $key;

            if (preg_match($secret, $key)) {
                continue;
            }

            if (\is_array($value)) {
                $out[$key] = \count($value) > 20 ? sprintf('%d items', \count($value)) : self::safeSettings($value);
            } elseif (\is_string($value) && preg_match('#^https?://#i', $value)) {
                $out[$key] = (string) wp_parse_url($value, PHP_URL_HOST);
            } elseif (\is_scalar($value) || $value === null) {
                $out[$key] = \is_string($value) && \strlen($value) > 300 ? substr($value, 0, 300) . '…' : $value;
            }
        }

        return $out;
    }

    // Quiz.

    public static function getQuiz(array $in)
    {
        global $wpdb;

        $form = self::row((int) ($in['id'] ?? 0));

        if (!$form) {
            return self::missing();
        }

        $quiz  = self::meta((int) $form->id, '_quiz_settings');
        $saved = (array) ($quiz['saved_quiz_fields'] ?? []);

        if (!$saved) {
            return ['id' => (int) $form->id, 'is_quiz' => false, 'note' => 'This form has no quiz. The quiz is set up in Fluent Forms Pro under the form\'s Settings > Quiz Settings.'];
        }

        $labels = [];

        self::eachField(
            (array) (json_decode((string) $form->form_fields, true)['fields'] ?? []),
            static function (array $field) use (&$labels) {
                $labels[(string) ($field['attributes']['name'] ?? '')] = (string) ($field['settings']['label'] ?? '');

                return $field;
            }
        );

        $questions = [];

        foreach ($saved as $name => $question) {
            $question = (array) $question;

            if (isset($question['enabled']) && !$question['enabled']) {
                continue;
            }

            $questions[] = array_filter(['field_name' => (string) $name, 'label' => $labels[(string) $name] ?? (string) ($question['label'] ?? $name), 'correct_answer' => $question['correct_answer'] ?? ($question['answer'] ?? null), 'points' => is_numeric($question['points'] ?? null) ? (float) $question['points'] : 1.0, 'rule' => $question['condition'] ?? null], static fn ($value) => $value !== null);
        }

        $out = ['id' => (int) $form->id, 'is_quiz' => true, 'score_type' => (string) ($quiz['score_type'] ?? 'total'), 'max_points' => array_sum(array_column($questions, 'points')), 'questions' => $questions];

        if (empty($in['report'])) {
            return $out;
        }

        $where = $wpdb->prepare('form_id = %d', (int) $form->id) . (!empty($in['status']) ? $wpdb->prepare(' AND status = %s', (string) $in['status']) : " AND status <> 'trashed'");
        $rows  = (array) $wpdb->get_col("SELECT response FROM {$wpdb->prefix}fluentform_submissions WHERE {$where} ORDER BY id DESC LIMIT 1000"); // phpcs:ignore WordPress.DB
        $stats = array_fill(0, \count($questions), ['right' => 0, 'wrong' => 0]);
        $total = 0.0;

        foreach ($rows as $raw) {
            $answers = (array) json_decode((string) $raw, true);

            foreach ($questions as $i => $question) {
                if (!\array_key_exists($question['field_name'], $answers)) {
                    continue;
                }

                if (self::sameAnswer($answers[$question['field_name']], $question['correct_answer'] ?? null)) {
                    ++$stats[$i]['right'];
                    $total += $question['points'];
                } else {
                    ++$stats[$i]['wrong'];
                }
            }
        }

        foreach ($questions as $i => $question) {
            $answered                       = $stats[$i]['right'] + $stats[$i]['wrong'];
            $out['questions'][$i]['report'] = ['right' => $stats[$i]['right'], 'wrong' => $stats[$i]['wrong'], 'right_percent' => $answered ? round($stats[$i]['right'] / $answered * 100, 1) : null];
        }

        $out['entries_scored'] = \count($rows);
        $out['average_points'] = $rows ? round($total / \count($rows), 2) : null;
        $out['note']           = 'An answer counts as right when it matches the correct answer exactly (case and order of choices do not matter). Questions with other rules may be scored differently by Fluent Forms itself.';

        return $out;
    }

    /**
     * @param mixed $given
     * @param mixed $correct
     */
    private static function sameAnswer($given, $correct): bool
    {
        $normal = static function ($value): array {
            $list = array_map(static fn ($one) => strtolower(trim(\is_scalar($one) ? (string) $one : '')), \is_array($value) ? array_values($value) : [$value]);
            sort($list);

            return $list;
        };

        return $correct !== null && $correct !== '' && $normal($given) === $normal($correct);
    }

    // Setup.

    public static function checkSetup(): array
    {
        global $wpdb;

        $tables = [];

        foreach (['forms' => 'fluentform_forms', 'entries' => 'fluentform_submissions', 'payments' => 'fluentform_transactions', 'drafts' => 'fluentform_draft_submissions'] as $key => $table) {
            $tables[$key] = !is_wp_error(self::proTable($table, ''));
        }

        $active = \defined('FLUENTFORM_VERSION') || \defined('FLUENTFORM');
        $pro    = \defined('FLUENTFORMPRO_VERSION') || \defined('FLUENTFORMPRO');

        if (!$active && !$tables['forms']) {
            return ['plugin_active' => false, 'note' => 'Fluent Forms is not installed or not active, so the other fluentform_ tools will not work.'];
        }

        $forms   = $tables['forms'] ? $wpdb->get_row("SELECT COUNT(*) AS total, SUM(status = 'published') AS published FROM {$wpdb->prefix}fluentform_forms") : null; // phpcs:ignore WordPress.DB
        $sql     = "SELECT SUM(status <> 'trashed') AS total, SUM(status = 'unread') AS unread FROM {$wpdb->prefix}fluentform_submissions";
        $entries = $tables['entries'] ? $wpdb->get_row($sql) : null; // phpcs:ignore WordPress.DB
        $modules = get_option('fluentform_global_modules_status');
        $payment = get_option('__fluentform_payment_module_settings');
        $access  = ['administrator' => current_user_can('manage_options')];

        foreach (['full_access', 'forms_manager', 'entries_viewer', 'manage_entries', 'view_payments', 'manage_payments', 'settings_manager'] as $permission) {
            $access[$permission] = current_user_can('fluentform_' . $permission);
        }

        return [
            'plugin_active' => $active,
            'version'       => \defined('FLUENTFORM_VERSION') ? (string) \constant('FLUENTFORM_VERSION') : null,
            'pro_active'    => $pro,
            'pro_version'   => \defined('FLUENTFORMPRO_VERSION') ? (string) \constant('FLUENTFORMPRO_VERSION') : null,
            'pro_licence'   => $pro ? ((string) get_option('fluentform_pro_license_status', '') ?: 'unknown') : null,
            'features'      => [
                'conversational_forms' => $active,
                'payments'             => $pro && $tables['payments'] && \is_array($payment) && ($payment['status'] ?? '') === 'yes',
                'quiz'                 => $pro,
                'drafts'               => $pro && $tables['drafts'],
                'file_upload'          => $pro,
                'pdf'                  => \defined('FLUENTFORM_PDF_VERSION'),
            ],
            'modules_on'    => \is_array($modules) ? array_keys(array_filter($modules, static fn ($state) => \in_array($state, ['yes', true, 1, '1'], true))) : [],
            'forms'         => ['total' => (int) ($forms->total ?? 0), 'published' => (int) ($forms->published ?? 0)],
            'entries'       => ['total' => (int) ($entries->total ?? 0), 'unread' => (int) ($entries->unread ?? 0)],
            'permissions'   => $access,
            'note'          => implode(
                ' ',
                [
                    'Administrators can use every Fluent Forms feature whatever the other permissions say. Payments, quiz, drafts and file uploads need Fluent Forms Pro;',
                    'the licence is shown for information only. Here, reading forms needs edit_posts; entries, payments and every change need manage_options.',
                ]
            ),
        ];
    }

    // Export.

    public static function exportEntries(array $in)
    {
        global $wpdb;

        $form = self::row((int) ($in['id'] ?? 0));

        if (!$form) {
            return self::missing();
        }

        $table  = $wpdb->prefix . 'fluentform_submissions';
        $limit  = min(100, max(1, (int) ($in['limit'] ?? 50)));
        $max    = max(0, (int) ($in['max_chars'] ?? 2000));
        $only   = array_values(array_filter(array_map('strval', (array) ($in['fields'] ?? []))));
        $where  = self::entryWhere($in, (int) $form->id);
        $after  = max(0, (int) ($in['after_id'] ?? 0));
        $rows   = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE {$where} AND id > %d ORDER BY id ASC LIMIT %d", $table, $after, $limit), ARRAY_A); // phpcs:ignore WordPress.DB
        $labels = self::fieldLabels((int) $form->id);
        $out    = [];
        $size   = 0;
        $last   = null;

        foreach ($rows as $row) {
            $values = array_filter((array) json_decode((string) $row['response'], true), static fn ($key) => strpos((string) $key, '_') !== 0, ARRAY_FILTER_USE_KEY);
            $values = $only ? array_intersect_key($values, array_flip($only)) : $values;
            $entry  = [
                'entry_id' => (int) $row['id'],
                'number'   => (int) $row['serial_number'],
                'date'     => (string) $row['created_at'],
                'status'   => (string) $row['status'],
                'starred'  => !empty($row['is_favourite']),
                'values'   => self::clip($values, $max),
            ];

            if (!empty($row['payment_status']) || !empty($row['payment_total'])) {
                $entry['payment'] = [
                    'status'   => (string) ($row['payment_status'] ?? ''),
                    'total'    => $row['payment_total'] ?? null,
                    'currency' => (string) ($row['currency'] ?? ''),
                    'method'   => (string) ($row['payment_method'] ?? ''),
                ];
            }

            $size += \strlen((string) wp_json_encode($entry));

            // Keep one answer small enough for the AI client; the rest comes with the next call.
            if ($out && $size > 200000) {
                break;
            }

            $out[] = $entry;
            $last  = (int) $row['id'];
        }

        $more  = $last !== null && (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE {$where} AND id > %d", $table, $last)); // phpcs:ignore WordPress.DB
        $names = $only ?: array_map('strval', array_keys($labels));

        foreach ($out as $entry) {
            foreach (array_keys($entry['values']) as $name) {
                if (!\in_array((string) $name, $names, true)) {
                    $names[] = (string) $name;
                }
            }
        }

        $columns = array_map(static fn ($name) => ['name' => $name, 'label' => $labels[$name] ?? $name], $names);
        $result  = [
            'form_id'       => (int) $form->id,
            'columns'       => $columns,
            'returned'      => \count($out),
            'total'         => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE {$where}", $table)), // phpcs:ignore WordPress.DB
            'next_after_id' => $more ? $last : null,
        ];

        if (($in['format'] ?? 'rows') === 'csv') {
            $result['csv'] = self::csv($out, $columns);
        } else {
            $result['rows'] = $out;
        }

        $result['note'] = 'Entries hold personal data. In CSV, answers with parts (name, address, check boxes) share one cell. Payment totals are as Fluent Forms stores them, usually in cents.';

        return $result;
    }

    /**
     * Shorten every text in a value to $max characters; 0 keeps everything.
     *
     * @param mixed $value
     *
     * @return mixed
     */
    private static function clip($value, int $max)
    {
        if (\is_array($value)) {
            return array_map(static fn ($one) => self::clip($one, $max), $value);
        }

        return $max && \is_string($value) && mb_strlen($value) > $max ? mb_substr($value, 0, $max) . '…' : $value;
    }

    /**
     * Entries as CSV text: a header of labels, then one line per entry.
     */
    private static function csv(array $entries, array $columns): string
    {
        $cell = static function ($value): string {
            if (\is_array($value)) {
                $parts = [];

                foreach ($value as $key => $one) {
                    $one = \is_array($one) ? implode(' ', array_map('strval', array_filter($one, 'is_scalar'))) : (string) $one;

                    if ($one !== '') {
                        $parts[] = \is_string($key) ? $key . ': ' . $one : $one;
                    }
                }

                $value = implode(', ', $parts);
            }

            $value = (string) $value;

            // A cell that starts like a formula is marked as text, so spreadsheets do not run it.
            $value = preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;

            return '"' . str_replace('"', '""', $value) . '"';
        };

        $lines = [implode(',', array_map($cell, array_merge(['Entry ID', 'Number', 'Date', 'Status'], array_column($columns, 'label'))))];

        foreach ($entries as $entry) {
            $row = [$entry['entry_id'], $entry['number'], $entry['date'], $entry['status']];

            foreach ($columns as $column) {
                $row[] = $entry['values'][$column['name']] ?? '';
            }

            $lines[] = implode(',', array_map($cell, $row));
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * The label admins see for each field, by field name.
     */
    private static function fieldLabels(int $formId): array
    {
        $form   = self::row($formId);
        $labels = [];

        if ($form) {
            $collect = static function (array $field) use (&$labels) {
                $name    = (string) ($field['attributes']['name'] ?? '');
                $element = (string) ($field['element'] ?? '');

                // Spam checks, layout and steps hold no answer.
                if ($name !== '' && (!isset(self::CANONICAL_DROPPED[$element]) || $element === 'quiz_score')) {
                    $labels[$name] = wp_strip_all_tags((string) (($field['settings']['admin_field_label'] ?? '') ?: (($field['settings']['label'] ?? '') ?: $name)));
                }

                return $field;
            };

            self::eachField((array) (json_decode((string) $form->form_fields, true)['fields'] ?? []), $collect);
        }

        return $labels;
    }

    // One field type.

    public static function getFieldType(array $in)
    {
        global $wpdb;

        $element = sanitize_key((string) ($in['element'] ?? ''));

        // A simple type such as "email" stands for its element.
        if (!isset(self::ELEMENTS[$element])) {
            foreach (self::ELEMENTS as $name => $info) {
                if ($info[3] === $element) {
                    $element = $name;
                    break;
                }
            }
        }

        $source     = 'fluent_forms';
        $definition = $element !== '' ? self::findElement(self::editorComponents(), $element) : null;

        if (!$definition && $element !== '') {
            $source = 'site_form';

            foreach ((array) $wpdb->get_col("SELECT form_fields FROM {$wpdb->prefix}fluentform_forms ORDER BY id DESC LIMIT 200") as $raw) { // phpcs:ignore WordPress.DB
                $definition = self::findElement((array) (json_decode((string) $raw, true)['fields'] ?? []), $element);

                if ($definition) {
                    break;
                }
            }
        }

        if (!$definition && !empty(self::ELEMENTS[$element][3])) {
            $source     = 'simple_type';
            $definition = self::field(['type' => self::ELEMENTS[$element][3], 'label' => self::ELEMENTS[$element][0]], 1);
        }

        if (!$definition && !isset(self::ELEMENTS[$element])) {
            /* translators: %s: element */
            return new WP_Error('nomimcp_ff_element', sprintf(__('Unknown element "%s". Use fluentform_list_field_types.', 'nomimcp'), $element));
        }

        [$about, $group, $needsPro, $simple] = self::ELEMENTS[$element] ?? ['', 'other', false, null];

        $out = ['element' => $element, 'about' => $about, 'group' => $group, 'pro' => $needsPro, 'available' => !$needsPro || \defined('FLUENTFORMPRO'), 'simple_type' => $simple];
        $out = array_filter($out, static fn ($value) => $value !== null && $value !== '');

        if (!$definition) {
            $out['definition'] = null;
            $out['note']       = 'Fluent Forms is not active here and no form on this site has this element, so there is nothing to copy. Add one in the Fluent Forms editor once, then ask again.';

            return $out;
        }

        unset($definition['uniqElKey'], $definition['index']);

        if (isset($definition['attributes']['name'])) {
            $definition['attributes']['name'] = '';
        }

        foreach (array_keys((array) ($definition['columns'] ?? [])) as $c) {
            $definition['columns'][$c]['fields'] = [];
        }

        return $out + [
            'source'     => $source,
            'settings'   => array_keys((array) ($definition['settings'] ?? [])),
            'definition' => $definition,
            'how_to_add' => implode(
                ' ',
                [
                    'Set attributes.name (when it has one) to a new name of letters, numbers and underscores, set settings.label, change other settings as needed,',
                    'then pass {"definition": …} in "add" of fluentform_edit_fields.',
                ]
            ),
        ];
    }

    /**
     * Fluent Forms' own blank field definitions, as its editor offers them, when the plugin is active.
     */
    private static function editorComponents(): array
    {
        if (!\defined('FLUENTFORM_DIR_PATH')) {
            return [];
        }

        $components = [];
        $file       = trailingslashit((string) \constant('FLUENTFORM_DIR_PATH')) . 'app/Services/FormBuilder/DefaultElements.php';

        // That file only returns a list; a file that declares code is never loaded a second time.
        $code = is_readable($file) ? (string) file_get_contents($file) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions

        if ($code !== '' && !preg_match('/^\s*(?:abstract\s+|final\s+)?(?:function|class|interface|trait)\s+\w/m', $code)) {
            try {
                $loaded     = include $file;
                $components = \is_array($loaded) ? $loaded : [];
            } catch (\Throwable $e) {
                $components = [];
            }
        }

        try {
            // Fluent Forms Pro and add-ons add their elements here.
            $filtered = apply_filters('fluentform/editor_components', $components, 0);
        } catch (\Throwable $e) {
            $filtered = $components;
        }

        return \is_array($filtered) ? $filtered : $components;
    }

    /**
     * The first field definition with this element, nearest the top first.
     */
    private static function findElement(array $items, string $element, int $depth = 0): ?array
    {
        foreach ($items as $item) {
            if (\is_array($item) && ($item['element'] ?? null) === $element && (isset($item['attributes']) || isset($item['settings']))) {
                return $item;
            }
        }

        if ($depth >= 6) {
            return null;
        }

        foreach ($items as $item) {
            $found = \is_array($item) ? self::findElement($item, $element, $depth + 1) : null;

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    // Portable shape.

    // Fluent Forms element => the plugin-neutral field type.
    private const CANONICAL_TYPES = [
        'input_text' => 'text', 'input_email' => 'email', 'input_url' => 'url', 'input_number' => 'number', 'textarea' => 'textarea', 'input_password' => 'text',
        'input_hidden' => 'hidden', 'select' => 'select', 'multi_select' => 'select', 'input_radio' => 'radio', 'input_checkbox' => 'checkbox', 'select_country' => 'select',
        'input_date' => 'date', 'phone' => 'tel', 'input_file' => 'file', 'input_image' => 'file', 'terms_and_condition' => 'consent', 'gdpr_agreement' => 'consent',
        'ratings' => 'radio', 'net_promoter_score' => 'number', 'rangeslider' => 'number', 'color_picker' => 'text', 'rich_text_input' => 'textarea',
        'chained_select' => 'select', 'input_name' => 'group', 'address' => 'group', 'repeater_field' => 'group', 'tabular_grid' => 'group',
    ];

    // Elements left out of the portable shape: why, and whether the meaning of the form changes ("structural").
    private const CANONICAL_DROPPED = [
        'custom_html'          => ['HTML content is layout, not a field.', 'informational'],
        'section_break'        => ['Section headings are layout, not fields.', 'informational'],
        'shortcode'            => ['Shortcode output is layout, not a field.', 'informational'],
        'action_hook'          => ['A developer hook in the form has no plugin-neutral form.', 'structural'],
        'recaptcha'            => ['Spam checks are set up per plugin; set them up again on the target plugin.', 'informational'],
        'hcaptcha'             => ['Spam checks are set up per plugin; set them up again on the target plugin.', 'informational'],
        'turnstile'            => ['Spam checks are set up per plugin; set them up again on the target plugin.', 'informational'],
        'form_step'            => ['Step breaks are left out; the form becomes one page.', 'structural'],
        'save_progress_button' => ['Save and resume belongs to Fluent Forms Pro.', 'structural'],
        'quiz_score'           => ['Quiz scores belong to Fluent Forms Pro.', 'structural'],
    ];

    // Elements that are kept, but not exactly.
    private const CANONICAL_LOSSY = [
        'ratings'            => ['A star rating is shown as a choice of ratings.', 'informational'],
        'net_promoter_score' => ['A Net Promoter Score is shown as a number from 0 to 10.', 'informational'],
        'rangeslider'        => ['A range slider is shown as a number.', 'informational'],
        'color_picker'       => ['A colour picker is shown as text.', 'informational'],
        'rich_text_input'    => ['A rich text editor is shown as multi-line text.', 'informational'],
        'chained_select'     => ['Linked drop-downs take their choices from a file; set them up again on the target plugin.', 'structural'],
        'select_country'     => ['The country list is built into Fluent Forms; use the target plugin\'s country field or add the countries as choices.', 'informational'],
        'tabular_grid'       => ['The grid is shown as one question per row.', 'informational'],
    ];

    public static function getFormCanonical(array $in)
    {
        global $wpdb;

        $form = self::row((int) ($in['id'] ?? 0));

        if (!$form) {
            return self::missing();
        }

        $max        = max(0, (int) ($in['max_chars'] ?? 8000));
        $definition = json_decode((string) $form->form_fields, true) ?: [];
        $warnings   = [];
        $rules      = [];
        $fields     = [];

        foreach ((array) ($definition['fields'] ?? []) as $field) {
            array_push($fields, ...self::canonicalField((array) $field, $warnings, $rules));
        }

        $fields[] = ['name' => 'submit', 'type' => 'submit', 'label' => wp_strip_all_tags((string) ($definition['submitButton']['settings']['button_ui']['text'] ?? 'Submit'))];

        // Emails: the first active one is the main one, the others follow.
        $metaSql  = "SELECT value FROM {$wpdb->prefix}fluentform_form_meta WHERE form_id = %d AND meta_key = %s ORDER BY id";
        $rawNotes = (array) $wpdb->get_col($wpdb->prepare($metaSql, (int) $form->id, 'notifications')); // phpcs:ignore WordPress.DB
        $notes    = array_map(static fn ($raw) => (array) json_decode((string) $raw, true), $rawNotes);
        $main     = null;

        foreach ($notes as $i => $note) {
            if (\in_array($note['enabled'] ?? true, [true, 1, '1', 'yes', 'true'], true)) {
                $main = $i;
                break;
            }
        }

        $mailConfig    = (object) [];
        $notifications = [];

        if ($main !== null) {
            $mailConfig = self::canonicalMail($notes[$main], 'mail_config', $max, $warnings);
            unset($notes[$main]);
        } else {
            $warnings[] = self::warning('mail_config', 'The form sends no active email notification.', 'informational');
        }

        foreach (array_values($notes) as $i => $note) {
            $notifications[] = self::canonicalMail($note, 'notifications[' . $i . ']', $max, $warnings);
        }

        // What the visitor sees after submitting.
        $settings = self::meta((int) $form->id, 'formSettings');
        $confirm  = (array) ($settings['confirmation'] ?? []);
        $messages = [];

        if (($confirm['redirectTo'] ?? 'samePage') === 'samePage') {
            if (!empty($confirm['messageToShow'])) {
                $messages['mail_sent_ok'] = self::clip(self::portableTags((string) $confirm['messageToShow']), $max);
            }
        } elseif ($confirm['redirectTo'] === 'customPage') {
            $reason     = sprintf('After submitting, visitors go to page %d instead of seeing a message.', (int) ($confirm['customPage'] ?? 0));
            $warnings[] = self::warning('messages.mail_sent_ok', $reason, 'informational');
        } else {
            $reason     = sprintf('After submitting, visitors are sent to %s instead of seeing a message.', esc_url_raw((string) ($confirm['customUrl'] ?? '')));
            $warnings[] = self::warning('messages.mail_sent_ok', $reason, 'informational');
        }

        // Form-wide features with no plugin-neutral form.
        if (!empty($form->has_payment)) {
            $warnings[] = self::warning('form', 'The form takes payments; payment settings are not carried. Set them up again on the target plugin.', 'structural');
        }

        if (self::meta((int) $form->id, '_quiz_settings')['saved_quiz_fields'] ?? null) {
            $warnings[] = self::warning('form', 'The form is a quiz; quiz answers and scoring are not carried.', 'structural');
        }

        if ($wpdb->get_var($wpdb->prepare($metaSql, (int) $form->id, 'is_conversion_form')) === 'yes') { // phpcs:ignore WordPress.DB
            $warnings[] = self::warning('form', 'The form is shown one question at a time (conversational); that display is not carried.', 'informational');
        }

        $feedSql = "SELECT COUNT(*) FROM {$wpdb->prefix}fluentform_form_meta WHERE form_id = %d AND meta_key LIKE %s";
        $feeds   = (int) $wpdb->get_var($wpdb->prepare($feedSql, (int) $form->id, '%feed%')); // phpcs:ignore WordPress.DB

        if ($feeds) {
            $reason     = sprintf('The form sends its entries to %d other service(s) (see fluentform_list_integrations); set those up again on the target plugin.', $feeds);
            $warnings[] = self::warning('form', $reason, 'informational');
        }

        return [
            'form_id'           => (int) $form->id,
            'title'             => (string) $form->title,
            'slug'              => sanitize_title((string) $form->title),
            'locale'            => get_locale(),
            'fields'            => $fields,
            'mail_config'       => $mailConfig,
            'notifications'     => $notifications,
            'messages'          => (object) $messages,
            'conditional_rules' => $rules,
            'meta'              => [
                'source_plugin'  => 'fluentforms',
                'source_version' => \defined('FLUENTFORM_VERSION') ? (string) \constant('FLUENTFORM_VERSION') : null,
                'status'         => (string) $form->status,
                'form_settings'  => (object) $settings,
            ],
            'warnings'          => $warnings,
        ];
    }

    /**
     * One Fluent Forms field in the plugin-neutral shape: none (left out), one, or several (the fields of a column container).
     */
    private static function canonicalField(array $field, array &$warnings, array &$rules): array
    {
        $element = (string) ($field['element'] ?? '');
        $set     = (array) ($field['settings'] ?? []);
        $attr    = (array) ($field['attributes'] ?? []);
        $name    = (string) ($attr['name'] ?? '');
        $label   = wp_strip_all_tags((string) (($set['label'] ?? '') ?: ($set['admin_field_label'] ?? '')));
        $at      = 'fields.' . ($name !== '' ? $name : $element);

        if ($element === 'container') {
            $inner = [];

            foreach ((array) ($field['columns'] ?? []) as $column) {
                foreach ((array) ($column['fields'] ?? []) as $child) {
                    array_push($inner, ...self::canonicalField((array) $child, $warnings, $rules));
                }
            }

            $warnings[] = self::warning($at, 'Columns are layout only; their fields are listed one after another.', 'informational');

            return $inner;
        }

        if (isset(self::CANONICAL_DROPPED[$element])) {
            $warnings[] = self::warning($at, self::CANONICAL_DROPPED[$element][0], self::CANONICAL_DROPPED[$element][1]);

            return [];
        }

        if ((self::ELEMENTS[$element][1] ?? '') === 'payment') {
            $warnings[] = self::warning($at, 'Payment fields are not carried; set up payments again on the target plugin.', 'structural');

            return [];
        }

        $type = self::CANONICAL_TYPES[$element] ?? null;

        if ($type === null) {
            $type       = 'text';
            $warnings[] = self::warning($at, sprintf('The element "%s" has no plugin-neutral type; it is shown as text.', $element), 'structural');
        } elseif (isset(self::CANONICAL_LOSSY[$element])) {
            $warnings[] = self::warning($at, self::CANONICAL_LOSSY[$element][0], self::CANONICAL_LOSSY[$element][1]);
        }

        $type        = $type === 'text' && ($attr['type'] ?? '') === 'tel' ? 'tel' : $type;
        $one         = ['name' => $name !== '' ? $name : sanitize_key(str_replace(' ', '_', $label)), 'type' => $type, 'label' => $label];
        $rulesOf     = (array) ($set['validation_rules'] ?? []);
        $placeholder = $attr['placeholder'] ?? ($set['placeholder'] ?? '');
        $validation  = [];

        if (!empty($rulesOf['required']['value'])) {
            $one['required'] = true;
        }

        if (\is_string($placeholder) && $placeholder !== '') {
            $one['placeholder'] = $placeholder;
        }

        if (!empty($set['help_message']) && \is_string($set['help_message'])) {
            $one['description'] = wp_strip_all_tags($set['help_message']);
        }

        if (isset($attr['value']) && $attr['value'] !== '' && $attr['value'] !== []) {
            $one['default'] = $attr['value'];
        }

        if (!empty($set['advanced_options']) && \is_array($set['advanced_options'])) {
            $choice         = static fn ($option) => ['value' => (string) ($option['value'] ?? ''), 'label' => wp_strip_all_tags((string) ($option['label'] ?? ''))];
            $one['choices'] = array_values(array_map($choice, array_filter($set['advanced_options'], 'is_array')));
        } elseif ($element === 'ratings' && !empty($set['options']) && \is_array($set['options'])) {
            $one['choices'] = array_map(static fn ($value, $text) => ['value' => (string) $value, 'label' => (string) $text], array_keys($set['options']), $set['options']);
        }

        switch ($element) {
            case 'select':
            case 'multi_select':
                $one['cardinality'] = $element === 'multi_select' || !empty($attr['multiple']) ? 'multi' : 'single';
                break;

            case 'input_checkbox':
                $one['cardinality'] = 'multi';
                break;

            case 'input_password':
                $one['format'] = 'password';
                break;

            case 'input_date':
                $format      = (string) ($set['date_format'] ?? '');
                $time        = (bool) preg_match('/[HhGgiK]/', $format);
                $date        = $format === '' || preg_match('/[dDjlmMnFYy]/', $format);
                $one['type'] = $time && $date ? 'datetime' : ($time ? 'time' : 'date');
                break;

            case 'input_number':
            case 'rangeslider':
            case 'net_promoter_score':
                $validation['min']  = $element === 'net_promoter_score' ? 0 : ($rulesOf['min']['value'] ?? ($attr['min'] ?? null));
                $validation['max']  = $element === 'net_promoter_score' ? 10 : ($rulesOf['max']['value'] ?? ($attr['max'] ?? null));
                $validation['step'] = $attr['step'] ?? null;
                break;

            case 'input_file':
            case 'input_image':
                $kinds                    = (array) ($rulesOf['allowed_file_types']['value'] ?? ($rulesOf['allowed_image_types']['value'] ?? []));
                $extensions               = array_filter(explode('|', implode('|', array_map('strval', $kinds))));
                $validation['accepts']    = $extensions ? array_values(array_unique(array_map(static fn ($ext) => '.' . ltrim(trim($ext), '.'), $extensions))) : null;
                $validation['max_size_bytes'] = isset($rulesOf['max_file_size']['value']) ? (int) $rulesOf['max_file_size']['value'] : null;
                $one['cardinality']       = (int) ($rulesOf['max_file_count']['value'] ?? 1) === 1 ? 'single' : 'multi';
                break;

            case 'terms_and_condition':
            case 'gdpr_agreement':
                $one['label'] = wp_strip_all_tags((string) (($set['tnc_html'] ?? '') ?: $label));

                if (empty($one['required'])) {
                    $warnings[] = self::warning($at, 'The consent box is optional here; the neutral shape always makes consent required.', 'informational');
                }

                $one['required'] = true;
                break;

            case 'input_name':
            case 'address':
            case 'repeater_field':
                $one['fields'] = [];

                foreach ((array) ($field['fields'] ?? []) as $child) {
                    $child = (array) $child;

                    // Parts switched off in the editor are not shown to visitors.
                    if (isset($child['settings']['visible']) && !$child['settings']['visible']) {
                        continue;
                    }

                    array_push($one['fields'], ...self::canonicalField($child, $warnings, $rules));
                }

                if ($element === 'repeater_field') {
                    $one['cardinality'] = 'multi';
                }
                break;

            case 'tabular_grid':
                $grid          = (array) ($set['grid_columns'] ?? []);
                $columns       = array_map(static fn ($value, $text) => ['value' => (string) $value, 'label' => wp_strip_all_tags((string) $text)], array_keys($grid), $grid);
                $rowType       = ($set['tabular_field_type'] ?? 'checkbox') === 'radio' ? 'radio' : 'checkbox';
                $one['fields'] = [];

                foreach ((array) ($set['grid_rows'] ?? []) as $key => $text) {
                    $one['fields'][] = ['name' => (string) $key, 'type' => $rowType, 'label' => wp_strip_all_tags((string) $text), 'choices' => $columns];
                }
                break;
        }

        if (isset($attr['maxlength']) && is_numeric($attr['maxlength'])) {
            $validation['max_length'] = (int) $attr['maxlength'];
        }

        $validation = array_filter($validation, static fn ($value) => $value !== null && $value !== '');

        if ($validation) {
            $one['validation'] = $validation;
        }

        self::canonicalRule($set, $one['name'], $at, $warnings, $rules);

        return [$one];
    }

    /**
     * Add the show/hide rule of a field, when Fluent Forms' conditions fit the neutral shape.
     */
    private static function canonicalRule(array $settings, string $target, string $at, array &$warnings, array &$rules): void
    {
        $logic = (array) ($settings['conditional_logics'] ?? []);

        if (empty($logic['status'])) {
            return;
        }

        if (($logic['type'] ?? 'all') === 'group') {
            $warnings[] = self::warning($at, 'The field is shown by groups of conditions, which have no plugin-neutral form; set them up again on the target plugin.', 'structural');

            return;
        }

        $operators  = ['=' => 'equals', '!=' => 'not_equals', '>' => 'greater_than', '<' => 'less_than', 'contains' => 'contains'];
        $conditions = [];

        foreach ((array) ($logic['conditions'] ?? []) as $condition) {
            $condition = (array) $condition;
            $operator  = $operators[(string) ($condition['operator'] ?? '')] ?? null;

            if ($operator === null || empty($condition['field'])) {
                $warnings[] = self::warning($at, 'A show/hide condition compares in a way with no plugin-neutral form (such as starts with or a pattern) and is left out.', 'structural');
                continue;
            }

            $conditions[] = ['field' => (string) $condition['field'], 'op' => $operator, 'value' => $condition['value'] ?? ''];
        }

        if ($conditions) {
            $rules[] = ['target_field' => $target, 'operator' => 'show_if', 'logic' => ($logic['type'] ?? 'all') === 'any' ? 'any' : 'all', 'conditions' => $conditions];
        }
    }

    /**
     * One Fluent Forms email notification in the plugin-neutral shape.
     */
    private static function canonicalMail(array $note, string $at, int $max, array &$warnings): array
    {
        $send = (array) ($note['sendTo'] ?? []);
        $kind = (string) ($send['type'] ?? 'email');
        $from = trim((string) ($note['fromEmail'] ?? ''));

        if ($kind === 'field') {
            $recipient = '[' . (string) ($send['field'] ?? '') . ']';
        } elseif ($kind === 'routing') {
            $recipient  = '';
            $warnings[] = self::warning($at . '.recipient', 'Who gets this email depends on rules (routing), which have no plugin-neutral form; set them up again on the target plugin.', 'structural');
        } else {
            $recipient = self::portableTags((string) ($send['email'] ?? ''));
        }

        $headers = [];

        foreach (['replyTo' => 'Reply-To', 'cc' => 'Cc', 'bcc' => 'Bcc'] as $key => $header) {
            if (!empty($note[$key]) && \is_string($note[$key])) {
                $headers[] = $header . ': ' . self::portableTags($note[$key]);
            }
        }

        $body = self::portableTags((string) ($note['message'] ?? ''));
        $mail = [
            'name'               => sanitize_title((string) ($note['name'] ?? '')) ?: 'notification',
            'active'             => \in_array($note['enabled'] ?? true, [true, 1, '1', 'yes', 'true'], true),
            'subject'            => self::portableTags((string) ($note['subject'] ?? '')),
            'sender'             => self::portableTags(!empty($note['fromName']) && $from !== '' ? $note['fromName'] . ' <' . $from . '>' : $from),
            'recipient'          => $recipient,
            'additional_headers' => implode("\n", $headers),
            'body'               => $max && mb_strlen($body) > $max ? mb_substr($body, 0, $max) : $body,
            'attachments'        => [],
            'use_html'           => ($note['asPlainText'] ?? 'no') !== 'yes',
            'exclude_blank'      => false,
        ];

        if ($mail['body'] !== $body) {
            $mail['body_truncated'] = true;
        }

        if (!empty($note['conditionals']['status'])) {
            $warnings[] = self::warning($at, 'This email is sent only when its conditions match; those conditions have no plugin-neutral form.', 'structural');
        }

        if (preg_match_all('/\{[a-z_]+(?:\.[^{}\s]+)?\}/i', $mail['subject'] . ' ' . $mail['sender'] . ' ' . $mail['recipient'] . ' ' . $mail['additional_headers'] . ' ' . $body, $codes)) {
            $reason     = sprintf('Fluent Forms smart codes are left as they are: %s. Replace them with the target plugin\'s own tags.', implode(', ', array_unique($codes[0])));
            $warnings[] = self::warning($at, $reason, 'informational');
        }

        return $mail;
    }

    /**
     * Write field values in emails as [name] instead of Fluent Forms' {inputs.name}.
     */
    private static function portableTags(string $text): string
    {
        return (string) preg_replace('/\{inputs\.([A-Za-z0-9_\-\.\[\]]+)\}/', '[$1]', $text);
    }

    /**
     * One entry of "warnings" in the portable shape.
     */
    private static function warning(string $path, string $reason, string $severity): array
    {
        return ['path' => $path, 'reason' => $reason, 'severity' => $severity];
    }

    /**
     * @return string|WP_Error The full table name, when Fluent Forms has made the table.
     */
    public static function proTable(string $table, string $message)
    {
        global $wpdb;

        $full = $wpdb->prefix . $table;

        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $full)) === $full ? $full : new WP_Error('nomimcp_ff_pro', $message); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    public static function missing(): WP_Error
    {
        return new WP_Error('nomimcp_not_found', __('Form not found. Use fluentform_list_forms.', 'nomimcp'));
    }
}
