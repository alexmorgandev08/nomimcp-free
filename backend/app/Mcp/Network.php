<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;
use NomiMCP\Admin\RestApi;
use NomiMCP\Config;
use NomiMCP\OAuth\Store;
use WP_Error;
use WP_REST_Request;

/**
 * Multisite: each site of a network has its own Nomi MCP tables, settings and connections.
 * This class removes the tables of deleted sites and gives network administrators one list of all sites with
 * their AI access. The installer (InstallerProvider) sets up new sites of a network.
 */
final class Network
{
    public const CAPABILITY = 'manage_network_options';

    private const PER_PAGE = 20;

    public static function boot(): void
    {
        if (!is_multisite()) {
            return;
        }

        add_filter('wpmu_drop_tables', [self::class, 'tablesToDrop'], 10, 2);
        add_action('network_admin_menu', [self::class, 'networkMenu']);
        add_action('rest_api_init', [self::class, 'routes']);
    }

    /**
     * The current user manages the network, so the app shows the Network page.
     */
    public static function canManage(): bool
    {
        return is_multisite() && current_user_can(self::CAPABILITY);
    }

    public static function isNetworkActive(): bool
    {
        return isset(((array) get_site_option('active_sitewide_plugins', []))[Config::get('BASENAME')]);
    }

    /**
     * Is Nomi MCP active on the current site? Call it after switch_to_blog() to ask about another site.
     */
    public static function isActiveHere(): bool
    {
        return self::isNetworkActive() || \in_array(Config::get('BASENAME'), (array) get_option('active_plugins', []), true);
    }

    /**
     * WordPress drops these tables together with a deleted site.
     *
     * @param string[] $tables
     * @param int      $blogId
     */
    public static function tablesToDrop($tables, $blogId): array
    {
        $own = self::onSite((int) $blogId, static fn () => [Store::clientsTable(), Store::tokensTable(), Recorder::logTable(), Recorder::snapshotTable()]);

        return array_merge((array) $tables, $own);
    }

    /**
     * On a subdirectory network, AI apps ask the main site for the discovery documents of every site:
     * the site's path comes after the document name, e.g. /.well-known/oauth-authorization-server/shop.
     * Switch to the site that path names, so the answer holds that site's addresses.
     */
    public static function switchToSiteOfWellKnown(string $requestPath): void
    {
        if (!is_multisite() || is_subdomain_install() || !is_main_site()) {
            return;
        }

        if (!preg_match('#/\.well-known/[a-z-]+(/.+)$#', $requestPath, $match)) {
            return;
        }

        $site = get_site_by_path((string) get_network()->domain, trailingslashit($match[1]));

        if (!$site || (int) $site->blog_id === get_current_blog_id()) {
            return;
        }

        switch_to_blog((int) $site->blog_id);

        if (!self::isActiveHere()) {
            restore_current_blog();

            return;
        }

        Settings::forget();
    }

    /**
     * The Network Admin menu opens the Network page of the app on the main site.
     */
    public static function networkMenu(): void
    {
        $url = get_admin_url(get_main_site_id(), 'admin.php?page=' . Config::SLUG . '#/network');

        add_menu_page(Brand::name(), Brand::name(), self::CAPABILITY, $url, '', \NomiMCP\src\Menu::ICON);
    }

    public static function routes(): void
    {
        $permission = static fn () => self::canManage();

        register_rest_route(
            RestApi::REST_NAMESPACE,
            '/network/sites',
            [
                'methods'             => 'GET',
                'callback'            => [self::class, 'sites'],
                'permission_callback' => $permission,
            ]
        );

        register_rest_route(
            RestApi::REST_NAMESPACE,
            '/network/sites/(?P<id>\d+)',
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'saveSite'],
                'permission_callback' => $permission,
            ]
        );
    }

    /**
     * One page of the network's sites, each with its AI access, connected apps and AI actions of the last 7 days.
     */
    public static function sites(WP_REST_Request $request): array
    {
        $page  = max(1, (int) $request->get_param('page'));
        $query = ['network_id' => get_current_network_id(), 'deleted' => 0, 'archived' => 0, 'spam' => 0];
        $ids   = get_sites($query + ['fields' => 'ids', 'number' => self::PER_PAGE, 'offset' => ($page - 1) * self::PER_PAGE]);

        return [
            'items'   => array_map([self::class, 'describeSite'], $ids),
            'perPage' => self::PER_PAGE,
            'total'   => (int) get_sites($query + ['count' => true]),
        ];
    }

    /**
     * Turn AI access on or off for one site.
     */
    public static function saveSite(WP_REST_Request $request)
    {
        $id = (int) $request->get_param('id');

        if (!get_site($id)) {
            return new WP_Error('nomimcp_no_site', __('This site does not exist.', 'nomimcp'), ['status' => 404]);
        }

        $save = static function () use ($request) {
            if (!self::isActiveHere()) {
                return new WP_Error('nomimcp_not_active', __('Nomi MCP is not active on this site.', 'nomimcp'), ['status' => 400]);
            }

            return Settings::update(['enabled' => (bool) $request->get_param('enabled')]);
        };
        $saved = self::onSite($id, $save);

        return is_wp_error($saved) ? $saved : self::describeSite($id);
    }

    private static function describeSite(int $id): array
    {
        $describe = static function () use ($id) {
            $active = self::isActiveHere();
            // A site that never ran the migration has no tables to count from.
            $installed = $active && Config::getOption('db_version');

            return [
                'id'          => $id,
                'name'        => get_bloginfo('name'),
                'url'         => home_url('/'),
                'adminUrl'    => admin_url('admin.php?page=' . Config::SLUG),
                'main'        => is_main_site(),
                'active'      => $active,
                'enabled'     => $active && (bool) Settings::get('enabled'),
                'connections' => $installed ? \count(RestApi::connections()) : 0,
                'actions'     => $installed ? RestApi::stats()['actions'] : 0,
            ];
        };

        return self::onSite($id, $describe);
    }

    /**
     * Run a callback on another site of the network, with that site's settings, and switch back afterwards.
     *
     * @return mixed What the callback returns.
     */
    private static function onSite(int $id, callable $callback)
    {
        switch_to_blog($id);
        Settings::forget();

        try {
            return $callback();
        } finally {
            restore_current_blog();
            Settings::forget();
        }
    }
}
