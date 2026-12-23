<?php

namespace NomiMCP\WooCommerce;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * WooCommerce orders, customers, coupons, reports and store settings, to read.
 *
 * No tool here takes or returns money: there are no payment or refund actions.
 * Its public helpers can be used by add-ons.
 */
final class StoreTools
{
    public static function tools(): array
    {
        $paging = [
            'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
            'page'     => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
        ];

        return [
            [
                'name'        => 'wc_list_orders',
                'label'       => 'List orders',
                'description' => 'List orders, newest first, with status, total and customer name.',
                'group'       => 'WooCommerce',
                'risk'        => 'read',
                'cap'         => 'edit_shop_orders',
                'input'       => [
                    'status'      => ['type' => 'string', 'description' => 'pending, processing, on-hold, completed, cancelled, refunded or failed. Leave out for all.'],
                    'customer_id' => ['type' => 'integer'],
                    'search'      => ['type' => 'string', 'description' => 'Order number, name or email.'],
                    'after'       => ['type' => 'string', 'description' => 'Only orders created on or after this date, YYYY-MM-DD.'],
                    'before'      => ['type' => 'string', 'description' => 'Only orders created on or before this date, YYYY-MM-DD.'],
                ] + $paging,
                'handler' => [self::class, 'listOrders'],
            ],
            [
                'name'        => 'wc_get_order',
                'label'       => 'Get order',
                'description' => 'Get one order: items, totals, addresses, payment method and notes.',
                'group'       => 'WooCommerce',
                'risk'        => 'read',
                'cap'         => 'edit_shop_orders',
                'input'       => ['id' => ['type' => 'integer']],
                'required'    => ['id'],
                'handler'     => [self::class, 'getOrder'],
            ],
            [
                'name'        => 'wc_list_customers',
                'label'       => 'List customers',
                'description' => 'List customers with order count and total spent.',
                'group'       => 'WooCommerce',
                'risk'        => 'read',
                'cap'         => 'list_users',
                'input'       => ['search' => ['type' => 'string']] + $paging,
                'handler'     => [self::class, 'listCustomers'],
            ],
            [
                'name'        => 'wc_get_customer',
                'label'       => 'Get customer',
                'description' => 'Get one customer: contact details, addresses, order count, total spent and last order.',
                'group'       => 'WooCommerce',
                'risk'        => 'read',
                'cap'         => 'list_users',
                'input'       => ['id' => ['type' => 'integer']],
                'required'    => ['id'],
                'handler'     => [self::class, 'getCustomer'],
            ],
            [
                'name'        => 'wc_list_coupons',
                'label'       => 'List coupons',
                'description' => 'List coupons with type, amount, usage and expiry.',
                'group'       => 'WooCommerce',
                'risk'        => 'read',
                'cap'         => 'edit_shop_coupons',
                'input'       => ['search' => ['type' => 'string']] + $paging,
                'handler'     => [self::class, 'listCoupons'],
            ],
            [
                'name'        => 'wc_sales_report',
                'label'       => 'Sales report',
                'description' => 'Sales for a period: number of orders, gross and net revenue, average order value, items sold, and the best-selling products.',
                'group'       => 'WooCommerce',
                'risk'        => 'read',
                'cap'         => 'view_woocommerce_reports',
                'input'       => [
                    'after'  => ['type' => 'string', 'description' => 'First day, YYYY-MM-DD. Default: 30 days ago.'],
                    'before' => ['type' => 'string', 'description' => 'Last day, YYYY-MM-DD. Default: today.'],
                ],
                'handler' => [self::class, 'salesReport'],
            ],
            [
                'name'        => 'wc_stock_report',
                'label'       => 'Stock report',
                'description' => 'Products that are out of stock or at or below their low-stock amount.',
                'group'       => 'WooCommerce',
                'risk'        => 'read',
                'cap'         => 'edit_products',
                'input'       => [],
                'handler'     => [self::class, 'stockReport'],
            ],
            [
                'name'        => 'wc_get_store_settings',
                'label'       => 'Get store settings',
                'description' => 'Read how the store is set up: WooCommerce version and whether orders use the HPOS tables, whether checkout and cart use the block editor pages, known WooCommerce extensions that are active (subscriptions, bookings, brands, memberships, add-ons, payment plugins), currency and how prices are written, store address, units, taxes, shipping zones and methods, which payment methods are on, and the product types, statuses, stock statuses and catalog visibility options products can have. Call it before creating products.',
                'group'       => 'WooCommerce',
                'risk'        => 'read',
                'cap'         => 'manage_woocommerce',
                'input'       => [],
                'handler'     => [self::class, 'settings'],
            ],
        ];
    }

