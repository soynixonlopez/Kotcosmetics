<?php
/**
 * KOT Cosmetics — Tarjetas del shortcode [products]: descripción, solo en stock, acciones
 *
 * Qué hace:
 * - Solo cuando WooCommerce renderiza un loop del shortcode [products] (y variantes).
 * - Si el shortcode incluye class="kot-only-instock", la consulta solo devuelve productos en stock.
 * - Imprime descripción corta recortada (~2 líneas).
 * - Envuelve «Añadir al carrito» + enlace «Ver detalles» en .kot-products-card-actions.
 * - Ocultar categorías / leyendas debajo del precio: CSS (.kot-products-section).
 *
 * Instalación:
 * 1. Plugins → Añadir nuevo → «Code Snippets» (o pegar en functions.php del tema hijo).
 * 2. Copiar TODO este archivo como snippet PHP y activarlo.
 *
 * Requisitos: WooCommerce activo.
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Tipos de shortcode que usan el mismo loop de productos.
 */
function kot_wc_product_shortcode_loop_types(): array {
	return array(
		'products',
		'featured_products',
		'sale_products',
		'recent_products',
		'best_selling_products',
		'top_rated_products',
	);
}

function kot_wc_products_shortcode_flag_on($atts = array()) {
	$GLOBALS['kot_wc_inside_products_shortcode_loop'] = true;
	/*
	 * Evita dos botones si WooCommerce sigue enganchado aquí; kot_wc_products_loop_render_add_to_cart pinta el carrito dentro de .kot-products-card-actions.
	 */
	remove_action('woocommerce_after_shop_loop_item', 'woocommerce_template_loop_add_to_cart', 10);
}

function kot_wc_products_shortcode_flag_off($atts = array()) {
	unset($GLOBALS['kot_wc_inside_products_shortcode_loop']);
	remove_action('woocommerce_after_shop_loop_item', 'woocommerce_template_loop_add_to_cart', 10);
	add_action('woocommerce_after_shop_loop_item', 'woocommerce_template_loop_add_to_cart', 10);
}

foreach (kot_wc_product_shortcode_loop_types() as $kot_sc_type) {
	add_action("woocommerce_shortcode_before_{$kot_sc_type}_loop", 'kot_wc_products_shortcode_flag_on', 1);
	add_action("woocommerce_shortcode_after_{$kot_sc_type}_loop", 'kot_wc_products_shortcode_flag_off', 999);
}

/**
 * Solo productos con stock cuando el shortcode trae class="kot-only-instock".
 *
 * @param array $query_args Argumentos WP_Query.
 * @param array $atts       Atributos del shortcode.
 * @param string $type      Nombre del shortcode (p. ej. products).
 * @return array
 */
function kot_wc_products_shortcode_query_instock_only($query_args, $atts, $type) {
	if (empty($atts['class']) || strpos((string) $atts['class'], 'kot-only-instock') === false) {
		return $query_args;
	}

	$meta_query = isset($query_args['meta_query']) && is_array($query_args['meta_query'])
		? $query_args['meta_query']
		: array();

	$meta_query[] = array(
		'key'     => '_stock_status',
		'value'   => 'instock',
		'compare' => '=',
	);

	$query_args['meta_query'] = $meta_query;

	return $query_args;
}

add_filter('woocommerce_shortcode_products_query', 'kot_wc_products_shortcode_query_instock_only', 20, 3);

/**
 * Si el shortcode pide «featured» y no hay destacados, muestra los más populares en stock.
 *
 * @param array  $query_args Argumentos WP_Query.
 * @param array  $atts       Atributos del shortcode.
 * @param string $type       Nombre del shortcode.
 * @return array
 */
function kot_wc_products_shortcode_query_featured_fallback($query_args, $atts, $type) {
	if (empty($atts['visibility']) || 'featured' !== (string) $atts['visibility']) {
		return $query_args;
	}

	$featured = wc_get_products(
		array(
			'limit'        => 1,
			'status'       => 'publish',
			'featured'     => true,
			'stock_status' => 'instock',
			'return'       => 'ids',
		)
	);

	if (!empty($featured)) {
		return $query_args;
	}

	if (!empty($query_args['tax_query']) && is_array($query_args['tax_query'])) {
		$query_args['tax_query'] = array_values(
			array_filter(
				$query_args['tax_query'],
				static function ($clause) {
					if (!is_array($clause)) {
						return true;
					}
					if (($clause['taxonomy'] ?? '') !== 'product_visibility') {
						return true;
					}
					$terms = (array) ($clause['terms'] ?? array());
					return !in_array('featured', $terms, true);
				}
			)
		);
	}

	if (empty($query_args['orderby'])) {
		$query_args['orderby'] = 'popularity';
		$query_args['order']   = 'DESC';
	}

	return $query_args;
}

