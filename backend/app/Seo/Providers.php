<?php

namespace NomiMCP\Seo;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;

/**
 * Reads and writes SEO fields in whichever SEO plugin is active: Yoast SEO, Rank Math, SEOPress or
 * All in One SEO. Every plugin stores them differently; this gives the tools one shape:
 * title, description, focus_keyword, canonical, noindex, nofollow, and the social (Open Graph)
 * title, description and image, which X/Twitter also uses unless set apart in the plugin.
 */
final class Providers
{
    public const FIELDS = ['title', 'description', 'focus_keyword', 'canonical', 'noindex', 'nofollow', 'social_title', 'social_description', 'social_image'];

    private const AIOSEO_POST = '\AIOSEO\Plugin\Common\Models\Post';

    private const AIOSEO_TERM = '\AIOSEO\Plugin\Pro\Models\Term';

    /** Meta keys of posts; Rank Math and SEOPress use the same keys in term meta. */
    private const POST_KEYS = [
        'yoast'     => ['title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc', 'focus_keyword' => '_yoast_wpseo_focuskw', 'canonical' => '_yoast_wpseo_canonical', 'noindex' => '_yoast_wpseo_meta-robots-noindex', 'nofollow' => '_yoast_wpseo_meta-robots-nofollow', 'social_title' => '_yoast_wpseo_opengraph-title', 'social_description' => '_yoast_wpseo_opengraph-description', 'social_image' => '_yoast_wpseo_opengraph-image'],
        'rank_math' => ['title' => 'rank_math_title', 'description' => 'rank_math_description', 'focus_keyword' => 'rank_math_focus_keyword', 'canonical' => 'rank_math_canonical_url', 'noindex' => 'rank_math_robots', 'nofollow' => 'rank_math_robots', 'social_title' => 'rank_math_facebook_title', 'social_description' => 'rank_math_facebook_description', 'social_image' => 'rank_math_facebook_image'],
        'seopress'  => ['title' => '_seopress_titles_title', 'description' => '_seopress_titles_desc', 'focus_keyword' => '_seopress_analysis_target_kw', 'canonical' => '_seopress_robots_canonical', 'noindex' => '_seopress_robots_index', 'nofollow' => '_seopress_robots_follow', 'social_title' => '_seopress_social_fb_title', 'social_description' => '_seopress_social_fb_desc', 'social_image' => '_seopress_social_fb_img'],
    ];

    /** Where each plugin keeps the attachment ID that goes with the social image URL. */
    private const IMAGE_ID_KEYS = ['yoast' => '_yoast_wpseo_opengraph-image-id', 'rank_math' => 'rank_math_facebook_image_id', 'seopress' => '_seopress_social_fb_img_attachment_id'];

    /** Yoast keeps term SEO in one option, under these names. It has no nofollow for terms. */
    private const YOAST_TERM_KEYS = ['title' => 'wpseo_title', 'description' => 'wpseo_desc', 'focus_keyword' => 'wpseo_focuskw', 'canonical' => 'wpseo_canonical', 'noindex' => 'wpseo_noindex', 'social_title' => 'wpseo_opengraph-title', 'social_description' => 'wpseo_opengraph-description', 'social_image' => 'wpseo_opengraph-image'];

    /** All in One SEO robots flags; while all are off, the post follows the defaults. */
    private const AIOSEO_ROBOTS = ['robots_noindex', 'robots_nofollow', 'robots_noarchive', 'robots_nosnippet', 'robots_noimageindex', 'robots_noodp', 'robots_notranslate'];

    public static function active(): ?string
    {
        if (\defined('WPSEO_VERSION')) {
            return 'yoast';
        }

        if (\defined('RANK_MATH_VERSION')) {
            return 'rank_math';
        }

        if (\defined('SEOPRESS_VERSION')) {
            return 'seopress';
        }

        return \defined('AIOSEO_VERSION') && class_exists(self::AIOSEO_POST) ? 'aioseo' : null;
    }

    public static function label(?string $plugin): string
    {
        return ['yoast' => 'Yoast SEO', 'rank_math' => 'Rank Math', 'seopress' => 'SEOPress', 'aioseo' => 'All in One SEO'][$plugin] ?? '';
    }

