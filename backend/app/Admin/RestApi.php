<?php

namespace NomiMCP\Admin;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Undo;
use NomiMCP\Integrations\Registry as Integrations;
use NomiMCP\Mcp\AppPasswords;
use NomiMCP\Mcp\Policy;
use NomiMCP\Mcp\Server;
use NomiMCP\Mcp\Settings;
use NomiMCP\Mcp\SiteType;
use NomiMCP\Mcp\ToolRegistry;
use NomiMCP\OAuth\Store;
use NomiMCP\Tools\ActivityTools;
use WP_Error;
use WP_REST_Request;

/**
 * REST API behind the admin page. Administrators only.
 */
final class RestApi
{
    public const REST_NAMESPACE = 'nomimcp/v1';

    public static function routes(): void
    {
        $routes = [
            ['/state', 'GET', 'state'],
            ['/settings', 'POST', 'saveSettings'],
            ['/activity', 'GET', 'activity'],
            ['/activity/(?P<id>\d+)/undo', 'POST', 'undo'],
            ['/activity/undo-today', 'POST', 'undoToday'],
            ['/connections/(?P<grant>[A-Za-z0-9-]+)', 'DELETE', 'disconnect'],
            ['/app-passwords', 'POST', 'createAppPassword'],
            ['/diagnostics', 'GET', 'diagnostics'],
            ['/snapshots', 'GET', 'snapshots'],
        ];

        foreach ($routes as [$route, $method, $callback]) {
            register_rest_route(self::REST_NAMESPACE, $route, [
                'methods'             => $method,
                'callback'            => [self::class, $callback],
                'permission_callback' => static fn () => current_user_can('manage_options'),
            ]);
        }

        register_rest_route(self::REST_NAMESPACE, '/diagnostics/fix', [
            'methods'             => 'POST',
            'callback'            => [self::class, 'fix'],
            'permission_callback' => [self::class, 'mayFix'],
        ]);

        register_rest_route(self::REST_NAMESPACE, Diagnostics::ECHO_ROUTE, [
            'methods'             => 'GET',
            'callback'            => [Diagnostics::class, 'echo'],
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * Fixes that change .htaccess need a network administrator on multisite.
     */
    public static function mayFix(WP_REST_Request $request): bool
    {
        return current_user_can('manage_options')
            && (!Fixer::changesHtaccess((string) $request->get_param('id')) || Fixer::userMayWriteHtaccess());
    }

    public static function state(): array
    {
        $settings = Settings::all();
        $tools    = [];

        foreach (ToolRegistry::all() as $tool) {
            $tools[] = [
                'name'        => $tool['name'],
                'label'       => $tool['label'],
                'description' => $tool['description'],
                'group'       => $tool['group'],
                'risk'        => $tool['risk'],
                'source'      => 'nomimcp',
                'enabled'     => !\in_array($tool['name'], $settings['disabled_tools'], true),
                'note'        => '',
            ];
        }

        foreach (Server::discovered() as $abilityName => $ability) {
            $name    = str_replace('/', '-', $abilityName);
            $tools[] = [
                'name'        => $name,
                'label'       => $ability->get_label(),
                'description' => $ability->get_description(),
                'group'       => __('From other plugins', 'nomimcp'),
                'risk'        => Policy::riskOfAbility($ability),
                'source'      => strtok($abilityName, '/'),
                'enabled'     => !\in_array($name, $settings['disabled_tools'], true),
                'note'        => '',
            ];
        }

        $user = wp_get_current_user();

        $state = [
            'settings'    => $settings,
            'presetRisks' => Policy::PRESET_RISKS,
            'tools'       => $tools,
            'connections' => self::connections(),
            'site'        => [
                'mcpUrl'        => Server::url(),
                'name'          => get_bloginfo('name'),
                'environment'   => wp_get_environment_type(),
                'type'          => SiteType::detect(),
                'userLogin'     => $user->user_login,
                'appPasswords'  => wp_is_application_passwords_available(),
                'retentionDays' => Settings::retentionDays(),
                'hosting'       => \NomiMCP\Mcp\Hosting::detect(),
                'pageCaches'    => \NomiMCP\Mcp\CachePurge::present(),
            ],
            'designOwner'  => \NomiMCP\Knowledge\DesignAuthority::resolve(),
            'stats'        => self::stats(),
            'brand'        => \NomiMCP\Mcp\Brand::describe(),
            'scheduler'    => \NomiMCP\Mcp\Scheduler::hasActionScheduler() ? 'action_scheduler' : 'wp_cron',
            'integrations' => Integrations::describe(),
            // On a multisite network, network administrators get the Network page.
            'network'      => \NomiMCP\Mcp\Network::canManage(),
        ];

        /**
         * Add-on data for the admin page.
         */
        return apply_filters('nomimcp_admin_state', $state);
    }

    /**
     * Counts for the Overview page: AI actions, changes and refusals in the last 7 days.
     */
    public static function stats(): array
    {
        global $wpdb;

        $since = gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS);
        $row   = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) AS actions, SUM(risk <> 'read' AND status = 'success') AS changes, SUM(status = 'denied') AS denied, SUM(undoable = 1 AND undone_at IS NULL) AS undoable FROM %i WHERE created_at >= %s",
            \NomiMCP\Activity\Recorder::logTable(),
            $since
        ), ARRAY_A); // phpcs:ignore WordPress.DB

