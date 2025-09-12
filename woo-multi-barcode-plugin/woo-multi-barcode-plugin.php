<?php
/**
 * Plugin Name: Woo Multi Barcode Pricing
 * Description: Allows multiple barcodes per product, applies role-based markups, enforces unique UPCs, and simplifies checkout to a single place order button.
 * Version: 0.4.0
 * Author: ChatGPT
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Enqueue scanner script when shortcode is used
 */
function mbp_enqueue_scanner_script() {
    wp_enqueue_style('mbp-scanner', plugin_dir_url(__FILE__) . 'assets/css/mbp-scanner.css', array(), '0.4.0');
    wp_enqueue_script('mbp-scanner', plugin_dir_url(__FILE__) . 'assets/js/mbp-scanner.js', array(), '0.4.0', true);
    wp_localize_script('mbp-scanner', 'mbp_scanner', array(
        'rest_url' => rest_url('mbp/v1/product/'),
    ));
}

function mbp_user_has_pos_access() {
    if (!is_user_logged_in()) {
        return false;
    }
    $settings = get_option('mbp_role_markups', array());
    $user = wp_get_current_user();
    foreach ($user->roles as $role) {
        if (!empty($settings[$role]['pos'])) {
            return true;
        }
    }
    return false;
}

function mbp_scanner_shortcode() {
    if (!mbp_user_has_pos_access()) {
        return '';
    }
    mbp_enqueue_scanner_script();
    return '<div id="mbp-scanner"></div>';
}
add_shortcode('multi_barcode_scanner', 'mbp_scanner_shortcode');

function mbp_get_default_order_template() {
    return '<div><h1>Order #[order_number]</h1><table><tbody>[items]</tbody></table></div>';
}

function mbp_get_default_barcode_template() {
    return '<div><h1>[product_title]</h1><p>SKU: [sku]</p><div>[barcodes]</div></div>';
}

function mbp_barcode_print_shortcode() {
    if (!mbp_user_has_pos_access()) {
        return '';
    }
    wp_enqueue_script('mbp-barcode-print', plugin_dir_url(__FILE__) . 'assets/js/mbp-barcode-print.js', array(), '0.4.0', true);
    wp_localize_script('mbp-barcode-print', 'mbp_barcode', array(
        'rest_url' => rest_url('mbp/v1/product/'),
        'template' => get_option('mbp_barcode_template', mbp_get_default_barcode_template()),
    ));
    return '<div id="mbp-barcode-print"></div>';
}
add_shortcode('mbp_barcode_print', 'mbp_barcode_print_shortcode');

/**
 * Apply role-based markup using product cost price
 */
function mbp_apply_role_markup($cart) {
    if (is_admin() && !defined('DOING_AJAX')) {
        return;
    }

    if (!is_user_logged_in()) {
        return;
    }

    $settings = get_option('mbp_role_markups', array());
    $user = wp_get_current_user();
    $markup = 0;
    foreach ($user->roles as $role) {
        if (isset($settings[$role]['markup'])) {
            $markup = (float) $settings[$role]['markup'];
            break;
        }
    }

    if (!$markup) {
        return;
    }

    foreach ($cart->get_cart() as $cart_item) {
        $cost = $cart_item['data']->get_meta('_mbp_cost_price', true);
        if ($cost === '') {
            $cost = $cart_item['data']->get_price('edit');
        }
        $new_price = $cost * (1 + ($markup / 100));
        $cart_item['data']->set_price($new_price);
    }
}
add_action('woocommerce_before_calculate_totals', 'mbp_apply_role_markup');

/**
 * Ensure barcodes are unique across products
 */
function mbp_validate_unique_barcodes($product) {
    $barcodes = (array) $product->get_meta('_mbp_upcs');
    if (empty($barcodes)) {
        return;
    }

    foreach ($barcodes as $barcode) {
        $existing = wc_get_products(array(
            'limit' => 1,
            'meta_query' => array(
                array(
                    'key' => '_mbp_upcs',
                    'value' => $barcode,
                    'compare' => 'LIKE',
                ),
            ),
            'exclude' => array($product->get_id()),
            'return' => 'ids',
        ));

        if (!empty($existing)) {
            throw new Exception(sprintf(__('Barcode %s is already used on another product.', 'mbp'), $barcode));
        }
    }
}
add_action('woocommerce_admin_process_product_object', 'mbp_validate_unique_barcodes');

