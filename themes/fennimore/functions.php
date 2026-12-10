<?php
/**
 * Fennimore theme setup. Everything visual lives in theme.json and style.css.
 *
 * @package Fennimore
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'after_setup_theme',
	static function () {
		remove_theme_support( 'core-block-patterns' );
		add_editor_style( 'style.css' );
	}
);

add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_enqueue_style( 'fennimore', get_stylesheet_uri(), array(), wp_get_theme()->get( 'Version' ) );
	}
);

add_action(
	'init',
	static function () {
		register_block_pattern_category( 'fennimore', array( 'label' => __( 'Fennimore pages', 'fennimore' ) ) );
	}
);

// Favicon from the theme, unless an admin has set a Site Icon.
add_action(
	'wp_head',
	static function () {
		if ( ! has_site_icon() ) {
			printf( '<link rel="icon" href="%s" type="image/svg+xml">' . "\n", esc_url( get_theme_file_uri( 'assets/favicon.svg' ) ) );
		}
	}
);

// Search and link previews get the shop's tagline (or a page's excerpt) as the description.
add_action(
	'wp_head',
	static function () {
		$description = is_singular() && has_excerpt() ? get_the_excerpt() : get_bloginfo( 'description' );
		if ( '' !== $description ) {
			printf( '<meta name="description" content="%s">' . "\n", esc_attr( wp_strip_all_tags( $description ) ) );
		}
	}
);
