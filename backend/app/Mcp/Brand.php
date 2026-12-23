<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Config;

/**
 * The name and logo the plugin shows: in the menu, the admin app, the MCP server name and the sign-in page.
 * An add-on can change them with the "nomimcp_brand" filter, for example to show an agency's name.
 */
final class Brand
{
    private static ?array $brand = null;

    /**
     * @return array{name:string,logo:string,hideCompany:bool}
     */
    public static function describe(): array
    {
        if (self::$brand === null) {
            $default = ['name' => Config::TITLE, 'logo' => '', 'hideCompany' => false];

            /**
             * The plugin's name and logo, and whether "Product by Codenomi" is shown.
             *
             * @param array{name:string,logo:string,hideCompany:bool} $brand
             */
            $brand = (array) apply_filters('nomimcp_brand', $default);
            $name  = trim(sanitize_text_field((string) ($brand['name'] ?? '')));

            self::$brand = [
                'name'        => $name !== '' ? $name : Config::TITLE,
                'logo'        => esc_url_raw((string) ($brand['logo'] ?? '')),
                'hideCompany' => (bool) ($brand['hideCompany'] ?? false),
            ];
        }

        return self::$brand;
    }

    public static function name(): string
    {
        return self::describe()['name'];
    }

    /**
     * Read the filter again, after an add-on changed what it returns.
     */
    public static function forget(): void
    {
        self::$brand = null;
    }
}
