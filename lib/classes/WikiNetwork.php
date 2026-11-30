<?php

class WikiNetwork {
	const OPTION = 'ps_wiki_network_policy';
	const CENTRAL_SITE_OPTION = 'ps_wiki_central_site';
	const BATCH_SIZE = 20;

	public function __construct() {
		add_action('network_admin_menu', array($this, 'admin_menu'));
		add_action('admin_post_ps_wiki_network_settings', array($this, 'save'));
		add_action('admin_post_ps_wiki_network_setup', array($this, 'handle_setup'));
		add_action('admin_post_ps_wiki_network_directory', array($this, 'save_directory'));
		add_shortcode('ps_wiki_network', array($this, 'render_directory'));
		add_shortcode('ps_wiki_member_search', array($this, 'render_member_search'));
		add_action('wp_ajax_ps_wiki_member_sites', array($this, 'ajax_member_sites'));
		add_action('wp_ajax_nopriv_ps_wiki_member_sites', array($this, 'ajax_member_login'));
		add_action('wp_ajax_ps_wiki_member_query', array($this, 'ajax_member_query'));
		add_action('wp_ajax_nopriv_ps_wiki_member_query', array($this, 'ajax_source_login'));
	}

	public function fields() {
		return array(
			'review_edits' => __('Änderungen vor Veröffentlichung prüfen', 'ps-wiki'),
			'review_separate' => __('Eigenes Recht für Wiki-Freigaben verwenden', 'ps-wiki'),
			'allow_guest_creation' => __('Erstellung eigenständiger Wikis für alle erlauben', 'ps-wiki'),
			'autolink_enabled' => __('Automatische Wiki-Verlinkung', 'ps-wiki'),
			'toc_auto' => __('Inhaltsverzeichnis automatisch einfügen', 'ps-wiki'),
		);
	}

	public function policies() {
		if ( ! is_multisite() ) {
			return array();
		}
		$site = get_site(get_current_blog_id());
		$network_id = $site ? $site->network_id : get_current_network_id();
		$stored = get_network_option($network_id, self::OPTION, array());
		$policies = array();
		if ( ! is_array($stored) ) {
			return $policies;
		}
		foreach ( $this->fields() as $key => $label ) {
			if ( isset($stored[$key]) && is_array($stored[$key])
				&& isset($stored[$key]['value']) && in_array($stored[$key]['value'], array(0, 1, '0', '1'), true) ) {
				$policies[$key] = array(
					'value' => (int) $stored[$key]['value'],
					'locked' => ! empty($stored[$key]['locked']),
				);
			}
		}
		return $policies;
	}

	public function defaults($defaults) {
		foreach ( $this->policies() as $key => $policy ) {
			$defaults[$key] = $policy['value'];
		}
		return $defaults;
	}

	public function effective($settings) {
		foreach ( $this->policies() as $key => $policy ) {
			if ( $policy['locked'] || ! array_key_exists($key, $settings) ) {
				$settings[$key] = $policy['value'];
			}
		}
		return $settings;
	}

	public function is_locked($key) {
		$policies = $this->policies();
		return isset($policies[$key]) && $policies[$key]['locked'];
	}

	public function preserve_locked($previous, $updated) {
		foreach ( $this->policies() as $key => $policy ) {
			if ( $policy['locked'] ) {
				if ( array_key_exists($key, $previous) ) {
					$updated[$key] = $previous[$key];
				} else {
					unset($updated[$key]);
				}
			}
		}
		return $updated;
	}

	public function is_network_active($network_id) {
		$active_plugins = get_network_option($network_id, 'active_sitewide_plugins', array());
		return is_array($active_plugins) && isset($active_plugins[plugin_basename(Wiki::get_instance()->plugin_dir . 'wiki.php')]);
	}

	public function admin_menu() {
		add_submenu_page('settings.php', __('Wiki-Netzwerkvorgaben', 'ps-wiki'), __('Wiki', 'ps-wiki'), 'manage_network_options', 'ps_wiki_network', array($this, 'display'));
	}