    public static function listOrders(array $in): array
    {
        $args = [
            'limit'    => min(50, max(1, (int) ($in['per_page'] ?? 20))),
            'page'     => max(1, (int) ($in['page'] ?? 1)),
            'paginate' => true,
            'orderby'  => 'date',
            'order'    => 'DESC',
            'type'     => 'shop_order',
        ];

        if (!empty($in['status'])) {
            $args['status'] = [preg_replace('/^wc-/', '', (string) $in['status'])];
        }

        if (!empty($in['customer_id'])) {
            $args['customer_id'] = (int) $in['customer_id'];
        }

        if (!empty($in['search'])) {
            $args['s'] = (string) $in['search'];
        }

        $after  = !empty($in['after']) ? $in['after'] : '';
        $before = !empty($in['before']) ? $in['before'] . ' 23:59:59' : '';

        if ($after && $before) {
            $args['date_created'] = $after . '...' . $in['before'];
        } elseif ($after) {
            $args['date_created'] = '>=' . $after;
        } elseif ($before) {
            $args['date_created'] = '<=' . $in['before'];
        }

        $result = wc_get_orders($args);

        return ['items' => array_map([self::class, 'orderSummary'], $result->orders), 'total' => (int) $result->total, 'total_pages' => (int) $result->max_num_pages, 'currency' => get_woocommerce_currency()];
    }

    public static function getOrder(array $in)
    {
        $order = self::order($in['id'] ?? 0);

        if (is_wp_error($order)) {
            return $order;
        }

        $items = [];

        foreach ($order->get_items() as $item) {
            $items[] = ['name' => $item->get_name(), 'product_id' => $item->get_product_id(), 'variation_id' => $item->get_variation_id(), 'quantity' => $item->get_quantity(), 'total' => $item->get_total()];
        }

        $notes = array_map(static fn ($note) => ['date' => $note->date_created ? $note->date_created->date('Y-m-d H:i') : '', 'note' => wp_strip_all_tags($note->content), 'to_customer' => (bool) $note->customer_note, 'by' => $note->added_by], wc_get_order_notes(['order_id' => $order->get_id(), 'limit' => 20]));

        return self::orderSummary($order) + [
            'items'            => $items,
            'subtotal'         => $order->get_subtotal(),
            'discount_total'   => $order->get_discount_total(),
            'shipping_total'   => $order->get_shipping_total(),
            'tax_total'        => $order->get_total_tax(),
            'refunded_total'   => $order->get_total_refunded(),
            'coupons'          => $order->get_coupon_codes(),
            'payment_method'   => $order->get_payment_method_title(),
            'paid_at'          => $order->get_date_paid() ? $order->get_date_paid()->date('Y-m-d H:i') : null,
            'shipping_method'  => $order->get_shipping_method(),
            'billing'          => array_filter($order->get_address('billing')),
            'shipping'         => array_filter($order->get_address('shipping')),
            'customer_note'    => $order->get_customer_note(),
            'notes'            => $notes,
            'edit_link'        => $order->get_edit_order_url(),
        ];
    }

