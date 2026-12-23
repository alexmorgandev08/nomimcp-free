<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;
use NomiMCP\Config;
use WP\MCP\Core\McpAdapter;
use WP\MCP\Core\McpServer;
use WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler;
use WP\MCP\Transport\HttpTransport;

/**
 * Registers our MCP server on the MCP Adapter plugin and applies the policy to it.
 */
final class Server
{
    public const ID = 'nomimcp';

    public const ROUTE_NAMESPACE = 'nomimcp';

    public const ROUTE = 'mcp';

    /**
     * Oldest MCP Adapter whose interfaces this server is written for.
     */
    public const ADAPTER_MIN = '0.7.0';

    public static function boot(): void
    {
        add_action('wp_abilities_api_categories_init', [ToolRegistry::class, 'registerCategory']);
        add_action('wp_abilities_api_init', [ToolRegistry::class, 'registerAbilities']);

        // The MCP Adapter plugin is required. Another plugin can still load an older copy of it first; then AI
        // apps cannot connect, but the rest of the plugin keeps working.
        if (!self::adapterReady()) {
            add_action('admin_notices', [self::class, 'adapterNotice']);

            return;
        }

        add_action('mcp_adapter_init', [self::class, 'register']);
        add_filter('mcp_adapter_tool_name', [self::class, 'toolName'], 10, 2);
        add_filter('mcp_adapter_tools_list', [self::class, 'filterList'], 10, 2);
        add_filter('mcp_adapter_pre_tool_call', [self::class, 'guardCall'], 10, 4);
        add_filter('mcp_adapter_tool_call_result', [self::class, 'logDiscovered'], 10, 5);
    }

    /**
     * Version of the MCP Adapter that is loaded, or null when there is none.
     */
    public static function adapterVersion(): ?string
    {
        return class_exists(McpAdapter::class) && \defined(McpAdapter::class . '::VERSION') ? (string) McpAdapter::VERSION : null;
    }

    public static function adapterReady(): bool
    {
        $version = self::adapterVersion();

        return $version !== null && version_compare($version, self::ADAPTER_MIN, '>=');
    }

    /**
     * Why AI apps cannot connect, in words for the administrator.
     */
    public static function adapterProblem(): string
    {
        $version = self::adapterVersion();

        if ($version === null) {
            return __('Nomi MCP needs the MCP Adapter plugin. Install and activate it under Plugins → Add New.', 'nomimcp');
        }

        return sprintf(
            /* translators: 1: version that is loaded, 2: version needed */
            __('Nomi MCP needs MCP Adapter %2$s or newer, but version %1$s is loaded, probably by another plugin that bundles it. Update the MCP Adapter plugin, or update or deactivate the plugin that bundles the old copy.', 'nomimcp'),
            $version,
            self::ADAPTER_MIN
        );
    }

    public static function adapterNotice(): void
    {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        printf('<div class="notice notice-error"><p>%s</p></div>', esc_html(self::adapterProblem()));
    }

    public static function url(): string
    {
        return rest_url(self::ROUTE_NAMESPACE . '/' . self::ROUTE);
    }

    public static function register(McpAdapter $adapter): void
    {
        $abilities = array_map([ToolRegistry::class, 'abilityName'], array_keys(ToolRegistry::all()));

        if (Settings::get('expose_discovered')) {
            $abilities = array_merge($abilities, array_keys(self::discovered()));
        }

        $adapter->create_server(
            self::ID,
            self::ROUTE_NAMESPACE,
            self::ROUTE,
            get_bloginfo('name') . ' (' . Brand::name() . ')',
            __('Manage this WordPress site. Call get_site_context first: it returns the owner\'s instructions, the design system, and the skills to read before each kind of work. Every change is logged and can be undone with undo_action.', 'nomimcp'),
            Config::VERSION,
            [HttpTransport::class],
            ErrorLogMcpErrorHandler::class,
            null,
            $abilities,
            [],
            // Every enabled skill is also an MCP prompt.
            \NomiMCP\Knowledge\SkillPrompt::all(),
            static fn () => is_user_logged_in() && (bool) Settings::get('enabled')
        );
    }