	public function display() {
		if ( ! current_user_can('manage_network_options') ) {
			wp_die(esc_html__('Du darfst die Netzwerkvorgaben nicht verwalten.', 'ps-wiki'));
		}
		$policies = $this->policies();
		echo '<div class="wrap"><h1>' . esc_html__('Wiki-Netzwerkvorgaben', 'ps-wiki') . '</h1>';
		echo '<p>' . esc_html__('Vorgaben gelten für neue Websites und für fehlende lokale Einstellungen. Gesperrte Werte gelten verbindlich für alle Websites und überschreiben deren lokale Einstellung, ohne sie zu löschen.', 'ps-wiki') . '</p>';
		if ( isset($_GET['updated']) && '1' === $_GET['updated'] ) {
			echo '<div class="notice notice-success"><p>' . esc_html__('Netzwerkvorgaben gespeichert.', 'ps-wiki') . '</p></div>';
		}
		if ( isset($_GET['directory_saved']) && '1' === $_GET['directory_saved'] ) {
			echo '<div class="notice notice-success"><p>' . esc_html__('Die Einstellung für die Netzwerkübersicht wurde gespeichert.', 'ps-wiki') . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
		wp_nonce_field('ps_wiki_network_settings');
		echo '<input type="hidden" name="action" value="ps_wiki_network_settings" /><table class="form-table"><tbody>';
		foreach ( $this->fields() as $key => $label ) {
			$value = isset($policies[$key]) ? (string) $policies[$key]['value'] : 'inherit';
			echo '<tr><th scope="row"><label for="ps-wiki-network-' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td>';
			echo '<select id="ps-wiki-network-' . esc_attr($key) . '" name="policy[' . esc_attr($key) . '][value]">';
			echo '<option value="inherit"' . selected($value, 'inherit', false) . '>' . esc_html__('Keine Vorgabe', 'ps-wiki') . '</option>';
			echo '<option value="1"' . selected($value, '1', false) . '>' . esc_html__('Aktiviert', 'ps-wiki') . '</option>';
			echo '<option value="0"' . selected($value, '0', false) . '>' . esc_html__('Deaktiviert', 'ps-wiki') . '</option></select> ';
			echo '<label><input type="checkbox" name="policy[' . esc_attr($key) . '][locked]" value="1"' . checked(isset($policies[$key]) && $policies[$key]['locked'], true, false) . ' /> ' . esc_html__('Für Websites verbindlich sperren', 'ps-wiki') . '</label></td></tr>';
		}
		echo '</tbody></table>';
		submit_button();
		echo '</form>';
		$central_site = (int) get_network_option(get_current_network_id(), self::CENTRAL_SITE_OPTION, 0);
		echo '<hr /><h2>' . esc_html__('Zentrale Wiki-Übersicht', 'ps-wiki') . '</h2>';
		echo '<p>' . esc_html__('Optional zeigt eine Website eine Übersicht freigegebener öffentlicher Wiki-Titel aus diesem Netzwerk. Inhalte bleiben auf ihren ursprünglichen Websites. Die Website-Administratoren müssen die öffentliche Aufnahme jeweils ausdrücklich erlauben.', 'ps-wiki') . '</p>';
		echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
		wp_nonce_field('ps_wiki_network_directory');
		echo '<input type="hidden" name="action" value="ps_wiki_network_directory" />';
		echo '<label for="ps-wiki-central-site">' . esc_html__('Website-ID der zentralen Übersicht (0 = deaktiviert)', 'ps-wiki') . '</label> ';
		echo '<input type="number" min="0" name="central_site" id="ps-wiki-central-site" value="' . (int) $central_site . '" />';
		echo '<p>' . esc_html__('PS Multisite Index netzwerkweit aktivieren, den Beitragstyp psource_wiki zur Indizierung hinzufügen und den Index aufbauen. Anschließend auf der gewählten Website den Shortcode [ps_wiki_network] in eine Seite einfügen.', 'ps-wiki') . '</p>';
		echo '<p>' . esc_html__('Wichtig: Andere Ausgaben des Indexers können eigene Leseschutzregeln umgehen. Deren Sichtbarkeit muss separat geprüft werden.', 'ps-wiki') . '</p>';
		echo '<p>' . esc_html__('Für die separate Mitgliedersuche den Shortcode [ps_wiki_member_search] auf der gewählten Website einfügen. Jede Quell-Website muss die Suche ausdrücklich aktivieren und ihre Leseschutzregeln prüfen.', 'ps-wiki') . '</p>';
		submit_button(__('Übersicht speichern', 'ps-wiki'), 'secondary');
		echo '</form>';
		echo '<hr /><h2>' . esc_html__('Bestehende Websites einrichten', 'ps-wiki') . '</h2>';
		echo '<p>' . esc_html__('Nach der Netzwerkaktivierung können vorhandene Websites hier in kleinen Schritten eingerichtet oder aktualisiert werden. Bereits aktuelle Websites werden übersprungen; archivierte, gelöschte und als Spam markierte Websites werden nicht verändert.', 'ps-wiki') . '</p>';
		if ( ! $this->is_network_active(get_current_network_id()) ) {
			echo '<p>' . esc_html__('PS Wiki muss zuerst für dieses Netzwerk aktiviert werden.', 'ps-wiki') . '</p></div>';
			return;
		}
		$after = isset($_GET['setup_after']) && is_scalar($_GET['setup_after']) ? absint($_GET['setup_after']) : 0;
		$more = isset($_GET['setup_more']) && '1' === $_GET['setup_more'];
		if ( isset($_GET['setup_done']) ) {
			echo '<div class="notice notice-success"><p>' . esc_html($more
				? __('Ein Schritt wurde abgeschlossen. Fahre mit dem nächsten Schritt fort.', 'ps-wiki')
				: __('Die Einrichtung der vorhandenen Websites ist abgeschlossen.', 'ps-wiki')) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
		wp_nonce_field('ps_wiki_network_setup');
		echo '<input type="hidden" name="action" value="ps_wiki_network_setup" />';
		echo '<input type="hidden" name="after" value="' . (int) ($more ? $after : 0) . '" />';
		submit_button($more ? __('Nächsten Schritt ausführen', 'ps-wiki') : __('Einrichtung starten', 'ps-wiki'), 'secondary');
		echo '</form></div>';
	}

	public function save_directory() {
		if ( ! is_multisite() || ! current_user_can('manage_network_options') ) {
			wp_die(esc_html__('Du darfst die Netzwerkübersicht nicht verwalten.', 'ps-wiki'));
		}
		check_admin_referer('ps_wiki_network_directory');
		if ( ! isset($_POST['central_site']) || ! is_string($_POST['central_site']) || ! ctype_digit($_POST['central_site']) ) {
			wp_die(esc_html__('Bitte gib eine gültige Website-ID ein.', 'ps-wiki'));
		}
		$site_id = (int) $_POST['central_site'];
		$network_id = get_current_network_id();
		$site = $site_id ? get_site($site_id) : null;
		if ( $site_id && ( ! $site || (int) $site->network_id !== (int) $network_id || $site->deleted || $site->archived || $site->spam ) ) {
			wp_die(esc_html__('Die Website ist nicht verfügbar oder gehört nicht zu diesem Netzwerk.', 'ps-wiki'));
		}
		$result = update_network_option($network_id, self::CENTRAL_SITE_OPTION, $site_id);
		if ( false === $result && (int) get_network_option($network_id, self::CENTRAL_SITE_OPTION, 0) !== $site_id ) {
			wp_die(esc_html__('Die Netzwerkübersicht konnte nicht gespeichert werden.', 'ps-wiki'));
		}
		wp_safe_redirect(add_query_arg(array('page' => 'ps_wiki_network', 'directory_saved' => '1'), network_admin_url('settings.php')));
		exit;
	}

	public function render_directory() {
		global $wpdb;
		if ( ! is_multisite() || ! $this->is_network_active(get_current_network_id())
			|| (int) get_network_option(get_current_network_id(), self::CENTRAL_SITE_OPTION, 0) !== get_current_blog_id() ) {
			return '<p>' . esc_html__('Die zentrale Wiki-Übersicht ist auf dieser Website nicht aktiviert.', 'ps-wiki') . '</p>';
		}
		if ( ! function_exists('network_query_posts') ) {
			return '<p>' . esc_html__('PS Multisite Index ist nicht aktiv. Die Wiki-Übersicht ist nicht verfügbar.', 'ps-wiki') . '</p>';
		}
		$page = isset($_GET['ps_wiki_network_page']) && is_scalar($_GET['ps_wiki_network_page']) ? min(100000, max(1, absint($_GET['ps_wiki_network_page']))) : 1;
		$query = isset($_GET['ps_wiki_network_search']) && is_string($_GET['ps_wiki_network_search'])
			? mb_substr(trim(sanitize_text_field(wp_unslash($_GET['ps_wiki_network_search']))), 0, 100) : '';
		$limit = 20;
		$table = $wpdb->base_prefix . 'network_posts';
		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT n.ID, n.BLOG_ID FROM {$table} n INNER JOIN {$wpdb->blogs} b ON b.blog_id = n.BLOG_ID WHERE b.site_id = %d AND b.deleted = 0 AND b.archived = 0 AND b.spam = 0 AND b.mature = 0 AND n.post_type = %s AND n.post_status = %s AND n.post_password = '' AND (%s = '' OR n.post_title LIKE %s) ORDER BY n.post_date DESC, n.BLOG_ID ASC, n.ID DESC LIMIT %d OFFSET %d",
			get_current_network_id(), 'psource_wiki', 'publish', $query, '%' . $wpdb->esc_like($query) . '%', $limit + 1, ($page - 1) * $limit
		));
		if ( $wpdb->last_error ) {
			error_log('PS Wiki: Network index query failed: ' . $wpdb->last_error);
			return '<p>' . esc_html__('Der Wiki-Index konnte nicht abgerufen werden.', 'ps-wiki') . '</p>';
		}
		$more = count($rows) > $limit;
		$items = array();
		foreach ( array_slice($rows, 0, $limit) as $row ) {
			switch_to_blog((int) $row->BLOG_ID);
			try {
				$settings = (array) get_option('wiki_settings');
				$post = get_post((int) $row->ID);
				if ( empty($settings['network_listing_public']) || 'yes' !== get_option('postindexer_active', 'yes') || ! $post || 'psource_wiki' !== $post->post_type
					|| 'publish' !== $post->post_status || '' !== $post->post_password || ! $this->is_publicly_readable($post)
					|| ( '' !== $query && false === mb_stripos($post->post_title, $query) ) ) {
					continue;
				}
				// Rewrite structures are global and may still belong to the central site.
				$url = add_query_arg(array('post_type' => 'psource_wiki', 'p' => $post->ID), home_url('/'));
				$items[] = '<li><a href="' . esc_url($url) . '">' . esc_html($post->post_title) . '</a> – ' . esc_html(get_bloginfo('name')) . '</li>';
			} finally {
				restore_current_blog();
			}
		}
		$html = '<form role="search" method="get" class="ps-wiki-network-search"><label for="ps-wiki-network-search">' . esc_html__('Wiki-Titel im Netzwerk suchen', 'ps-wiki') . '</label> ';
		if ( is_page() && ! get_option('permalink_structure') ) {
			$html .= '<input type="hidden" name="page_id" value="' . (int) get_queried_object_id() . '" />';
		}
		$html .= '<input type="search" id="ps-wiki-network-search" name="ps_wiki_network_search" value="' . esc_attr($query) . '" maxlength="100" /> ';
		$html .= '<button type="submit">' . esc_html__('Suchen', 'ps-wiki') . '</button></form>';
		$html .= $items ? '<ul class="ps-wiki-network">' . implode('', $items) . '</ul>' : '<p>' . esc_html__('Auf dieser Seite der Übersicht sind keine freigegebenen Wiki-Titel vorhanden.', 'ps-wiki') . '</p>';
		$html .= '<nav class="ps-wiki-network-pagination">';
		if ( $page > 1 ) {
			$html .= '<a href="' . esc_url(add_query_arg('ps_wiki_network_page', $page - 1)) . '">' . esc_html__('Zurück', 'ps-wiki') . '</a> ';
		}
		if ( $more && $page < 100000 ) {
			$html .= '<a href="' . esc_url(add_query_arg('ps_wiki_network_page', $page + 1)) . '">' . esc_html__('Weiter', 'ps-wiki') . '</a>';
		}
		return $html . '</nav>';
	}

