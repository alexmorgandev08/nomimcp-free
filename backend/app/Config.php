<?php
namespace NomiMCP;

use NomiMCP\src\Menu;
use NomiMCP\Views\Body;
use NomiMCP\Views\PluginPageActions;

if (! defined('ABSPATH')) {
    exit;
}

class Config
{
    public const SLUG = 'nomimcp';

    public const REST_NAMESPACE = 'NomiMCP';


    public const TITLE = 'Nomi MCP';

    public const VAR_PREFIX = 'NOMIMCP_';

    public const VERSION = '0.0.1';

    public const DB_VERSION = '0.2.1';

    public const REQUIRED_PHP_VERSION = '8.0';

    public const REQUIRED_WP_VERSION = '7.0';

    public const API_VERSION = '1.0';

    /**
     * What this plugin offers to add-ons. Raise it when an add-on starts to rely on something new here, so it can
     * tell an outdated free plugin apart from a current one (the version number cannot: it was reset to 0.0.1).
     * 2: the read tools of WooCommerce and eight other integrations are here.
     * 3: add-ons can allow power tools (nomimcp_power_check), add to the access status, set the plugin's name and
     *    logo (nomimcp_brand) and serve their own build of the admin app (nomimcp_admin_assets).
     */
    public const ADDON_API = 3;

    public const APP_BASE = '../../' . self::SLUG . '.php';

    public const CLASS_PREFIX = 'NomiMCP';

    public const ASSETS_FOLDER = 'assets';

    public static function get($type, $default = null)
    {
        switch ($type) {
            case 'MAIN_FILE':
                return realpath(__DIR__ . DIRECTORY_SEPARATOR . self::APP_BASE);

            case 'BASENAME':
                return plugin_basename(trim(self::get('MAIN_FILE')));

            case 'ROOT_DIR':
                return plugin_dir_path(self::get('MAIN_FILE'));

            case 'BASEDIR':
                return self::get('ROOT_DIR') . 'backend';

            case 'UPLOAD_BASE_URL':
                return wp_upload_dir()['baseurl'];

            case 'UPLOAD_BASE_DIR':
                return wp_upload_dir()['basedir'];

            case 'SITE_URL':
                return site_url();

            case 'ADMIN_URL':
                return str_replace(self::get('SITE_URL'), '', get_admin_url());

            case 'API_URL':
                global $wp_rewrite;

                return [
                    'base'      => get_rest_url(null, self::REST_NAMESPACE . '/v1'),
                    'separator' => $wp_rewrite->permalink_structure ? '?' : '&',
                ];

            case 'ROOT_URI':
                return set_url_scheme(plugins_url('', self::get('MAIN_FILE')), wp_parse_url(home_url())['scheme']);

            case 'ASSET_URI':
                return self::adminAssets()['url'];

            case 'PLUGIN_PAGE_LINKS':
                return (new PluginPageActions())->getActionLinks();

            case 'SIDE_BAR_MENU':
                return Menu::getSideBarMenu(new Body());

            case 'BUILD_CODE_NAME':
                if (self::getEnv('DEV')) {
                    return '';
                }

                return file_get_contents(self::adminAssets()['dir'] . '/build-code-name.txt');

            case 'WP_DB_PREFIX':
                global $wpdb;

                return $wpdb->prefix;

            case 'REDIRECT_URI':
                $isPlainPermalink = get_option('permalink_structure') === '';

                if ($isPlainPermalink) {
                    return self::get('SITE_URL') . '/?pagename=' . self::SLUG . '-oauth-callback';
                }

                return self::get('SITE_URL') . '/' . Config::SLUG . '/oauth-callback/';

            default:
                return $default;
        }
    }

    public static function withPrefix($option)
    {
        return self::VAR_PREFIX . $option;
    }

    public static function withDBPrefix($table)
    {
        return self::get('WP_DB_PREFIX') . self::withPrefix($table);
    }

    public static function getOption($option, $default = false, $wp = false)
    {
        if ($wp) {
            return get_option($option, $default);
        }

        return get_option(self::withPrefix($option), $default);
    }

    public static function addOption($option, $value, $autoload = false)
    {
        return add_option(self::withPrefix($option), $value, '', $autoload ? 'yes' : 'no');
    }

    public static function updateOption($option, $value, $autoload = null)
    {
        return update_option(self::withPrefix($option), $value, \is_null($autoload) ? null : 'yes');
    }

    public static function deleteOption($option)
    {
        return delete_option(self::withPrefix($option));
    }

    public static function getEnv($keyName)
    {
        return isset($_ENV[Config::VAR_PREFIX . $keyName]) ? sanitize_text_field($_ENV[Config::VAR_PREFIX . $keyName]) : false;
    }

    /**
     * Where the built admin app is loaded from. An add-on that ships its own build of the app points here.
     *
     * @return array{url:string,dir:string}
     */
    public static function adminAssets(): array
    {
        $default = ['url' => self::get('ROOT_URI') . '/' . self::ASSETS_FOLDER, 'dir' => self::get('ROOT_DIR') . self::ASSETS_FOLDER];

        /**
         * @param array{url:string,dir:string} $assets
         */
        $assets = (array) apply_filters('nomimcp_admin_assets', $default);

        return isset($assets['url'], $assets['dir']) && is_readable($assets['dir'] . '/build-code-name.txt') ? $assets : $default;
    }
}
