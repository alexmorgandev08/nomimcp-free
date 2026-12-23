<?php

namespace NomiMCP;

// Prevent direct script access
if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Deps\BitApps\WPKit\Hooks\Hooks;
use NomiMCP\Deps\BitApps\WPKit\Http\RequestType;
use NomiMCP\Deps\BitApps\WPKit\Migration\MigrationHelper;
use NomiMCP\Deps\BitApps\WPKit\Utils\Capabilities;
use NomiMCP\Activity\Recorder;
use NomiMCP\Admin\RestApi;
use NomiMCP\HTTP\Middleware\AdminCheckerMiddleware;
use NomiMCP\HTTP\Middleware\NonceCheckerMiddleware;
use NomiMCP\Mcp\Server;
use NomiMCP\OAuth\BearerAuth;
use NomiMCP\OAuth\Endpoints;
use NomiMCP\OAuth\Store;
use NomiMCP\Providers\HookProvider;
use NomiMCP\Providers\InstallerProvider;
use NomiMCP\Views\HtmlTagModifier;
use NomiMCP\Views\Layout;
use NomiMCP\Views\PluginPageActions;

final class Plugin
{
    private static $_instance;

    private $_registeredMiddleware = [];

    public function __construct()
    {
        $this->registerInstaller();

        Hooks::addAction('plugins_loaded', [$this, 'loaded']);
    }

    public function registerInstaller()
    {
        $installerProvider = new InstallerProvider();
        $installerProvider->register();
    }

    public function loaded()
    {
        Hooks::doAction(Config::withPrefix('loaded'));

        Hooks::addAction('init', [$this, 'registerProviders'], 8);

        Hooks::addFilter('plugin_action_links_' . Config::get('BASENAME'), [new PluginPageActions(), 'renderActionLinks']);

        $this->maybeMigrateDB();
        $this->bootMcp();
    }

    /**
     * MCP server, OAuth and the daily clean-up. Needs the Abilities API (WordPress 6.9+).
     */
    public function bootMcp()
    {
        if (!\function_exists('wp_register_ability')) {
            return;
        }

        Hooks::addAction('init', [\NomiMCP\Knowledge\Store::class, 'register'], 5);
        Hooks::addFilter('nomimcp_revert', [\NomiMCP\Seo\Providers::class, 'revert'], 10, 5);
        Hooks::addFilter('nomimcp_revert', [\NomiMCP\Seo\RedirectTools::class, 'revert'], 10, 5);
        Hooks::addFilter('nomimcp_revert', [\NomiMCP\Seo\SchemaTools::class, 'revert'], 10, 5);
        Hooks::addAction('wp_head', [\NomiMCP\Seo\SchemaTools::class, 'printCustom'], 30);
        BearerAuth::boot();
        \NomiMCP\Mcp\RequestScope::boot();
        Endpoints::boot();
        Server::boot();

        Hooks::addAction('rest_api_init', [RestApi::class, 'routes']);
        Hooks::addAction('rest_api_init', [\NomiMCP\Admin\KnowledgeApi::class, 'routes']);
        Hooks::addAction('rest_api_init', [\NomiMCP\Chat\Chat::class, 'routes']);
        \NomiMCP\Chat\Chat::boot();
        Hooks::addAction(Config::withPrefix('daily_cleanup'), [Recorder::class, 'prune']);
        Hooks::addAction(Config::withPrefix('daily_cleanup'), [Store::class, 'prune']);

        // Action Scheduler when a plugin provides it, WP-Cron otherwise.
        \NomiMCP\Mcp\Scheduler::recurring(Config::withPrefix('daily_cleanup'), DAY_IN_SECONDS);
        \NomiMCP\Mcp\Network::boot();
    }

    public function middlewares()
    {
        return [
            'nonce'   => NonceCheckerMiddleware::class,
            'isAdmin' => AdminCheckerMiddleware::class,
        ];
    }

    public function getMiddleware($name)
    {
        if (isset($this->_registeredMiddleware[$name])) {
            return $this->_registeredMiddleware[$name];
        }

        $middlewares = $this->middlewares();

        if (isset($middlewares[$name]) && class_exists($middlewares[$name]) && method_exists($middlewares[$name], 'handle')) {
            $this->_registeredMiddleware[$name] = new $middlewares[$name]();
        } else {
            return false;
        }

        return $this->_registeredMiddleware[$name];
    }

    public function registerProviders()
    {
        if (RequestType::is('admin')) {
            new Layout();
            new HtmlTagModifier();
        }

        new HookProvider();
    }

    public static function maybeMigrateDB()
    {
        if (!Capabilities::check('manage_options')) {
            return;
        }

        if (version_compare(Config::getOption('db_version'), Config::DB_VERSION, '<')) {
            MigrationHelper::migrate(InstallerProvider::migration());
        }
    }

    public static function instance()
    {
        return self::$_instance;
    }

    public static function load()
    {
        if (self::$_instance !== null) {
            return false;
        }

        self::$_instance = new self();

        return true;
    }
}