    /**
     * @return array{title:string,description:string,focus_keyword:string,canonical:string,noindex:bool,nofollow:bool,social_title:string,social_description:string,social_image:string}
     */
    public static function getPost(int $postId): array
    {
        $plugin = self::active();

        if ($plugin === 'aioseo') {
            $row   = \call_user_func([self::AIOSEO_POST, 'getPost'], $postId);
            $focus = \is_string($row->keyphrases ?? null) ? json_decode($row->keyphrases, true) : (array) json_decode(wp_json_encode($row->keyphrases ?? []), true);

            return self::aioseoRead($row, (string) ($focus['focus']['keyphrase'] ?? ''));
        }

        return self::readMeta($plugin, static fn (string $key) => get_post_meta($postId, $key, true));
    }

    /**
     * @param array $changes Subset of FIELDS.
     */
    public static function setPost(int $postId, array $changes): void
    {
        $plugin = self::active();

        if ($plugin === 'aioseo') {
            $before = self::getPost($postId);

            Recorder::snapshot('aioseo', $postId, 'update', ['fields' => array_intersect_key($before, $changes)]);
            self::writeAioseo($postId, $changes);

            return;
        }

        Recorder::snapshotMeta($postId, self::keysFor($plugin, $changes));

        self::writeMeta($plugin, $changes, static fn (string $key) => get_post_meta($postId, $key, true), static function (string $key, $value) use ($postId): void {
            if ($value === null) {
                delete_post_meta($postId, $key);
            } else {
                update_post_meta($postId, $key, wp_slash($value));
            }
        });
    }

    public static function getTerm(int $termId, string $taxonomy): ?array
    {
        $plugin = self::active();

        if ($plugin === 'yoast' && class_exists('WPSEO_Taxonomy_Meta')) {
            $meta = (array) \WPSEO_Taxonomy_Meta::get_term_meta($termId, $taxonomy);
            $out  = [];

            foreach (self::YOAST_TERM_KEYS as $field => $key) {
                $out[$field] = $field === 'noindex' ? ($meta[$key] ?? 'default') === 'noindex' : (string) ($meta[$key] ?? '');
            }

            return $out + ['nofollow' => false];
        }

        if ($plugin === 'rank_math' || $plugin === 'seopress') {
            return self::readMeta($plugin, static fn (string $key) => get_term_meta($termId, $key, true));
        }

        // All in One SEO has term SEO only in Pro, in its own table. Terms have no focus keyword there.
        if ($plugin === 'aioseo' && class_exists(self::AIOSEO_TERM)) {
            return self::aioseoRead(\call_user_func([self::AIOSEO_TERM, 'getTerm'], $termId), '');
        }

        return null;
    }

    public static function setTerm(int $termId, string $taxonomy, array $changes): bool
    {
        $plugin = self::active();

        if ($plugin === 'yoast' && class_exists('WPSEO_Taxonomy_Meta')) {
            unset($changes['nofollow']);

            $values = [];

            foreach ($changes as $field => $value) {
                if ($field === 'noindex') {
                    $values['wpseo_noindex'] = $value ? 'noindex' : 'default';
                } elseif ($field === 'social_image') {
                    [$url, $id] = self::image($value);

                    $values['wpseo_opengraph-image']    = $url;
                    $values['wpseo_opengraph-image-id'] = $id ? (string) $id : '';
                } elseif (isset(self::YOAST_TERM_KEYS[$field])) {
                    $values[self::YOAST_TERM_KEYS[$field]] = (string) $value;
                }
            }

            if (!$values) {
                return false;
            }

            Recorder::snapshot('option', 'wpseo_taxonomy_meta', 'update', ['exists' => true, 'value' => get_option('wpseo_taxonomy_meta', [])]);
            \WPSEO_Taxonomy_Meta::set_values($termId, $taxonomy, $values);

            return true;
        }

        if ($plugin === 'rank_math' || $plugin === 'seopress') {
            $before = [];

            foreach (self::keysFor($plugin, $changes) as $key) {
                $before[$key] = metadata_exists('term', $termId, $key) ? get_term_meta($termId, $key, true) : null;
            }

            self::writeMeta($plugin, $changes, static fn (string $key) => get_term_meta($termId, $key, true), static function (string $key, $value) use ($termId): void {
                if ($value === null) {
                    delete_term_meta($termId, $key);
                } else {
                    update_term_meta($termId, $key, wp_slash($value));
                }
            });

            Recorder::snapshot('termmeta', $termId, 'update', ['meta' => $before]);

            return true;
        }

        if ($plugin === 'aioseo' && class_exists(self::AIOSEO_TERM)) {
            unset($changes['focus_keyword']);

            if (!$changes) {
                return false;
            }

            Recorder::snapshot('aioseo_term', $termId, 'update', ['fields' => array_intersect_key((array) self::getTerm($termId, $taxonomy), $changes)]);
            self::writeAioseoTerm($termId, $changes);

            return true;
        }

        return false;
    }

