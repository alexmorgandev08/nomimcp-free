---
name: woocommerce-store
title: Read a WooCommerce store
description: Use when asked about products, stock, orders, customers, coupons or sales in a WooCommerce store.
---
# Read a WooCommerce store

These tools read the store. None of them changes a product, an order or a coupon. When the user wants a change, say what to change and where: the user makes it in WooCommerce.

Start with `wc_get_store_settings`: it gives the WooCommerce version, whether checkout and cart use the block pages, which well-known extensions are active (subscriptions, bookings, brands, memberships, add-ons, payment plugins), the currency and how prices are written, the store address, units, tax setup and whether stock is managed. Prices are plain numbers in the store currency, as strings: `"19.99"`.

## Products

- Find products with `wc_list_products`: filter by `search`, `status`, `type`, `category` or `tag` slug, `sku`, `stock_status`, `on_sale` (true or false), `featured`, `include`/`exclude` IDs, `modified_after`/`modified_before`; sort with `orderby` (date, modified, title, menu_order, price, popularity, rating, sku) and `order`.
- `wc_get_product` reads one by `id` or `slug`, with image addresses and alt text, brands (when the store has them), custom fields (`meta_data`) and, for a variable product, its variations and the preselected options (`default_attributes`).
- For a product with many variations, page through them with `wc_list_variations`; `wc_get_variation` reads one in full (sale dates, weight, dimensions, shipping class, image).

## Categories, tags, shipping classes and attributes

- `wc_list_product_terms` lists product categories (`product_cat`), tags (`product_tag`), shipping classes (`product_shipping_class`) or the options of a global attribute (`pa_color`). It pages with `per_page` and `page`, and filters by `search`, `parent` (categories) and `hide_empty`; `orderby` takes menu_order, name, slug, count or id.
- `wc_list_attributes` lists the store-wide attributes, such as Color or Size.

## Orders and customers

- Read with `wc_list_orders` and `wc_get_order`, `wc_list_customers` and `wc_get_customer`.
- Customer details are personal data: use them for the task, do not copy them elsewhere, and do not show more of them than the task needs.
- No tool changes an order, charges money or refunds it.

## Coupons

`wc_list_coupons` lists coupon codes with their discount, limits, use count and expiry.

## Reports

`wc_sales_report` for a period (`after` and `before`, YYYY-MM-DD), `wc_stock_report` for products that are out of stock or low. Give figures with the currency and the period they cover.
