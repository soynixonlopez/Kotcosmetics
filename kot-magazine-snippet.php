<?php
/**
 * KOT Cosmetics — Shortcode [kot_magazine] para las 3 últimas entradas del blog
 *
 * Uso en magazine.html:
 *   [kot_magazine limit="3"]
 *
 * Instalación: Code Snippets → PHP → activar.
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * @param array|string $atts Atributos del shortcode.
 * @return string
 */
function kot_magazine_shortcode($atts) {
	$atts = shortcode_atts(
		array(
			'limit'      => 3,
			'category'   => '',
			'show_excerpt' => 'true',
		),
		$atts,
		'kot_magazine'
	);

	$args = array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'posts_per_page'      => max(1, (int) $atts['limit']),
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
	);

	if ($atts['category'] !== '') {
		$args['category_name'] = sanitize_title($atts['category']);
	}

	$query = new WP_Query($args);

	if (!$query->have_posts()) {
		wp_reset_postdata();
		return '<p class="kot-magazine-empty">Muy pronto más contenido en KOT Magazine para tu rutina.</p>';
	}

	$show_excerpt = filter_var($atts['show_excerpt'], FILTER_VALIDATE_BOOLEAN);
	$html         = '';

	while ($query->have_posts()) {
		$query->the_post();

		$permalink = get_permalink();
		$title     = get_the_title();
		$date      = get_the_date('j M Y');
		$thumb     = get_the_post_thumbnail(
			get_the_ID(),
			'large',
			array(
				'class'    => 'kot-magazine-card__img',
				'loading'  => 'lazy',
				'decoding' => 'async',
				'alt'      => $title,
			)
		);

		if ($thumb === '') {
			$fallback = 'https://kotcosmetics.com/wp-content/uploads/2026/05/ChatGPT-Image-May-19-2026-01_49_09-AM.png';
			$thumb    = sprintf(
				'<img class="kot-magazine-card__img kot-magazine-card__img--placeholder" src="%s" alt="" width="640" height="420" loading="lazy" decoding="async" />',
				esc_url($fallback)
			);
		}

		$excerpt_html = '';
		if ($show_excerpt) {
			$excerpt = wp_strip_all_tags(get_the_excerpt());
			$excerpt = wp_html_excerpt($excerpt, 110, '…');
			if ($excerpt !== '') {
				$excerpt_html = '<p class="kot-magazine-card__excerpt">' . esc_html($excerpt) . '</p>';
			}
		}

		$html .= sprintf(
			'<article class="kot-magazine-card"><a class="kot-magazine-card__link" href="%1$s"><div class="kot-magazine-card__media">%2$s</div><div class="kot-magazine-card__body"><time class="kot-magazine-card__date" datetime="%3$s">%4$s</time><h3 class="kot-magazine-card__title">%5$s</h3>%6$s<span class="kot-magazine-card__more">Leer más</span></div></a></article>',
			esc_url($permalink),
			$thumb,
			esc_attr(get_the_date('c')),
			esc_html($date),
			esc_html($title),
			$excerpt_html
		);
	}

	wp_reset_postdata();

	return $html;
}

add_shortcode('kot_magazine', 'kot_magazine_shortcode');

/**
 * Ejecuta [kot_magazine] dentro del bloque HTML personalizado.
 *
 * @param string $block_content HTML del bloque.
 * @param array  $block         Datos del bloque.
 * @return string
 */
function kot_magazine_render_shortcode_in_html($block_content, $block) {
	if (($block['blockName'] ?? '') !== 'core/html') {
		return $block_content;
	}

	if (
		false === strpos($block_content, '[kot_magazine')
		&& false === strpos($block_content, '[fluentform')
	) {
		return $block_content;
	}

	return do_shortcode($block_content);
}

add_filter('render_block', 'kot_magazine_render_shortcode_in_html', 9, 2);