        return array_map('intval', (array) $row + ['actions' => 0, 'changes' => 0, 'denied' => 0, 'undoable' => 0]);
    }

    /**
     * Activities that can be undone, with what exactly undo would put back.
     */
    public static function snapshots(WP_REST_Request $request): array
    {
        global $wpdb;

        $perPage = min(50, max(1, (int) ($request->get_param('per_page') ?: 20)));
        $page    = max(1, (int) $request->get_param('page'));
        $log     = \NomiMCP\Activity\Recorder::logTable();
        $shots   = \NomiMCP\Activity\Recorder::snapshotTable();
        // One of two fixed conditions, never user input.
        $where   = $request->get_param('include_undone') ? 'a.undoable = 1' : 'a.undoable = 1 AND a.undone_at IS NULL';

        $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i a WHERE {$where}", $log)); // phpcs:ignore WordPress.DB
        $rows  = (array) $wpdb->get_results($wpdb->prepare("SELECT a.* FROM %i a WHERE {$where} ORDER BY a.id DESC LIMIT %d OFFSET %d", $log, $perPage, ($page - 1) * $perPage)); // phpcs:ignore WordPress.DB
        $items = [];

        foreach ($rows as $row) {
            $objects = (array) $wpdb->get_results($wpdb->prepare("SELECT object_type, object_id, action FROM %i WHERE activity_id = %d ORDER BY id LIMIT 50", $shots, (int) $row->id)); // phpcs:ignore WordPress.DB
            $labels  = [];

            foreach ($objects as $object) {
                $labels[] = self::snapshotLabel((string) $object->object_type, (string) $object->object_id, (string) $object->action);
            }

            $user    = get_userdata((int) $row->user_id);
            $items[] = [
                'id'       => (int) $row->id,
                'tool'     => $row->tool,
                'summary'  => (string) $row->summary,
                'client'   => (string) $row->client,
                'user'     => $user ? $user->display_name : '',
                'time'     => mysql2date('c', $row->created_at . ' +00:00'),
                'undone'   => $row->undone_at !== null,
                'objects'  => array_values(array_unique($labels)),
            ];
        }

        return ['items' => $items, 'total' => $total, 'retentionDays' => Settings::retentionDays()];
    }

    /**
     * A readable name for what one snapshot restores.
     */
    private static function snapshotLabel(string $type, string $id, string $action): string
    {
        switch ($type) {
            case 'post':
                $title = get_the_title((int) $id);

                return sprintf('%s "%s"', ucfirst((string) get_post_type((int) $id) ?: 'post'), $title !== '' ? $title : '#' . $id) . ($action === 'create' ? ' (remove again)' : '');

            case 'meta':
                return sprintf('Custom fields of #%s', $id);

            case 'terms':
                return sprintf('Categories or tags of #%s', $id);

            case 'term':
                $term = get_term((int) $id);

                return $term && !is_wp_error($term) ? sprintf('Term "%s"', $term->name) : 'Term #' . $id;

            case 'comment':
                return 'Comment #' . $id;

            case 'menu':
                return 'Menu #' . $id;

            case 'option':
                return sprintf('Setting "%s"', $id);
        }

        /**
         * Label of a snapshot type added by an add-on.
         */
        return (string) apply_filters('nomimcp_snapshot_label', ucfirst(str_replace('_', ' ', $type)) . ' ' . $id, $type, $id, $action);
    }

    public static function saveSettings(WP_REST_Request $request): array
    {
        $changes = array_intersect_key((array) $request->get_json_params(), array_flip(['enabled', 'preset', 'disabled_tools', 'expose_discovered', 'redact_secrets', 'disabled_integrations', 'design_owner', 'read_mode', 'rate_calls', 'rate_changes']));

        Settings::update($changes);

        return self::state();
    }

    public static function activity(WP_REST_Request $request): array
    {
        $perPage = min(100, max(1, (int) ($request->get_param('per_page') ?: 25)));

        return ActivityTools::query([
            'limit'        => $perPage,
            'offset'       => (max(1, (int) $request->get_param('page')) - 1) * $perPage,
            'changes_only' => $request->get_param('changes_only') !== 'false',
        ]);
    }

    public static function undo(WP_REST_Request $request)
    {
        $result = Undo::activity((int) $request['id'], (bool) $request->get_param('force'));

        if (is_wp_error($result)) {
            $result->add_data(['status' => 409] + (array) $result->get_error_data());

            return $result;
        }

        return ['undone' => (int) $request['id']];
    }

    public static function undoToday(): array
    {
        $startOfDay = new \DateTime('today', wp_timezone());
        $startOfDay->setTimezone(new \DateTimeZone('UTC'));

        return Undo::since($startOfDay->format('Y-m-d H:i:s'));
    }

    public static function disconnect(WP_REST_Request $request): array
    {
        $id = (string) $request['grant'];

        if (!AppPasswords::revoke($id)) {
            Store::revokeGrant($id);
        }

        return ['connections' => self::connections()];
    }

    public static function createAppPassword(WP_REST_Request $request)
    {
        if (!wp_is_application_passwords_available_for_user(wp_get_current_user())) {
            return new WP_Error('nomimcp_app_passwords', __('Application Passwords are not available for your account.', 'nomimcp'), ['status' => 400]);
        }

        $result = AppPasswords::create(get_current_user_id(), (string) $request->get_param('preset'), (string) $request->get_param('app'));

        if (is_wp_error($result)) {
            $result->add_data(['status' => 400]);

            return $result;
        }

        return $result + ['connections' => self::connections()];
    }

    public static function connections(): array
    {
        $oauth = array_map(static fn ($c) => $c + ['type' => 'oauth'], Store::connections());

        return array_merge($oauth, AppPasswords::connections());
    }

    public static function diagnostics(): array
    {
        return ['checks' => Diagnostics::run()];
    }

    /**
     * Apply a fix, then check again. If server rules were written and the problem is still there, they are taken out again.
     */
    public static function fix(WP_REST_Request $request)
    {
        $id     = (string) $request->get_param('id');
        $hadRules = Fixer::hasRules();
        $result = Fixer::apply($id);

        if (is_wp_error($result)) {
            $result->add_data(['status' => 400]);

            return $result;
        }

        $checks = Diagnostics::run();
        $after  = array_values(array_filter($checks, static fn ($check) => $check['id'] === $id))[0] ?? null;
        $fixed  = $after === null || $after['status'] === 'pass';

        if (!$fixed && Fixer::changesHtaccess($id) && !$hadRules) {
            Fixer::removeRules();
            $checks = Diagnostics::run();
        }

        return ['fixed' => $fixed, 'checks' => $checks];
    }
}
