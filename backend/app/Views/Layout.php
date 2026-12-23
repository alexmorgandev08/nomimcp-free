<?php

namespace NomiMCP\Views;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Config;
use NomiMCP\Deps\BitApps\WPKit\Hooks\Hooks;
use NomiMCP\Deps\BitApps\WPKit\Utils\Capabilities;

final class Layout
{
    public function __construct()
    {
        Hooks::addAction('in_admin_header', [$this, 'removeAdminNotices']);
        Hooks::addAction('admin_menu', [$this, 'sideBarMenuItem']);
        Hooks::addAction('admin_enqueue_scripts', [$this, 'fullWidthContentArea']);
        Hooks::addAction('admin_enqueue_scripts', [new Head(), 'addHeadScripts'], 0);
    }

    public function sideBarMenuItem()
    {
        $menus = Hooks::applyFilter(Config::withPrefix('admin_sidebar_menu'), Config::get('SIDE_BAR_MENU'));
        global $submenu;

        foreach ($menus as $menu) {
            if (isset($menu['capability']) && Capabilities::check($menu['capability'])) {
                if ($menu['type'] === 'menu') {
                    add_menu_page(
                        $menu['title'],
                        $menu['name'],
                        $menu['capability'],
                        $menu['slug'],
                        $menu['callback'],
                        $menu['icon'],
                        $menu['position']
                    );
                } else {
                    $submenu[$menu['parent']][] = [$menu['name'], $menu['capability'], 'admin.php?page=' . $menu['slug']];
                }
            }
        }
    }

    /**
     * Gives the app the whole content area, so the Codenomi shell sits flush against the WordPress menu.
     */
    public function fullWidthContentArea()
    {
        $screen = get_current_screen();

        if (!$screen || strpos($screen->id, Config::SLUG) === false) {
            return;
        }

        $prefix = 'codenomi-' . Config::SLUG . '-';
        $root   = '#' . Config::SLUG . '-root';
        // Ant Design adds a state class (e.g. -tooltip-open) at the end of a trigger it does not own. Such an element
        // keeps its own styles: only elements whose class list starts with the prefix are Ant Design's own.
        $notOwn = implode(',', ["[class^=\"{$prefix}tooltip-open\"]", "[class^=\"{$prefix}popover-open\"]", "[class^=\"{$prefix}dropdown-open\"]"]);
        $antd   = "[class^=\"{$prefix}\"]:not({$notOwn})";

        $rules = [
            '#wpcontent{padding-left:0}#wpbody-content{padding-bottom:0}#wpfooter{display:none}',
            '#wpbody-content>.notice,#wpbody-content>.update-nag{display:none}',
            // Pin the app to the window next to the WordPress menu, so it stays in place when a long admin menu scrolls the page.
            "{$root}{position:fixed;top:32px;right:0;bottom:0;left:160px;z-index:1}.folded {$root}{left:36px}",
            ".rtl {$root}{left:0;right:160px}.rtl.folded {$root}{right:36px}",
            "@media (max-width:960px){.auto-fold {$root}{left:36px}.rtl.auto-fold {$root}{left:0;right:36px}}",
            "@media (max-width:782px){{$root},.rtl {$root}{top:46px;left:0;right:0}}",
            // WordPress styles inputs, links and headings outside any cascade layer, so they beat Ant Design's layered
            // styles. revert-layer hands them back to Ant Design, also in drawers and modals, which render outside the root.
            "html :is(input,textarea,select,a,button,h1,h2,h3,h4,h5,h6){$antd},html :is(input,textarea,select,a,button){$antd}",
            ':is(:hover,:focus,:focus-visible,:active,:visited,:disabled,:checked,:read-only){all:revert-layer}',
            // The page numbers of a pagination are links without a class of their own.
            "html .{$prefix}pagination-item a,html .{$prefix}pagination-item a",
            ':is(:hover,:focus,:focus-visible,:active,:visited){all:revert-layer}',
            // Drawers open below the admin bar instead of under it.
            "html .{$prefix}drawer{top:32px}@media (max-width:782px){html .{$prefix}drawer{top:46px}}",
        ];

        // WordPress.org rejects raw <style> tags: an empty handle carries the CSS.
        wp_register_style(Config::SLUG . '-shell', false, [], Config::VERSION);
        wp_enqueue_style(Config::SLUG . '-shell');
        wp_add_inline_style(Config::SLUG . '-shell', implode('', $rules));
    }

    public function removeAdminNotices()
    {
        global $plugin_page;

        if (empty($plugin_page) || strpos($plugin_page, Config::SLUG) === false) {
            return;
        }

        remove_all_actions('admin_notices');
        remove_all_actions('all_admin_notices');
    }
}
