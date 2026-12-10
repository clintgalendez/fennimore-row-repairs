#!/usr/bin/env bash
# Local only: builds the same pages and demo tickets in wp-env that the live
# site gets through its admin API, so the design can be reviewed offline.
# Prints "CODE last4 status" for each ticket.
set -euo pipefail
WP="npx wp-env run cli wp"

$WP rewrite structure '/%postname%/' --hard >/dev/null
$WP option update blogname 'Fennimore Row Repairs' >/dev/null
$WP option update blogdescription 'Phones, laptops, consoles and small electronics, repaired on Fennimore Row since 2011.' >/dev/null

page() { # slug title pattern
	local id
	id=$($WP post list --post_type=page --name="$1" --field=ID --format=ids 2>/dev/null | tr -d '\r')
	if [[ -z "$id" ]]; then
		id=$($WP post create --porcelain --post_type=page --post_status=publish --post_name="$1" --post_title="$2" \
			--post_content="<!-- wp:pattern {\"slug\":\"$3\"} /-->" | tr -d '\r' | tail -1)
	fi
	echo "$id"
}
HOME_ID=$(page home Home fennimore/home)
page services Services fennimore/services >/dev/null
page track-my-repair 'Track my repair' fennimore/track >/dev/null
page contact Contact fennimore/contact >/dev/null
$WP option update show_on_front page >/dev/null
$WP option update page_on_front "$HOME_ID" >/dev/null
$WP post delete $($WP post list --post_type=page --name=sample-page --field=ID) --force >/dev/null 2>&1 || true
# The header's navigation block uses the newest wp_navigation post: Services, Track, Contact.
OLD_NAV=$($WP post list --post_type=wp_navigation --field=ID)
[[ -n "$OLD_NAV" ]] && $WP post delete $OLD_NAV --force >/dev/null
NAV=''
for slug in services track-my-repair contact; do
	id=$($WP post list --post_type=page --name=$slug --field=ID)
	title=$($WP post get "$id" --field=title)
	NAV+="<!-- wp:navigation-link {\"label\":\"$title\",\"type\":\"page\",\"id\":$id,\"url\":\"/$slug/\",\"kind\":\"post-type\"} /-->"
done
$WP post create --post_type=wp_navigation --post_status=publish --post_title='Main' --post_content="$NAV" >/dev/null

$WP eval-file - <<'PHP'
<?php
use FennimoreRepairs\Ticket;
wp_set_current_user( 1 );
foreach ( get_posts( array( 'post_type' => Ticket::POST_TYPE, 'numberposts' => -1, 'post_status' => 'any' ) ) as $p ) {
	wp_delete_post( $p->ID, true );
}
$day = DAY_IN_SECONDS;
$t0  = time() - 9 * $day;
$demo = array(
	array( 'iPhone 13: cracked screen', '4821', array( array( 'received', 0, '' ) ) ),
	array( 'Dell XPS 13: will not charge', '0912', array( array( 'received', 5, '' ), array( 'diagnosing', 6, 'Charge port tested fine; checking the board.' ) ) ),
	array( 'Nintendo Switch: left Joy-Con drift', '3377', array( array( 'received', 4, '' ), array( 'diagnosing', 4.2, '' ), array( 'waiting_parts', 5, 'Stick module ordered, due Thursday.' ) ) ),
	array( 'Samsung Galaxy S21: battery swelling', '6604', array( array( 'received', 2, 'Battery removed same day for safety.' ), array( 'diagnosing', 2.1, '' ), array( 'waiting_parts', 3, 'Genuine battery on back-order. We will call by Friday with options.' ) ) ),
	array( 'MacBook Air 2020: keyboard after spill', '7150', array( array( 'received', 3, '' ), array( 'diagnosing', 3.3, 'Liquid reached the top case only. Quote £180 agreed by phone.' ), array( 'waiting_parts', 4, '' ), array( 'ready', 8, 'Keyboard replaced, tested every key.' ) ) ),
	array( 'Kindle Paperwhite: frozen screen', '2289', array( array( 'received', 7, '' ), array( 'diagnosing', 7.5, '' ), array( 'ready', 8.5, 'Firmware reflashed. No charge.' ) ) ),
	array( 'PS5 controller: R2 trigger', '5530', array( array( 'received', 1, '' ), array( 'diagnosing', 1.2, '' ), array( 'ready', 2, '' ), array( 'collected', 3, '' ) ) ),
	array( 'Pixel 7: charging port', '8046', array( array( 'received', 0.5, '' ), array( 'diagnosing', 1, 'Lint in the port. Cleaned; charging normally.' ), array( 'ready', 1.1, '' ), array( 'collected', 2, '' ) ) ),
	array( 'Lenovo ThinkPad T480: hinge', '1918', array( array( 'received', 8.8, '' ) ) ),
);
foreach ( $demo as $d ) {
	$id = wp_insert_post( array( 'post_type' => Ticket::POST_TYPE, 'post_status' => 'publish', 'post_title' => $d[0] ) );
	Ticket::apply( $id, array( 'last4' => $d[1], 'customer' => 'Demo customer (fictional)' ) );
	foreach ( $d[2] as $step ) {
		$r = Ticket::apply( $id, array( 'status' => $step[0], 'time' => (int) ( $t0 + $step[1] * $day ), 'note' => $step[2] ) );
		if ( is_wp_error( $r ) ) {
			WP_CLI::error( $d[0] . ': ' . $r->get_error_message() );
		}
	}
	$last = end( $d[2] );
	echo Ticket::code( $id ) . ' ' . $d[1] . ' ' . $last[0] . "\n";
}
PHP
$WP transient delete --all >/dev/null
