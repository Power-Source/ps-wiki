<?php
/**
 * Run with: wp eval-file wp-content/plugins/ps-wiki/tests/integration.php
 * Use a disposable ClassicPress or WordPress test site.
 */
if ( ! defined('WP_CLI') || ! WP_CLI ) {
	exit('Run this test through WP-CLI.');
}

global $wiki, $wpdb, $post, $blog_id, $wp_query, $current_user;
$wiki = Wiki::get_instance();

function ps_wiki_test_assert($condition, $message) {
	if ( ! $condition ) {
		throw new RuntimeException($message);
	}
}

function ps_wiki_test_die($message) {
	throw new RuntimeException((string) $message);
}

$die_handler = function() { return 'ps_wiki_test_die'; };
$admins = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'));
ps_wiki_test_assert(! empty($admins), 'A site administrator is required.');
wp_set_current_user($admins[0]);
$original_post = $post;
$original_query = $wp_query;
$original_request = $_POST;
$original_get = $_GET;
$original_request_vars = $_REQUEST;
$original_origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : null;
$original_settings = $wiki->settings;
$original_cookie = isset($_COOKIE['psource_wiki_email']) ? $_COOKIE['psource_wiki_email'] : null;
$test_id = 0;
$draft_id = 0;
$child_draft_id = 0;
$old_draft_id = 0;
$new_draft_id = 0;
$subscription_id = 0;
$review_ids = array();
$network_indexed_id = 0;
$navigation_ids = array();
$navigation_terms = array();
$network_private_id = 0;
$member_search_enabled = false;
$directory_public = false;
$messages = array();
$mail_filter = function($result, $message) use (&$messages) {
	$messages[] = $message;
	return true;
};
$network_filter = function() {
	return array(
		'review_edits' => array('value' => 1, 'locked' => true),
		'review_separate' => array('value' => 1, 'locked' => true),
		'allow_guest_creation' => array('value' => 0, 'locked' => true),
		'autolink_enabled' => array('value' => 1, 'locked' => false),
		'toc_auto' => array('value' => 1, 'locked' => true),
		'unknown' => array('value' => 1, 'locked' => true),
	);
};
$network_plugins = array();
$network_plugins_filter = function() use (&$network_plugins) {
	return $network_plugins;
};
$current_version_filter = function() use ($wiki) {
	return $wiki->version;
};
$central_site_filter = function() {
	return get_current_blog_id();
};
$directory_settings_filter = function() use (&$directory_public, $original_settings) {
	$settings = $original_settings;
	$settings['network_listing_public'] = $directory_public ? 1 : 0;
	return $settings;
};
$member_settings_filter = function() use (&$member_search_enabled, $original_settings) {
	$settings = $original_settings;
	$settings['network_member_search'] = $member_search_enabled ? 1 : 0;
	return $settings;
};
$deny_member_read = function($caps, $cap, $user_id, $args) use (&$network_private_id) {
	if ('read_post' === $cap && isset($args[0]) && (int) $args[0] === $network_private_id) {
		return array('do_not_allow');
	}
	return $caps;
};
$filter_member_query = function($posts, $query) use (&$network_private_id) {
	if ($query->get('s')) {
		return array_values(array_filter($posts, function($post) use (&$network_private_id) {
			return (int) $post->ID !== $network_private_id;
		}));
	}
	return $posts;
};
$deny_public_read = function($caps, $cap, $user_id, $args) use (&$test_id) {
	if ('read_post' === $cap && 0 === $user_id && isset($args[0]) && (int) $args[0] === $test_id) {
		return array('do_not_allow');
	}
	return $caps;
};
$indexing_disabled_filter = function() { return 'no'; };

