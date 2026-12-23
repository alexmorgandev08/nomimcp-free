<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * Decides whether a tool may be listed or run for the current request.
 *
 * Order of checks: kill switch, per-tool switch, Read Mode, preset, then the WordPress capability of the
 * connected user.
 */
final class Policy
{
    /**
     * Risk levels each preset allows. "power" is never allowed.
     */
    public const PRESET_RISKS = [
        'read_only'      => ['read'],
        'content_editor' => ['read', 'write', 'publish'],
        'admin'          => ['read', 'write', 'publish', 'admin'],
    ];

    /**
     * The preset in force: the site preset, lowered by the preset chosen for this connection
     * (an OAuth app, or an Application Password created on the Nomi MCP page).
     */
    public static function effectivePreset(): string
    {
        $order            = array_flip(Settings::PRESETS);
        $sitePreset       = Settings::get('preset');
        $connectionPreset = Connection::preset();

        if ($connectionPreset !== null && isset($order[$connectionPreset]) && $order[$connectionPreset] < $order[$sitePreset]) {
            return $connectionPreset;
        }

        return $sitePreset;
    }

    /**
     * @param array{name:string,risk:string,cap?:string} $tool
     * @param null|string $preset Preset to check against instead of the current connection's,
     *                            for a call that was queued earlier and is run now.
     *
     * @return true|WP_Error
     */
    public static function check(array $tool, ?string $preset = null)
    {
        $preset = $preset !== null && isset(self::PRESET_RISKS[$preset]) ? $preset : self::effectivePreset();

        if (!Settings::get('enabled')) {
            return new WP_Error('nomimcp_disabled', __('AI access is switched off for this site.', 'nomimcp'));
        }

        if (!is_user_logged_in()) {
            return new WP_Error('nomimcp_auth', __('Authentication required.', 'nomimcp'));
        }

        if (\in_array($tool['name'], Settings::get('disabled_tools'), true)) {
            return new WP_Error('nomimcp_tool_off', __('This tool is switched off by the site owner.', 'nomimcp'));
        }

        $risk = $tool['risk'];

        // Read Mode: look, don't touch. It wins over every preset.
        if ($risk !== 'read' && Settings::get('read_mode')) {
            return new WP_Error('nomimcp_read_mode', __('Read Mode is on, so AI apps can only read. An administrator can switch it off on the Nomi MCP Permissions page.', 'nomimcp'));
        }

        // Tools that run code, change files or write to the database directly come only from an add-on, which
        // decides when they may run. Without one, they are refused.
        if ($risk === 'power') {
            /**
             * Whether a power tool may run now. Return true, or a WP_Error that says why not.
             *
             * @param true|WP_Error $allowed
             * @param array         $tool
             * @param string        $preset The preset in force.
             */
            $allowed = apply_filters('nomimcp_power_check', new WP_Error('nomimcp_power', __('This kind of tool is not allowed on this site.', 'nomimcp')), $tool, $preset);

            if ($allowed !== true) {
                return $allowed instanceof WP_Error ? $allowed : new WP_Error('nomimcp_power', __('This kind of tool is not allowed on this site.', 'nomimcp'));
            }
        } elseif (!\in_array($risk, self::PRESET_RISKS[$preset], true)) {
            return new WP_Error(
                'nomimcp_preset',
                /* translators: %s: preset name */
                sprintf(__('The "%s" preset does not allow this tool.', 'nomimcp'), $preset)
            );
        }

        if (!empty($tool['cap']) && !current_user_can($tool['cap'])) {
            return new WP_Error('nomimcp_cap', __('Your WordPress role does not allow this action.', 'nomimcp'));
        }

        return true;
    }


    public static function allows(array $tool): bool
    {
        return self::check($tool) === true;
    }

    /**
     * Risk level of an ability registered by another plugin.
     *
     * Only abilities that declare themselves read-only are treated as safe. Anything that can
     * change the site is unknown territory with no snapshot, so it needs the highest preset, "admin".
     */
    public static function riskOfAbility(\WP_Ability $ability): string
    {
        $annotations = $ability->get_meta()['annotations'] ?? [];

        return !empty($annotations['readonly']) ? 'read' : 'admin';
    }
}
