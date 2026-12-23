<?php

namespace NomiMCP\Forms;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * Contact Form 7: forms, their mail settings and messages, to read.
 *
 * Its public helpers can be used by add-ons.
 */
final class ContactForm7Tools
{
    public static function tools(): array
    {
        $id = ['id' => ['type' => 'integer', 'description' => 'Form ID.']];

        return [
            ['name' => 'cf7_check_setup', 'label' => 'Check Contact Form 7 setup', 'description' => 'Check Contact Form 7 before working with it: version, how many forms there are (and in the trash), whether messages are kept (Flamingo), whether reCAPTCHA or Turnstile keys are set, whether WPML or Polylang make per-language copies of forms, and which Contact Form 7 permissions you have.', 'group' => 'Contact Form 7', 'risk' => 'read', 'cap' => 'wpcf7_read_contact_forms', 'idempotent' => true, 'input' => [], 'handler' => [self::class, 'checkSetup']],
            ['name' => 'cf7_list_forms', 'label' => 'List Contact Form 7 forms', 'description' => 'List Contact Form 7 forms with the shortcode that shows each one. "status": "trash" lists trashed forms, to restore them. "search" looks in the title, "locale" (such as "de_DE") picks forms in one language. Paged with "per_page" (max 100) and "page"; "total" counts every match.', 'group' => 'Contact Form 7', 'risk' => 'read', 'cap' => 'wpcf7_read_contact_forms', 'input' => [
                'status'   => ['type' => 'string', 'enum' => ['active', 'trash', 'any'], 'default' => 'active'],
                'search'   => ['type' => 'string', 'description' => 'Part of the form title.'],
                'locale'   => ['type' => 'string'],
                'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50],
                'page'     => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
            ], 'handler' => [self::class, 'list']
            ],
            ['name' => 'cf7_get_form', 'label' => 'Get Contact Form 7 form', 'description' => 'Get a form: its template with form tags, mail settings, messages, language, status and shortcode.', 'group' => 'Contact Form 7', 'risk' => 'read', 'cap' => 'wpcf7_read_contact_forms', 'input' => $id, 'required' => ['id'], 'handler' => [self::class, 'get']],
            ['name' => 'cf7_list_tag_types', 'label' => 'List Contact Form 7 form tags', 'description' => 'List the form tags a Contact Form 7 template can use, with what each one makes, the options it takes and an example. Add-ons add more tags; those are listed by name. Pass "type" for one tag.', 'group' => 'Contact Form 7', 'risk' => 'read', 'cap' => 'wpcf7_read_contact_forms', 'idempotent' => true, 'input' => ['type' => ['type' => 'string', 'description' => 'One tag, such as "select".']], 'handler' => [self::class, 'tagTypes']],
        ];
    }

    /**
 * The tags that come with Contact Form 7, described for writing templates.
*/
    private const TAGS = [
        'text'       => ['Single-line text.', 'placeholder "…", autocomplete:name, minlength:2, maxlength:80, class:…, id:…, a default value in quotes', '<label>Your name [text* your-name autocomplete:name]</label>'],
        'email'      => ['Email address, checked for a valid format.', 'placeholder "…", autocomplete:email', '<label>Your email [email* your-email autocomplete:email]</label>'],
        'tel'        => ['Phone number.', 'placeholder "…", autocomplete:tel', '<label>Phone [tel your-phone]</label>'],
        'url'        => ['Web address.', 'placeholder "…"', '<label>Website [url your-site]</label>'],
        'number'     => ['Number box; "range" makes a slider.', 'min:1, max:10, step:1', '<label>Guests [number guests min:1 max:10]</label>'],
        'date'       => ['Date picker.', 'min:2026-01-01, max:…', '<label>Date [date* event-date]</label>'],
        'textarea'   => ['Multi-line text.', 'placeholder "…", 40x5 (columns x rows), maxlength:2000', '<label>Message [textarea your-message]</label>'],
        'select'     => ['Drop-down list.', 'the choices in quotes, multiple, include_blank, first_as_label', '[select topic first_as_label "Choose a topic" "Sales" "Support"]'],
        'checkbox'   => ['Check boxes.', 'the choices in quotes, use_label_element, exclusive (only one can be ticked)', '[checkbox interests use_label_element "News" "Offers"]'],
        'radio'      => ['Radio buttons; the first is selected unless default: says otherwise.', 'the choices in quotes, use_label_element, default:2', '[radio contact-by use_label_element "Email" "Phone"]'],
        'acceptance' => ['A box the visitor must tick, such as consent to a privacy policy. The text goes between the opening and closing tag.', 'optional (do not require ticking)', '[acceptance privacy] I agree to the privacy policy. [/acceptance]'],
        'quiz'       => ['A question with a set answer, against spam.', '"question|answer" pairs in quotes', '[quiz check "What is 2+3?|5"]'],
        'file'       => ['File upload; the file is attached to the mail when the mail has [field-name] in "attachments".', 'limit:2mb, filetypes:pdf|jpg', '<label>CV [file cv limit:2mb filetypes:pdf]</label>'],
        'hidden'     => ['A hidden value sent with the form.', 'a default value in quotes, default:get (from the page URL)', '[hidden source "landing-page"]'],
        'submit'     => ['The send button.', 'the button text in quotes', '[submit "Send"]'],
    ];