add_filter('wp_die_handler', $die_handler, 999);
try {
	if (is_multisite()) {
		wp_set_current_user(0);
		$unauthorized_directory_save = false;
		try {
			$wiki->network->save_directory();
		} catch (RuntimeException $error) {
			$unauthorized_directory_save = true;
		}
		wp_set_current_user($admins[0]);
		ps_wiki_test_assert($unauthorized_directory_save, 'An unauthorized user could change the network directory.');
		add_filter('pre_site_option_active_sitewide_plugins', $network_plugins_filter);
		$inactive_batch = $wiki->network->setup_batch(get_current_network_id(), 0, 1);
		ps_wiki_test_assert(is_wp_error($inactive_batch) && 'wiki_network_inactive' === $inactive_batch->get_error_code(), 'Batch setup ran without network activation.');
		$network_plugins[plugin_basename($wiki->plugin_dir . 'wiki.php')] = time();
		$site_id = get_current_blog_id();
		$site = get_site($site_id);
		$local_before = get_option('wiki_settings');
		ps_wiki_test_assert(get_option('wiki_version') == $wiki->version && ! $site->deleted && ! $site->archived && ! $site->spam, 'The test site must already be initialized and active.');
		$batch = $wiki->network->setup_batch(get_current_network_id(), $site_id - 1, 1);
		ps_wiki_test_assert(! is_wp_error($batch) && $site_id === $batch['after'], 'Batch setup did not process the requested site.');
		ps_wiki_test_assert($site_id === get_current_blog_id() && $local_before === get_option('wiki_settings'), 'Batch setup changed an up-to-date site or did not restore site context.');
		$sites = get_sites(array('network_id' => get_current_network_id(), 'number' => 3, 'fields' => 'ids', 'orderby' => 'id', 'order' => 'ASC', 'deleted' => 0, 'archived' => 0, 'spam' => 0));
		add_filter('pre_option_wiki_version', $current_version_filter);
		$first = $wiki->network->setup_batch(get_current_network_id(), 0, 1);
		ps_wiki_test_assert(! is_wp_error($first) && (int) $sites[0] === $first['after'] && $first['more'] === (count($sites) > 1), 'Batch limit or continuation was incorrect.');
		if (count($sites) > 1) {
			$next = $wiki->network->setup_batch(get_current_network_id(), $first['after'], 1);
			ps_wiki_test_assert(! is_wp_error($next) && (int) $sites[1] === $next['after'] && $next['more'] === (count($sites) > 2), 'Batch continuation did not advance to the next site.');
		}
		ps_wiki_test_assert($site_id === get_current_blog_id() && $local_before === get_option('wiki_settings'), 'Batch continuation did not restore the original site.');
		remove_filter('pre_option_wiki_version', $current_version_filter);
		$other_network = $wiki->network->setup_batch(PHP_INT_MAX, 0, 1);
		ps_wiki_test_assert(! is_wp_error($other_network) && 0 === $other_network['after'] && ! $other_network['more'], 'Batch setup crossed network boundaries.');
		remove_filter('pre_site_option_active_sitewide_plugins', $network_plugins_filter);
		remove_filter('pre_option_wiki_version', $current_version_filter);
		add_filter('pre_site_option_ps_wiki_network_policy', $network_filter);
		$local = array('review_edits' => 0, 'review_separate' => 0, 'allow_guest_creation' => 1, 'autolink_enabled' => 0);
		$effective = $wiki->network->effective($local);
		ps_wiki_test_assert(1 === $effective['review_edits'], 'Locked network value was not enforced.');
		ps_wiki_test_assert(1 === $effective['review_separate'] && 0 === $effective['allow_guest_creation'], 'Locked network role settings were not enforced.');
		ps_wiki_test_assert(0 === $effective['autolink_enabled'], 'Unlocked local value was overridden.');
		ps_wiki_test_assert(1 === $effective['toc_auto'], 'Missing local value did not inherit the network default.');
		ps_wiki_test_assert(! isset($effective['unknown']), 'Unknown network option was applied.');
		$preserved = $wiki->network->preserve_locked($local, array('review_edits' => 1, 'review_separate' => 1, 'allow_guest_creation' => 0, 'autolink_enabled' => 1, 'toc_auto' => 0));
		ps_wiki_test_assert(0 === $preserved['review_edits'] && ! isset($preserved['toc_auto']) && 1 === $preserved['autolink_enabled'], 'Saving did not preserve locked local values.');
		ps_wiki_test_assert(0 === $preserved['review_separate'] && 1 === $preserved['allow_guest_creation'], 'Saving did not preserve locked local role settings.');
		$defaults = $wiki->network->defaults(array('review_edits' => 0, 'autolink_enabled' => 0));
		ps_wiki_test_assert(1 === $defaults['review_edits'] && 1 === $defaults['autolink_enabled'], 'New-site defaults were not applied.');
		switch_to_blog(get_current_blog_id());
		ps_wiki_test_assert(1 === $wiki->get_setting('review_edits'), 'Site switching did not apply locked network settings.');
		restore_current_blog();
		remove_filter('pre_site_option_ps_wiki_network_policy', $network_filter);
		remove_filter('pre_site_option_active_sitewide_plugins', $network_plugins_filter);
		$wiki->settings = $original_settings;
	}
	$_POST = array();
	$test_id = wp_insert_post(array(
		'post_type' => 'psource_wiki',
		'post_status' => 'draft',
		'post_title' => 'PS Wiki integration test',
		'post_content' => 'Original',
	), true);
	ps_wiki_test_assert(! is_wp_error($test_id) && $test_id, 'Could not create test wiki.');
	$post = get_post($test_id);
	$input = array(
		'post_ID' => $test_id,
		'wiki_edit_fingerprint' => $wiki->edit_fingerprint($post),
		'post_title' => 'PS Wiki integration test',
		'content' => 'Updated',
		'post_status' => 'publish',
		'visibility' => 'public',
	);
	$wiki->edit_post($input);
	ps_wiki_test_assert('draft' === get_post_status($test_id), 'Editing a draft must not publish it.');
	ps_wiki_test_assert('Updated' === get_post_field('post_content', $test_id), 'Wiki content was not saved.');

	update_post_meta($test_id, 'psource_wiki_privileges', array('edit_posts'));
	$meta_id = $wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $test_id, 'psource_wiki_privileges'));
	$input['wiki_edit_fingerprint'] = $wiki->edit_fingerprint(get_post($test_id));
	$input['meta'] = array($meta_id => array('key' => 'psource_wiki_privileges', 'value' => array('anyone')));
	$wiki->edit_post($input);
	ps_wiki_test_assert(array('edit_posts') === get_post_meta($test_id, 'psource_wiki_privileges', true), 'Arbitrary metadata was changed through the editor.');
	$anonymous = new WP_User(0);
	$anonymous_caps = $wiki->user_has_cap(array(), array('edit_wiki'), array('edit_wiki', 0, $test_id), $anonymous);
	ps_wiki_test_assert(empty($anonymous_caps['edit_wiki']), 'Anonymous capability mapping used the current administrator.');

	$changed_snapshot = clone get_post($test_id);
	$changed_snapshot->post_content = 'Changed in the same second';
	$input['wiki_edit_fingerprint'] = $wiki->edit_fingerprint($changed_snapshot);
	$conflict = false;
	try {
		$wiki->edit_post($input);
	} catch (RuntimeException $error) {
		$conflict = true;
	}
	ps_wiki_test_assert($conflict, 'Stale edits must be rejected.');
	ps_wiki_test_assert('Updated' === get_post_field('post_content', $test_id), 'A stale edit changed the content.');

	$_POST = array(
		'psource_wiki_privileges_meta' => '1',
		'psource_wiki_privileges' => array('anyone'),
		'_wpnonce' => 'invalid',
	);
	Wiki_Features::get_instance()->save_wiki_meta($test_id);
	ps_wiki_test_assert(array('edit_posts') === get_post_meta($test_id, 'psource_wiki_privileges', true), 'Invalid nonce changed privileges.');
	$_POST['_wpnonce'] = wp_create_nonce('wiki-editpost_' . $test_id);
	$_POST['psource_wiki_privileges'] = array('site', 'invalid');
	Wiki_Features::get_instance()->save_wiki_meta($test_id);
	ps_wiki_test_assert(array('site') === get_post_meta($test_id, 'psource_wiki_privileges', true), 'Privileges were not filtered.');
	wp_set_current_user(0);
	$_POST['psource_wiki_privileges'] = array('anyone');
	Wiki_Features::get_instance()->save_wiki_meta($test_id);
	ps_wiki_test_assert(array('site') === get_post_meta($test_id, 'psource_wiki_privileges', true), 'An unauthorized user changed privileges.');
	wp_set_current_user($admins[0]);

	$_POST = array();
	$old_draft_id = wp_insert_post(array('post_type' => 'post', 'post_status' => 'auto-draft', 'post_title' => 'Unrelated old draft', 'post_date' => '2000-01-01 00:00:00'), true);
	ps_wiki_test_assert(! is_wp_error($old_draft_id) && $old_draft_id, 'Could not create an unrelated draft.');
	$new_draft = $wiki->get_default_post_to_edit('psource_wiki', true, 0);
	$new_draft_id = $new_draft->ID;
	ps_wiki_test_assert((bool) get_post($old_draft_id), 'Creating a wiki deleted an unrelated draft.');
	wp_set_current_user(0);
	$wiki->settings['allow_guest_creation'] = 0;
	$wp_query = new WP_Query();
	$wp_query->set('post_type', 'psource_wiki');
	$wp_query->set('psource_wiki', 'missing-test-wiki');
	$not_found_template = apply_filters('404_template', '/nonexistent/404.php');
	ps_wiki_test_assert('404-psource_wiki.php' === basename($not_found_template), 'Guests did not receive the wiki 404 template.');
	ob_start();
	$wiki->new_wiki_form();
	$denied_form = ob_get_clean();
	ps_wiki_test_assert(false !== strpos($denied_form, 'nicht berechtigt') && false === strpos($denied_form, 'wiki_draft_token'), 'A denied guest received a creation form.');
	$creation_forbidden = false;
	try {
		$wiki->get_default_post_to_edit('psource_wiki', true, 0);
	} catch (RuntimeException $error) {
		$creation_forbidden = true;
	}
	ps_wiki_test_assert($creation_forbidden, 'A guest created a root wiki without permission.');
	$wiki->settings['allow_guest_creation'] = 1;
	ps_wiki_test_assert(! current_user_can('edit_post', $new_draft_id), 'A guest could edit another user’s automatic draft.');
	ob_start();
	$wiki->new_wiki_form();
	$creation_form = ob_get_clean();
	$draft = $GLOBALS['edit_post'];
	$draft_id = $draft->ID;
	$draft_token = $wiki->last_draft_token;
	ps_wiki_test_assert(false !== strpos($creation_form, 'name="wiki_draft_token"') && false !== strpos($creation_form, esc_attr($draft_token)), 'The guest creation form omitted its draft token.');
	$wp_query = $original_query;
	$draft_input = array(
		'post_ID' => $draft_id,
		'wiki_edit_fingerprint' => $wiki->edit_fingerprint(get_post($draft_id)),
		'post_title' => 'Temporary new wiki',
		'content' => 'Awaiting review',
	);
	$invalid_draft = false;
	try {
		$wiki->edit_post($draft_input);
	} catch (RuntimeException $error) {
		$invalid_draft = true;
	}
	ps_wiki_test_assert($invalid_draft && 'auto-draft' === get_post_status($draft_id), 'A draft was saved without its token.');
	$draft_input['wiki_draft_token'] = $draft_token;
	$draft_input['parent_id'] = $test_id;
	$invalid_parent = false;
	try {
		$wiki->edit_post($draft_input);
	} catch (RuntimeException $error) {
		$invalid_parent = true;
	}
	ps_wiki_test_assert($invalid_parent && 'auto-draft' === get_post_status($draft_id), 'A draft was moved to a different parent.');
	$draft_input['parent_id'] = 0;
	$wiki->edit_post($draft_input);
	ps_wiki_test_assert('pending' === get_post_status($draft_id), 'A user without publishing rights published a new wiki.');
	ps_wiki_test_assert('' === get_post_meta($draft_id, '_ps_wiki_draft_token', true), 'The draft token was not removed after saving.');
	update_post_meta($test_id, 'psource_wiki_privileges', array('anyone'));
	$child = $wiki->get_default_post_to_edit('psource_wiki', true, $test_id);
	$child_draft_id = $child->ID;
	$child_input = array(
		'post_ID' => $child_draft_id,
		'parent_id' => $test_id,
		'wiki_draft_token' => $wiki->last_draft_token,
		'wiki_edit_fingerprint' => $wiki->edit_fingerprint(get_post($child_draft_id)),
		'post_title' => 'Child wiki',
		'content' => 'Child content',
	);
	update_post_meta($test_id, 'psource_wiki_privileges', array('edit_posts'));
	$parent_forbidden = false;
	try {
		$wiki->edit_post($child_input);
	} catch (RuntimeException $error) {
		$parent_forbidden = true;
	}
	ps_wiki_test_assert($parent_forbidden && 'auto-draft' === get_post_status($child_draft_id), 'A child draft ignored revoked parent permissions.');
	update_post_meta($test_id, 'psource_wiki_privileges', array('anyone'));
	$wiki->edit_post($child_input);
	ps_wiki_test_assert('pending' === get_post_status($child_draft_id) && (int) get_post_field('post_parent', $child_draft_id) === $test_id, 'An authorized guest could not submit a child wiki.');
	$wiki->settings['allow_guest_creation'] = 0;
	wp_set_current_user($admins[0]);

	$_POST = array();
	wp_update_post(array('ID' => $test_id, 'post_status' => 'publish'));
	delete_post_meta($test_id, '_edit_lock');
	update_post_meta($test_id, 'psource_wiki_privileges', array('anyone'));
	$wiki->settings['review_edits'] = 1;
	$post = get_post($test_id);
	$input = array(
		'post_ID' => $test_id,
		'wiki_edit_fingerprint' => $wiki->edit_fingerprint($post),
		'post_title' => $post->post_title,
		'content' => '<script>alert(1)</script><p>Proposed content</p>',
		'wiki_change_summary' => 'Clarify the page',
	);
	wp_set_current_user(0);
	$wiki->edit_post($input);
	$review_ids[] = $wiki->last_review_id;
	$review = get_post($wiki->last_review_id);
	ps_wiki_test_assert($review && 'pending' === $review->post_status, 'Frontend edit was not submitted for review.');
	ps_wiki_test_assert(false === stripos($review->post_content, '<script'), 'An anonymous proposal retained unsafe HTML.');
	ps_wiki_test_assert('Clarify the page' === $review->post_excerpt, 'Change summary was not saved.');
	ps_wiki_test_assert('publish' === get_post_status($test_id) && 'Updated' === get_post_field('post_content', $test_id), 'Review submission changed the live wiki.');
	ps_wiki_test_assert(is_wp_error($wiki->reviews->resolve($review->ID, 'approve')), 'An unauthorized user approved a proposal.');
	wp_set_current_user($admins[0]);
	$_POST = array('psource_wiki_category' => '999999', 'psource_wiki_tags' => 'forged');
	ps_wiki_test_assert(! is_wp_error($wiki->reviews->resolve($review->ID, 'approve')), 'An authorized reviewer could not approve the proposal.');
	ps_wiki_test_assert($review->post_content === get_post_field('post_content', $test_id), 'Approval did not update the wiki.');
	ps_wiki_test_assert('private' === get_post_status($review->ID), 'Approved proposal remains pending.');
	ps_wiki_test_assert(empty(wp_get_post_terms($test_id, 'psource_wiki_tag')), 'Approval accepted unrelated metadata.');

	$_POST = array();
	update_post_meta($test_id, 'psource_wiki_privileges', array('edit_posts'));
	$publisher_review = $wiki->reviews->submit(get_post($test_id), 'PS Wiki integration test', 'Publisher approval', '');
	ps_wiki_test_assert(! is_wp_error($publisher_review), 'Could not create a publisher review.');
	$review_ids[] = $publisher_review;
	$publisher = new WP_User(0);
	$publisher->ID = PHP_INT_MAX;
	$publisher->allcaps = array('read' => true, 'edit_posts' => true, 'publish_posts' => true);
	$current_user = $publisher;
	$wiki->settings['review_separate'] = 1;
	$denied = $wiki->reviews->resolve($publisher_review, 'approve');
	ps_wiki_test_assert(is_wp_error($denied) && 'wiki_review_forbidden' === $denied->get_error_code(), 'Publication rights bypassed separate review rights.');
	$wiki->settings['review_separate'] = 0;
	ps_wiki_test_assert(! is_wp_error($wiki->reviews->resolve($publisher_review, 'approve')), 'Legacy publication rights could not approve a review.');
	wp_set_current_user($admins[0]);
	$reviewer_review = $wiki->reviews->submit(get_post($test_id), 'PS Wiki integration test', 'Independent reviewer approval', '');
	ps_wiki_test_assert(! is_wp_error($reviewer_review), 'Could not create an independent review.');
	$review_ids[] = $reviewer_review;
	$reviewer = new WP_User(0);
	$reviewer->ID = PHP_INT_MAX;
	$reviewer->allcaps = array('read' => true, 'review_wikis' => true);
	$current_user = $reviewer;
	$wiki->settings['review_separate'] = 1;
	$denied = $wiki->reviews->resolve($reviewer_review, 'approve');
	ps_wiki_test_assert(is_wp_error($denied) && 'wiki_review_forbidden' === $denied->get_error_code(), 'Review rights bypassed page edit permissions.');
	$reviewer->allcaps['edit_posts'] = true;
	ps_wiki_test_assert(! current_user_can('publish_wikis'), 'The test reviewer unexpectedly has publication rights.');
	ps_wiki_test_assert(! is_wp_error($wiki->reviews->resolve($reviewer_review, 'approve')), 'An independent reviewer with page access could not approve.');
	ps_wiki_test_assert('Independent reviewer approval' === get_post_field('post_content', $test_id), 'The independent reviewer did not update the wiki.');
	wp_set_current_user($admins[0]);
	$wiki->settings['review_separate'] = 0;
	update_post_meta($test_id, 'psource_wiki_privileges', array('anyone'));

	$_POST = array();
	$post = get_post($test_id);
	$input['wiki_edit_fingerprint'] = $wiki->edit_fingerprint($post);
	$input['content'] = 'Outdated proposal';
	$wiki->edit_post($input);
	$review_ids[] = $wiki->last_review_id;
	$stale_review_id = $wiki->last_review_id;
	wp_update_post(array('ID' => $test_id, 'post_content' => 'Changed separately'));
	$stale_result = $wiki->reviews->resolve($stale_review_id, 'approve');
	ps_wiki_test_assert(is_wp_error($stale_result) && 'wiki_review_conflict' === $stale_result->get_error_code(), 'An outdated proposal was approved.');
	ps_wiki_test_assert('Changed separately' === get_post_field('post_content', $test_id), 'Outdated approval overwrote the live wiki.');
	ps_wiki_test_assert(! is_wp_error($wiki->reviews->resolve($stale_review_id, 'reject')), 'An outdated proposal could not be rejected.');
	ps_wiki_test_assert('draft' === get_post_status($stale_review_id), 'Rejected proposal remains pending.');
	$wiki->settings = $original_settings;
	$_POST = array();
	$post = get_post($test_id);
	$wp_query = new WP_Query();
	$wp_query->is_singular = true;
	$wp_query->queried_object = $post;
	$wp_query->queried_object_id = $test_id;
	$wp_query->set('post_type', 'psource_wiki');
	$linked = ps_wiki_autolink_titles('[[PS Wiki integration test|Test]] [[Nicht vorhanden]]');
	ps_wiki_test_assert(false !== strpos($linked, 'href="' . esc_url(get_permalink($test_id)) . '"'), 'Existing wiki link was not resolved.');
	ps_wiki_test_assert(false !== strpos($linked, 'ps-wiki-autolink-missing'), 'Missing wiki link was not marked.');

	$unique = 'PSWikiNav' . wp_generate_password(8, false);
	$source = wp_insert_post(array(
		'post_type' => 'psource_wiki', 'post_status' => 'publish', 'post_parent' => $test_id,
		'post_title' => $unique . ' Source', 'post_content' => '[[PS Wiki integration test]] [[' . $unique . ' Missing|label]]',
	), true);
	ps_wiki_test_assert(! is_wp_error($source) && $source, 'Could not create the navigation test page.');
	$navigation_ids[] = $source;
	$protected = wp_insert_post(array(
		'post_type' => 'psource_wiki', 'post_status' => 'publish', 'post_password' => 'test',
		'post_title' => $unique . ' Protected', 'post_content' => '[[PS Wiki integration test]]',
	), true);
	ps_wiki_test_assert(! is_wp_error($protected) && $protected, 'Could not create the protected navigation test page.');
	$navigation_ids[] = $protected;
	$term = wp_insert_term($unique . ' Category', 'psource_wiki_category');
	ps_wiki_test_assert(! is_wp_error($term), 'Could not create a navigation test category.');
	$navigation_terms[] = array($term['term_id'], 'psource_wiki_category');
	wp_set_object_terms($source, array((int) $term['term_id']), 'psource_wiki_category');
	$category = get_term($term['term_id'], 'psource_wiki_category');
	$tag = wp_insert_term($unique . ' Tag', 'psource_wiki_tag');
	ps_wiki_test_assert(! is_wp_error($tag), 'Could not create a navigation test tag.');
	$navigation_terms[] = array($tag['term_id'], 'psource_wiki_tag');
	wp_set_object_terms($source, array((int) $tag['term_id']), 'psource_wiki_tag');
	$tag = get_term($tag['term_id'], 'psource_wiki_tag');
	$search = new WP_Query(array('post_type' => 'psource_wiki', 's' => $unique, 'psource_wiki_category' => $category->slug, 'psource_wiki_tag' => $tag->slug));
	ps_wiki_test_assert(in_array($source, wp_list_pluck($search->posts, 'ID')), 'Category and tag filtering omitted a matching wiki.');
	$search_form = $wiki->navigation->search_form();
	ps_wiki_test_assert(false !== strpos($search_form, 'name="psource_wiki_category"') && false !== strpos($search_form, 'name="psource_wiki_tag"') && false !== strpos($search_form, '<datalist'), 'Search filters or suggestions were missing.');
	$tree = $wiki->navigation->tree();
	ps_wiki_test_assert(false !== strpos($tree, $unique . ' Source') && false === strpos($tree, $unique . ' Protected'), 'The tree omitted a visible page or exposed a protected one.');
	$before_source = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s AND ID < %d", 'psource_wiki', 'publish', $source));
	$_GET['ps_wiki_links_page'] = (string) ((int) floor($before_source / WikiNavigation::PAGE_SIZE) + 1);
	$backlinks = $wiki->navigation->backlinks(array('id' => $test_id));
	ps_wiki_test_assert(false !== strpos($backlinks, $unique . ' Source') && false === strpos($backlinks, $unique . ' Protected'), 'Backlinks did not respect visibility.');
	$_REQUEST['action'] = 'backlinks';
	ps_wiki_test_assert(false !== strpos($wiki->tabs(), 'Rückverweise') && false !== strpos($wiki->decider('', 'backlinks', null, null, null, false), $unique . ' Source'), 'The backlinks tab did not show the source page.');
	$_REQUEST = $original_request_vars;
	$missing = $wiki->navigation->missing();
	ps_wiki_test_assert(false !== strpos($missing, $unique . ' Missing') && false !== strpos($missing, $unique . ' Source'), 'A missing wiki link or its source was not listed.');
	wp_set_current_user(0);
	$suggestions = $wiki->navigation->find_suggestions($unique);
	ps_wiki_test_assert(in_array($unique . ' Source', $suggestions, true) && ! in_array($unique . ' Protected', $suggestions, true), 'Suggestions exposed a protected page or omitted a visible one.');
	add_filter('map_meta_cap', $deny_public_read, 10, 4);
	ps_wiki_test_assert(false === strpos($wiki->navigation->tree(), 'PS Wiki integration test'), 'The tree exposed a page denied to anonymous readers.');
	remove_filter('map_meta_cap', $deny_public_read, 10);
	wp_set_current_user($admins[0]);
	$_GET = $original_get;
	if (is_multisite()) {
		$network_private_id = wp_insert_post(array(
			'post_type' => 'psource_wiki', 'post_status' => 'private', 'post_author' => $admins[0],
			'post_title' => $unique . ' Private', 'post_content' => $unique . ' private content',
		), true);
		ps_wiki_test_assert(! is_wp_error($network_private_id) && $network_private_id, 'Could not create a private network search test page.');
		$navigation_ids[] = $network_private_id;
		$network_plugins[plugin_basename($wiki->plugin_dir . 'wiki.php')] = time();
		add_filter('pre_site_option_active_sitewide_plugins', $network_plugins_filter);
		add_filter('pre_site_option_ps_wiki_central_site', $central_site_filter);
		add_filter('pre_option_wiki_settings', $member_settings_filter);
		ps_wiki_test_assert(is_wp_error($wiki->network->member_results($unique, 1)), 'A source site without opt-in was searchable.');
		$member_search_enabled = true;
		$sites = $wiki->network->member_sites(1);
		ps_wiki_test_assert(! is_wp_error($sites) && in_array(admin_url('admin-ajax.php'), wp_list_pluck($sites['sites'], 'endpoint'), true), 'An opted-in member site was not discovered.');
		$results = $wiki->network->member_results($unique, 1);
		$titles = wp_list_pluck($results, 'title');
		ps_wiki_test_assert(in_array($unique . ' Private', $titles, true) && in_array($unique . ' Source', $titles, true), 'An authorized member could not find a private or public wiki.');
		ps_wiki_test_assert(! in_array($unique . ' Protected', $titles, true), 'A password-protected wiki was exposed.');
		add_filter('map_meta_cap', $deny_member_read, 10, 4);
		$denied_titles = wp_list_pluck($wiki->network->member_results($unique, 1), 'title');
		ps_wiki_test_assert(! in_array($unique . ' Private', $denied_titles, true), 'A denied private wiki appeared in network search.');
		remove_filter('map_meta_cap', $deny_member_read, 10);
		add_filter('posts_results', $filter_member_query, 10, 2);
		$filtered_titles = wp_list_pluck($wiki->network->member_results($unique, 1), 'title');
		ps_wiki_test_assert(! in_array($unique . ' Private', $filtered_titles, true), 'A source-site query filter was ignored.');
		remove_filter('posts_results', $filter_member_query, 10);
		ps_wiki_test_assert(array() === $wiki->network->member_results($unique, 2), 'The source-site search repeated results from the previous page.');
		ps_wiki_test_assert(is_wp_error($wiki->network->member_results('x', 1)), 'A search term shorter than two characters was accepted.');
		$source_cors = new ReflectionMethod('WikiNetwork', 'source_cors');
		$source_cors->setAccessible(true);
		$central_url = wp_parse_url(home_url('/'));
		$_SERVER['HTTP_ORIGIN'] = $central_url['scheme'] . '://' . $central_url['host'] . (isset($central_url['port']) ? ':' . $central_url['port'] : '');
		ps_wiki_test_assert($source_cors->invoke($wiki->network), 'The configured central origin was rejected.');
		$_SERVER['HTTP_ORIGIN'] = 'https://unauthorized.example.invalid';
		ps_wiki_test_assert(! $source_cors->invoke($wiki->network), 'An unauthorized origin was allowed.');
		unset($_SERVER['HTTP_ORIGIN']);
		$outsider = new WP_User(0);
		$outsider->ID = PHP_INT_MAX;
		$outsider->allcaps = array('read' => true, 'read_private_wikis' => true);
		$current_user = $outsider;
		ps_wiki_test_assert(is_wp_error($wiki->network->member_results($unique, 1)), 'A nonmember could search the source site.');
		wp_set_current_user(0);
		ps_wiki_test_assert(is_wp_error($wiki->network->member_sites(1)) && is_wp_error($wiki->network->member_results($unique, 1)), 'Anonymous users could use member search.');
		wp_set_current_user($admins[0]);
		$member_search_enabled = false;
		ps_wiki_test_assert(is_wp_error($wiki->network->member_results($unique, 1)), 'Disabling the source opt-in did not revoke search access.');
		remove_filter('pre_site_option_active_sitewide_plugins', $network_plugins_filter);
		remove_filter('pre_site_option_ps_wiki_central_site', $central_site_filter);
		remove_filter('pre_option_wiki_settings', $member_settings_filter);
	}
	$settings_before_rest_test = $wiki->settings;
	try {
		$wiki->settings['block_editor_enabled'] = 1;
		$wiki->register_post_types();
		Wiki_Features::get_instance()->register_taxonomies();
		$expected_rest = ! function_exists('classicpress_version');
		ps_wiki_test_assert($expected_rest === (bool) get_post_type_object('psource_wiki')->show_in_rest, 'Wiki REST registration did not respect the platform.');
		ps_wiki_test_assert($expected_rest === (bool) get_taxonomy('psource_wiki_category')->show_in_rest && $expected_rest === (bool) get_taxonomy('psource_wiki_tag')->show_in_rest, 'Wiki taxonomies did not respect the platform.');
		if ( $expected_rest ) {
			$wiki->settings['block_editor_enabled'] = 0;
			$wiki->register_post_types();
			Wiki_Features::get_instance()->register_taxonomies();
			ps_wiki_test_assert(! get_post_type_object('psource_wiki')->show_in_rest && ! get_taxonomy('psource_wiki_category')->show_in_rest, 'Disabling the block editor did not disable REST registration.');
		}
	} finally {
		$wiki->settings = $settings_before_rest_test;
		$wiki->register_post_types();
		Wiki_Features::get_instance()->register_taxonomies();
	}

	if (is_multisite() && function_exists('network_query_posts')) {
		$index_table = $wpdb->base_prefix . 'network_posts';
		$index_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->posts} WHERE ID = %d", $test_id), ARRAY_A);
		$index_row['BLOG_ID'] = get_current_blog_id();
		$index_row['post_date'] = '9999-12-31 23:59:59';
		$network_indexed_id = $test_id;
		ps_wiki_test_assert(false !== $wpdb->replace($index_table, $index_row), 'Could not create an isolated test index entry.');
		$network_plugins[plugin_basename($wiki->plugin_dir . 'wiki.php')] = time();
		add_filter('pre_site_option_active_sitewide_plugins', $network_plugins_filter);
		add_filter('pre_site_option_ps_wiki_central_site', $central_site_filter);
		add_filter('pre_option_wiki_settings', $directory_settings_filter);
		$directory_public = false;
		ps_wiki_test_assert(false === strpos($wiki->network->render_directory(), 'PS Wiki integration test'), 'A site that did not opt in appeared in the network directory.');
		$directory_public = true;
		$directory = $wiki->network->render_directory();
		ps_wiki_test_assert(false !== strpos($directory, 'PS Wiki integration test') && false !== strpos($directory, 'post_type=psource_wiki'), 'A public opted-in wiki was not listed with a source link.');
		ps_wiki_test_assert(false === strpos($directory, 'Changed separately'), 'The directory exposed wiki content instead of only a title and link.');
		$_GET['ps_wiki_network_search'] = 'integration test';
		ps_wiki_test_assert(false !== strpos($wiki->network->render_directory(), 'PS Wiki integration test'), 'A matching network title was not found.');
		$_GET['ps_wiki_network_search'] = $unique;
		ps_wiki_test_assert(false === strpos($wiki->network->render_directory(), 'PS Wiki integration test</a>'), 'A nonmatching network title appeared in search results.');
		unset($_GET['ps_wiki_network_search']);
		add_filter('pre_option_postindexer_active', $indexing_disabled_filter);
		ps_wiki_test_assert(false === strpos($wiki->network->render_directory(), 'PS Wiki integration test'), 'A site with disabled indexing appeared in the directory.');
		remove_filter('pre_option_postindexer_active', $indexing_disabled_filter);
		add_filter('map_meta_cap', $deny_public_read, 10, 4);
		ps_wiki_test_assert(false === strpos($wiki->network->render_directory(), 'PS Wiki integration test'), 'A wiki denied to anonymous readers was listed.');
		remove_filter('map_meta_cap', $deny_public_read, 10);
		remove_filter('pre_option_postindexer_active', $indexing_disabled_filter);
		wp_update_post(array('ID' => $test_id, 'post_password' => 'protected'));
		ps_wiki_test_assert(false !== $wpdb->replace($index_table, $index_row), 'Could not simulate a stale index entry.');
		ps_wiki_test_assert(false === strpos($wiki->network->render_directory(), 'PS Wiki integration test'), 'A password-protected wiki was listed from a stale index entry.');
		wp_update_post(array('ID' => $test_id, 'post_password' => '', 'post_status' => 'private'));
		ps_wiki_test_assert(false !== $wpdb->replace($index_table, $index_row), 'Could not simulate a stale index entry.');
		ps_wiki_test_assert(false === strpos($wiki->network->render_directory(), 'PS Wiki integration test'), 'A private wiki was listed from a stale index entry.');
		wp_update_post(array('ID' => $test_id, 'post_status' => 'publish'));
		remove_filter('pre_site_option_active_sitewide_plugins', $network_plugins_filter);
		remove_filter('pre_site_option_ps_wiki_central_site', $central_site_filter);
		remove_filter('pre_option_wiki_settings', $directory_settings_filter);
		remove_filter('pre_option_wiki_settings', $member_settings_filter);
		$wiki->settings = $original_settings;
	}

	$table = $wiki->db_prefix . 'wiki_subscriptions';
	$inserted = $wpdb->insert($table, array('blog_id' => $blog_id, 'wiki_id' => $test_id, 'email' => 'ps-wiki-test@example.invalid'));
	ps_wiki_test_assert(false !== $inserted, 'Could not create test subscription.');
	$subscription_id = $wpdb->insert_id;
	wp_set_current_user(0);
	$post = get_post($test_id);
	$_COOKIE['psource_wiki_email'] = "missing' OR 1=1 -- ";
	ps_wiki_test_assert(! $wiki->is_subscribed(), 'A crafted cookie matched an unrelated subscription.');
	$_COOKIE['psource_wiki_email'] = 'ps-wiki-test@example.invalid';
	ps_wiki_test_assert($wiki->is_subscribed(), 'A valid subscription was not found.');
	$token = $wiki->notifications->cancellation_token($subscription_id, $blog_id);
	ps_wiki_test_assert($token !== $wiki->notifications->cancellation_token($subscription_id + 1, $blog_id), 'Cancellation token is not bound to subscription.');
	ps_wiki_test_assert($token !== $wiki->notifications->cancellation_token($subscription_id, $blog_id + 1), 'Cancellation token is not bound to site.');
	wp_set_current_user($admins[0]);
	update_post_meta($test_id, 'psource_wiki_email_notification', 'enabled');
	add_filter('pre_wp_mail', $mail_filter, 10, 2);
	wp_update_post(array('ID' => $test_id, 'post_title' => 'PS Wiki integration test'));
	ps_wiki_test_assert(0 === count($messages), 'An unchanged wiki sent a notification.');
	wp_update_post(array('ID' => $test_id, 'post_title' => 'PS Wiki updated title'));
	ps_wiki_test_assert(1 === count($messages), 'An updated wiki did not send exactly one notification.');
	ps_wiki_test_assert(false !== strpos($messages[0]['message'], 'PS Wiki updated title'), 'Notification contains stale content.');
	ps_wiki_test_assert(false !== strpos($messages[0]['message'], $token), 'Notification lacks a signed cancellation link.');
	wp_update_post(array('ID' => $test_id, 'post_status' => 'private', 'post_title' => 'Private title'));
	ps_wiki_test_assert(1 === count($messages), 'Private content triggered a notification.');
	remove_filter('pre_wp_mail', $mail_filter, 10);
	WP_CLI::success('PS Wiki integration checks passed.');
} finally {
	remove_filter('wp_die_handler', $die_handler, 999);
	remove_filter('pre_wp_mail', $mail_filter, 10);
	remove_filter('pre_site_option_ps_wiki_network_policy', $network_filter);
	remove_filter('pre_site_option_active_sitewide_plugins', $network_plugins_filter);
	remove_filter('pre_option_wiki_version', $current_version_filter);
	remove_filter('pre_site_option_ps_wiki_central_site', $central_site_filter);
	remove_filter('pre_option_wiki_settings', $directory_settings_filter);
	remove_filter('pre_option_postindexer_active', $indexing_disabled_filter);
	remove_filter('map_meta_cap', $deny_public_read, 10);
	remove_filter('map_meta_cap', $deny_member_read, 10);
	remove_filter('posts_results', $filter_member_query, 10);
	if ($network_indexed_id) {
		$wpdb->delete($wpdb->base_prefix . 'network_posts', array('BLOG_ID' => $blog_id, 'ID' => $network_indexed_id));
	}
	wp_set_current_user($admins[0]);
	if ($subscription_id) {
		$wpdb->delete($wiki->db_prefix . 'wiki_subscriptions', array('ID' => $subscription_id));
	}
	foreach ($review_ids as $review_id) {
		if ($review_id) {
			wp_delete_post($review_id, true);
		}
		foreach ($navigation_ids as $navigation_id) {
			wp_delete_post($navigation_id, true);
		}
		foreach ($navigation_terms as $navigation_term) {
			wp_delete_term($navigation_term[0], $navigation_term[1]);
		}
	}
	if ($test_id && ! is_wp_error($test_id)) {
		wp_delete_post($test_id, true);
	}
	if ($draft_id && ! is_wp_error($draft_id)) {
		wp_delete_post($draft_id, true);
	}
	if ($child_draft_id) {
		wp_delete_post($child_draft_id, true);
	}
	if ($old_draft_id && ! is_wp_error($old_draft_id)) {
		wp_delete_post($old_draft_id, true);
	}
	if ($new_draft_id) {
		wp_delete_post($new_draft_id, true);
	}
	$post = $original_post;
	$wiki->settings = $original_settings;
	$wp_query = $original_query;
	$_POST = $original_request;
	$_GET = $original_get;
	$_REQUEST = $original_request_vars;
	if (null === $original_origin) {
		unset($_SERVER['HTTP_ORIGIN']);
	} else {
		$_SERVER['HTTP_ORIGIN'] = $original_origin;
	}
	if (null === $original_cookie) {
		unset($_COOKIE['psource_wiki_email']);
	} else {
		$_COOKIE['psource_wiki_email'] = $original_cookie;
	}
}
