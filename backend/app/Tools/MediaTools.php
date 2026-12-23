<?php

namespace NomiMCP\Tools;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;
use WP_Error;
use WP_Query;

final class MediaTools
{
    private const MAX_INLINE_BYTES = 8 * MB_IN_BYTES;

    public static function tools(): array
    {
        return [
            [
                'name'        => 'list_media',
                'label'       => 'List media',
                'description' => 'List media library items with URL, type and alt text.',
                'group'       => 'Media',
                'risk'        => 'read',
                'cap'         => 'upload_files',
                'input'       => [
                    'search'      => ['type' => 'string'],
                    'mime_type'   => ['type' => 'string', 'description' => 'For example "image" or "application/pdf".'],
                    'missing_alt' => ['type' => 'boolean', 'description' => 'Only images that have no alt text.'],
                    'per_page'    => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
                    'page'        => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                ],
                'handler' => [self::class, 'list'],
            ],
            [
                'name'        => 'upload_media',
                'label'       => 'Upload media',
                'description' => 'Add a file to the media library from a public URL or from base64 data.',
                'group'       => 'Media',
                'risk'        => 'write',
                'cap'         => 'upload_files',
                'input'       => [
                    'url'      => ['type' => 'string', 'description' => 'Public URL to download the file from.'],
                    'data'     => ['type' => 'string', 'description' => 'Base64 file content. Use when there is no URL.'],
                    'filename' => ['type' => 'string', 'description' => 'File name with extension. Required with data.'],
                    'title'    => ['type' => 'string'],
                    'alt'      => ['type' => 'string'],
                    'post_id'  => ['type' => 'integer', 'description' => 'Attach the file to this post.'],
                ],
                'handler' => [self::class, 'upload'],
            ],
            [
                'name'        => 'update_alt_text',
                'label'       => 'Update alt text',
                'description' => 'Set the alt text of an image in the media library.',
                'group'       => 'Media',
                'risk'        => 'write',
                'cap'         => 'upload_files',
                'input'       => [
                    'id'  => ['type' => 'integer'],
                    'alt' => ['type' => 'string'],
                ],
                'required' => ['id', 'alt'],
                'handler'  => [self::class, 'updateAlt'],
            ],
        ];
    }

    public static function list(array $in): array
    {
        $args = [
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            's'              => $in['search'] ?? '',
            'post_mime_type' => $in['mime_type'] ?? '',
            'posts_per_page' => min(50, max(1, (int) ($in['per_page'] ?? 20))),
            'paged'          => max(1, (int) ($in['page'] ?? 1)),
        ];

        if (!empty($in['missing_alt'])) {
            $args['post_mime_type'] = 'image';
            $args['meta_query']     = [ // phpcs:ignore WordPress.DB.SlowDBQuery
                'relation' => 'OR',
                ['key' => '_wp_attachment_image_alt', 'compare' => 'NOT EXISTS'],
                ['key' => '_wp_attachment_image_alt', 'value' => ''],
            ];
        }

        $query = new WP_Query($args);

        return [
            'items'       => array_map([self::class, 'item'], $query->posts),
            'total'       => (int) $query->found_posts,
            'total_pages' => (int) $query->max_num_pages,
        ];
    }

    public static function upload(array $in)
    {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        if (!empty($in['url'])) {
            $url = esc_url_raw($in['url']);

            if (!wp_http_validate_url($url)) {
                return new WP_Error('nomimcp_bad_url', __('The URL is not a public http(s) address.', 'nomimcp'));
            }

            $tmp = download_url($url, 30);

            if (is_wp_error($tmp)) {
                return $tmp;
            }

            $name = $in['filename'] ?? basename((string) wp_parse_url($url, PHP_URL_PATH));
        } elseif (!empty($in['data']) && !empty($in['filename'])) {
            $bytes = base64_decode($in['data'], true); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions

            if ($bytes === false || \strlen($bytes) > self::MAX_INLINE_BYTES) {
                return new WP_Error('nomimcp_bad_data', __('The data is not valid base64 or is larger than 8 MB. Use a URL for large files.', 'nomimcp'));
            }

            $tmp     = wp_tempnam($in['filename']);
            $written = \NomiMCP\Mcp\Files::put($tmp, $bytes);

            if (is_wp_error($written)) {
                wp_delete_file($tmp);

                return $written;
            }

            $name = $in['filename'];
        } else {
            return new WP_Error('nomimcp_missing', __('Send either "url", or "data" together with "filename".', 'nomimcp'));
        }

        // media_handle_sideload checks the real file type against the allowed upload types.
        $id = media_handle_sideload(
            ['name' => sanitize_file_name($name), 'tmp_name' => $tmp],
            (int) ($in['post_id'] ?? 0),
            $in['title'] ?? null
        );

        if (is_wp_error($id)) {
            wp_delete_file($tmp);

            return $id;
        }

        Recorder::snapshotCreatedPost($id);

        if (isset($in['alt'])) {
            update_post_meta($id, '_wp_attachment_image_alt', sanitize_text_field($in['alt']));
        }

        return self::item(get_post($id)) + ['_summary' => sprintf('Uploaded "%s"', get_the_title($id))];
    }

    public static function updateAlt(array $in)
    {
        $post = PostTools::find('attachment', $in['id'] ?? 0);

        if (is_wp_error($post)) {
            return $post;
        }

        Recorder::snapshotMeta($post->ID, ['_wp_attachment_image_alt']);
        update_post_meta($post->ID, '_wp_attachment_image_alt', sanitize_text_field($in['alt'] ?? ''));

        return self::item($post) + ['_summary' => sprintf('Changed alt text of "%s"', $post->post_title)];
    }

    private static function item(\WP_Post $post): array
    {
        return [
            'id'        => $post->ID,
            'title'     => $post->post_title,
            'url'       => wp_get_attachment_url($post->ID),
            'mime_type' => $post->post_mime_type,
            'alt'       => (string) get_post_meta($post->ID, '_wp_attachment_image_alt', true),
            'date'      => $post->post_date,
            'parent'    => $post->post_parent,
        ];
    }
}
