<?php

namespace NomiMCP\Providers;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Config;
use NomiMCP\Deps\BitApps\WPKit\Hooks\Hooks;
use NomiMCP\Deps\BitApps\WPKit\Installer;

final class InstallerProvider
{
    private $_activateHook;
    private $_deactivateHook;
    private static $_uninstallHook;

    public function __construct()
    {
        register_activation_hook(Config::get('MAIN_FILE'), [$this, 'registerActivator']);
        register_deactivation_hook(Config::get('MAIN_FILE'), [$this, 'registerDeactivator']);
        $this->_activateHook   = Config::withPrefix('activate');
        $this->_deactivateHook = Config::withPrefix('deactivate');
        self::$_uninstallHook  = Config::withPrefix('uninstall');

        Hooks::addAction($this->_deactivateHook, [$this, 'deactivate']);
        register_uninstall_hook(Config::get('MAIN_FILE'), [self::class, 'registerUninstaller']);
    }

    public function register()
    {
        $installer = new Installer(
            [
                'php'        => Config::REQUIRED_PHP_VERSION,
                'wp'         => Config::REQUIRED_WP_VERSION,
                'version'    => Config::VERSION,
                'oldVersion' => Config::getOption('version', '0.0'),
                'multisite'  => true,
                'basename'   => Config::get('BASENAME'),
            ],
            [
                'activate'  => $this->_activateHook,
                'uninstall' => self::$_uninstallHook,
            ],
            [
                'migration' => $this->migration(),
                'drop'      => $this->drop(),
            ]
        );
        $installer->register();
    }

    public function deactivate($networkWide = false)
    {
        wp_clear_scheduled_hook(Config::withPrefix('daily_cleanup'));
        flush_rewrite_rules();

        // Application Passwords made on the Connect page are limited to the MCP server address only while this
        // plugin runs. Switched off, they would open the whole REST API, so they are revoked. On a network a user's
        // passwords count for every site, so they stay until the plugin is switched off for the whole network.
        if (!is_multisite() || $networkWide) {
            \NomiMCP\Mcp\AppPasswords::revokeAll();
        }
    }

    public function registerActivator($networkWide)
    {
        Hooks::doAction($this->_activateHook, $networkWide);
    }

    public function registerDeactivator($networkWide)
    {
        Hooks::doAction($this->_deactivateHook, $networkWide);
    }

    public static function registerUninstaller($networkWide)
    {
        Hooks::doAction(self::$_uninstallHook, $networkWide);
    }

    public static function migration()
    {
        return [
            'path'       => Config::get('BASEDIR') . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'Migrations' . DIRECTORY_SEPARATOR,
            'migrations' => ['NomiMCPTables', 'NomiMCPOptions'],
        ];
    }

    public static function drop()
    {
        return self::migration();
    }
}