/**
 * Streamline checkout to a single place order button by disabling express payments
 */
function mbp_disable_express_checkout($gateways) {
    if (is_checkout()) {
        foreach ($gateways as $id => $gateway) {
            if (!in_array($id, array('cod', 'bacs', 'cheque'))) {
                unset($gateways[$id]);
            }
        }
    }
    return $gateways;
}
add_filter('woocommerce_available_payment_gateways', 'mbp_disable_express_checkout');

/**
 * Save UPCs and cost price from product edit screen
 */
function mbp_product_barcode_fields($post_id) {
    $upcs = isset($_POST['mbp_upcs']) ? array_filter(array_map('sanitize_text_field', (array) $_POST['mbp_upcs'])) : array();
    update_post_meta($post_id, '_mbp_upcs', $upcs);

    if (isset($_POST['mbp_cost_price'])) {
        update_post_meta($post_id, '_mbp_cost_price', wc_clean($_POST['mbp_cost_price']));
    }
}
add_action('woocommerce_process_product_meta', 'mbp_product_barcode_fields');

/**
 * Add UPC and cost fields to product data tab
 */
function mbp_product_options_general_product_data() {
    global $post;
    echo '<div class="options_group">';
    woocommerce_wp_text_input(array(
        'id' => 'mbp_cost_price',
        'label' => __('Cost Price', 'mbp'),
        'data_type' => 'price',
        'desc_tip' => true,
        'description' => __('Base cost used for markup calculations', 'mbp'),
    ));
    echo '</div>';

    $upcs = (array) get_post_meta($post->ID, '_mbp_upcs', true);
    echo '<div class="options_group"><label>' . __('Product UPCs', 'mbp') . '</label><div id="mbp_upcs_wrapper">';
    if (!empty($upcs)) {
        foreach ($upcs as $upc) {
            echo '<p class="form-field"><input type="text" name="mbp_upcs[]" value="' . esc_attr($upc) . '" /> <a href="#" class="button mbp-remove">' . __('Remove', 'mbp') . '</a></p>';
        }
    } else {
        echo '<p class="form-field"><input type="text" name="mbp_upcs[]" value="" /> <a href="#" class="button mbp-remove">' . __('Remove', 'mbp') . '</a></p>';
    }
    echo '</div><p><a href="#" class="button" id="mbp_add_upc">' . __('Add UPC', 'mbp') . '</a></p></div>';
}
add_action('woocommerce_product_options_general_product_data', 'mbp_product_options_general_product_data');

/**
 * Enqueue admin script for product UPC fields
 */
function mbp_admin_scripts($hook) {
    if ('post.php' !== $hook && 'post-new.php' !== $hook) {
        return;
    }
    $screen = get_current_screen();
    if ($screen->post_type !== 'product') {
        return;
    }
    wp_enqueue_script('mbp-admin', plugin_dir_url(__FILE__) . 'assets/js/mbp-admin.js', array('jquery'), '0.4.0', true);
    wp_localize_script('mbp-admin', 'mbp_admin', array(
        'remove_text' => __('Remove', 'mbp'),
    ));
}
add_action('admin_enqueue_scripts', 'mbp_admin_scripts');

/**
 * Settings page for role markups and POS access
 */
function mbp_settings_menu() {
    add_submenu_page('woocommerce', __('Multi Barcode Pricing', 'mbp'), __('Multi Barcode Pricing', 'mbp'), 'manage_options', 'mbp-settings', 'mbp_settings_page');
}
add_action('admin_menu', 'mbp_settings_menu');

