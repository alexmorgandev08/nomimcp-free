<?php

namespace NomiMCP\Seo;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;
use NomiMCP\Seo\Redirects\Backend;
use WP_Error;

/**
 * Redirects, kept in the active SEO plugin: Rank Math (free), Yoast SEO Premium, SEOPress Pro or
 * All in One SEO Pro. The tools are the same whichever it is; only what each plugin can do differs
 * (Rank Math has more match types; Yoast has no off switch, so switching off removes).
 */
final class RedirectTools
{
    private const BACKENDS = [
        'rank_math' => Redirects\RankMath::class,
        'yoast'     => Redirects\Yoast::class,
        'seopress'  => Redirects\SeoPress::class,
        'aioseo'    => Redirects\Aioseo::class,
    ];

    /**
     * @return class-string<Backend>|null
     */
    public static function backend(): ?string
    {
        $class = self::BACKENDS[Providers::active() ?? ''] ?? null;

        return $class && $class::available() ? $class : null;
    }

    public static function available(): bool
    {
        return self::backend() !== null;
    }

    public static function tools(): array
    {
        $backend = self::backend();

        if (!$backend) {
            return [];
        }

        $label = $backend::label();
        $base  = ['group' => 'SEO', 'cap' => 'manage_options'];
        $spec  = [
            'from'    => ['type' => 'string', 'description' => 'The old address as a path, such as "old-page" or "blog/old-post". With match "regex", a regular expression.'],
            'to'      => ['type' => 'string', 'description' => 'Full URL or a path on this site. Leave out for 410 and 451.'],
            'code'    => ['type' => 'integer', 'enum' => Backend::CODES, 'description' => '301 moved for good, 302 or 307 for now, 410 gone, 451 removed for legal reasons.'],
            'match'   => ['type' => 'string', 'enum' => $backend::matches()],
            'enabled' => ['type' => 'boolean'],
        ];

        return [
            $base + ['name' => 'list_redirects', 'label' => 'List redirects', 'description' => "List the redirects set up in {$label}.", 'risk' => 'read', 'input' => ['search' => ['type' => 'string'], 'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50], 'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1]], 'handler' => [self::class, 'list']],
            $base + ['name' => 'create_redirect', 'label' => 'Create redirect', 'description' => "Redirect an old address to a new one in {$label}, for example after changing a slug or removing a page. Works at once for visitors.", 'risk' => 'admin', 'input' => ['code' => $spec['code'] + ['default' => 301], 'match' => $spec['match'] + ['default' => 'exact']] + $spec, 'required' => ['from'], 'handler' => [self::class, 'create']],
            $base + ['name' => 'update_redirect', 'label' => 'Update redirect', 'description' => 'Change a redirect. Only what you send changes; "enabled" switches it on or off.', 'risk' => 'admin', 'input' => ['id' => ['type' => 'string']] + $spec, 'required' => ['id'], 'handler' => [self::class, 'update']],
            $base + ['name' => 'delete_redirect', 'label' => 'Delete redirect', 'description' => $backend::keepsDisabled() ? "Switch a redirect off. It stays in {$label} as switched off, and can be undone." : "Remove a redirect from {$label}, which has no off switch. It can be undone.", 'risk' => 'admin', 'input' => ['id' => ['type' => 'string']], 'required' => ['id'], 'handler' => [self::class, 'delete']],
        ];
    }

    public static function list(array $in)
    {
        $backend = self::backend();

        if (!$backend) {
            return self::none();
        }

        $result = $backend::all((string) ($in['search'] ?? ''), max(1, (int) ($in['page'] ?? 1)), min(100, max(1, (int) ($in['per_page'] ?? 50))));

        return ['plugin' => $backend::label(), 'redirects' => $result['rows'], 'total' => $result['total']];
    }

    public static function create(array $in)
    {
        $backend = self::backend();

        if (!$backend) {
            return self::none();
        }

        $redirect = self::clean(['code' => 301, 'match' => 'exact', 'enabled' => true, 'to' => ''], $in, $backend);

        if (is_wp_error($redirect)) {
            return $redirect;
        }

        foreach ($backend::all($redirect['from'], 1, 100)['rows'] as $existing) {
            if ($existing['from'] === $redirect['from'] && $existing['match'] === $redirect['match'] && $existing['enabled']) {
                /* translators: %s: redirect ID */
                return new WP_Error('nomimcp_redirect_exists', sprintf(__('A redirect from this address already exists (ID %s). Change that one instead.', 'nomimcp'), $existing['id']));
            }
        }

        $id = $backend::create($redirect);

        if (is_wp_error($id)) {
            return $id;
        }

        Recorder::snapshot('seo_redirect', self::key($backend) . ':' . $id, 'create');

        return ['id' => $id] + $redirect + ['_summary' => sprintf('Redirected /%s → %s', $redirect['from'], $redirect['to'] ?: $redirect['code'])];
    }

    public static function update(array $in)
    {
        $backend = self::backend();

        if (!$backend) {
            return self::none();
        }

        $id      = (string) ($in['id'] ?? '');
        $current = $backend::get($id);

        if (!$current) {
            return new WP_Error('nomimcp_not_found', __('Redirect not found. Use list_redirects to see the IDs.', 'nomimcp'));
        }

        $redirect = self::clean($current, $in, $backend);

        if (is_wp_error($redirect)) {
            return $redirect;
        }

        Recorder::snapshot('seo_redirect', self::key($backend) . ':' . $id, 'update', ['before' => $current]);

        $done = $backend::update($id, $redirect);

        if (is_wp_error($done)) {
            return $done;
        }

        return ['id' => $id] + $redirect + ['_summary' => sprintf('Changed the redirect from /%s', $redirect['from'])];
    }

    public static function delete(array $in)
    {
        $backend = self::backend();

        if (!$backend) {
            return self::none();
        }

        $id      = (string) ($in['id'] ?? '');
        $current = $backend::get($id);

        if (!$current) {
            return new WP_Error('nomimcp_not_found', __('Redirect not found. Use list_redirects to see the IDs.', 'nomimcp'));
        }

        Recorder::snapshot('seo_redirect', self::key($backend) . ':' . $id, 'delete', ['before' => $current]);

        $done = $backend::disable($id);

        if (is_wp_error($done)) {
            return $done;
        }

        return ['id' => $id, 'status' => $backend::keepsDisabled() ? 'switched off' : 'removed', '_summary' => sprintf('%s the redirect from /%s', $backend::keepsDisabled() ? 'Switched off' : 'Removed', $current['from'])];
    }

    /**
     * @param null|true|WP_Error $result
     *
     * @return null|true|WP_Error
     */
    public static function revert($result, string $type, string $objectId, string $action, array $data)
    {
        if ($result !== null) {
            return $result;
        }

        // Snapshots written before redirects worked with every SEO plugin.
        if ($type === 'rm_redirect') {
            if (!class_exists('\RankMath\Redirections\DB')) {
                return true;
            }

            \RankMath\Redirections\DB::change_status([(int) $objectId], $action === 'create' ? 'inactive' : ($data['status'] ?? 'active'));

            return true;
        }

        if ($type !== 'seo_redirect') {
            return null;
        }

        [$key, $id] = explode(':', $objectId, 2);
        $backend    = self::BACKENDS[$key] ?? null;

        if (!$backend || !$backend::available()) {
            return new WP_Error('nomimcp_redirect_undo', __('The SEO plugin that held this redirect is not active.', 'nomimcp'));
        }

        if ($action === 'create') {
            return $backend::remove($id);
        }

        $before = (array) $data['before'];

        // A Yoast redirect that was removed is made again; the others still exist and are put back.
        if ($action === 'delete' && !$backend::keepsDisabled()) {
            $made = $backend::create($before);

            return is_wp_error($made) ? $made : true;
        }

        return $backend::update($id, $before);
    }

    /**
     * Merge what was sent into a redirect and check it.
     *
     * @param class-string<Backend> $backend
     *
     * @return array|WP_Error
     */
    private static function clean(array $base, array $in, string $backend)
    {
        $redirect = [
            'from'    => isset($in['from']) ? ltrim(trim((string) $in['from']), '/') : (string) ($base['from'] ?? ''),
            'to'      => isset($in['to']) ? trim((string) $in['to']) : (string) ($base['to'] ?? ''),
            'code'    => isset($in['code']) ? (int) $in['code'] : (int) ($base['code'] ?? 301),
            'match'   => isset($in['match']) ? (string) $in['match'] : (string) ($base['match'] ?? 'exact'),
            'enabled' => isset($in['enabled']) ? (bool) $in['enabled'] : (bool) ($base['enabled'] ?? true),
        ];

        if ($redirect['from'] === '') {
            return new WP_Error('nomimcp_missing', __('Give "from": the old address.', 'nomimcp'));
        }

        if (!\in_array($redirect['code'], Backend::CODES, true)) {
            return new WP_Error('nomimcp_redirect_code', __('The code must be 301, 302, 307, 410 or 451.', 'nomimcp'));
        }

        if (!\in_array($redirect['match'], $backend::matches(), true)) {
            /* translators: 1: plugin, 2: match types */
            return new WP_Error('nomimcp_redirect_match', sprintf(__('%1$s matches addresses only as: %2$s.', 'nomimcp'), $backend::label(), implode(', ', $backend::matches())));
        }

        if ($redirect['match'] === 'regex' && @preg_match('#' . str_replace('#', '\#', $redirect['from']) . '#', '') === false) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
            return new WP_Error('nomimcp_redirect_regex', __('"from" is not a valid regular expression.', 'nomimcp'));
        }

        if (\in_array($redirect['code'], [410, 451], true)) {
            $redirect['to'] = '';
        } elseif ($redirect['to'] === '') {
            return new WP_Error('nomimcp_missing', __('Give "to" unless the code is 410 or 451.', 'nomimcp'));
        } elseif (!preg_match('#^https?://#', $redirect['to'])) {
            $redirect['to'] = home_url('/' . ltrim($redirect['to'], '/'));
        }

        $redirect['to'] = $redirect['to'] === '' ? '' : esc_url_raw($redirect['to']);

        // A redirect to its own address would send visitors round in circles.
        if ($redirect['match'] === 'exact' && $redirect['to'] !== '' && untrailingslashit((string) wp_parse_url($redirect['to'], PHP_URL_PATH)) === untrailingslashit('/' . $redirect['from']) && strpos($redirect['to'], home_url()) === 0) {
            return new WP_Error('nomimcp_redirect_loop', __('The redirect points to its own address.', 'nomimcp'));
        }

        return $redirect;
    }

    private static function key(string $backend): string
    {
        return (string) array_search($backend, self::BACKENDS, true);
    }

    private static function none(): WP_Error
    {
        return new WP_Error('nomimcp_redirect_none', __('The active SEO plugin has no redirects: they need Rank Math, Yoast SEO Premium, SEOPress Pro or All in One SEO Pro.', 'nomimcp'));
    }
}
