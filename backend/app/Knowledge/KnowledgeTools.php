<?php

namespace NomiMCP\Knowledge;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Blocks\SiteEditorTools;
use WP_Error;

/**
 * Tools for site context, skills, memory and design systems.
 */
final class KnowledgeTools
{
    public const MEMORY_TYPES = ['preference', 'decision', 'project', 'reference'];

    private const MAX_MEMORIES = 300;

    public static function tools(): array
    {
        $id = ['id' => ['type' => 'integer']];

        return [
            [
                'name'        => 'get_site_context',
                'label'       => 'Get site context',
                'description' => 'Call this first in every conversation. Returns the site owner\'s instructions, the active design system, the skills available (read one with get_skill before doing that kind of work) and the titles of saved memories.',
                'group'       => 'Knowledge',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => [],
                'handler'     => [self::class, 'context'],
            ],
            [
                'name'        => 'list_skills',
                'label'       => 'List skills',
                'description' => 'List the skills: step-by-step guidance for kinds of work on this site, such as editing blocks or checking a site after changes.',
                'group'       => 'Knowledge',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => [],
                'handler'     => [self::class, 'listSkills'],
            ],
            [
                'name'        => 'get_skill',
                'label'       => 'Get skill',
                'description' => 'Read a skill in full. Do this before starting the kind of work it covers, and follow it.',
                'group'       => 'Knowledge',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => ['name' => ['type' => 'string', 'description' => 'Skill name from list_skills.']],
                'required'    => ['name'],
                'handler'     => [self::class, 'getSkill'],
            ],
            [
                'name'        => 'save_skill',
                'label'       => 'Save skill',
                'description' => 'Create or update a custom skill for this site: reusable instructions for a kind of work, written in Markdown. Use the same name to update. A custom skill with the name of a built-in one replaces it.',
                'group'       => 'Knowledge',
                'risk'        => 'admin',
                'cap'         => 'manage_options',
                'input'       => [
                    'name'        => ['type' => 'string', 'description' => 'Short name in lowercase with dashes.'],
                    'title'       => ['type' => 'string'],
                    'description' => ['type' => 'string', 'description' => 'One sentence: when to use this skill.'],
                    'content'     => ['type' => 'string', 'description' => 'The instructions, in Markdown.'],
                ],
                'required' => ['name', 'description', 'content'],
                'handler'  => [self::class, 'saveSkill'],
            ],
            [
                'name'        => 'delete_skill',
                'label'       => 'Delete skill',
                'description' => 'Remove a custom skill. Built-in skills cannot be deleted; the site owner can switch them off.',
                'group'       => 'Knowledge',
                'risk'        => 'admin',
                'cap'         => 'manage_options',
                'input'       => ['name' => ['type' => 'string']],
                'required'    => ['name'],
                'handler'     => [self::class, 'deleteSkill'],
            ],
            [
                'name'        => 'list_memories',
                'label'       => 'List memories',
                'description' => 'List what was saved about this site and its people in earlier conversations: preferences, decisions, ongoing projects and useful references.',
                'group'       => 'Knowledge',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => [
                    'type'   => ['type' => 'string', 'enum' => self::MEMORY_TYPES],
                    'search' => ['type' => 'string'],
                ],
                'handler' => [self::class, 'listMemories'],
            ],
            [
                'name'        => 'get_memory',
                'label'       => 'Get memory',
                'description' => 'Read one saved memory in full.',
                'group'       => 'Knowledge',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => $id,
                'required'    => ['id'],
                'handler'     => [self::class, 'getMemory'],
            ],
            [
                'name'        => 'save_memory',
                'label'       => 'Save memory',
                'description' => 'Remember something for later conversations: a preference of the user, a decision and its reason, the state of an ongoing project, or a useful reference. Save facts that will still matter next week, not the steps of the current task. Never save passwords or keys. Pass "id" to update a memory instead of adding a duplicate.',
                'group'       => 'Knowledge',
                'risk'        => 'write',
                'cap'         => 'edit_posts',
                'input'       => $id + [
                    'title'   => ['type' => 'string', 'description' => 'Short title that says what this is about.'],
                    'content' => ['type' => 'string'],
                    'type'    => ['type' => 'string', 'enum' => self::MEMORY_TYPES, 'default' => 'reference'],
                    'scope'   => ['type' => 'string', 'enum' => ['site', 'user'], 'default' => 'site', 'description' => '"site": for everyone working on this site. "user": only for the connected user, such as personal preferences.'],
                ],
                'required' => ['title', 'content'],
                'handler'  => [self::class, 'saveMemory'],
            ],
            [
                'name'        => 'delete_memory',
                'label'       => 'Delete memory',
                'description' => 'Forget a saved memory that is wrong or no longer needed.',
                'group'       => 'Knowledge',
                'risk'        => 'write',
                'cap'         => 'edit_posts',
                'input'       => $id,
                'required'    => ['id'],
                'handler'     => [self::class, 'deleteMemory'],
            ],
            [
                'name'        => 'list_designs',
                'label'       => 'List design systems',
                'description' => 'List the saved design systems (brand kits) and which one is active.',
                'group'       => 'Knowledge',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => [],
                'handler'     => [self::class, 'listDesigns'],
            ],
            [
                'name'        => 'get_design',
                'label'       => 'Get design system',
                'description' => 'Read a design system: colours, fonts, sizes, spacing, button style and rules. Without an id, returns the active one. Follow it for every page you build or restyle.',
                'group'       => 'Knowledge',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => $id,
                'handler'     => [self::class, 'getDesign'],
            ],
            [
                'name'        => 'check_design',
                'label'       => 'Check page against design',
                'description' => 'Check a page before you publish it against the design system: pass its HTML and CSS (or only its text) as "output". Reports colours and fonts that are not in the design, text that is hard to read, placeholder and filler text, em dashes, images without alt text and extra H1 headings. Fix every "error", and each "warning" unless the user asked for it. It also returns the design\'s own rules and what it could not check: go through those yourself. Without an id, the active design is used; with no design at all, only the general checks run.',
                'group'       => 'Knowledge',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'idempotent'  => true,
                'log'         => false,
                'input'       => $id + ['output' => ['type' => 'string', 'description' => 'The page as you are about to save it: block markup, HTML and CSS, or plain text.']],
                'required'    => ['output'],
                'handler'     => [self::class, 'checkDesign'],
            ],
            [
                'name'        => 'save_design',
                'label'       => 'Save design system',
                'description' => 'Create or update a design system. Colours are hex values with a slug, for example {"name": "Primary", "slug": "primary", "value": "#0F766E", "use": "buttons and links"}. The result lists any problems found, such as unreadable colour pairs.',
                'group'       => 'Knowledge',
                'risk'        => 'admin',
                'cap'         => 'edit_theme_options',
                'input'       => $id + [
                    'name'   => ['type' => 'string'],
                    'design' => [
                        'type'       => 'object',
                        'properties' => [
                            'colors'     => ['type' => 'array', 'items' => ['type' => 'object']],
                            'fonts'      => ['type' => 'object', 'description' => '{"heading": "...", "body": "..."} as CSS font-family values.'],
                            'font_sizes' => ['type' => 'array', 'items' => ['type' => 'object'], 'description' => '[{"name", "slug", "value"}]'],
                            'spacing'    => ['type' => 'array', 'items' => ['type' => 'object'], 'description' => '[{"name", "slug", "value"}]'],
                            'radius'     => ['type' => 'string'],
                            'buttons'    => ['type' => 'object', 'description' => '{"background", "text", "radius"}: colour slugs or hex values.'],
                            'rules'      => ['type' => 'string', 'description' => 'Rules in plain language: tone, layout, what to do and what to avoid.'],
                        ],
                    ],
                ],
                'required' => ['name', 'design'],
                'handler'  => [self::class, 'saveDesign'],
            ],
            [
                'name'        => 'activate_design',
                'label'       => 'Activate design system',
                'description' => 'Make a saved design system the active one. With "apply_to_theme": true, its colours, font sizes and fonts are also added to the theme\'s global styles, so blocks can use them by name.',
                'group'       => 'Knowledge',
                'risk'        => 'admin',
                'cap'         => 'edit_theme_options',
                'input'       => $id + ['apply_to_theme' => ['type' => 'boolean', 'default' => false]],
                'required'    => ['id'],
                'handler'     => [self::class, 'activateDesign'],
            ],
            [
                'name'        => 'delete_design',
                'label'       => 'Delete design system',
                'description' => 'Remove a saved design system.',
                'group'       => 'Knowledge',
                'risk'        => 'admin',
                'cap'         => 'edit_theme_options',
                'input'       => $id,
                'required'    => ['id'],
                'handler'     => [self::class, 'deleteDesign'],
            ],
        ];
    }

