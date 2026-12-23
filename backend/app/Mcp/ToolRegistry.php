<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;
use NomiMCP\Integrations\Registry as Integrations;
use NomiMCP\Knowledge\KnowledgeTools;
use NomiMCP\Tools\ActivityTools;
use NomiMCP\Tools\CommentTools;
use NomiMCP\Tools\MaintenanceTools;
use NomiMCP\Tools\ReadTools;
use NomiMCP\Tools\MediaTools;
use NomiMCP\Tools\MenuTools;
use NomiMCP\Tools\PostTools;
use NomiMCP\Tools\SiteTools;
use NomiMCP\Tools\TaxonomyTools;
use NomiMCP\Tools\UserTools;

/**
 * Turns tool definitions into WordPress Abilities and runs them through the policy and the activity log.
 *
 * A tool definition is an array:
 *   name        string   MCP tool name, snake_case
 *   label       string
 *   description string   What the AI reads to decide when to call it
 *   group       string   Label used to group tools in the admin page
 *   risk        string   read | write | publish | admin | power
 *   cap         string   WordPress capability the connected user needs
 *   input       array    JSON Schema properties
 *   required    string[] Required property names
 *   handler     callable fn(array $input): array|WP_Error
 *   log         bool     false to keep the call out of the activity log (default true)
 *   log_full    bool     true to log the input exactly as sent, for example code that was run
 */
final class ToolRegistry
{
    public const CATEGORY = 'nomimcp';

    private const PROVIDERS = [
        PostTools::class,
        MediaTools::class,
        TaxonomyTools::class,
        CommentTools::class,
        MenuTools::class,
        UserTools::class,
        SiteTools::class,
        MaintenanceTools::class,
        ActivityTools::class,
        KnowledgeTools::class,
        \NomiMCP\Seo\AuditTools::class,
        \NomiMCP\Seo\SchemaTools::class,
        ReadTools::class,
    ];

    private static ?array $tools = null;

    /**
     * @return array<string,array> Tool definitions keyed by tool name.
     */
    public static function all(): array
    {
        if (self::$tools === null) {
            $tools = [];

            foreach (self::PROVIDERS as $provider) {
                foreach ($provider::tools() as $tool) {
                    $tools[$tool['name']] = $tool;
                }
            }

            // Tools that belong to a plugin, theme or feature load only where that is active.
            $tools += Integrations::tools();

            /**
             * Add or change tools.
             *
             * @param array<string,array> $tools
             */
            self::$tools = apply_filters('nomimcp_tools', $tools);
        }

        return self::$tools;
    }

    public static function abilityName(string $toolName): string
    {
        return self::CATEGORY . '/' . str_replace('_', '-', $toolName);
    }

    public static function toolNameOfAbility(string $abilityName): ?string
    {
        if (strpos($abilityName, self::CATEGORY . '/') !== 0) {
            return null;
        }

        $name = str_replace('-', '_', substr($abilityName, \strlen(self::CATEGORY) + 1));

        return isset(self::all()[$name]) ? $name : null;
    }

    public static function registerCategory(): void
    {
        wp_register_ability_category(self::CATEGORY, [
            'label'       => 'Nomi MCP',
            'description' => __('Site management tools with activity log and undo.', 'nomimcp'),
        ]);
    }

    public static function registerAbilities(): void
    {
        foreach (self::all() as $tool) {
            $schema = ['type' => 'object', 'additionalProperties' => false];

            if (!empty($tool['input'])) {
                $schema['properties'] = $tool['input'];
            }

            if (!empty($tool['required'])) {
                $schema['required'] = $tool['required'];
            }

            $ability = [
                'label'               => $tool['label'],
                'description'         => $tool['description'],
                'category'            => self::CATEGORY,
                'input_schema'        => $schema,
                'execute_callback'    => static fn ($input = null) => self::run($tool, (array) $input),
                'permission_callback' => static fn ($input = null) => self::permit($tool, (array) $input),
                'meta'                => [
                    'annotations'  => self::annotations($tool),
                    'show_in_rest' => false,
                    // Served by our own MCP server only, not by the adapter's default discovery server.
                    'mcp'          => ['public' => false],
                    // The tool contract: what kind of action it is and how a change can be taken back.
                    'nomimcp'      => [
                        'risk'  => $tool['risk'],
                        'group' => $tool['group'] ?? '',
                        'undo'  => $tool['risk'] === 'read' ? 'none' : ($tool['undo'] ?? 'undo_action'),
                    ],
                ],
            ];

            // Only where a tool describes its result: a blanket schema would reject tools that return lists.
            if (!empty($tool['output'])) {
                $ability['output_schema'] = $tool['output'];
            }

            wp_register_ability(self::abilityName($tool['name']), $ability);
        }
    }

    /**
     * MCP hints for AI apps. A tool can state them itself (readonly, destructive, idempotent, open_world); otherwise
     * they follow from its risk and its name: trash_/delete_/remove_ tools are destructive, update_/set_ tools idempotent.
     */
    public static function annotations(array $tool): array
    {
        $readonly    = (bool) ($tool['readonly'] ?? $tool['risk'] === 'read');
        $destructive = !$readonly && (bool) ($tool['destructive'] ?? (\in_array($tool['risk'], ['admin', 'power'], true) || preg_match('/(^|_)(trash|delete|remove|spam|reject|uninstall|deactivate)(_|$)/', $tool['name'])));
        $idempotent  = (bool) ($tool['idempotent'] ?? ($readonly || preg_match('/^(update|set|toggle|activate|enable|apply|assign|save)_/', $tool['name'])));

        return [
            'title'       => $tool['label'],
            'readonly'    => $readonly,
            'destructive' => $destructive,
            'idempotent'  => $idempotent,
            'openWorldHint' => (bool) ($tool['open_world'] ?? false),
        ];
    }