	private function is_publicly_readable($post) {
		// Public posts map to "read", which WordPress does not normally grant to anonymous users.
		$user = new WP_User(0);
		$caps = map_meta_cap('read_post', 0, $post->ID);
		$allcaps = apply_filters('user_has_cap', array('read' => true), $caps, array('read_post', 0, $post->ID), $user);
		foreach ( $caps as $cap ) {
			if ( empty($allcaps[$cap]) || 'do_not_allow' === $cap ) {
				return false;
			}
		}
		return true;
	}

	public function render_member_search() {
		if ( ! is_multisite() || ! $this->is_network_active(get_current_network_id())
			|| (int) get_network_option(get_current_network_id(), self::CENTRAL_SITE_OPTION, 0) !== get_current_blog_id() ) {
			return '<p>' . esc_html__('Die Netzwerk-Wiki-Suche ist auf dieser Website nicht aktiviert.', 'ps-wiki') . '</p>';
		}
		wp_enqueue_script('ps-wiki-member-search', plugins_url('js/wiki-network-search.js', Wiki::get_instance()->plugin_dir . 'wiki.php'), array(), '1.0', true);
		wp_localize_script('ps-wiki-member-search', 'PSWikiNetworkSearch', array(
			'unavailable' => __('Die Suche ist nicht verfügbar.', 'ps-wiki'),
			'loadingSite' => __('Die Quell-Website wird durchsucht …', 'ps-wiki'),
			'found' => __('Gefundene Wiki-Seiten:', 'ps-wiki'),
			'none' => __('In diesem Abschnitt wurden keine lesbaren Wiki-Seiten gefunden.', 'ps-wiki'),
			'invalidLink' => __('Die Quell-Website hat einen ungültigen Link geliefert.', 'ps-wiki'),
			'previousSection' => __('Vorheriger Abschnitt', 'ps-wiki'),
			'nextSection' => __('Nächsten Abschnitt prüfen', 'ps-wiki'),
			'sourceError' => __('Suche auf der Quell-Website:', 'ps-wiki'),
			'loadingSites' => __('Websites werden ermittelt …', 'ps-wiki'),
			'sitesFound' => __('Freigegebene Websites:', 'ps-wiki'),
			'noSites' => __('In diesem Abschnitt sind keine Websites für die Suche freigegeben.', 'ps-wiki'),
			'sitesNavigation' => __('Websites durchsuchen', 'ps-wiki'),
			'previousSites' => __('Vorherige Websites', 'ps-wiki'),
			'nextSites' => __('Weitere Websites', 'ps-wiki'),
			'invalidQuery' => __('Der Suchbegriff muss zwischen 2 und 100 Zeichen lang sein.', 'ps-wiki'),
		));
		$id = wp_unique_id('ps-wiki-network-member-');
		$html = '<div class="ps-wiki-member-search" data-endpoint="' . esc_url(admin_url('admin-ajax.php')) . '">';
		$html .= '<form><label for="' . esc_attr($id) . '">' . esc_html__('Wikis im Netzwerk durchsuchen', 'ps-wiki') . '</label> ';
		$html .= '<input id="' . esc_attr($id) . '" type="search" minlength="2" maxlength="100" required /> ';
		$html .= '<button type="submit">' . esc_html__('Suchen', 'ps-wiki') . '</button></form>';
		$html .= '<p>' . esc_html__('Nur angemeldete Mitglieder und ausdrücklich freigegebene Websites werden berücksichtigt. Jede Quell-Website prüft die Leserechte selbst.', 'ps-wiki') . '</p>';
		$html .= '<noscript>' . esc_html__('Für diese Suche ist JavaScript erforderlich.', 'ps-wiki') . '</noscript>';
		return $html . '<div class="ps-wiki-member-results" aria-live="polite"></div></div>';
	}