    public static function context(): array
    {
        $designId = Designs::activeId();

        $context = [
            'site'         => ['name' => get_bloginfo('name'), 'url' => home_url(), 'language' => get_locale(), 'block_theme' => wp_is_block_theme(), 'theme' => wp_get_theme()->get('Name')],
            'instructions' => (string) get_option('nomimcp_site_instructions', ''),
            'design'       => $designId ? Designs::read($designId) : null,
            'design_owner' => DesignAuthority::resolve(),
            'read_mode'    => (bool) \NomiMCP\Mcp\Settings::get('read_mode') ? 'On: only read tools work. Do not try to change anything; tell the user an administrator can switch Read Mode off on the Nomi MCP Permissions page.' : 'Off',
            'skills'       => self::listSkills()['skills'],
            'memories'     => self::listMemories([])['memories'],
            'how_to_work'  => 'Follow the instructions and the design; design_owner says where the design comes from and how to apply it. Before a kind of work a skill covers, read it with get_skill. Read a memory with get_memory when its title is relevant. Every change is logged; undo_action reverts one.',
        ];

        /**
         * Add to the site context AI apps read at the start of a conversation.
         */
        return (array) apply_filters('nomimcp_site_context', $context);
    }

    public static function listSkills(): array
    {
        return ['skills' => array_values(array_map(static fn ($skill) => array_intersect_key($skill, array_flip(['name', 'title', 'description', 'source'])), Skills::all()))];
    }

