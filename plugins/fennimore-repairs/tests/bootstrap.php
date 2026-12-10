<?php
/**
 * PHPUnit bootstrap: loads the WordPress test suite, then this plugin.
 *
 * @package FennimoreRepairs
 */

$fennimore_tests_dir = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : '/wordpress-phpunit';

if ( ! file_exists( $fennimore_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test suite not found in {$fennimore_tests_dir}. Run the tests through wp-env: npm run test:php\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 1 );
}

require_once dirname( __DIR__, 3 ) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
require_once $fennimore_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/fennimore-repairs.php';
	}
);

require $fennimore_tests_dir . '/includes/bootstrap.php';
