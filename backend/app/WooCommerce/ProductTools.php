<?php

namespace NomiMCP\WooCommerce;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * WooCommerce catalogue, to read: products, variations, categories, tags and attributes.
 * Its public helpers can be used by add-ons.
 */
final class ProductTools
{
    public const TYPES = ['simple', 'variable', 'grouped', 'external'];

    /**
     * Sort choices for the product list => the query that gives them.
     */
    private const ORDERBY = [
        'date'       => ['orderby' => 'date'],
        'modified'   => ['orderby' => 'modified'],
        'title'      => ['orderby' => 'title'],
        'menu_order' => ['orderby' => 'menu_order title'],
        'price'      => ['orderby' => 'meta_value_num', 'meta_key' => '_price'],
        'popularity' => ['orderby' => 'meta_value_num', 'meta_key' => 'total_sales'],
        'rating'     => ['orderby' => 'meta_value_num', 'meta_key' => '_wc_average_rating'],
        'sku'        => ['orderby' => 'meta_value', 'meta_key' => '_sku'],
    ];

    public static function tools(): array
    {
        $id     = ['id' => ['type' => 'integer', 'description' => 'Product ID.']];
        $taxonomy   = ['type' => 'string', 'description' => 'product_cat, product_tag, product_shipping_class, or an attribute taxonomy like pa_color.'];

        return [
            [
                'name'        => 'wc_list_products',
                'label'       => 'List products',
                'description' => 'List WooCommerce products with price, stock and status. Filter by words, status, type, category, tag, SKU, stock, sale, featured, IDs or date last changed, and sort by date, title, price, popularity, rating, SKU or shop order.',
                'group'       => 'WooCommerce',
                'risk'        => 'read',
                'cap'         => 'edit_products',
                'input'       => [
                    'search'          => ['type' => 'string'],
                    'status'          => ['type' => 'string', 'enum' => ['any', 'publish', 'draft', 'pending', 'private'], 'default' => 'any'],
                    'type'            => ['type' => 'string', 'enum' => self::TYPES],
                    'category'        => ['type' => 'string', 'description' => 'Category slug.'],
                    'tag'             => ['type' => 'string', 'description' => 'Tag slug.'],
                    'sku'             => ['type' => 'string'],
                    'stock_status'    => ['type' => 'string', 'enum' => ['instock', 'outofstock', 'onbackorder']],
                    'on_sale'         => ['type' => 'boolean', 'description' => 'true for only products on sale, false for only those that are not.'],
                    'featured'        => ['type' => 'boolean'],
                    'include'         => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Only these product IDs.'],
                    'exclude'         => ['type' => 'array', 'items' => ['type' => 'integer']],
                    'modified_after'  => ['type' => 'string', 'description' => 'Only products changed on or after this date, YYYY-MM-DD.'],
                    'modified_before' => ['type' => 'string', 'description' => 'Only products changed on or before this date, YYYY-MM-DD.'],
                    'orderby'         => ['type' => 'string', 'enum' => array_keys(self::ORDERBY), 'default' => 'date'],
                    'order'           => ['type' => 'string', 'enum' => ['asc', 'desc'], 'default' => 'desc'],
                    'per_page'        => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
                    'page'            => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                ],
                'handler' => [self::class, 'list'],
            ],
            [
                'name'        => 'wc_get_product',
                'label'       => 'Get product',
                'description' => 'Get one product in full, by ID or slug: descriptions, prices, stock, attributes, categories, tags, brands, images with their addresses and alt text, custom fields and, for a variable product, its variations.',
                'group'       => 'WooCommerce',
                'risk'        => 'read',
                'cap'         => 'edit_products',
                'input'       => $id + ['slug' => ['type' => 'string', 'description' => 'Product slug, instead of the ID.']],
                'handler'     => [self::class, 'get'],
            ],
            [
                'name'        => 'wc_list_variations',
                'label'       => 'List variations',
                'description' => 'List the variations of a variable product a page at a time, with their attributes, price, SKU and stock. Use it for products with many variations; wc_get_product lists them all at once.',
                'group'       => 'WooCommerce',
                'risk'        => 'read',
                'cap'         => 'edit_products',
                'input'       => ['product_id' => ['type' => 'integer'], 'stock_status' => ['type' => 'string', 'enum' => ['instock', 'outofstock', 'onbackorder']], 'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20], 'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1]],
                'required'    => ['product_id'],
                'handler'     => [self::class, 'listVariations'],
            ],
            [
                'name'        => 'wc_get_variation',
                'label'       => 'Get variation',
                'description' => 'Get one variation in full: attributes, prices and sale dates, SKU, stock, weight, dimensions, shipping and tax class, image, description and whether it is enabled.',
                'group'       => 'WooCommerce',
                'risk'        => 'read',
                'cap'         => 'edit_products',
                'input'       => ['variation_id' => ['type' => 'integer']],
                'required'    => ['variation_id'],
                'handler'     => [self::class, 'getVariation'],
            ],
            [
                'name'        => 'wc_list_product_terms',
                'label'       => 'List product categories, tags or shipping classes',
                'description' => 'List product categories, product tags, shipping classes, or the options of a global attribute (taxonomy "pa_color" style), a page at a time. Categories come with their parent, image and display type.',
                'group'       => 'WooCommerce',
                'risk'        => 'read',
                'cap'         => 'edit_products',
                'input'       => [
                    'taxonomy'   => $taxonomy + ['default' => 'product_cat'],
                    'search'     => ['type' => 'string'],
                    'parent'     => ['type' => 'integer', 'description' => 'Categories only: just the direct children of this one; 0 for top level.'],
                    'hide_empty' => ['type' => 'boolean', 'default' => false, 'description' => 'Leave out terms no product uses.'],
                    'orderby'    => ['type' => 'string', 'enum' => ['menu_order', 'name', 'slug', 'count', 'id'], 'description' => 'Default: the order WooCommerce shows them in.'],
                    'order'      => ['type' => 'string', 'enum' => ['asc', 'desc'], 'default' => 'asc'],
                    'per_page'   => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 100],
                    'page'       => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                ],
                'handler'     => [self::class, 'listTerms'],
            ],
            [
                'name'        => 'wc_list_attributes',
                'label'       => 'List global attributes',
                'description' => 'List the store-wide product attributes (Color, Size, …) with their taxonomy names, kind, option sorting, archive setting and number of options.',
                'group'       => 'WooCommerce',
                'risk'        => 'read',
                'cap'         => 'edit_products',
                'input'       => [],
                'handler'     => [self::class, 'listAttributes'],
            ],
        ];
    }

    public static function list(array $in): array
    {
        $args = array_filter(
            [
                'status'       => ($in['status'] ?? 'any') === 'any' ? ['publish', 'draft', 'pending', 'private'] : $in['status'],
                's'            => $in['search'] ?? null,
                'type'         => $in['type'] ?? null,
                'category'     => !empty($in['category']) ? [$in['category']] : null,
                'tag'          => !empty($in['tag']) ? [sanitize_title((string) $in['tag'])] : null,
                'sku'          => $in['sku'] ?? null,
                'stock_status' => $in['stock_status'] ?? null,
                'include'      => !empty($in['include']) ? array_map('intval', (array) $in['include']) : null,
                'exclude'      => !empty($in['exclude']) ? array_map('intval', (array) $in['exclude']) : null,
            ]
        ) + [
            'limit'    => min(50, max(1, (int) ($in['per_page'] ?? 20))),
            'page'     => max(1, (int) ($in['page'] ?? 1)),
            'paginate' => true,
            'order'    => strtolower((string) ($in['order'] ?? '')) === 'asc' ? 'ASC' : 'DESC',
        ] + (self::ORDERBY[$in['orderby'] ?? 'date'] ?? self::ORDERBY['date']);

        if (isset($in['featured'])) {
            $args['featured'] = (bool) $in['featured'];
        }

        if (isset($in['on_sale'])) {
            $onSale = array_map('intval', wc_get_product_ids_on_sale());

            if ($in['on_sale']) {
                $args['include'] = isset($args['include']) ? array_values(array_intersect($args['include'], $onSale)) : $onSale;
                $args['include'] = $args['include'] ?: [0];
            } else {
                $args['exclude'] = array_values(array_unique(array_merge($args['exclude'] ?? [], $onSale)));
            }
        }

        $after  = self::day($in['modified_after'] ?? '');
        $before = self::day($in['modified_before'] ?? '');

        if ($after && $before) {
            $args['date_modified'] = strtotime($after . ' 00:00:00') . '...' . strtotime($before . ' 23:59:59');
        } elseif ($after) {
            $args['date_modified'] = '>=' . strtotime($after . ' 00:00:00');
        } elseif ($before) {
            $args['date_modified'] = '<=' . strtotime($before . ' 23:59:59');
        }

        $result = wc_get_products($args);

        return ['items' => array_map([self::class, 'summary'], $result->products), 'total' => (int) $result->total, 'total_pages' => (int) $result->max_num_pages, 'currency' => get_woocommerce_currency()];
    }

    public static function get(array $in)
    {
        $id = (int) ($in['id'] ?? 0);

        if (!$id && !empty($in['slug'])) {
            $post = get_page_by_path(sanitize_title((string) $in['slug']), OBJECT, 'product');
            $id   = $post ? $post->ID : 0;
        }

        if (!$id) {
            return new WP_Error('nomimcp_missing', __('Give the product "id" or its "slug".', 'nomimcp'));
        }

        $product = self::find($id);

        if (is_wp_error($product)) {
            return $product;
        }

        $data = self::summary($product) + [
            'slug'              => $product->get_slug(),
            'menu_order'        => $product->get_menu_order(),
            'date_created'      => $product->get_date_created() ? $product->get_date_created()->date('Y-m-d H:i') : null,
            'date_modified'     => $product->get_date_modified() ? $product->get_date_modified()->date('Y-m-d H:i') : null,
            'description'       => $product->get_description(),
            'short_description' => $product->get_short_description(),
            'sale_from'         => $product->get_date_on_sale_from() ? $product->get_date_on_sale_from()->date('Y-m-d') : null,
            'sale_to'           => $product->get_date_on_sale_to() ? $product->get_date_on_sale_to()->date('Y-m-d') : null,
            'manage_stock'      => (bool) $product->get_manage_stock(),
            'backorders'        => $product->get_backorders(),
            'weight'            => $product->get_weight(),
            'dimensions'        => ['length' => $product->get_length(), 'width' => $product->get_width(), 'height' => $product->get_height()],
            'virtual'           => $product->is_virtual(),
            'downloadable'      => $product->is_downloadable(),
            'featured'          => $product->is_featured(),
            'catalog_visibility' => $product->get_catalog_visibility(),
            'tax_status'        => $product->get_tax_status(),
            'tax_class'         => $product->get_tax_class(),
            'shipping_class'    => $product->get_shipping_class(),
            'categories'        => self::terms($product->get_id(), 'product_cat'),
            'tags'              => self::terms($product->get_id(), 'product_tag'),
            'image_id'          => (int) $product->get_image_id(),
            'gallery_image_ids' => array_map('intval', $product->get_gallery_image_ids()),
            'images'            => self::images(array_merge([(int) $product->get_image_id()], array_map('intval', $product->get_gallery_image_ids()))),
            'attributes'        => self::attributes($product),
            'default_attributes' => $product->is_type('variable') ? $product->get_default_attributes() : null,
            'meta_data'         => self::publicMeta($product),
            'upsell_ids'        => $product->get_upsell_ids(),
            'cross_sell_ids'    => $product->get_cross_sell_ids(),
            'purchase_note'     => $product->get_purchase_note(),
            'reviews_allowed'   => $product->get_reviews_allowed(),
            'average_rating'    => $product->get_average_rating(),
            'total_sales'       => (int) $product->get_total_sales(),
            'edit_link'         => get_edit_post_link($product->get_id(), 'raw'),
        ];

        if (taxonomy_exists('product_brand')) {
            $data['brands'] = self::terms($product->get_id(), 'product_brand');
        }

        if ($data['default_attributes'] === null) {
            unset($data['default_attributes']);
        }

        if ($product->is_type('external')) {
            $data += ['external_url' => $product->get_product_url(), 'button_text' => $product->get_button_text()];
        }

        if ($product->is_type('grouped')) {
            $data['grouped_product_ids'] = $product->get_children();
        }

        if ($product->is_type('variable')) {
            $data['variations'] = array_values(
                array_filter(
                    array_map(
                        static function ($id) {
                            $variation = wc_get_product($id);

                            return $variation ? [
                                'variation_id'   => $variation->get_id(),
                                'attributes'     => $variation->get_attributes(),
                                'regular_price'  => $variation->get_regular_price(),
                                'sale_price'     => $variation->get_sale_price(),
                                'sku'            => $variation->get_sku(),
                                'stock_status'   => $variation->get_stock_status(),
                                'stock_quantity' => $variation->get_stock_quantity(),
                                'enabled'        => $variation->get_status() === 'publish',
                            ] : null;
                        },
                        $product->get_children()
                    )
                )
            );
        }

        return $data;
    }

    public static function listVariations(array $in)
    {
        $parent = self::find($in['product_id'] ?? 0);

        if (is_wp_error($parent)) {
            return $parent;
        }

        if (!$parent->is_type('variable')) {
            return new WP_Error('nomimcp_wc_type', __('Only variable products have variations.', 'nomimcp'));
        }

        $result = wc_get_products(
            array_filter(['stock_status' => $in['stock_status'] ?? null]) + [
                'type'     => 'variation',
                'parent'   => $parent->get_id(),
                'status'   => ['publish', 'private'],
                'limit'    => min(50, max(1, (int) ($in['per_page'] ?? 20))),
                'page'     => max(1, (int) ($in['page'] ?? 1)),
                'paginate' => true,
                'orderby'  => 'menu_order',
                'order'    => 'ASC',
            ]
        );

        return ['product_id' => $parent->get_id(), 'items' => array_map(static fn ($variation) => self::variation($variation, false, $parent), $result->products), 'total' => (int) $result->total, 'total_pages' => (int) $result->max_num_pages];
    }

    public static function getVariation(array $in)
    {
        $variation = wc_get_product((int) ($in['variation_id'] ?? 0));

        if (!$variation || !$variation->is_type('variation') || !current_user_can('edit_post', $variation->get_parent_id())) {
            return new WP_Error('nomimcp_not_found', __('Variation not found. Use wc_list_variations to see the IDs.', 'nomimcp'));
        }

        return self::variation($variation, true);
    }

    public static function listTerms(array $in)
    {
        $taxonomy = self::taxonomy((string) ($in['taxonomy'] ?? 'product_cat'));

        if (is_wp_error($taxonomy)) {
            return $taxonomy;
        }

        $perPage = min(200, max(1, (int) ($in['per_page'] ?? 100)));
        $args    = [
            'taxonomy'   => $taxonomy,
            'hide_empty' => !empty($in['hide_empty']),
            'search'     => (string) ($in['search'] ?? ''),
            'number'     => $perPage,
            'offset'     => (max(1, (int) ($in['page'] ?? 1)) - 1) * $perPage,
        ];

        if (isset($in['parent']) && is_taxonomy_hierarchical($taxonomy)) {
            $args['parent'] = (int) $in['parent'];
        }

        if (!empty($in['orderby'])) {
            // WooCommerce sorts categories and attribute options by their custom order for "menu_order".
            $args['orderby'] = ['id' => 'term_id'][$in['orderby']] ?? (string) $in['orderby'];
            $args['order']   = strtolower((string) ($in['order'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
        }

        $terms = get_terms($args);
        $total = wp_count_terms(array_diff_key($args, array_flip(['number', 'offset', 'orderby', 'order'])));
        $isCat = $taxonomy === 'product_cat';

        return [
            'taxonomy' => $taxonomy,
            'items'    => array_map(static fn ($term) => ['id' => $term->term_id, 'name' => $term->name, 'slug' => $term->slug, 'parent' => $term->parent, 'count' => $term->count, 'description' => $term->description] + ($isCat ? ['image_id' => (int) get_term_meta($term->term_id, 'thumbnail_id', true), 'display_type' => (string) get_term_meta($term->term_id, 'display_type', true)] : []), is_wp_error($terms) ? [] : $terms),
            'total'    => is_wp_error($total) ? null : (int) $total,
        ];
    }

    public static function listAttributes(): array
    {
        return ['attributes' => array_values(
            array_map(
                static fn ($attribute) => [
                    'id'           => (int) $attribute->attribute_id,
                    'name'         => $attribute->attribute_label,
                    'slug'         => $attribute->attribute_name,
                    'taxonomy'     => wc_attribute_taxonomy_name($attribute->attribute_name),
                    'type'         => $attribute->attribute_type,
                    'order_by'     => $attribute->attribute_orderby,
                    'has_archives' => (bool) $attribute->attribute_public,
                    'options'      => (int) wp_count_terms(['taxonomy' => wc_attribute_taxonomy_name($attribute->attribute_name), 'hide_empty' => false]),
                ],
                wc_get_attribute_taxonomies()
            )
        )
        ];
    }

    /**
     * A YYYY-MM-DD date from the input, or "" when it is not one.
     */
    private static function day($value): string
    {
        $value = trim((string) $value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
    }

    private static function attributes(\WC_Product $product): array
    {
        $out = [];

        foreach ($product->get_attributes() as $attribute) {
            if (!$attribute instanceof \WC_Product_Attribute) {
                continue;
            }

            $out[] = [
                'name'      => $attribute->get_name(),
                'label'     => wc_attribute_label($attribute->get_name()),
                'options'   => $attribute->is_taxonomy() ? wp_list_pluck($attribute->get_terms() ?: [], 'name') : $attribute->get_options(),
                'visible'   => $attribute->get_visible(),
                'variation' => $attribute->get_variation(),
            ];
        }

        return $out;
    }

    private static function images(array $ids): array
    {
        $out = [];

        foreach (array_values(array_unique(array_filter($ids))) as $position => $id) {
            $out[] = ['id' => $id, 'url' => (string) wp_get_attachment_url($id), 'alt' => (string) get_post_meta($id, '_wp_attachment_image_alt', true), 'position' => $position];
        }

        return $out;
    }

    /**
     * Custom fields a person set, without WooCommerce's and other plugins' own "_" keys.
     */
    private static function publicMeta(\WC_Product $product): array
    {
        $out = [];

        foreach ($product->get_meta_data() as $meta) {
            $data = $meta->get_data();

            if (!is_protected_meta((string) $data['key'], 'post') && \count($out) < 50) {
                $out[(string) $data['key']] = $data['value'];
            }
        }

        return $out;
    }

    public static function summary(\WC_Product $product): array
    {
        return [
            'id'             => $product->get_id(),
            'name'           => $product->get_name(),
            'type'           => $product->get_type(),
            'status'         => $product->get_status(),
            'sku'            => $product->get_sku(),
            'price'          => $product->get_price(),
            'regular_price'  => $product->get_regular_price(),
            'sale_price'     => $product->get_sale_price(),
            'on_sale'        => $product->is_on_sale(),
            'stock_status'   => $product->get_stock_status(),
            'stock_quantity' => $product->get_stock_quantity(),
            'link'           => $product->get_permalink(),
        ];
    }

    /**
     * @return \WC_Product|WP_Error
     */
    public static function find($id)
    {
        $product = wc_get_product((int) $id);

        if (!$product || $product->is_type('variation') || !current_user_can('edit_post', $product->get_id())) {
            return new WP_Error('nomimcp_not_found', __('Product not found, or your role may not edit it.', 'nomimcp'));
        }

        return $product;
    }

    private static function terms(int $id, string $taxonomy): array
    {
        $terms = get_the_terms($id, $taxonomy);

        return $terms && !is_wp_error($terms) ? array_map(static fn ($term) => ['id' => $term->term_id, 'name' => $term->name, 'slug' => $term->slug], array_values($terms)) : [];
    }

    /**
     * @return string|WP_Error
     */
    public static function taxonomy(string $taxonomy)
    {
        if (\in_array($taxonomy, ['product_cat', 'product_tag', 'product_shipping_class'], true) || (strpos($taxonomy, 'pa_') === 0 && taxonomy_exists($taxonomy))) {
            return $taxonomy;
        }

        return new WP_Error('nomimcp_bad_taxonomy', __('Use product_cat, product_tag, product_shipping_class, or an attribute taxonomy from wc_list_attributes.', 'nomimcp'));
    }

    private static function variation(\WC_Product $variation, bool $full, ?\WC_Product $parent = null): array
    {
        $parent = $parent ?: wc_get_product($variation->get_parent_id());
        $data   = [
            'variation_id'   => $variation->get_id(),
            'product_id'     => $variation->get_parent_id(),
            'attributes'     => $variation->get_attributes(),
            'sku'            => $variation->get_sku(),
            'price'          => $variation->get_price(),
            'regular_price'  => $variation->get_regular_price(),
            'sale_price'     => $variation->get_sale_price(),
            'stock_status'   => $variation->get_stock_status(),
            'stock_quantity' => $variation->get_stock_quantity(),
            'enabled'        => $variation->get_status() === 'publish',
            'is_default'     => $parent ? self::isDefaultVariation($parent, $variation) : false,
        ];

        if (!$full) {
            return $data;
        }

        return $data + [
            'sale_from'      => $variation->get_date_on_sale_from() ? $variation->get_date_on_sale_from()->date('Y-m-d') : null,
            'sale_to'        => $variation->get_date_on_sale_to() ? $variation->get_date_on_sale_to()->date('Y-m-d') : null,
            'manage_stock'   => $variation->get_manage_stock(),
            'backorders'     => $variation->get_backorders(),
            'weight'         => $variation->get_weight(),
            'dimensions'     => ['length' => $variation->get_length(), 'width' => $variation->get_width(), 'height' => $variation->get_height()],
            'shipping_class' => $variation->get_shipping_class(),
            'tax_class'      => $variation->get_tax_class(),
            'virtual'        => $variation->is_virtual(),
            'downloadable'   => $variation->is_downloadable(),
            'image_id'       => (int) $variation->get_image_id(),
            'description'    => $variation->get_description(),
            'menu_order'     => $variation->get_menu_order(),
        ];
    }

    public static function isDefaultVariation(\WC_Product $parent, \WC_Product $variation): bool
    {
        $defaults = array_filter((array) $parent->get_default_attributes(), static fn ($value) => $value !== '');
        $own      = array_filter((array) $variation->get_attributes(), static fn ($value) => $value !== '');

        return $defaults !== [] && $defaults == $own; // phpcs:ignore Universal.Operators.StrictComparisons -- key order may differ.
    }
}