    public static function getSkill(array $in)
    {
        $skill = Skills::all()[sanitize_title((string) ($in['name'] ?? ''))] ?? null;

        if (!$skill) {
            return new WP_Error('nomimcp_not_found', __('Skill not found. Use list_skills to see the names.', 'nomimcp'));
        }

        return ['name' => $skill['name'], 'title' => $skill['title'], 'description' => $skill['description'], 'content' => Skills::content($skill)];
    }

    public static function saveSkill(array $in)
    {
        $name = sanitize_title((string) ($in['name'] ?? ''));

        if ($name === '') {
            return new WP_Error('nomimcp_missing', __('Give the skill a name.', 'nomimcp'));
        }

        $existing = Skills::all(true)[$name] ?? null;
        $saved    = Store::save(Store::SKILL, (int) ($existing['id'] ?? 0), [
            'post_name'    => $name,
            'post_title'   => (string) ($in['title'] ?? $name),
            'post_excerpt' => (string) $in['description'],
            'post_content' => (string) $in['content'],
        ]);

        return is_wp_error($saved) ? $saved : ['name' => $name, 'id' => $saved, '_summary' => sprintf('Saved skill "%s"', $name)];
    }

    public static function deleteSkill(array $in)
    {
        $name  = sanitize_title((string) ($in['name'] ?? ''));
        $skill = Skills::all(true)[$name] ?? null;

        if (!$skill || !isset($skill['id'])) {
            return new WP_Error('nomimcp_not_found', __('No custom skill has this name. Built-in skills cannot be deleted.', 'nomimcp'));
        }

        $result = Store::trash(Store::SKILL, $skill['id']);

        return is_wp_error($result) ? $result : ['deleted' => $name, '_summary' => sprintf('Deleted skill "%s"', $name)];
    }