    /**
     * Undo for the snapshot types this class records.
     *
     * @param null|true|\WP_Error $result
     *
     * @return null|true|\WP_Error
     */
    public static function revert($result, string $type, string $objectId, string $action, array $data)
    {
        if ($result !== null) {
            return $result;
        }

        if ($type === 'termmeta') {
            foreach ($data['meta'] ?? [] as $key => $value) {
                if ($value === null) {
                    delete_term_meta((int) $objectId, $key);
                } else {
                    update_term_meta((int) $objectId, $key, wp_slash($value));
                }
            }

            return true;
        }

        if ($type === 'aioseo_term') {
            if (self::active() !== 'aioseo' || !class_exists(self::AIOSEO_TERM)) {
                return new \WP_Error('nomimcp_undo_failed', __('All in One SEO Pro is not active, so the term SEO fields cannot be put back.', 'nomimcp'));
            }

            self::writeAioseoTerm((int) $objectId, (array) ($data['fields'] ?? []));

            return true;
        }

        if ($type === 'aioseo' && self::active() === 'aioseo') {
            // The same writer, without recording another snapshot.
            self::writeAioseo((int) $objectId, (array) ($data['fields'] ?? []));

            return true;
        }

        return null;
    }

    // Plugins that keep SEO fields in post or term meta.

    private static function readMeta(string $plugin, callable $get): array
    {
        $keys   = self::POST_KEYS[$plugin];
        $robots = $get($keys['noindex']);

        if ($plugin === 'yoast') {
            $noindex  = (string) $robots === '1';
            $nofollow = (string) $get($keys['nofollow']) === '1';
        } elseif ($plugin === 'rank_math') {
            $noindex  = \in_array('noindex', (array) $robots, true);
            $nofollow = \in_array('nofollow', (array) $robots, true);
        } else {
            $noindex  = $robots === 'yes';
            $nofollow = $get($keys['nofollow']) === 'yes';
        }

        $out = [];

        foreach (['title', 'description', 'focus_keyword', 'canonical'] as $field) {
            $out[$field] = (string) $get($keys[$field]);
        }

        return $out + [
            'noindex'            => $noindex,
            'nofollow'           => $nofollow,
            'social_title'       => (string) $get($keys['social_title']),
            'social_description' => (string) $get($keys['social_description']),
            'social_image'       => (string) $get($keys['social_image']),
        ];
    }

    /**
     * @param callable $get fn(string $key): mixed
     * @param callable $set fn(string $key, mixed $value): void, null removes the key.
     */
    private static function writeMeta(string $plugin, array $changes, callable $get, callable $set): void
    {
        $keys = self::POST_KEYS[$plugin];

        // Rank Math keeps every robots directive in one list.
        if ($plugin === 'rank_math' && (isset($changes['noindex']) || isset($changes['nofollow']))) {
            $robots = array_values(array_filter((array) $get('rank_math_robots'), static fn ($token) => \is_string($token) && $token !== ''));

            if (isset($changes['noindex'])) {
                $robots   = array_diff($robots, ['index', 'noindex']);
                $robots[] = $changes['noindex'] ? 'noindex' : 'index';
            }

            if (isset($changes['nofollow'])) {
                $robots = array_diff($robots, ['follow', 'nofollow']);

                if ($changes['nofollow']) {
                    $robots[] = 'nofollow';
                }
            }

            $set('rank_math_robots', array_values(array_unique($robots)));
            unset($changes['noindex'], $changes['nofollow']);
        }

        foreach ($changes as $field => $value) {
            if ($field === 'social_image') {
                [$url, $id] = self::image($value);

                $set($keys['social_image'], $url === '' ? null : $url);
                $set(self::IMAGE_ID_KEYS[$plugin], $url !== '' && $id ? (string) $id : null);

                continue;
            }

            $set($keys[$field], self::store($plugin, $field, $value));
        }
    }

    /**
     * @return string[] Meta keys a change touches, for the undo snapshot.
     */
    private static function keysFor(string $plugin, array $changes): array
    {
        $keys = array_values(array_intersect_key(self::POST_KEYS[$plugin], $changes));

        if (isset($changes['social_image'])) {
            $keys[] = self::IMAGE_ID_KEYS[$plugin];
        }

        return array_values(array_unique($keys));
    }