	public function member_sites($page) {
		global $wpdb;
		if ( ! is_multisite() || ! $this->is_network_active(get_current_network_id())
			|| (int) get_network_option(get_current_network_id(), self::CENTRAL_SITE_OPTION, 0) !== get_current_blog_id() ) {
			return new WP_Error('wiki_member_search_disabled', __('Die Netzwerk-Wiki-Suche ist hier nicht aktiviert.', 'ps-wiki'));
		}
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return new WP_Error('wiki_member_login_required', __('Bitte melde dich für die Netzwerk-Wiki-Suche an.', 'ps-wiki'));
		}
		$args = array(
			'network_id' => get_current_network_id(), 'number' => 21,
			'offset' => (max(1, (int) $page) - 1) * 20,
			'orderby' => 'id', 'order' => 'ASC',
			'deleted' => 0, 'archived' => 0, 'spam' => 0, 'mature' => 0,
		);
		$network_member = $this->has_network_membership();
		if ( is_wp_error($network_member) ) {
			return $network_member;
		}
		if ( ! is_super_admin($user_id) && ! $network_member ) {
			$blogs = get_blogs_of_user($user_id, true);
			$ids = array_map('intval', array_keys($blogs));
			if ( ! $ids ) {
				return array('sites' => array(), 'more' => false);
			}
			$args['site__in'] = $ids;
		}
		$sites = get_sites($args);
		if ( $wpdb->last_error ) {
			error_log('PS Wiki: Member site query failed: ' . $wpdb->last_error);
			return new WP_Error('wiki_member_sites_failed', __('Die Websites konnten nicht abgerufen werden.', 'ps-wiki'));
		}
		$results = array();
		foreach ( array_slice($sites, 0, 20) as $site ) {
			$site_id = (int) $site->blog_id;
			$settings = (array) get_blog_option($site_id, 'wiki_settings', array());
			if ( empty($settings['network_member_search']) || ( ! is_super_admin($user_id) && ! $network_member && ! is_user_member_of_blog($user_id, $site_id) ) ) {
				continue;
			}
			$results[] = array(
				'name' => get_blog_option($site_id, 'blogname'),
				'endpoint' => get_admin_url($site_id, 'admin-ajax.php'),
			);
		}
		return array('sites' => $results, 'more' => count($sites) > 20);
	}

	public function member_results($query, $page) {
		global $wpdb;
		if ( ! is_multisite() ) {
			return new WP_Error('wiki_member_search_forbidden', __('Diese Website ist für die Netzwerk-Wiki-Suche nicht verfügbar.', 'ps-wiki'));
		}
		$site = get_site(get_current_blog_id());
		$settings = (array) get_option('wiki_settings');
		$user_id = get_current_user_id();
		$network_member = $this->has_network_membership();
		if ( is_wp_error($network_member) ) {
			return $network_member;
		}
		if ( ! $site || $site->deleted || $site->archived || $site->spam || $site->mature
			|| ! $this->is_network_active($site->network_id) || empty($settings['network_member_search'])
			|| ! $user_id || ( ! is_super_admin($user_id) && ! $network_member && ! is_user_member_of_blog($user_id, $site->blog_id) ) ) {
			return new WP_Error('wiki_member_search_forbidden', __('Diese Website ist für die Netzwerk-Wiki-Suche nicht verfügbar.', 'ps-wiki'));
		}
		if ( class_exists('MS_Plugin') && ( ! is_callable(array('MS_Plugin', 'is_enabled')) || MS_Plugin::is_enabled() ) ) {
			if ( ! class_exists('MS_Model_Member') || ! class_exists('MS_Model_Addon')
				|| ! is_callable(array('MS_Model_Member', 'get_current_member'))
				|| ! is_callable(array('MS_Model_Addon', 'is_enabled'))
				|| ! defined('MS_Model_Addon::ADDON_SPECIAL_PAGES')
				|| ! did_action('ms_init_done') ) {
				return new WP_Error('wiki_member_search_membership_unsupported', __('Die Leserechte von PS Mitgliedschaften können auf dieser Website nicht sicher geprüft werden.', 'ps-wiki'));
			}
			if ( MS_Model_Addon::is_enabled(MS_Model_Addon::ADDON_SPECIAL_PAGES)
				&& ( ! class_exists('MS_Model_Membership') || ! method_exists('MS_Model_Membership', 'has_access_to_singular_post')
					|| ! class_exists('MS_Rule_Special_Model') || ! method_exists('MS_Rule_Special_Model', 'has_access_for_singular_post') ) ) {
				return new WP_Error('wiki_member_search_membership_unsupported', __('Für die Netzwerksuche mit speziellen Seiten muss PS Mitgliedschaften aktualisiert werden.', 'ps-wiki'));
			}
		}
		$query = trim($query);
		if ( mb_strlen($query) < 2 || mb_strlen($query) > 100 ) {
			return new WP_Error('wiki_member_search_query', __('Der Suchbegriff muss zwischen 2 und 100 Zeichen lang sein.', 'ps-wiki'));
		}
		$posts = get_posts(array(
			'post_type' => 'psource_wiki', 'post_status' => array('publish', 'private'),
			'has_password' => false, 's' => $query, 'posts_per_page' => 30,
			'paged' => min(10000, max(1, (int) $page)), 'orderby' => array('date' => 'DESC', 'ID' => 'DESC'),
			'no_found_rows' => true, 'suppress_filters' => false,
		));
		if ( $wpdb->last_error ) {
			error_log('PS Wiki: Member search query failed: ' . $wpdb->last_error);
			return new WP_Error('wiki_member_query_failed', __('Die Quell-Website konnte nicht durchsucht werden.', 'ps-wiki'));
		}
		$items = array();
		foreach ( $posts as $post ) {
			$membership_access = $this->membership_can_read($post);
			if ( is_wp_error($membership_access) ) {
				return $membership_access;
			}
			$user = wp_get_current_user();
			if ( $network_member && ! is_user_member_of_blog($user_id, $site->blog_id) && 'publish' === $post->post_status
				&& ! array_key_exists('read', $user->allcaps) ) {
				$user = clone $user;
				$user->allcaps['read'] = true;
			}
			if ( '' === $post->post_password && $membership_access && $user->has_cap('read_post', $post->ID) ) {
				$items[] = array('title' => $post->post_title, 'url' => get_permalink($post));
			}
		}
		return $items;
	}

	private function has_network_membership() {
		if ( ! get_current_user_id() || ! class_exists('MS_Plugin') ) {
			return false;
		}
		if ( ! is_callable(array('MS_Plugin', 'is_enabled')) ) {
			return new WP_Error('wiki_member_search_membership_unsupported', __('Die Leserechte von PS Mitgliedschaften können nicht sicher geprüft werden.', 'ps-wiki'));
		}
		if ( ! MS_Plugin::is_enabled() ) {
			return false;
		}
		if ( ! is_callable(array('MS_Plugin', 'is_network_wide')) || ! class_exists('MS_Model_Member')
			|| ! is_callable(array('MS_Model_Member', 'get_current_member')) || ! did_action('ms_init_done') ) {
			return new WP_Error('wiki_member_search_membership_unsupported', __('Die Leserechte von PS Mitgliedschaften können nicht sicher geprüft werden.', 'ps-wiki'));
		}
		if ( ! MS_Plugin::is_network_wide() ) {
			return false;
		}
		$member = MS_Model_Member::get_current_member();
		if ( ! is_object($member) || ! is_array($member->subscriptions) ) {
			return new WP_Error('wiki_member_search_membership_unsupported', __('Die Mitgliedschaft konnte nicht geprüft werden.', 'ps-wiki'));
		}
		foreach ( $member->subscriptions as $subscription ) {
			$membership = $subscription->get_membership();
			if ( ! $subscription->is_base() && $membership->active && $member->has_membership($subscription->membership_id) ) {
				return true;
			}
		}
		return false;
	}

	private function membership_can_read($post) {
		if ( ! class_exists('MS_Plugin') || ! MS_Plugin::is_enabled() ) {
			return true;
		}
		$member = MS_Model_Member::get_current_member();
		if ( ! is_object($member) ) {
			return new WP_Error('wiki_member_search_membership_unsupported', __('Die Leserechte von PS Mitgliedschaften konnten nicht geprüft werden.', 'ps-wiki'));
		}
		if ( $member->is_normal_admin() ) {
			return true;
		}
		if ( ! is_array($member->subscriptions) || ! $member->subscriptions ) {
			return new WP_Error('wiki_member_search_membership_unsupported', __('Die Leserechte von PS Mitgliedschaften konnten nicht geprüft werden.', 'ps-wiki'));
		}
		$info = array('has_access' => null, 'is_admin' => false, 'memberships' => array(), 'url' => get_permalink($post));
		foreach ( $member->subscriptions as $subscription ) {
			if ( ! $member->has_membership($subscription->membership_id) ) {
				continue;
			}
			if ( ! $subscription->is_base() ) {
				$info['memberships'][] = $subscription->membership_id;
			}
			if ( true !== $info['has_access'] ) {
				$membership = $subscription->get_membership();
				$access = MS_Model_Addon::is_enabled(MS_Model_Addon::ADDON_SPECIAL_PAGES)
					? $membership->has_access_to_singular_post($post->ID)
					: $membership->has_access_to_current_page($post->ID);
				if ( null !== $access ) {
					$info['has_access'] = $access;
				}
			}
		}
		if ( null === $info['has_access'] ) {
			$info['has_access'] = true;
		}
		if ( ! $info['memberships'] ) {
			$info['memberships'][] = 0;
		}
		$info = apply_filters('ms_model_plugin_get_access_info', $info);
		if ( ! is_array($info) || ! isset($info['has_access']) || ! is_bool($info['has_access']) ) {
			return new WP_Error('wiki_member_search_membership_unsupported', __('Die Leserechte von PS Mitgliedschaften konnten nicht geprüft werden.', 'ps-wiki'));
		}
		return $info['has_access'];
	}

	public function ajax_member_sites() {
		$this->member_no_cache();
		$page = isset($_GET['page']) && is_scalar($_GET['page']) ? min(10000, max(1, absint($_GET['page']))) : 1;
		$result = $this->member_sites($page);
		if ( is_wp_error($result) ) {
			wp_send_json_error($result->get_error_message(), 403);
		}
		wp_send_json_success($result);
	}

	public function ajax_member_login() {
		$this->member_no_cache();
		wp_send_json_error(__('Bitte melde dich für die Netzwerk-Wiki-Suche an.', 'ps-wiki'), 401);
	}

	private function source_cors() {
		$this->member_no_cache();
		if ( ! is_multisite() ) {
			return false;
		}
		if ( empty($_SERVER['HTTP_ORIGIN']) ) {
			return true;
		}

		$central_id = (int) get_network_option(get_current_network_id(), self::CENTRAL_SITE_OPTION, 0);
		$central = $central_id ? get_site($central_id) : null;
		if ( ! $central || (int) $central->network_id !== (int) get_current_network_id() || $central->deleted || $central->archived || $central->spam ) {
			return false;
		}
		$url = wp_parse_url(get_home_url($central_id, '/'));
		if ( empty($url['scheme']) || empty($url['host']) || ! in_array($url['scheme'], array('http', 'https'), true) ) {
			return false;
		}
		$origin = $url['scheme'] . '://' . $url['host'] . (isset($url['port']) ? ':' . $url['port'] : '');
		if ( ! hash_equals($origin, $_SERVER['HTTP_ORIGIN']) ) {
			return false;
		}
		header('Access-Control-Allow-Origin: ' . $origin);
		header('Access-Control-Allow-Credentials: true');
		header('Vary: Origin', false);
		return true;
	}

	private function member_no_cache() {
		add_filter('nocache_headers', array($this, 'member_cache_headers'), PHP_INT_MAX);
		nocache_headers();
		header('Vary: Cookie', false);
		header('X-Content-Type-Options: nosniff');
	}

	public function member_cache_headers($headers) {
		$headers['Cache-Control'] = 'private, no-store, max-age=0';
		return $headers;
	}

	public function ajax_member_query() {
		if ( ! $this->source_cors() ) {
			wp_send_json_error(__('Dieser Ursprung ist nicht zugelassen.', 'ps-wiki'), 403);
		}
		$query = isset($_GET['q']) && is_string($_GET['q']) ? sanitize_text_field(wp_unslash($_GET['q'])) : '';
		$page = isset($_GET['page']) && is_scalar($_GET['page']) ? min(10000, max(1, absint($_GET['page']))) : 1;
		$result = $this->member_results($query, $page);
		if ( is_wp_error($result) ) {
			wp_send_json_error($result->get_error_message(), 403);
		}
		wp_send_json_success($result);
	}

	public function ajax_source_login() {
		if ( ! $this->source_cors() ) {
			wp_send_json_error(__('Dieser Ursprung ist nicht zugelassen.', 'ps-wiki'), 403);
		}
		wp_send_json_error(__('Bitte melde dich auf der Quell-Website an.', 'ps-wiki'), 401);
	}

	public function setup_batch($network_id, $after, $limit = self::BATCH_SIZE) {
		global $wpdb;

		if ( ! $this->is_network_active($network_id) ) {
			return new WP_Error('wiki_network_inactive', __('PS Wiki muss zuerst für dieses Netzwerk aktiviert werden.', 'ps-wiki'));
		}
		$limit = min(self::BATCH_SIZE, max(1, (int) $limit));
		$ids = $wpdb->get_col($wpdb->prepare(
			"SELECT blog_id FROM {$wpdb->blogs} WHERE site_id = %d AND blog_id > %d AND deleted = 0 AND archived = 0 AND spam = 0 ORDER BY blog_id ASC LIMIT %d",
			$network_id,
			$after,
			$limit + 1
		));
		if ( $wpdb->last_error ) {
			return new WP_Error('wiki_network_query_failed', __('Die Websites konnten nicht abgerufen werden.', 'ps-wiki'));
		}
		$more = count($ids) > $limit;
		$ids = array_slice($ids, 0, $limit);
		$wiki = Wiki::get_instance();
		foreach ( $ids as $id ) {
			$after = (int) $id;
			$site = get_site((int) $id);
			if ( ! $site || (int) $site->network_id !== (int) $network_id || $site->deleted || $site->archived || $site->spam ) {
				continue;
			}
			switch_to_blog((int) $id);
			try {
				$success = $wiki->install();
			} finally {
				restore_current_blog();
			}
			if ( ! $success ) {
				return new WP_Error('wiki_network_site_failed', sprintf(__('Website %d konnte nicht eingerichtet werden. Bitte prüfe das Fehlerprotokoll und versuche diesen Schritt erneut.', 'ps-wiki'), $id));
			}
		}
		return array('after' => $after, 'more' => $more);
	}

	public function handle_setup() {
		if ( ! is_multisite() || ! current_user_can('manage_network_options') ) {
			wp_die(esc_html__('Du darfst die Netzwerkeinrichtung nicht ausführen.', 'ps-wiki'));
		}
		check_admin_referer('ps_wiki_network_setup');
		$after = isset($_POST['after']) && is_scalar($_POST['after']) ? absint($_POST['after']) : 0;
		$result = $this->setup_batch(get_current_network_id(), $after);
		if ( is_wp_error($result) ) {
			wp_die(esc_html($result->get_error_message()), '', array('back_link' => true));
		}
		wp_safe_redirect(add_query_arg(array(
			'page' => 'ps_wiki_network',
			'setup_done' => '1',
			'setup_after' => $result['after'],
			'setup_more' => $result['more'] ? '1' : '0',
		), network_admin_url('settings.php')));
		exit;
	}

	public function save() {
		if ( ! is_multisite() || ! current_user_can('manage_network_options') ) {
			wp_die(esc_html__('Du darfst die Netzwerkvorgaben nicht verwalten.', 'ps-wiki'));
		}
		check_admin_referer('ps_wiki_network_settings');
		$posted = isset($_POST['policy']) && is_array($_POST['policy']) ? wp_unslash($_POST['policy']) : array();
		$policies = array();
		foreach ( $this->fields() as $key => $label ) {
			$value = isset($posted[$key]['value']) && is_string($posted[$key]['value']) ? $posted[$key]['value'] : 'inherit';
			if ( ! in_array($value, array('inherit', '0', '1'), true) ) {
				wp_die(esc_html__('Eine Netzwerkvorgabe ist ungültig.', 'ps-wiki'));
			}
			if ( 'inherit' !== $value ) {
				$policies[$key] = array('value' => (int) $value, 'locked' => ! empty($posted[$key]['locked']));
			}
		}
		$network_id = get_current_network_id();
		$result = update_network_option($network_id, self::OPTION, $policies);
		if ( false === $result && get_network_option($network_id, self::OPTION, array()) !== $policies ) {
			wp_die(esc_html__('Die Netzwerkvorgaben konnten nicht gespeichert werden.', 'ps-wiki'));
		}
		wp_safe_redirect(add_query_arg(array('page' => 'ps_wiki_network', 'updated' => '1'), network_admin_url('settings.php')));
		exit;
	}
}
