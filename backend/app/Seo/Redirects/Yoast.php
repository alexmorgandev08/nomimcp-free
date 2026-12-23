<?php

namespace NomiMCP\Seo\Redirects;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * Yoast SEO Premium's redirect manager.
 *
 * Yoast redirects have no ID and no on/off switch: a redirect is known by its format and origin,
 * so the ID here is "plain:<origin>" or "regex:<origin>", and switching one off removes it.
 */
final class Yoast extends Backend
{
    public static function label(): string
    {
        return 'Yoast SEO Premium';
    }

    public static function available(): bool
    {
        return class_exists('\WPSEO_Redirect_Manager') && class_exists('\WPSEO_Redirect');
    }

    public static function keepsDisabled(): bool
    {
        return false;
    }

    public static function all(string $search, int $page, int $perPage): array
    {
        $rows = [];

        foreach (self::redirects() as $redirect) {
            $row = self::row($redirect);

            if ($search === '' || stripos($row['from'] . ' ' . $row['to'], $search) !== false) {
                $rows[] = $row;
            }
        }

        return ['rows' => \array_slice($rows, ($page - 1) * $perPage, $perPage), 'total' => \count($rows)];
    }

    public static function get(string $id): ?array
    {
        $redirect = self::find($id);

        return $redirect ? self::row($redirect) : null;
    }

    public static function create(array $redirect)
    {
        $format = $redirect['match'] === 'regex' ? 'regex' : 'plain';
        $object = new \WPSEO_Redirect($redirect['from'], $redirect['to'], (int) $redirect['code'], $format);

        if (!(new \WPSEO_Redirect_Manager($format))->create_redirect($object)) {
            return new WP_Error('nomimcp_redirect', __('Yoast did not save the redirect. A redirect from this address may already exist.', 'nomimcp'));
        }

        return $format . ':' . $object->get_origin();
    }

    public static function update(string $id, array $redirect)
    {
        $current = self::find($id);

        if (!$current) {
            return new WP_Error('nomimcp_not_found', __('Redirect not found.', 'nomimcp'));
        }

        $format = $redirect['match'] === 'regex' ? 'regex' : 'plain';

        // Changing the format means moving the redirect to the other list.
        if ($format !== $current->get_format()) {
            (new \WPSEO_Redirect_Manager($current->get_format()))->delete_redirects([$current]);

            $created = self::create($redirect);

            return is_wp_error($created) ? $created : true;
        }

        $new = new \WPSEO_Redirect($redirect['from'], $redirect['to'], (int) $redirect['code'], $format);

        return (new \WPSEO_Redirect_Manager($format))->update_redirect($current, $new) ? true : new WP_Error('nomimcp_redirect', __('Yoast did not save the change.', 'nomimcp'));
    }

    public static function disable(string $id)
    {
        return self::remove($id);
    }

    public static function remove(string $id)
    {
        $current = self::find($id);

        if (!$current) {
            return true;
        }

        (new \WPSEO_Redirect_Manager($current->get_format()))->delete_redirects([$current]);

        return true;
    }

    /**
     * @return \WPSEO_Redirect[]
     */
    private static function redirects(): array
    {
        $all = [];

        foreach (['plain', 'regex'] as $format) {
            $manager = new \WPSEO_Redirect_Manager($format);
            $list    = method_exists($manager, 'get_redirects') ? $manager->get_redirects() : $manager->get_all_redirects();

            foreach ((array) $list as $redirect) {
                if ($redirect instanceof \WPSEO_Redirect) {
                    $all[$redirect->get_format() . ':' . $redirect->get_origin()] = $redirect;
                }
            }
        }

        return array_values($all);
    }

    private static function find(string $id): ?\WPSEO_Redirect
    {
        foreach (self::redirects() as $redirect) {
            if ($redirect->get_format() . ':' . $redirect->get_origin() === $id) {
                return $redirect;
            }
        }

        return null;
    }

    private static function row(\WPSEO_Redirect $redirect): array
    {
        return ['id' => $redirect->get_format() . ':' . $redirect->get_origin(), 'from' => ltrim((string) $redirect->get_origin(), '/'), 'match' => $redirect->get_format() === 'regex' ? 'regex' : 'exact', 'to' => (string) $redirect->get_target(), 'code' => (int) $redirect->get_type(), 'enabled' => true, 'hits' => null];
    }
}
