<?php
/**
 * Run on a disposable multisite source with PS Mitgliedschaften active:
 * wp --url=<source> --user=<test-user> eval-file tests/membership-integration.php <post-id> <allow|deny>
 *
 * The specified published wiki must be protected by the test user's real
 * membership rules, and the source must have network member search enabled.
 */
if ( ! defined('WP_CLI') || ! WP_CLI || ! is_multisite() || ! class_exists('MS_Plugin') || ! MS_Plugin::is_enabled()
	|| count($args) !== 2 || ! ctype_digit($args[0]) || ! in_array($args[1], array('allow', 'deny'), true) ) {
	throw new RuntimeException('An isolated multisite, active PS Mitgliedschaften, post ID and expected result are required.');
}

$post = get_post((int) $args[0]);
if ( ! $post || 'psource_wiki' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
	throw new RuntimeException('The test post must be a published, unpassworded wiki.');
}
$wiki = Wiki::get_instance();
$results = $wiki->network->member_results($post->post_title, 1);
if ( is_wp_error($results) ) {
	throw new RuntimeException($results->get_error_message());
}
$found = in_array($post->post_title, wp_list_pluck($results, 'title'), true);
if ( $found !== ('allow' === $args[1]) ) {
	throw new RuntimeException('Member search did not respect the membership protection rule.');
}

if ( $found ) {
	$deny = function($caps, $cap, $user_id, $cap_args) use ($post) {
		if ( 'read_post' === $cap && isset($cap_args[0]) && (int) $cap_args[0] === $post->ID ) {
			return array('do_not_allow');
		}
		return $caps;
	};
	add_filter('map_meta_cap', $deny, 10, 4);
	try {
		$results = $wiki->network->member_results($post->post_title, 1);
		if ( is_wp_error($results) || in_array($post->post_title, wp_list_pluck($results, 'title'), true) ) {
			throw new RuntimeException('Member search bypassed an explicit read_post denial.');
		}
	} finally {
		remove_filter('map_meta_cap', $deny, 10);
	}
	$deny_read = function($allcaps, $caps, $cap_args) use ($post) {
		if ( isset($cap_args[0], $cap_args[2]) && 'read_post' === $cap_args[0] && (int) $cap_args[2] === $post->ID ) {
			$allcaps['read'] = false;
		}
		return $allcaps;
	};
	add_filter('user_has_cap', $deny_read, 10, 3);
	try {
		$results = $wiki->network->member_results($post->post_title, 1);
		if ( is_wp_error($results) || in_array($post->post_title, wp_list_pluck($results, 'title'), true) ) {
			throw new RuntimeException('Member search bypassed an explicit read capability denial.');
		}
	} finally {
		remove_filter('user_has_cap', $deny_read, 10);
	}
	$deny_membership = function($info) {
		$info['has_access'] = false;
		return $info;
	};
	add_filter('ms_model_plugin_get_access_info', $deny_membership);
	try {
		$results = $wiki->network->member_results($post->post_title, 1);
		if ( is_wp_error($results) || in_array($post->post_title, wp_list_pluck($results, 'title'), true) ) {
			throw new RuntimeException('Member search bypassed the membership access filter.');
		}
	} finally {
		remove_filter('ms_model_plugin_get_access_info', $deny_membership);
	}
}

$special_pages = function() { return true; };
add_filter('ms_model_addon_is_enabled_special_pages', $special_pages);
try {
	$results = $wiki->network->member_results($post->post_title, 1);
	if ( ! is_wp_error($results) || 'wiki_member_search_membership_unsupported' !== $results->get_error_code() ) {
		throw new RuntimeException('Special-page protection was not rejected safely.');
	}
} finally {
	remove_filter('ms_model_addon_is_enabled_special_pages', $special_pages);
}
echo "PS Mitgliedschaften search checks passed.\n";