    public static function listCustomers(array $in): array
    {
        $query = new \WP_User_Query(
            [
                'role__in' => ['customer', 'subscriber'],
                'search'   => empty($in['search']) ? '' : '*' . $in['search'] . '*',
                'number'   => min(50, max(1, (int) ($in['per_page'] ?? 20))),
                'paged'    => max(1, (int) ($in['page'] ?? 1)),
                'orderby'  => 'registered',
                'order'    => 'DESC',
            ]
        );

        return ['items' => array_map(static fn ($user) => self::customer(new \WC_Customer($user->ID)), $query->get_results()), 'total' => (int) $query->get_total()];
    }

    public static function getCustomer(array $in)
    {
        if (!get_userdata((int) ($in['id'] ?? 0))) {
            return new WP_Error('nomimcp_not_found', __('Customer not found.', 'nomimcp'));
        }

        $customer = new \WC_Customer((int) $in['id']);
        $last     = $customer->get_last_order();

        return self::customer($customer) + [
            'billing'    => array_filter($customer->get_billing()),
            'shipping'   => array_filter($customer->get_shipping()),
            'last_order' => $last ? self::orderSummary($last) : null,
        ];
    }

    public static function listCoupons(array $in): array
    {
        $query = new \WP_Query(
            [
                'post_type'      => 'shop_coupon',
                'post_status'    => ['publish', 'draft', 'pending', 'private'],
                's'              => (string) ($in['search'] ?? ''),
                'posts_per_page' => min(50, max(1, (int) ($in['per_page'] ?? 20))),
                'paged'          => max(1, (int) ($in['page'] ?? 1)),
            ]
        );

        return ['items' => array_map(static fn ($post) => self::coupon(new \WC_Coupon($post->ID)), $query->posts), 'total' => (int) $query->found_posts];
    }

    public static function salesReport(array $in): array
    {
        $after  = !empty($in['after']) ? (string) $in['after'] : gmdate('Y-m-d', time() - 30 * DAY_IN_SECONDS);
        $before = !empty($in['before']) ? (string) $in['before'] : current_time('Y-m-d');

        $orders = wc_get_orders(
            [
                'limit'        => 2000,
                'type'         => 'shop_order',
                'status'       => ['processing', 'completed', 'on-hold'],
                'date_created' => $after . '...' . $before,
            ]
        );

        $gross    = 0.0;
        $refunds  = 0.0;
        $tax      = 0.0;
        $shipping = 0.0;
        $itemsQty = 0;
        $products = [];
        $byDay    = [];

        foreach ($orders as $order) {
            $gross    += (float) $order->get_total();
            $refunds  += (float) $order->get_total_refunded();
            $tax      += (float) $order->get_total_tax();
            $shipping += (float) $order->get_shipping_total();
            $day       = $order->get_date_created() ? $order->get_date_created()->date('Y-m-d') : '';
            $byDay[$day] = ($byDay[$day] ?? 0) + (float) $order->get_total();

            foreach ($order->get_items() as $item) {
                $itemsQty += $item->get_quantity();
                $pid       = $item->get_product_id();
                $products[$pid] ??= ['product_id' => $pid, 'name' => $item->get_name(), 'quantity' => 0, 'revenue' => 0.0];
                $products[$pid]['quantity'] += $item->get_quantity();
                $products[$pid]['revenue']  += (float) $item->get_total();
            }
        }

        usort($products, static fn ($a, $b) => $b['revenue'] <=> $a['revenue']);
        ksort($byDay);
        $count = \count($orders);

        return [
            'period'         => ['after' => $after, 'before' => $before],
            'currency'       => get_woocommerce_currency(),
            'orders'         => $count,
            'gross_revenue'  => round($gross, 2),
            'refunds'        => round($refunds, 2),
            'net_revenue'    => round($gross - $refunds - $tax - $shipping, 2),
            'tax'            => round($tax, 2),
            'shipping'       => round($shipping, 2),
            'average_order'  => $count ? round($gross / $count, 2) : 0,
            'items_sold'     => $itemsQty,
            'top_products'   => array_map(static fn ($p) => ['revenue' => round($p['revenue'], 2)] + $p, \array_slice($products, 0, 10)),
            'revenue_by_day' => array_map(static fn ($v) => round($v, 2), $byDay),
            'note'           => $count >= 2000 ? 'More than 2000 orders in this period; only the newest 2000 are counted. Use a shorter period.' : 'Counts orders that are processing, completed or on hold.',
        ];
    }