function mbp_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    if (isset($_POST['mbp_role_markups_nonce']) && wp_verify_nonce($_POST['mbp_role_markups_nonce'], 'mbp_save_role_markups')) {
        $roles = wp_roles()->roles;
        $settings = array();
        foreach ($roles as $role_key => $role_info) {
            $markup = isset($_POST['mbp_markup_' . $role_key]) ? floatval($_POST['mbp_markup_' . $role_key]) : 0;
            $pos = isset($_POST['mbp_pos_' . $role_key]) ? 1 : 0;
            if ($markup || $pos) {
                $settings[$role_key] = array('markup' => $markup, 'pos' => $pos);
            }
        }
        update_option('mbp_role_markups', $settings);

        $order_tpl = isset($_POST['mbp_order_template']) ? wp_kses_post($_POST['mbp_order_template']) : '';
        $barcode_tpl = isset($_POST['mbp_barcode_template']) ? wp_kses_post($_POST['mbp_barcode_template']) : '';
        update_option('mbp_order_template', $order_tpl);
        update_option('mbp_barcode_template', $barcode_tpl);

        echo '<div class="updated"><p>' . esc_html__('Settings saved', 'mbp') . '</p></div>';
    }

    $settings = get_option('mbp_role_markups', array());
    echo '<div class="wrap"><h1>' . esc_html__('Multi Barcode Pricing', 'mbp') . '</h1><form method="post">';
    wp_nonce_field('mbp_save_role_markups', 'mbp_role_markups_nonce');
    echo '<h2>' . esc_html__('Role Markups & POS', 'mbp') . '</h2>';
    echo '<table class="form-table"><tr><th>' . esc_html__('Role', 'mbp') . '</th><th>' . esc_html__('Markup %', 'mbp') . '</th><th>' . esc_html__('POS Access', 'mbp') . '</th></tr>';
    foreach (wp_roles()->roles as $role_key => $role) {
        $markup = isset($settings[$role_key]['markup']) ? $settings[$role_key]['markup'] : '';
        $pos = !empty($settings[$role_key]['pos']) ? 'checked' : '';
        echo '<tr><td>' . esc_html($role['name']) . '</td><td><input type="number" step="0.01" name="mbp_markup_' . esc_attr($role_key) . '" value="' . esc_attr($markup) . '" /></td><td><input type="checkbox" name="mbp_pos_' . esc_attr($role_key) . '" ' . $pos . ' /></td></tr>';
    }
    echo '</table>';

    echo '<h2>' . esc_html__('Templates', 'mbp') . '</h2>';
    wp_editor(get_option('mbp_order_template', mbp_get_default_order_template()), 'mbp_order_template', array('textarea_rows' => 10));
    wp_editor(get_option('mbp_barcode_template', mbp_get_default_barcode_template()), 'mbp_barcode_template', array('textarea_rows' => 10));

    echo '<p class="submit"><input type="submit" class="button-primary" value="' . esc_attr__('Save Changes', 'mbp') . '" /></p></form></div>';
}

/**
 * REST endpoint for fetching product by UPC
 */
function mbp_register_rest_routes() {
    register_rest_route('mbp/v1', '/product/(?P<upc>[^/]+)', array(
        'methods' => 'GET',
        'callback' => 'mbp_rest_get_product_by_upc',
        'permission_callback' => 'mbp_user_has_pos_access',
    ));
}
add_action('rest_api_init', 'mbp_register_rest_routes');

function mbp_rest_get_product_by_upc($request) {
    $upc = sanitize_text_field($request['upc']);
    $products = wc_get_products(array(
        'limit' => 1,
        'meta_query' => array(
            array(
                'key' => '_mbp_upcs',
                'value' => $upc,
                'compare' => 'LIKE',
            ),
        ),
    ));
    if (!empty($products)) {
        $product = $products[0];
        return array(
            'id' => $product->get_id(),
            'title' => $product->get_name(),
            'price' => $product->get_price(),
            'stock' => (int) $product->get_stock_quantity(),
            'sku' => $product->get_sku(),
            'upcs' => array_values((array) $product->get_meta('_mbp_upcs', true)),
        );
    }
    return new WP_Error('mbp_not_found', __('Product not found', 'mbp'), array('status' => 404));
}

function mbp_render_order_template($order) {
    $template = get_option('mbp_order_template', mbp_get_default_order_template());
    $items_html = '';
    foreach ($order->get_items() as $item) {
        $product = $item->get_product();
        $items_html .= '<tr><td>' . esc_html($product->get_name()) . '</td><td>' . esc_html($product->get_sku()) . '</td><td>' . esc_html($item->get_quantity()) . '</td></tr>';
    }
    $replacements = array(
        '[order_number]' => $order->get_order_number(),
        '[items]' => $items_html,
    );
    return str_replace(array_keys($replacements), array_values($replacements), $template);
}

function mbp_order_print_popup($order_id) {
    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }
    $html = '<html><body>' . mbp_render_order_template($order) . '</body></html>';
    echo '<script type="text/javascript">(function(){var w=window.open("","print","height=700,width=600");w.document.write(' . json_encode($html) . ');w.document.close();w.focus();w.print();})();</script>';
}
add_action('woocommerce_thankyou', 'mbp_order_print_popup');

?>