    public static function listMemories(array $in): array
    {
        $memories = [];

        foreach (Store::all(Store::MEMORY, ['s' => (string) ($in['search'] ?? ''), 'orderby' => 'modified', 'order' => 'DESC']) as $post) {
            $memory = self::memory($post);

            if (!self::canSee($post) || (!empty($in['type']) && $memory['type'] !== $in['type'])) {
                continue;
            }

            unset($memory['content']);
            $memories[] = $memory;
        }

        return ['memories' => $memories];
    }

    public static function getMemory(array $in)
    {
        $post = Store::find(Store::MEMORY, (int) ($in['id'] ?? 0));

        if (is_wp_error($post) || !self::canSee($post)) {
            return new WP_Error('nomimcp_not_found', __('Memory not found.', 'nomimcp'));
        }

        return self::memory($post);
    }

    public static function saveMemory(array $in)
    {
        $id = (int) ($in['id'] ?? 0);

        if ($id) {
            $post = Store::find(Store::MEMORY, $id);

            if (is_wp_error($post) || !self::canSee($post)) {
                return new WP_Error('nomimcp_not_found', __('Memory not found.', 'nomimcp'));
            }
        } elseif ((int) wp_count_posts(Store::MEMORY)->publish >= self::MAX_MEMORIES) {
            /* translators: %d: number of memories */
            return new WP_Error('nomimcp_memory_full', sprintf(__('This site already has %d memories. Update or delete old ones first.', 'nomimcp'), self::MAX_MEMORIES));
        }

        $type  = \in_array($in['type'] ?? '', self::MEMORY_TYPES, true) ? $in['type'] : 'reference';
        $scope = ($in['scope'] ?? 'site') === 'user' ? 'user' : 'site';
        $saved = Store::save(Store::MEMORY, $id, ['post_title' => (string) $in['title'], 'post_content' => (string) $in['content']], ['_nomimcp_type' => $type, '_nomimcp_scope' => $scope]);

        return is_wp_error($saved) ? $saved : ['id' => $saved, 'title' => (string) $in['title'], 'type' => $type, 'scope' => $scope, '_summary' => sprintf('Remembered "%s"', $in['title'])];
    }

    public static function deleteMemory(array $in)
    {
        $post = Store::find(Store::MEMORY, (int) ($in['id'] ?? 0));

        if (is_wp_error($post) || !self::canSee($post)) {
            return new WP_Error('nomimcp_not_found', __('Memory not found.', 'nomimcp'));
        }

        $result = Store::trash(Store::MEMORY, $post->ID);

        return is_wp_error($result) ? $result : ['deleted' => $post->ID, '_summary' => sprintf('Forgot "%s"', $post->post_title)];
    }

    public static function listDesigns(): array
    {
        $active = Designs::activeId();

        return ['designs' => array_map(static fn ($post) => ['id' => $post->ID, 'name' => $post->post_title, 'active' => $post->ID === $active], Store::all(Store::DESIGN))];
    }

    public static function getDesign(array $in)
    {
        $id = (int) ($in['id'] ?? 0) ?: Designs::activeId();

        if (!$id) {
            return new WP_Error('nomimcp_no_design', __('No design system is active on this site. Use the theme\'s global styles (get_global_styles) as the guide, or create one with save_design.', 'nomimcp'));
        }

        $post = Store::find(Store::DESIGN, $id);

        return is_wp_error($post) ? $post : Designs::read($id);
    }

