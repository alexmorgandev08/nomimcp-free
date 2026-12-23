<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * Caps how many tool calls one connection makes per minute, so a looping AI app cannot flood the site.
 * Changes have a lower cap than reads. 0 switches a cap off.
 */
final class RateLimit
{
    public const DEFAULT_CALLS = 120;

    public const DEFAULT_CHANGES = 30;

    /**
     * Count this call and refuse it when the connection is over its limit for the current minute.
     *
     * @return true|WP_Error
     */
    public static function hit(array $tool)
    {
        $limits = (array) apply_filters('nomimcp_rate_limits', [
            'calls'   => (int) Settings::get('rate_calls'),
            'changes' => (int) Settings::get('rate_changes'),
        ], $tool);

        $who    = get_current_user_id() . '|' . Connection::name();
        $minute = (int) floor(time() / MINUTE_IN_SECONDS);

        foreach (['calls' => true, 'changes' => $tool['risk'] !== 'read'] as $kind => $counts) {
            $limit = (int) ($limits[$kind] ?? 0);

            if (!$counts || $limit <= 0) {
                continue;
            }

            $key   = 'nomimcp_rl_' . $kind . '_' . md5($who) . '_' . $minute;
            $count = (int) get_transient($key);

            if ($count >= $limit) {
                return new WP_Error(
                    'nomimcp_rate_limited',
                    sprintf(
                        /* translators: 1: number, 2: "tool calls" or "changes" */
                        __('Too many requests: this site allows %1$d %2$s a minute per connection. Wait a minute and continue.', 'nomimcp'),
                        $limit,
                        $kind === 'calls' ? __('tool calls', 'nomimcp') : __('changes', 'nomimcp')
                    ),
                    ['status' => 429]
                );
            }

            set_transient($key, $count + 1, 2 * MINUTE_IN_SECONDS);
        }

        return true;
    }
}
