<?php

namespace NomiMCP\src;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Config;
use NomiMCP\Views\Body;

final class Menu
{
    // The Nomi MCP mark. WordPress recolours its fills to match the admin colour scheme.
    public const ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIyMCIgaGVpZ2h0PSIyMCIgdmlld0JveD0iNyAxNCAxMTQgMTE0Ij48cmVjdCB4PSI0NCIgeT0iMjAiIHdpZHRoPSIxMiIgaGVpZ2h0PSIzMCIgcng9IjYiIGZpbGw9ImJsYWNrIi8+PHJlY3QgeD0iNzIiIHk9IjIwIiB3aWR0aD0iMTIiIGhlaWdodD0iMzAiIHJ4PSI2IiBmaWxsPSJibGFjayIvPjxwYXRoIGZpbGwtcnVsZT0iZXZlbm9kZCIgZD0iTTM0IDQ0aDYwYTYgNiAwIDAgMSA2IDZ2MTBhMzYgMzYgMCAwIDEtNzIgMFY1MGE2IDYgMCAwIDEgNi02Wk02NCA0OVE2NCA2OCA4MyA2OFE2NCA2OCA2NCA4N1E2NCA2OCA0NSA2OFE2NCA2OCA2NCA0OVoiIGZpbGw9ImJsYWNrIi8+PHJlY3QgeD0iNTgiIHk9IjkyIiB3aWR0aD0iMTIiIGhlaWdodD0iMzYiIGZpbGw9ImJsYWNrIi8+PC9zdmc+';

    public static function getSideBarMenu(Body $body)
    {
        return [
            'Home' => [
                'type'       => 'menu',
                'title'      => \NomiMCP\Mcp\Brand::name(),
                'name'       => \NomiMCP\Mcp\Brand::name(),
                'capability' => 'manage_options',
                'slug'       => Config::SLUG,
                'callback'   => [$body, 'render'],
                'icon'       => self::ICON,
                'position'   => null,
            ],
            // Same labels and order as menuItems in frontend/src/App.tsx.
            'Overview'     => self::subMenu('Overview', '/'),
            'Connect'      => self::subMenu('Connect', '/connect'),
            'Chat'         => self::subMenu('Chat', '/chat'),
            'Abilities'    => self::subMenu('Abilities', '/abilities'),
            'Integrations' => self::subMenu('Integrations', '/integrations'),
            'Permissions'  => self::subMenu('Permissions', '/permissions'),
            'Activity'     => self::subMenu('Activity', '/activity'),
            'Snapshots'    => self::subMenu('Snapshots', '/snapshots'),
            'Knowledge'    => self::subMenu('Knowledge', '/knowledge'),
        ]
            // Multisite only, for network administrators.
            + (\NomiMCP\Mcp\Network::canManage() ? ['Network' => self::subMenu('Network', '/network')] : [])
            + ['Settings' => self::subMenu('Settings', '/settings')];
    }

    private static function subMenu(string $name, string $route): array
    {
        return [
            'type'       => 'submenu',
            'parent'     => Config::SLUG,
            'name'       => $name,
            'capability' => 'manage_options',
            'slug'       => Config::SLUG . '#' . $route,
        ];
    }
}
