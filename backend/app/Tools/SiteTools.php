<?php

namespace NomiMCP\Tools;

if (!defined('ABSPATH')) {
    exit;
}

final class SiteTools
{
    public static function tools(): array
    {
        return [
            [
                'name'        => 'site_info',
                'label'       => 'Site info',
                'description' => 'Basic facts about the site: name, URL, WordPress and PHP version, active theme, language, content counts.',
                'group'       => 'Site',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => [],
                'handler'     => [self::class, 'info'],
            ],
            [
                'name'        => 'site_health',
                'label'       => 'Site health',
                'description' => 'Run the WordPress Site Health checks and list pending updates. Returns only checks that need attention unless "all" is true.',
                'group'       => 'Site',
                'risk'        => 'read',
                'cap'         => 'view_site_health_checks',
                'input'       => ['all' => ['type' => 'boolean', 'default' => false]],
                'handler'     => [self::class, 'health'],
            ],
            [
                'name'        => 'list_plugins',
                'label'       => 'List plugins',
                'description' => 'List installed plugins with version, active state and available updates.',
                'group'       => 'Site',
                'risk'        => 'read',
                'cap'         => 'activate_plugins',
                'input'       => [],
                'handler'     => [self::class, 'plugins'],
            ],
            [
                'name'        => 'list_themes',
                'label'       => 'List themes',
                'description' => 'List installed themes with version, active state and available updates.',
                'group'       => 'Site',
                'risk'        => 'read',
                'cap'         => 'switch_themes',
                'input'       => [],
                'handler'     => [self::class, 'themes'],
            ],
            [
                'name'        => 'get_access_status',
                'label'       => 'Get access status',
                'description' => 'Explain what this connection may do: the site preset, this connection\'s own preset, whether Read Mode is on, and how many tools are hidden and why. Call this when a tool you expected is missing. After the owner changes a setting, reconnect or refresh the tool list in your app: the list is only read when a connection starts.',
                'group'       => 'Site',
                'risk'        => 'read',
                'cap'         => 'read',
                'idempotent'  => true,
                'input'       => [],
                'handler'     => [self::class, 'accessStatus'],
            ],
        ];
    }

    /**
     * Why tools are available or hidden for this connection, in words an AI app can act on.
     */
    public static function accessStatus(): array
    {
        $reasons = [
            'nomimcp_preset'    => 'preset_too_low',
            'nomimcp_read_mode' => 'read_mode_on',
            'nomimcp_tool_off'  => 'switched_off_by_owner',
            'nomimcp_cap'       => 'wordpress_role_too_low',
        ];
        $hidden    = [];
        $available = 0;

        foreach (\NomiMCP\Mcp\ToolRegistry::all() as $tool) {
            $check = \NomiMCP\Mcp\Policy::check($tool);

            if ($check === true) {
                ++$available;

                continue;
            }

            // An add-on's refusal can name its own reason in the error data; it comes before the general one.
            $data   = $check->get_error_data();
            $reason = \is_array($data) && !empty($data['reason']) ? (string) $data['reason'] : ($reasons[$check->get_error_code()] ?? 'other');

            $hidden[$reason]['count']   = ($hidden[$reason]['count'] ?? 0) + 1;
            $hidden[$reason]['tools'][] = $tool['name'];
        }

        foreach ($hidden as &$group) {
            $group['tools'] = \array_slice($group['tools'], 0, 40);
        }
        unset($group);

        $connection = \NomiMCP\Mcp\Connection::preset();
        $site       = (string) \NomiMCP\Mcp\Settings::get('preset');
        $effective  = \NomiMCP\Mcp\Policy::effectivePreset();
        $notes      = [];

        if (isset($hidden['preset_too_low']) && $effective !== 'admin') {
            $notes[] = sprintf('This connection works at the "%s" preset. Tools above it are hidden.', $effective);
        }

        if (isset($hidden['read_mode_on'])) {
            $notes[] = 'Read Mode is on, so every tool that changes something is hidden.';
        }

        $status = [
            'site_preset'       => $site,
            'connection_preset' => $connection ?? $site,
            'effective_preset'  => $effective,
            'read_mode'         => (bool) \NomiMCP\Mcp\Settings::get('read_mode'),
            'tools_available'   => $available,
            'tools_hidden'      => $hidden,
            'what_to_do'        => $notes,
        ];

        /**
         * The access status an AI app reads, for example with an add-on's own modes and notes added.
         *
         * @param array $status
         */
        return (array) apply_filters('nomimcp_access_status', $status);
    }

