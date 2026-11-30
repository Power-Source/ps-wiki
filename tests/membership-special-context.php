<?php
/**
 * Run on a disposable site with PS Mitgliedschaften and special pages enabled:
 * wp --url=<source> --user=<administrator> eval-file tests/membership-special-context.php
 */
if ( ! defined('WP_CLI') || ! WP_CLI || ! class_exists('MS_Plugin') || ! MS_Plugin::is_enabled()
	|| ! MS_Model_Addon::is_enabled(MS_Model_Addon::ADDON_SPECIAL_PAGES)
	|| ! method_exists('MS_Rule_Special_Model', 'has_access_for_singular_post') ) {
	throw new RuntimeException('An isolated site with the supported special-pages add-on is required.');
}

$front = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Special context front'), true);
if ( is_wp_error($front) ) {
	throw new RuntimeException('Could not create the special-page test posts.');
}
$other = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Special context other'), true);
if ( is_wp_error($other) ) {
	wp_delete_post($front, true);
	throw new RuntimeException('Could not create the special-page test posts.');
}
$rule = MS_Model_Membership::get_base()->get_rule(MS_Rule_Special::RULE_ID);
$original_rules = $rule->rule_value;
$original_cache = $rule->_has_rule;
$original_query = $GLOBALS['wp_query'];
$show_front = function() { return 'page'; };
$front_id = function() use ($front) { return $front; };
add_filter('pre_option_show_on_front', $show_front);
add_filter('pre_option_page_on_front', $front_id);
try {
	$rule->rule_value = array('front' => true);
	$rule->_has_rule = false;
	if ( false !== $rule->has_access_for_singular_post($front)
		|| null !== $rule->has_access_for_singular_post($other) ) {
		throw new RuntimeException('Target-specific front-page protection used the request context or a cached result.');
	}
	$rule->_has_rule = true;
	if ( null !== $rule->has_access_for_singular_post($other)
		|| false !== $rule->has_access_for_singular_post($front) ) {
		throw new RuntimeException('Special-page decisions leaked between target posts.');
	}
	if ( $GLOBALS['wp_query'] !== $original_query ) {
		throw new RuntimeException('The special-page check changed the global request query.');
	}
} finally {
	$rule->rule_value = $original_rules;
	$rule->_has_rule = $original_cache;
	remove_filter('pre_option_show_on_front', $show_front);
	remove_filter('pre_option_page_on_front', $front_id);
	wp_delete_post($front, true);
	wp_delete_post($other, true);
}
echo "Special-page target-context checks passed.\n";
