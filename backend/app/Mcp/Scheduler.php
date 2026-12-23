<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Background work. Uses Action Scheduler when a plugin provides it (WooCommerce and many others do): it runs jobs
 * reliably on its own queue and shows them under Tools → Scheduled Actions. Falls back to WP-Cron otherwise.
 */
final class Scheduler
{
    public const GROUP = 'nomimcp';

    public static function hasActionScheduler(): bool
    {
        return \function_exists('as_schedule_recurring_action') && \function_exists('as_has_scheduled_action');
    }

    /**
     * Make sure a recurring job is scheduled once.
     */
    public static function recurring(string $hook, int $interval, string $cronRecurrence = 'daily'): void
    {
        if (self::hasActionScheduler()) {
            // Action Scheduler's data store is ready only after this action. Before it, its functions log a notice.
            if (!did_action('action_scheduler_init')) {
                add_action('action_scheduler_init', static fn () => self::recurring($hook, $interval, $cronRecurrence));

                return;
            }

            // Moved from WP-Cron: drop the old event so the job does not run twice.
            if (wp_next_scheduled($hook)) {
                wp_clear_scheduled_hook($hook);
            }

            if (!as_has_scheduled_action($hook, [], self::GROUP)) {
                as_schedule_recurring_action(time() + HOUR_IN_SECONDS, $interval, $hook, [], self::GROUP);
            }

            return;
        }

        if (!wp_next_scheduled($hook)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, $cronRecurrence, $hook);
        }
    }

    /**
     * Run a job as soon as possible, outside the current request.
     */
    public static function async(string $hook, array $args = []): void
    {
        if (\function_exists('as_enqueue_async_action') && did_action('action_scheduler_init')) {
            as_enqueue_async_action($hook, $args, self::GROUP);

            return;
        }

        wp_schedule_single_event(time(), $hook, $args);

        if (\function_exists('spawn_cron')) {
            spawn_cron();
        }
    }

    /**
     * Remove every scheduled run of a hook, from both queues.
     */
    public static function clear(string $hook): void
    {
        wp_clear_scheduled_hook($hook);

        if (\function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions($hook, [], self::GROUP);
        }
    }
}