    /**
     * Policy check for one call. Refusals are written to the activity log, so the owner sees what was tried.
     *
     * @return true|\WP_Error
     */
    private static function permit(array $tool, array $input)
    {
        $check = Policy::check($tool);

        if (is_wp_error($check) && is_user_logged_in()) {
            Recorder::logExternal($tool['name'], $input, $tool['risk'], 'denied', $check->get_error_message());
        }

        return $check;
    }

    /**
     * @return array|\WP_Error
     */
    private static function run(array $tool, array $input)
    {
        /**
         * Short-circuit a call before it runs.
         *
         * @param null|array|\WP_Error $result Return non-null to skip running the tool.
         */
        $limited = RateLimit::hit($tool);

        if (is_wp_error($limited)) {
            Recorder::logExternal($tool['name'], $input, $tool['risk'], 'denied', $limited->get_error_message());

            return $limited;
        }

        $pre = apply_filters('nomimcp_pre_run', null, $tool, $input);

        return $pre !== null ? $pre : self::execute($tool, $input);
    }

    /**
     * Run a tool's handler. While it runs, the user can post neither unfiltered HTML nor custom CSS, so WordPress
     * removes scripts, custom CSS and other unsafe markup from everything an AI app writes: posts, block
     * attributes, global styles, excerpts, comments, term descriptions.
     * Tools marked "keep_html" only put back what a snapshot saved, so they keep the markup as it was.
     *
     * @return mixed
     */
    private static function call(array $tool, array $input)
    {
        if (!empty($tool['keep_html'])) {
            return \call_user_func($tool['handler'], $input);
        }

        $deny = static fn (array $caps, string $cap): array => \in_array($cap, ['unfiltered_html', 'edit_css'], true) ? ['do_not_allow'] : $caps;

        // map_meta_cap also applies to super admins, unlike user_has_cap.
        add_filter('map_meta_cap', $deny, PHP_INT_MAX, 2);
        add_filter('wp_insert_post_data', [self::class, 'keepUnchangedFields'], 10, 3);
        self::refreshContentFilters();

        try {
            return \call_user_func($tool['handler'], $input);
        } finally {
            remove_filter('map_meta_cap', $deny, PHP_INT_MAX);
            remove_filter('wp_insert_post_data', [self::class, 'keepUnchangedFields'], 10);
            self::refreshContentFilters();
        }
    }

    /**
     * WordPress adds its save filters once, for the user's capabilities at that moment. Do it again after they change.
     */
    private static function refreshContentFilters(): void
    {
        kses_init();
        wp_custom_css_kses_init();
    }

    /**
     * WordPress filters the whole post again on every save. When an AI app changes only the title, the content
     * that a person wrote must stay as it was, including markup that only administrators may add.
     *
     * @param array $data        Slashed and filtered post fields about to be saved.
     * @param array $postarr     Slashed post fields as given.
     * @param array $unsanitized Slashed post fields before filtering.
     */
    public static function keepUnchangedFields(array $data, array $postarr, array $unsanitized): array
    {
        $old = empty($postarr['ID']) ? null : get_post((int) $postarr['ID']);

        if (!$old) {
            return $data;
        }

        foreach (['post_content', 'post_excerpt', 'post_title'] as $field) {
            if (isset($unsanitized[$field]) && wp_unslash($unsanitized[$field]) === $old->{$field}) {
                $data[$field] = wp_slash($old->{$field});
            }
        }

        return $data;
    }

    /**
     * Run a tool and record it. Also used to run an approved call later.
     *
     * @param null|string $client App name to log, when running a call on behalf of an earlier request.
     *
     * @return array|\WP_Error
     */
    public static function execute(array $tool, array $input, ?string $client = null)
    {
        if (($tool['log'] ?? true) === false) {
            try {
                return Redactor::output(self::call($tool, $input));
            } catch (\Throwable $e) {
                return new \WP_Error('nomimcp_tool_failed', $e->getMessage());
            }
        }

        Recorder::begin($tool['name'], $input, $tool['risk'], !empty($tool['log_full']), $client);

        /**
         * A logged tool call starts, after its activity entry exists.
         */
        do_action('nomimcp_tool_started', $tool, $input);

        try {
            $result = self::call($tool, $input);
        } catch (\Throwable $e) {
            $result = new \WP_Error('nomimcp_tool_failed', $e->getMessage());
        }

        /**
         * The tool returned, before its activity entry is closed: snapshots taken here still belong to this call,
         * and the result can be extended (for example with a summary of database changes).
         */
        $result = apply_filters('nomimcp_tool_result', $result, $tool);

        $summary = '';

        if (\is_array($result) && isset($result['_summary'])) {
            $summary = (string) $result['_summary'];
            unset($result['_summary']);
        }

        $activityId = Recorder::currentId();
        Recorder::finish($result, $summary);

        if (is_wp_error($result)) {
            return Redactor::enabled() ? new \WP_Error($result->get_error_code(), Redactor::text($result->get_error_message())) : $result;
        }

        $result = Redactor::output($result);

        if (\is_array($result) && $tool['risk'] !== 'read') {
            $result['activity_id'] = $activityId;
        }

        return $result;
    }
}