    /**
     * Value as the plugin stores it, or null to remove the field.
     *
     * @param mixed $value
     *
     * @return mixed
     */
    private static function store(string $plugin, string $field, $value)
    {
        if ($field === 'noindex' || $field === 'nofollow') {
            if ($plugin === 'yoast') {
                return $value ? '1' : null;
            }

            return $value ? 'yes' : null;
        }

        $value = $field === 'canonical' ? esc_url_raw((string) $value) : sanitize_text_field((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * A social image given as a URL or an attachment ID.
     *
     * @param mixed $value
     *
     * @return array{0:string,1:int} URL, and the attachment ID when there is one.
     */
    private static function image($value): array
    {
        if (is_numeric($value)) {
            $id = (int) $value;

            return $id > 0 && wp_attachment_is_image($id) ? [(string) wp_get_attachment_url($id), $id] : ['', 0];
        }

        $url = esc_url_raw(trim((string) $value));

        return [$url, $url === '' ? 0 : (int) attachment_url_to_postid($url)];
    }

    // All in One SEO keeps SEO fields in its own tables, through its models.

    /**
     * @param object $row A post or term model.
     */
    private static function aioseoRead($row, string $focus): array
    {
        $custom = empty($row->robots_default);

        return [
            'title'              => (string) ($row->title ?? ''),
            'description'        => (string) ($row->description ?? ''),
            'focus_keyword'      => $focus,
            'canonical'          => (string) ($row->canonical_url ?? ''),
            'noindex'            => $custom && !empty($row->robots_noindex),
            'nofollow'           => $custom && !empty($row->robots_nofollow),
            'social_title'       => (string) ($row->og_title ?? ''),
            'social_description' => (string) ($row->og_description ?? ''),
            'social_image'       => ($row->og_image_type ?? '') === 'custom_image' ? (string) ($row->og_image_custom_url ?? '') : '',
        ];
    }

    /**
     * @param object $row A post or term model.
     */
    private static function aioseoApply($row, array $changes): void
    {
        $text = ['title' => 'title', 'description' => 'description', 'social_title' => 'og_title', 'social_description' => 'og_description'];

        foreach ($changes as $field => $value) {
            if (isset($text[$field])) {
                $row->{$text[$field]} = sanitize_text_field((string) $value);
            } elseif ($field === 'canonical') {
                $row->canonical_url = esc_url_raw((string) $value);
            } elseif ($field === 'social_image') {
                $url                      = self::image($value)[0];
                $row->og_image_type       = $url === '' ? 'default' : 'custom_image';
                $row->og_image_custom_url = $url;
            } elseif ($field === 'focus_keyword') {
                $phrases                       = \is_string($row->keyphrases ?? null) ? (json_decode($row->keyphrases, true) ?: []) : (array) json_decode(wp_json_encode($row->keyphrases ?? []), true);
                $phrases['focus']['keyphrase'] = sanitize_text_field((string) $value);
                $row->keyphrases               = wp_json_encode($phrases);
            }
        }

        if (isset($changes['noindex']) || isset($changes['nofollow'])) {
            // Its own robots apply only while robots_default is off; keep flags set before.
            if (!empty($row->robots_default)) {
                foreach (self::AIOSEO_ROBOTS as $flag) {
                    $row->{$flag} = 0;
                }
            }

            foreach (['noindex', 'nofollow'] as $field) {
                if (isset($changes[$field])) {
                    $row->{'robots_' . $field} = $changes[$field] ? 1 : 0;
                }
            }

            $any = false;

            foreach (self::AIOSEO_ROBOTS as $flag) {
                $any = $any || !empty($row->{$flag});
            }

            $row->robots_default = $any ? 0 : 1;
        }
    }

    private static function writeAioseo(int $postId, array $changes): void
    {
        $row = \call_user_func([self::AIOSEO_POST, 'getPost'], $postId);

        self::aioseoApply($row, $changes);

        $row->post_id = $postId;
        $row->save();
    }

    private static function writeAioseoTerm(int $termId, array $changes): void
    {
        $row = \call_user_func([self::AIOSEO_TERM, 'getTerm'], $termId);

        self::aioseoApply($row, $changes);

        $row->term_id = $termId;
        $row->save();
    }
}
