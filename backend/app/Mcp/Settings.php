<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Config;

/**
 * Site-wide AI access settings.
 */
final class Settings
{
    public const PRESETS = ['read_only', 'content_editor', 'admin'];

    private static ?array $cache = null;

    public static function defaults(): array
    {
        return [
            'enabled'           => true,
            'preset'            => 'content_editor',
            'disabled_tools'    => [],
            // Off until the owner asks for it: what other plugins offer to AI apps is not limited to content work.
            'expose_discovered' => false,
            'redact_secrets'    => true,
            'disabled_integrations' => [],
            'design_owner'      => 'auto',
            'read_mode'         => false,
            'rate_calls'        => RateLimit::DEFAULT_CALLS,
            'rate_changes'      => RateLimit::DEFAULT_CHANGES,
        ];
    }

    public static function all(): array
    {
        if (self::$cache === null) {
            $stored      = Config::getOption('settings', []);
            self::$cache = array_merge(self::defaults(), \is_array($stored) ? $stored : []);
        }

        return self::$cache;
    }

    /**
     * Drop the settings read earlier in this request. Needed after switch_to_blog(): each site has its own.
     */
    public static function forget(): void
    {
        self::$cache = null;
    }

    public static function get(string $key)
    {
        return self::all()[$key] ?? null;
    }

    /** On/off settings. */
    private const BOOLEANS = ['enabled', 'expose_discovered', 'redact_secrets', 'read_mode'];

    /** Lists of tool or integration names. */
    private const NAME_LISTS = ['disabled_tools', 'disabled_integrations'];

    /** Per-minute limits; 0 means none. */
    private const LIMITS = ['rate_calls', 'rate_changes'];

    public static function update(array $changes): array
    {
        $settings   = self::all();
        $wasEnabled = (bool) $settings['enabled'];

        foreach (self::BOOLEANS as $key) {
            if (isset($changes[$key])) {
                $settings[$key] = (bool) $changes[$key];
            }
        }

        foreach (self::NAME_LISTS as $key) {
            if (isset($changes[$key]) && \is_array($changes[$key])) {
                $settings[$key] = array_values(array_unique(array_map('sanitize_key', $changes[$key])));
            }
        }

        foreach (self::LIMITS as $key) {
            if (isset($changes[$key])) {
                $settings[$key] = min(10000, max(0, (int) $changes[$key]));
            }
        }

        if (isset($changes['preset']) && \in_array($changes['preset'], self::PRESETS, true)) {
            $settings['preset'] = $changes['preset'];
        }

        if (isset($changes['design_owner']) && \in_array($changes['design_owner'], \NomiMCP\Knowledge\DesignAuthority::OWNERS, true)) {
            $settings['design_owner'] = $changes['design_owner'];
        }

        Config::updateOption('settings', $settings, true);
        self::$cache = $settings;

        // Cached copies of the sign-in discovery documents would still say the old thing.
        if ($wasEnabled !== (bool) $settings['enabled']) {
            CachePurge::purge();
        }

        return $settings;
    }

    /**
     * Days an activity entry and its snapshots are kept.
     */
    public static function retentionDays(): int
    {
        return max(1, (int) apply_filters('nomimcp_retention_days', 7));
    }
}