    /**
     * Abilities of other plugins that are marked public for MCP.
     *
     * @return array<string,\WP_Ability>
     */
    public static function discovered(): array
    {
        $found = [];

        foreach (wp_get_abilities() as $ability) {
            $name = $ability->get_name();
            $meta = $ability->get_meta();
            $mcp  = \is_array($meta['mcp'] ?? null) ? $meta['mcp'] : [];

            if (strpos($name, ToolRegistry::CATEGORY . '/') === 0 || strpos($name, 'mcp-adapter/') === 0) {
                continue;
            }

            $public = $mcp['public'] ?? ($meta['public'] ?? false);

            if ($public === true && ($mcp['type'] ?? 'tool') === 'tool') {
                $found[$name] = $ability;
            }
        }

        return $found;
    }

    /**
     * "nomimcp/list-posts" is exposed as "list_posts".
     */
    public static function toolName($name, $ability)
    {
        $toolName = $ability instanceof \WP_Ability ? ToolRegistry::toolNameOfAbility($ability->get_name()) : null;

        return $toolName ?? $name;
    }

    /**
     * Hide tools the current connection may not use, so the AI never sees them.
     */
    public static function filterList($tools, $server)
    {
        if (!$server instanceof McpServer || $server->get_server_id() !== self::ID || !\is_array($tools)) {
            return $tools;
        }

        return array_values(array_filter($tools, static function ($tool) {
            $name = method_exists($tool, 'getName') ? $tool->getName() : ($tool->name ?? '');

            return self::checkByMcpName((string) $name) === true;
        }));
    }

    /**
     * Block calls to abilities of other plugins that the policy does not allow. Our own tools check the policy themselves.
     */
    public static function guardCall($args, $toolName, $mcpTool, $server)
    {
        if (is_wp_error($args) || !$server instanceof McpServer || $server->get_server_id() !== self::ID) {
            return $args;
        }

        $check = self::checkByMcpName((string) $toolName);

        if (is_wp_error($check)) {
            Recorder::logExternal((string) $toolName, (array) $args, 'write', 'denied', $check->get_error_message());

            return $check;
        }

        return $args;
    }

    public static function logDiscovered($result, $args, $toolName, $mcpTool, $server)
    {
        if (!$server instanceof McpServer || $server->get_server_id() !== self::ID || isset(ToolRegistry::all()[$toolName])) {
            return $result;
        }

        $ability = self::discoveredByMcpName((string) $toolName);
        $failed  = is_wp_error($result);

        Recorder::logExternal(
            (string) $toolName,
            (array) $args,
            $ability ? Policy::riskOfAbility($ability) : 'write',
            $failed ? 'error' : 'success',
            $failed ? $result->get_error_message() : ''
        );

        // Tools of other plugins get the same secret redaction as our own.
        return $failed || $result instanceof \WP\MCP\Domain\Tools\McpInputRequired ? $result : Redactor::output($result);
    }

    /**
     * @return true|\WP_Error
     */
    private static function checkByMcpName(string $name)
    {
        $tool = ToolRegistry::all()[$name] ?? null;

        if ($tool) {
            return Policy::check($tool);
        }

        $ability = self::discoveredByMcpName($name);

        if (!$ability) {
            return new \WP_Error('nomimcp_unknown_tool', __('Unknown tool.', 'nomimcp'));
        }

        // The other plugin's own permission callback still runs after this.
        return Policy::check(['name' => $name, 'risk' => Policy::riskOfAbility($ability)]);
    }

    private static function discoveredByMcpName(string $name): ?\WP_Ability
    {
        foreach (self::discovered() as $abilityName => $ability) {
            if (str_replace('/', '-', $abilityName) === $name) {
                return $ability;
            }
        }

        return null;
    }
}