    public static function info(): array
    {
        $theme = wp_get_theme();

        return [
            'name'        => get_bloginfo('name'),
            'tagline'     => get_bloginfo('description'),
            'url'         => home_url(),
            'admin_url'   => admin_url(),
            'wordpress'   => get_bloginfo('version'),
            'php'         => PHP_VERSION,
            'environment' => wp_get_environment_type(),
            'language'    => get_locale(),
            'timezone'    => wp_timezone_string(),
            'multisite'   => is_multisite(),
            'permalinks'  => get_option('permalink_structure') ?: 'plain',
            'theme'       => ['name' => $theme->get('Name'), 'version' => $theme->get('Version'), 'block_theme' => $theme->is_block_theme()],
            'counts'      => [
                'posts'            => (int) wp_count_posts('post')->publish,
                'pages'            => (int) wp_count_posts('page')->publish,
                'drafts'           => (int) wp_count_posts('post')->draft + (int) wp_count_posts('page')->draft,
                'comments_pending' => (int) wp_count_comments()->moderated,
                'media'            => (int) array_sum((array) wp_count_attachments()),
            ],
        ];
    }

    public static function health(array $in): array
    {
        // The checks themselves use these: file paths, the PHP version check, plugin data, and pending updates.
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/misc.php';
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/update.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';

        $health  = \WP_Site_Health::get_instance();
        $results = [];

        foreach (\WP_Site_Health::get_tests()['direct'] as $name => $test) {
            try {
                if (\is_string($test['test'])) {
                    $method = 'get_test_' . $test['test'];
                    $result = \is_callable([$health, $method]) ? $health->{$method}() : null;
                } else {
                    $result = \is_callable($test['test']) ? \call_user_func($test['test']) : null;
                }
            } catch (\Throwable $e) {
                $result = null;
            }

            if (!\is_array($result) || (empty($in['all']) && ($result['status'] ?? 'good') === 'good')) {
                continue;
            }

            $results[] = [
                'check'       => $name,
                'status'      => $result['status'] ?? '',
                'label'       => $result['label'] ?? '',
                'description' => trim(wp_strip_all_tags($result['description'] ?? '')),
            ];
        }

        $updates = wp_get_update_data()['counts'];

        return [
            'checks'  => $results,
            'updates' => ['plugins' => (int) $updates['plugins'], 'themes' => (int) $updates['themes'], 'wordpress' => (int) $updates['wordpress']],
        ];
    }

    public static function plugins(): array
    {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        $updates = get_site_transient('update_plugins');
        $plugins = [];

        foreach (get_plugins() as $file => $data) {
            $plugins[] = [
                'plugin'  => $file,
                'name'    => $data['Name'],
                'version' => $data['Version'],
                'active'  => is_plugin_active($file),
                'update'  => $updates->response[$file]->new_version ?? null,
            ];
        }

        return ['plugins' => $plugins];
    }

    public static function themes(): array
    {
        $updates = get_site_transient('update_themes');
        $active  = get_stylesheet();
        $themes  = [];

        foreach (wp_get_themes() as $stylesheet => $theme) {
            $themes[] = [
                'theme'   => $stylesheet,
                'name'    => $theme->get('Name'),
                'version' => $theme->get('Version'),
                'active'  => $stylesheet === $active,
                'update'  => $updates->response[$stylesheet]['new_version'] ?? null,
            ];
        }

        return ['themes' => $themes];
    }
}
