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
