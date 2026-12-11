<?php
/** One-time release of the payment terms page and the December 2026 individual cremation prices. */

if (! defined('WP_CLI') || ! WP_CLI) {
    exit;
}

$previous_rows_option = 'vr_individual_cremation_prices_20261211_previous_rows';
if (get_option($previous_rows_option, false) !== false) {
    WP_CLI::success('Payment terms and December 2026 prices already published.');
    return;
}

$prices = array(
    'Попугай, крыса' => '5 500 руб.',
    'до 5 кг' => '10 000 руб.',
    'до 10 кг' => '10 500 руб.',
    'до 20 кг' => '11 000 руб.',
    'до 30 кг' => '13 000 руб.',
    'до 40 кг' => '15 000 руб.',
    'до 50 кг' => '17 000 руб.',
    'от 50 кг' => 'от 18 000 руб.',
);

$group = get_page_by_path('individualnaya-krematsiya', OBJECT, 'vr_price_group');
if (! $group instanceof WP_Post || $group->post_status !== 'publish') {
    WP_CLI::error('Published individual cremation price group is missing.');
}

$previous_rows = get_post_meta($group->ID, '_vr_price_rows', true);
$labels = is_array($previous_rows) ? array_column($previous_rows, 'label') : array();
if (count($labels) !== count($prices) || array_diff_key($prices, array_flip($labels))) {
    WP_CLI::error('Unexpected individual cremation price rows.');
}

$rows = $previous_rows;
foreach ($rows as &$row) {
    $row['value'] = $prices[$row['label']];
}
unset($row);

$slug = 'oplata-i-vozvrat';
$title = 'Условия оплаты и возврата денежных средств';
$template = 'page-legal.php';
$menu_id = (int) (get_nav_menu_locations()['footer_legal'] ?? 0);
$terms_file = isset($args[0]) ? rtrim($args[0], '/\\') . '/payment-terms.html' : '';
if (
    get_page_by_path($slug)
    || ! locate_template($template)
    || ! $menu_id
    || ! wp_get_nav_menu_object($menu_id)
    || ! is_readable($terms_file)
) {
    WP_CLI::error('Payment page slug is occupied, or the legal template, footer menu or page content is missing.');
}

$links = array();
foreach (array('{{prices_url}}' => 'tseny', '{{contacts_url}}' => 'kontakty') as $placeholder => $page_slug) {
    $page = get_page_by_path($page_slug);
    if (! $page instanceof WP_Post || $page->post_status !== 'publish') {
        WP_CLI::error('Missing published page: ' . $page_slug);
    }
    $links[$placeholder] = esc_url(get_permalink($page));
}

$html = file_get_contents($terms_file);
if ($html === false || trim($html) === '') {
    WP_CLI::error('The payment terms page content is empty or unreadable.');
}
$content = wp_kses_post(strtr($html, $links));

global $wpdb;
if ($wpdb->query('START TRANSACTION') === false) {
    WP_CLI::error('Could not start payment terms publication.');
}

try {
    $page_id = wp_insert_post(
        array(
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_name' => $slug,
            'post_title' => $title,
            'post_content' => wp_slash($content),
            'post_excerpt' => 'Способы оплаты услуг, условия отмены заказа, порядок и сроки возврата денежных средств.',
            'page_template' => $template,
            'comment_status' => 'closed',
            'ping_status' => 'closed',
        ),
        true
    );
    if (is_wp_error($page_id)) {
        throw new RuntimeException($page_id->get_error_message());
    }
    if (get_post_field('post_name', $page_id) !== $slug || get_page_template_slug($page_id) !== $template) {
        throw new RuntimeException('Could not verify the payment terms page.');
    }

    $item_id = wp_update_nav_menu_item(
        $menu_id,
        0,
        array(
            'menu-item-title' => 'Оплата и возврат',
            'menu-item-object' => 'page',
            'menu-item-object-id' => $page_id,
            'menu-item-type' => 'post_type',
            'menu-item-status' => 'publish',
            'menu-item-classes' => 'vr-footer-only',
        )
    );
    if (is_wp_error($item_id) || ! $item_id) {
        throw new RuntimeException('Could not link the payment terms in the footer menu.');
    }

    update_post_meta($group->ID, '_vr_price_rows', $rows, $previous_rows);
    if (get_post_meta($group->ID, '_vr_price_rows', true) !== $rows) {
        throw new RuntimeException('Could not verify the individual cremation prices.');
    }
    if (! add_option($previous_rows_option, $previous_rows, '', false)) {
        throw new RuntimeException('Could not retain the previous individual cremation prices.');
    }
    if ($wpdb->query('COMMIT') === false) {
        throw new RuntimeException('Could not commit the payment terms and price changes.');
    }
} catch (Throwable $error) {
    $wpdb->query('ROLLBACK');
    WP_CLI::error($error->getMessage());
}

WP_CLI::success('Published ' . get_permalink($page_id) . ' and updated individual cremation prices. Previous prices retained.');