    public static function stockReport(): array
    {
        $out = wc_get_products(['limit' => 100, 'stock_status' => 'outofstock', 'status' => 'publish']);
        $low = [];

        foreach (wc_get_products(['limit' => 300, 'status' => 'publish', 'manage_stock' => true, 'stock_status' => 'instock']) as $product) {
            $threshold = $product->get_low_stock_amount();
            $threshold = $threshold === '' || $threshold === null ? (int) get_option('woocommerce_notify_low_stock_amount', 2) : (int) $threshold;

            if ($product->get_stock_quantity() !== null && $product->get_stock_quantity() <= $threshold) {
                $low[] = ProductTools::summary($product);
            }
        }

        return ['out_of_stock' => array_map([ProductTools::class, 'summary'], $out), 'low_stock' => $low];
    }

    public static function settings(): array
    {
        $zones = [];

        foreach (\WC_Shipping_Zones::get_zones() as $zone) {
            $zones[] = [
                'name'    => $zone['zone_name'],
                'regions' => $zone['formatted_zone_location'],
                'methods' => array_values(array_map(static fn ($method) => ['title' => $method->get_title(), 'type' => $method->id, 'enabled' => $method->is_enabled()], $zone['shipping_methods'])),
            ];
        }

        $gateways = [];

        foreach (WC()->payment_gateways()->payment_gateways() as $gateway) {
            $gateways[] = ['id' => $gateway->id, 'title' => $gateway->get_title() ?: $gateway->get_method_title(), 'enabled' => $gateway->enabled === 'yes'];
        }

        $hpos = class_exists('\Automattic\WooCommerce\Utilities\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

        return [
            'version'          => WC()->version,
            'hpos'             => $hpos,
            'currency'         => get_woocommerce_currency(),
            'currency_symbol'  => html_entity_decode(get_woocommerce_currency_symbol()),
            'price_format'     => ['decimals' => wc_get_price_decimals(), 'decimal_separator' => wc_get_price_decimal_separator(), 'thousand_separator' => wc_get_price_thousand_separator(), 'currency_position' => get_option('woocommerce_currency_pos')],
            'base_location'    => wc_get_base_location(),
            'store_address'    => array_filter(['address' => WC()->countries->get_base_address(), 'address_2' => WC()->countries->get_base_address_2(), 'city' => WC()->countries->get_base_city(), 'postcode' => WC()->countries->get_base_postcode(), 'state' => WC()->countries->get_base_state(), 'country' => WC()->countries->get_base_country()]),
            'block_checkout'   => self::usesBlock('checkout'),
            'block_cart'       => self::usesBlock('cart'),
            'extensions'       => self::extensions(),
            'selling_to'       => get_option('woocommerce_allowed_countries'),
            'weight_unit'      => get_option('woocommerce_weight_unit'),
            'dimension_unit'   => get_option('woocommerce_dimension_unit'),
            'taxes_enabled'    => wc_tax_enabled(),
            'prices_include_tax' => wc_prices_include_tax(),
            'coupons_enabled'  => wc_coupons_enabled(),
            'manage_stock'     => get_option('woocommerce_manage_stock') === 'yes',
            'guest_checkout'   => get_option('woocommerce_enable_guest_checkout') === 'yes',
            'shipping_zones'   => $zones,
            'payment_methods'  => $gateways,
            'pages'            => ['shop' => wc_get_page_permalink('shop'), 'cart' => wc_get_page_permalink('cart'), 'checkout' => wc_get_page_permalink('checkout'), 'my_account' => wc_get_page_permalink('myaccount')],
            'products'         => [
                'types'              => wc_get_product_types(),
                'statuses'           => get_post_statuses(),
                'stock_statuses'     => wc_get_product_stock_status_options(),
                'catalog_visibility' => wc_get_product_visibility_options(),
                'counts'             => array_map('intval', array_intersect_key((array) wp_count_posts('product'), array_flip(['publish', 'draft', 'pending', 'private', 'trash']))),
            ],
        ];
    }

    /**
     * Whether the cart or checkout page is built with WooCommerce's block, not the shortcode.
     */
    private static function usesBlock(string $page): bool
    {
        $id = wc_get_page_id($page);

        return $id > 0 && has_block('woocommerce/' . $page, $id);
    }

    /**
     * Well-known WooCommerce extensions that are active, by their plugin folder.
     *
     * @return string[]
     */
    private static function extensions(): array
    {
        $known = [
            'subscriptions'   => 'woocommerce-subscriptions',
            'bookings'        => 'woocommerce-bookings',
            'memberships'     => 'woocommerce-memberships',
            'product_add_ons' => 'woocommerce-product-addons',
            'stripe'          => 'woocommerce-gateway-stripe',
            'woopayments'     => 'woocommerce-payments',
            'paypal_payments' => 'woocommerce-paypal-payments',
            'table_rate_shipping' => 'woocommerce-table-rate-shipping',
        ];
        $active  = array_merge((array) get_option('active_plugins', []), array_keys((array) get_site_option('active_sitewide_plugins', [])));
        $folders = array_map(static fn ($plugin) => strtok((string) $plugin, '/'), $active);
        $found   = array_keys(array_filter($known, static fn ($folder) => \in_array($folder, $folders, true)));

        // Brands is part of WooCommerce itself since 9.6.
        if (taxonomy_exists('product_brand')) {
            $found[] = 'brands';
        }

        return $found;
    }

    public static function orderSummary(\WC_Order $order): array
    {
        return [
            'id'       => $order->get_id(),
            'number'   => $order->get_order_number(),
            'status'   => $order->get_status(),
            'date'     => $order->get_date_created() ? $order->get_date_created()->date('Y-m-d H:i') : '',
            'total'    => $order->get_total(),
            'currency' => $order->get_currency(),
            'customer' => trim($order->get_formatted_billing_full_name()) ?: $order->get_billing_email(),
            'customer_id' => $order->get_customer_id(),
            'items'    => $order->get_item_count(),
        ];
    }

    private static function customer(\WC_Customer $customer): array
    {
        return [
            'id'          => $customer->get_id(),
            'name'        => trim($customer->get_first_name() . ' ' . $customer->get_last_name()) ?: $customer->get_display_name(),
            'email'       => $customer->get_email(),
            'registered'  => $customer->get_date_created() ? $customer->get_date_created()->date('Y-m-d') : '',
            'orders'      => $customer->get_order_count(),
            'total_spent' => $customer->get_total_spent(),
            'country'     => $customer->get_billing_country(),
        ];
    }

    public static function coupon(\WC_Coupon $coupon): array
    {
        return [
            'id'            => $coupon->get_id(),
            'code'          => $coupon->get_code(),
            'discount_type' => $coupon->get_discount_type(),
            'amount'        => $coupon->get_amount(),
            'description'   => $coupon->get_description(),
            'expires'       => $coupon->get_date_expires() ? $coupon->get_date_expires()->date('Y-m-d') : null,
            'usage_count'   => $coupon->get_usage_count(),
            'usage_limit'   => $coupon->get_usage_limit(),
            'free_shipping' => $coupon->get_free_shipping(),
            'status'        => get_post_status($coupon->get_id()),
        ];
    }

    /**
     * @return \WC_Order|WP_Error
     */
    public static function order($id)
    {
        $order = wc_get_order((int) $id);

        if (!$order || !$order instanceof \WC_Order || $order->get_type() !== 'shop_order') {
            return new WP_Error('nomimcp_not_found', __('Order not found.', 'nomimcp'));
        }

        return $order;
    }
}