    public static function checkDesign(array $in)
    {
        $output = (string) ($in['output'] ?? '');

        if (trim($output) === '') {
            return new WP_Error('nomimcp_empty', __('Pass the page to check as "output".', 'nomimcp'));
        }

        if (\strlen($output) > MB_IN_BYTES) {
            return new WP_Error('nomimcp_too_large', __('The page is larger than 1 MB. Check it in parts.', 'nomimcp'));
        }

        $id = (int) ($in['id'] ?? 0) ?: Designs::activeId();

        if ($id && is_wp_error($post = Store::find(Store::DESIGN, $id))) {
            return $post;
        }

        $design = $id ? Designs::read($id) : Designs::clean([]);
        $result = Designs::preflight($design, $output);

        return [
            'ok'         => $result['ok'],
            'design'     => $id ? ['id' => $id, 'name' => $design['name'], 'active' => $design['active']] : null,
            'violations' => $result['violations'],
            'rules'      => $design['rules'],
            'checked'    => $result['checked'],
            'not_checked' => $result['not_checked'],
        ] + ($id ? [] : ['note' => 'No design system is active, so only the general checks ran. Use the theme\'s global styles (get_global_styles) as the guide for colours and fonts.']);
    }

    public static function saveDesign(array $in)
    {
        $design = Designs::clean((array) ($in['design'] ?? []));
        $saved  = Store::save(Store::DESIGN, (int) ($in['id'] ?? 0), ['post_title' => (string) $in['name'], 'post_content' => wp_json_encode($design)]);

        if (is_wp_error($saved)) {
            return $saved;
        }

        return ['id' => $saved, 'name' => (string) $in['name'], 'active' => $saved === Designs::activeId(), 'problems' => Designs::check($design), '_summary' => sprintf('Saved design system "%s"', $in['name'])];
    }

    public static function activateDesign(array $in)
    {
        $post = Store::find(Store::DESIGN, (int) ($in['id'] ?? 0));

        if (is_wp_error($post)) {
            return $post;
        }

        $design = Designs::read($post->ID);
        $errors = array_filter(Designs::check($design), static fn ($issue) => $issue['level'] === 'error');

        if ($errors) {
            return new WP_Error('nomimcp_design_invalid', __('This design has problems that must be fixed first:', 'nomimcp') . ' ' . implode(' ', array_column($errors, 'message')));
        }

        $applied = false;

        if (!empty($in['apply_to_theme'])) {
            $settings = Designs::themeSettings($design);

            if (is_wp_error($settings)) {
                return $settings;
            }

            $result = SiteEditorTools::updateGlobalStyles(['settings' => $settings]);

            if (is_wp_error($result)) {
                return $result;
            }

            $applied = true;
        }

        \NomiMCP\Activity\Recorder::snapshot('option', 'nomimcp_active_design', 'update', ['exists' => true, 'value' => Designs::activeId()]);
        Designs::activate($post->ID);

        return ['id' => $post->ID, 'name' => $post->post_title, 'active' => true, 'applied_to_theme' => $applied, '_summary' => sprintf('Activated design system "%s"', $post->post_title)];
    }

    public static function deleteDesign(array $in)
    {
        $result = Store::trash(Store::DESIGN, (int) ($in['id'] ?? 0));

        return is_wp_error($result) ? $result : ['deleted' => (int) $in['id'], '_summary' => 'Deleted a design system'];
    }

    public static function memory(\WP_Post $post): array
    {
        $user = get_userdata((int) $post->post_author);

        return [
            'id'       => $post->ID,
            'title'    => $post->post_title,
            'type'     => get_post_meta($post->ID, '_nomimcp_type', true) ?: 'reference',
            'scope'    => get_post_meta($post->ID, '_nomimcp_scope', true) ?: 'site',
            'saved_by' => $user ? $user->display_name : '',
            'updated'  => $post->post_modified,
            'content'  => $post->post_content,
        ];
    }

    /**
     * Personal memories are only for the user who saved them.
     */
    private static function canSee(\WP_Post $post): bool
    {
        return get_post_meta($post->ID, '_nomimcp_scope', true) !== 'user' || (int) $post->post_author === get_current_user_id();
    }
}