    public static function tagTypes(array $in)
    {
        $out = [];

        foreach (self::TAGS as $type => [$about, $options, $example]) {
            $out[$type] = ['type' => $type, 'about' => $about, 'options' => $options, 'example' => $example, 'required_form' => \in_array($type, ['acceptance', 'quiz', 'hidden', 'submit'], true) ? null : $type . '*'];
        }

        // Tags added by modules and add-ons on this site.
        if (class_exists('WPCF7_FormTagsManager')) {
            $manager = \WPCF7_FormTagsManager::get_instance();

            $types = method_exists($manager, 'collect_tag_types') ? (array) $manager->collect_tag_types() : (method_exists($manager, 'get_tag_types') ? array_keys((array) $manager->get_tag_types()) : []);

            foreach ($types as $type) {
                $type = (string) $type;

                if ($type !== '' && !isset($out[rtrim($type, '*')]) && substr($type, -1) !== '*') {
                    $out[$type] = ['type' => $type, 'about' => 'Added by a module or add-on on this site.'];
                }
            }
        }

        foreach ($out as $type => $row) {
            $out[$type] = array_filter($row, static fn ($value) => $value !== null);
        }

        if (!empty($in['type'])) {
            $type = rtrim(sanitize_key((string) $in['type']), '*');

            return isset($out[$type]) ? $out[$type] : new WP_Error('nomimcp_not_found', __('Contact Form 7 has no such form tag here. Leave out "type" to list them.', 'nomimcp'));
        }

        return ['tags' => array_values($out), 'note' => 'A tag is [type name options]. A * after the type makes it required. The name is used in mail as [name]. Wrap each field in <label>. [response] marks where messages appear; it is added by itself when missing.', 'stores_entries' => class_exists('Flamingo_Inbound_Message') ? 'Flamingo is active and keeps a copy of each message.' : 'Contact Form 7 keeps no copy of messages; they are only emailed. The Flamingo plugin can keep them.'];
    }

    public static function checkSetup(): array
    {
        $counts = wp_count_posts('wpcf7_contact_form');
        $opts   = (array) get_option('wpcf7', []);

        // Only whether keys are set; the keys themselves are never returned.
        $keys = static fn (string $service): bool => !empty($opts[$service]) && \is_array($opts[$service]) && (bool) array_filter($opts[$service]);

        return [
            'active'          => true,
            'version'         => \defined('WPCF7_VERSION') ? (string) WPCF7_VERSION : '',
            'forms'           => (int) ($counts->publish ?? 0) + (int) ($counts->draft ?? 0) + (int) ($counts->private ?? 0) + (int) ($counts->pending ?? 0),
            'trashed_forms'   => (int) ($counts->trash ?? 0),
            'stores_messages' => class_exists('Flamingo_Inbound_Message'),
            'spam_protection' => ['recaptcha' => class_exists('WPCF7_RECAPTCHA') && $keys('recaptcha'), 'turnstile' => class_exists('WPCF7_Turnstile') && $keys('turnstile')],
            'multilingual'    => ['wpml' => \defined('ICL_SITEPRESS_VERSION'), 'polylang' => \defined('POLYLANG_VERSION')],
            'permissions'     => ['read' => current_user_can('wpcf7_read_contact_forms'), 'edit' => current_user_can('wpcf7_edit_contact_forms'), 'delete' => current_user_can('wpcf7_delete_contact_forms')],
            'note'            => class_exists('Flamingo_Inbound_Message') ? 'Flamingo keeps a copy of each message in the dashboard.' : 'Contact Form 7 keeps no copy of messages; they are only emailed. The Flamingo plugin can keep them.',
        ];
    }

    public static function list(array $in = []): array
    {
        $status = (string) ($in['status'] ?? 'active');
        $args   = [
            'post_type'              => 'wpcf7_contact_form',
            'post_status'            => ['trash' => 'trash', 'any' => ['publish', 'draft', 'pending', 'private', 'trash']][$status] ?? ['publish', 'draft', 'pending', 'private'],
            'posts_per_page'         => min(100, max(1, (int) ($in['per_page'] ?? 50))),
            'paged'                  => max(1, (int) ($in['page'] ?? 1)),
            'orderby'                => 'ID',
            'order'                  => 'ASC',
            'update_post_term_cache' => false,
        ];

        if (!empty($in['search'])) {
            $args['s']              = sanitize_text_field((string) $in['search']);
            $args['search_columns'] = ['post_title'];
        }

        if (!empty($in['locale'])) {
            $args['meta_query'] = [['key' => '_locale', 'value' => sanitize_text_field((string) $in['locale'])]]; // phpcs:ignore WordPress.DB.SlowDBQuery
        }

        $query = new \WP_Query($args);
        $forms = [];

        foreach ($query->posts as $post) {
            $form = \WPCF7_ContactForm::get_instance($post);

            if ($form) {
                $forms[] = ['id' => $form->id(), 'title' => $form->title(), 'status' => $post->post_status, 'locale' => (string) $form->locale(), 'shortcode' => $form->shortcode()];
            }
        }

        return ['forms' => $forms, 'total' => (int) $query->found_posts];
    }

    /**
 * One form as cf7_get_form returns it. Add-ons return a form this way too.
*/
    public static function get(array $in)
    {
        $form = \WPCF7_ContactForm::get_instance((int) ($in['id'] ?? 0));

        if (!$form) {
            return new WP_Error('nomimcp_not_found', __('Form not found. Use cf7_list_forms.', 'nomimcp'));
        }

        return [
            'id'        => $form->id(),
            'title'     => $form->title(),
            'status'    => (string) get_post_status($form->id()),
            'locale'    => (string) $form->locale(),
            'shortcode' => $form->shortcode(),
            'form'      => $form->prop('form'),
            'fields'    => array_values(array_filter(array_map(static fn ($tag) => $tag->name ? ['name' => $tag->name, 'type' => $tag->type, 'required' => $tag->is_required()] : null, $form->scan_form_tags()))),
            'mail'      => $form->prop('mail'),
            'mail_2'    => $form->prop('mail_2'),
            'messages'  => $form->prop('messages'),
            'additional_settings' => $form->prop('additional_settings'),
        ];
    }
}
