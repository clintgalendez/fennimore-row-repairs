<?php
/**
 * Plugin Name:       Fennimore Repairs
 * Description:       Repair tickets for staff, and a public status lookup (ticket code + last four phone digits) for customers.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Fennimore Row Repairs (fictional)
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fennimore-repairs
 *
 * @package FennimoreRepairs
 */

namespace FennimoreRepairs;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.0.0';

require_once __DIR__ . '/includes/class-status.php';
require_once __DIR__ . '/includes/class-ticket.php';
require_once __DIR__ . '/includes/class-lookup.php';
require_once __DIR__ . '/includes/class-admin.php';

Ticket::init();
Lookup::init();
Admin::init();

add_action(
	'init',
	static function () {
		register_block_type( __DIR__ . '/blocks/repair-lookup' );
	}
);
