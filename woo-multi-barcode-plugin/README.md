# Woo Multi Barcode Pricing

This experimental WooCommerce plugin demonstrates:

- Front-end scanning placeholder via `[multi_barcode_scanner]` shortcode restricted to roles with POS access.
- POS interface lists scanned products with add/remove buttons and color-coded stock quantity (red for negative, orange for 1-10, green for >10).
- Role-based markup percentages applied to product cost price.
- Product edit screen with cost price and repeatable UPC fields ensuring UPC uniqueness across products.
- Checkout streamlined to a single "Place order" button by removing express gateways.
- Printable order view automatically opens after checkout using an editable template.
- `[mbp_barcode_print]` shortcode for printing product labels showing SKU and all UPC codes via template.

## Notes

This plugin is a simplified example and requires integration with a JavaScript barcode scanning library and proper gateway configuration.
Templates can be customized from **WooCommerce → Multi Barcode Pricing**.
