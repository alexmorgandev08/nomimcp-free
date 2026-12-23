<?php

namespace NomiMCP\Seo;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Query;

/**
 * Site-wide SEO checks that work with or without an SEO plugin.
 */
final class AuditTools
{
    private const BATCH = 100;

    public static function tools(): array
    {
        $types = ['post_type' => ['type' => 'string', 'default' => 'any', 'description' => 'For example post, page or product. "any" checks all public content.']];
        $page  = ['page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1, 'description' => 'Content is checked 100 items at a time. Ask for the next page while "has_more" is true.']];

        return [
            [
                'name'        => 'seo_audit',
                'label'       => 'SEO audit',
                'description' => 'Check published content for SEO problems: missing, too long or duplicate SEO titles and descriptions, missing focus keyword, pages hidden from search engines, thin content, images without alt text, no internal links, and heading problems. Returns only items with problems.',
                'group'       => 'SEO',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => $types + $page,
                'handler'     => [self::class, 'audit'],
            ],
            [
                'name'        => 'find_broken_links',
                'label'       => 'Find broken links',
                'description' => 'Find links in published content that point to pages of this site that do not exist. With "check_external": true, links to other sites are requested too (slower, at most 40 per call).',
                'group'       => 'SEO',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => $types + $page + ['check_external' => ['type' => 'boolean', 'default' => false]],
                'handler'     => [self::class, 'brokenLinks'],
            ],
            [
                'name'        => 'content_inventory',
                'label'       => 'Content inventory',
                'description' => 'List published content with word count, dates, number of internal links pointing in and out, and SEO fields: the overview to plan updates, merges and internal linking.',
                'group'       => 'SEO',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => $types + $page,
                'handler'     => [self::class, 'inventory'],
            ],
        ];
    }

    public static function audit(array $in): array
    {
        $query  = self::query($in);
        $plugin = Providers::active();
        $seen   = ['title' => [], 'description' => []];
        $items  = [];

        foreach ($query->posts as $post) {
            $problems = [];
            $seo      = $plugin ? Providers::getPost($post->ID) : null;
            $text     = wp_strip_all_tags(strip_shortcodes($post->post_content));
            $words    = str_word_count($text);

            if ($seo) {
                if ($seo['title'] === '') {
                    $problems[] = 'No SEO title (the plugin default is used).';
                } elseif (mb_strlen($seo['title']) > 60 && strpos($seo['title'], '%') === false && strpos($seo['title'], '#') === false) {
                    $problems[] = sprintf('SEO title is %d characters; aim for 60 or fewer.', mb_strlen($seo['title']));
                }

                if ($seo['description'] === '') {
                    $problems[] = 'No meta description.';
                } elseif (mb_strlen($seo['description']) > 160) {
                    $problems[] = sprintf('Meta description is %d characters; aim for 155 or fewer.', mb_strlen($seo['description']));
                } elseif (mb_strlen($seo['description']) < 70) {
                    $problems[] = sprintf('Meta description is only %d characters.', mb_strlen($seo['description']));
                }

                if ($seo['focus_keyword'] === '') {
                    $problems[] = 'No focus keyword.';
                }

                if ($seo['noindex']) {
                    $problems[] = 'Published but hidden from search engines (noindex).';
                }

                foreach (['title', 'description'] as $field) {
                    if ($seo[$field] !== '') {
                        $key = strtolower($seo[$field]);

                        if (isset($seen[$field][$key])) {
                            $problems[] = sprintf('Same SEO %s as post %d.', $field, $seen[$field][$key]);
                        }

                        $seen[$field][$key] = $post->ID;
                    }
                }
            }

            if ($words < 300 && $post->post_type !== 'product') {
                $problems[] = sprintf('Thin content: %d words.', $words);
            }

            $missingAlt = preg_match_all('/<img\b(?![^>]*\balt="[^"]+")[^>]*>/i', $post->post_content);

            if ($missingAlt) {
                $problems[] = sprintf('%d image(s) without alt text.', $missingAlt);
            }

            if (!self::links($post->post_content)['internal'] && $words >= 300) {
                $problems[] = 'No links to other pages of this site.';
            }

            if (preg_match('/<h1\b/i', $post->post_content)) {
                $problems[] = 'Contains an h1 heading; the page title is already the h1.';
            }

            if ($problems) {
                $items[] = ['post_id' => $post->ID, 'title' => $post->post_title, 'type' => $post->post_type, 'link' => get_permalink($post), 'problems' => $problems];
            }
        }

        return [
            'seo_plugin' => Providers::label($plugin) ?: 'none (title, description and keyword checks skipped)',
            'checked'    => \count($query->posts),
            'with_problems' => \count($items),
            'items'      => $items,
            'page'       => max(1, (int) ($in['page'] ?? 1)),
            'has_more'   => $query->max_num_pages > max(1, (int) ($in['page'] ?? 1)),
            'note'       => 'Duplicates are compared within this page of results only.',
        ];
    }

    public static function brokenLinks(array $in): array
    {
        $query    = self::query($in);
        $broken   = [];
        $external = 0;
        $checked  = [];

        foreach ($query->posts as $post) {
            $links = self::links($post->post_content);

            foreach ($links['internal'] as $url) {
                $checked[$url] ??= self::internalExists($url);

                if (!$checked[$url]) {
                    $broken[] = ['post_id' => $post->ID, 'title' => $post->post_title, 'url' => $url, 'reason' => 'No page, post, term or file at this address.'];
                }
            }

            if (empty($in['check_external'])) {
                continue;
            }

            foreach ($links['external'] as $url) {
                if (!isset($checked[$url])) {
                    if ($external >= 40) {
                        continue;
                    }

                    $external++;
                    $response      = wp_safe_remote_head($url, ['timeout' => 6, 'redirection' => 3]);
                    $code          = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
                    // Many sites refuse HEAD requests or bots; only a clear "not found" counts as broken.
                    $checked[$url] = !\in_array($code, [404, 410], true) && !(is_wp_error($response) && strpos($response->get_error_message(), 'resolve') !== false);
                }

                if (!$checked[$url]) {
                    $broken[] = ['post_id' => $post->ID, 'title' => $post->post_title, 'url' => $url, 'reason' => 'The other site answers "not found" or does not exist.'];
                }
            }
        }

        return [
            'checked'  => \count($query->posts),
            'broken'   => $broken,
            'page'     => max(1, (int) ($in['page'] ?? 1)),
            'has_more' => $query->max_num_pages > max(1, (int) ($in['page'] ?? 1)),
        ];
    }

    public static function inventory(array $in): array
    {
        $query  = self::query($in);
        $plugin = Providers::active();
        $out    = [];
        $ids    = [];

        foreach ($query->posts as $post) {
            $links = self::links($post->post_content);

            foreach ($links['internal'] as $url) {
                $target = url_to_postid($url);

                if ($target) {
                    $ids[$target] = ($ids[$target] ?? 0) + 1;
                }
            }

            $out[$post->ID] = [
                'post_id'        => $post->ID,
                'title'          => $post->post_title,
                'type'           => $post->post_type,
                'link'           => get_permalink($post),
                'published'      => $post->post_date,
                'modified'       => $post->post_modified,
                'words'          => str_word_count(wp_strip_all_tags(strip_shortcodes($post->post_content))),
                'links_out'      => \count($links['internal']),
                'links_in'       => 0,
            ] + ($plugin ? array_intersect_key(Providers::getPost($post->ID), array_flip(['title', 'focus_keyword', 'noindex'])) + [] : []);

            if ($plugin) {
                $out[$post->ID]['seo_title'] = Providers::getPost($post->ID)['title'];
                $out[$post->ID]['title']     = $post->post_title;
            }
        }

        foreach ($ids as $target => $count) {
            if (isset($out[$target])) {
                $out[$target]['links_in'] = $count;
            }
        }

        return [
            'items'    => array_values($out),
            'page'     => max(1, (int) ($in['page'] ?? 1)),
            'has_more' => $query->max_num_pages > max(1, (int) ($in['page'] ?? 1)),
            'note'     => '"links_in" counts links from the content on this page of results only.',
        ];
    }

    private static function query(array $in): WP_Query
    {
        $public = array_values(array_diff(get_post_types(['public' => true]), ['attachment']));
        $type   = (string) ($in['post_type'] ?? 'any');

        return new WP_Query([
            // Only public content: the result shows titles and links of posts that the user may not be able to edit.
            // An unknown or internal type matches nothing.
            'post_type'      => $type === 'any' ? $public : (array_values(array_intersect($public, [$type])) ?: ['nomimcp_none']),
            'post_status'    => 'publish',
            'posts_per_page' => self::BATCH,
            'paged'          => max(1, (int) ($in['page'] ?? 1)),
            'orderby'        => 'ID',
            'order'          => 'ASC',
        ]);
    }

    /**
     * @return array{internal:string[],external:string[]}
     */
    private static function links(string $content): array
    {
        $host  = wp_parse_url(home_url(), PHP_URL_HOST);
        $links = ['internal' => [], 'external' => []];

        if (!preg_match_all('/<a\b[^>]*\bhref="([^"#][^"]*)"/i', $content, $matches)) {
            return $links;
        }

        foreach (array_unique($matches[1]) as $url) {
            $url = html_entity_decode($url);

            if (preg_match('#^(mailto:|tel:|javascript:)#i', $url)) {
                continue;
            }

            if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
                $url = home_url($url);
            }

            $linkHost = wp_parse_url($url, PHP_URL_HOST);

            if (!$linkHost) {
                continue;
            }

            $links[$linkHost === $host ? 'internal' : 'external'][] = $url;
        }

        return $links;
    }