add_filter('woocommerce_shortcode_products_query', 'kot_wc_products_shortcode_query_featured_fallback', 25, 3);

/**
 * Ejecuta shortcodes WooCommerce dentro del bloque HTML personalizado (Gutenberg).
 *
 * @param string $block_content HTML del bloque.
 * @param array  $block         Datos del bloque.
 * @return string
 */
function kot_wc_render_shortcodes_in_custom_html($block_content, $block) {
	if (($block['blockName'] ?? '') !== 'core/html') {
		return $block_content;
	}

	if (
		false === strpos($block_content, 'kot-products-section')
		&& false === strpos($block_content, '[products')
		&& false === strpos($block_content, '[featured_products')
	) {
		return $block_content;
	}

	return do_shortcode($block_content);
}

add_filter('render_block', 'kot_wc_render_shortcodes_in_custom_html', 9, 2);

/**
 * Abre el contenedor de botones antes del «Añadir al carrito» de WooCommerce (prioridad típica 10).
 */
function kot_wc_products_loop_actions_open() {
	if (empty($GLOBALS['kot_wc_inside_products_shortcode_loop'])) {
		return;
	}

	echo '<div class="kot-products-card-actions">';
}

/**
 * Botón «Añadir al carrito» (o «Seleccionar opciones» en variables): el tema suele no pintarlo en este hook.
 */
function kot_wc_products_loop_render_add_to_cart() {
	if (empty($GLOBALS['kot_wc_inside_products_shortcode_loop'])) {
		return;
	}

	woocommerce_template_loop_add_to_cart();
}

/**
 * Enlace a la ficha del producto junto al botón de carrito.
 */
function kot_wc_products_loop_details_link() {
	if (empty($GLOBALS['kot_wc_inside_products_shortcode_loop'])) {
		return;
	}

	global $product;

	if (!$product instanceof WC_Product) {
		return;
	}

	$url = $product->get_permalink();

	printf(
		'<a href="%1$s" class="button kot-products-details-link">%2$s</a>',
		esc_url($url),
		esc_html__('Ver detalles', 'kot')
	);
}

/**
 * Cierra el contenedor de botones al final del hook (prioridad alta),
 * de modo que cualquier salida extra del tema quede dentro y pueda ocultarse con CSS.
 */
function kot_wc_products_loop_actions_close() {
	if (empty($GLOBALS['kot_wc_inside_products_shortcode_loop'])) {
		return;
	}

	echo '</div>';
}

add_action('woocommerce_after_shop_loop_item', 'kot_wc_products_loop_actions_open', 2);
add_action('woocommerce_after_shop_loop_item', 'kot_wc_products_loop_render_add_to_cart', 10);
add_action('woocommerce_after_shop_loop_item', 'kot_wc_products_loop_details_link', 15);
add_action('woocommerce_after_shop_loop_item', 'kot_wc_products_loop_actions_close', 999);

/**
 * Imprime descripción recortada (~2 líneas) bajo el título en el grid del shortcode.
 */
function kot_wc_products_loop_print_short_description() {
	if (empty($GLOBALS['kot_wc_inside_products_shortcode_loop'])) {
		return;
	}

	global $product;

	if (!$product instanceof WC_Product) {
		return;
	}

	$raw = $product->get_short_description();
	if ($raw === '') {
		$raw = $product->get_description();
	}

	if ($raw === '') {
		return;
	}

	$text = wp_strip_all_tags($raw);
	$text = preg_replace('/\s+/u', ' ', $text);
	// ~2 líneas en tarjeta con line-clamp CSS (evita cortes a 3 líneas).
	$text = wp_html_excerpt($text, 92, '…');

	echo '<p class="kot-products-loop-desc">' . esc_html($text) . '</p>';
}

add_action('woocommerce_after_shop_loop_item_title', 'kot_wc_products_loop_print_short_description', 3);