    /**
     * Whether a URL path is a file in the uploads folder, wherever this site keeps it.
     */
    private static function isUploadedFile(string $path): bool
    {
        $uploads = wp_get_upload_dir();
        $base    = trailingslashit((string) wp_parse_url($uploads['baseurl'], PHP_URL_PATH));

        if (strpos($path, $base) !== 0) {
            return false;
        }

        $file = rawurldecode(substr($path, \strlen($base)));

        // validate_file() refuses ".." and other ways out of the folder.
        return $file !== '' && validate_file($file) === 0 && is_file(trailingslashit($uploads['basedir']) . $file);
    }

    private static function internalExists(string $url): bool
    {
        $clean = strtok($url, '#');
        $path  = (string) wp_parse_url($clean, PHP_URL_PATH);

        if (untrailingslashit($clean) === untrailingslashit(home_url()) || url_to_postid($clean)) {
            return true;
        }

        if (self::isUploadedFile($path)) {
            return true;
        }

        // Admin, feeds, REST and query-string addresses are not content links.
        if (preg_match('#/(wp-admin|wp-json|wp-login\.php|feed)(/|$)#', $path) || strpos($clean, '?') !== false) {
            return true;
        }

        // Term archives, author archives and post type archives.
        $slug = basename(untrailingslashit($path));

        foreach (get_taxonomies(['public' => true]) as $taxonomy) {
            if (get_term_by('slug', $slug, $taxonomy)) {
                return true;
            }
        }

        foreach (get_post_types(['public' => true, 'has_archive' => true], 'objects') as $type) {
            if (trim((string) wp_parse_url(get_post_type_archive_link($type->name), PHP_URL_PATH), '/') === trim($path, '/')) {
                return true;
            }
        }

        return (bool) get_user_by('slug', $slug) || preg_match('#/(page/\d+|\d{4}(/\d{2})?(/\d{2})?)/?$#', $path);
    }
}
