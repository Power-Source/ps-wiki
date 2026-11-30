<?php

defined('ABSPATH') or die("Zugriff verweigert.");

class Wiki_Admin_Page_Settings {
	function __construct() {
		$this->maybe_save_settings();
		add_action('admin_menu', array(&$this, 'admin_menu'));
	}

	/**
	 * Fügt die Admin-Menüs hinzu
	 *
	 * @see		http://codex.wordpress.org/Adding_Administration_Menus
	 */
	function admin_menu() {
		$page = add_submenu_page('edit.php?post_type=psource_wiki', __('Wiki-Einstellungen', 'ps-wiki'), __('Wiki-Einstellungen', 'ps-wiki'), 'manage_options', 'psource_wiki', array(&$this, 'display_settings'));
	}

	function display_settings() {
		global $wiki;

		if ( ! current_user_can('manage_options') )
			wp_die(__('Du hast keine Berechtigung, auf diese Seite zuzugreifen', 'ps-wiki'));	//Bei ordnungsgemäßem Zugriff wird diese Meldung nicht angezeigt.

		if ( isset($_GET['psource_wiki_settings_saved']) && $_GET['psource_wiki_settings_saved'] == 1 )
			echo '<div class="updated fade"><p>'.__('Einstellungen gespeichert.', 'ps-wiki').'</p></div>';
		?>

		<div class="wrap">
			<h2><?php _e('Wiki-Einstellungen', 'ps-wiki'); ?></h2>
			<?php if ( $wiki->network->is_locked('review_edits') || $wiki->network->is_locked('review_separate') || $wiki->network->is_locked('allow_guest_creation') || $wiki->network->is_locked('autolink_enabled') || $wiki->network->is_locked('toc_auto') ) : ?>
				<p class="notice notice-info"><?php esc_html_e('Einige Einstellungen werden durch Netzwerkvorgaben verbindlich festgelegt.', 'ps-wiki'); ?></p>
			<?php endif; ?>
			<form method="post" action="edit.php?post_type=psource_wiki&amp;page=psource_wiki">

			<?php wp_nonce_field('wiki_save_settings', 'wiki_settings_nonce'); ?>

			<table class="form-table">
				<?php if ( is_multisite() ) : ?>
				<tr valign="top">
					<th scope="row"><label for="psource_wiki-network_listing_public"><?php esc_html_e('Öffentliche Netzwerkübersicht', 'ps-wiki'); ?></label></th>
					<td>
						<input type="checkbox" id="psource_wiki-network_listing_public" name="wiki[network_listing_public]" value="1" <?php checked($wiki->get_setting('network_listing_public', 0), 1); ?> />
						<span class="description"><?php esc_html_e('Erlaube die öffentliche Anzeige der Titel veröffentlichter, nicht passwortgeschützter Wikis dieser Website auf der zentralen Netzwerkwebsite. Nur aktivieren, wenn diese Titel für alle öffentlich sein dürfen. Leseschutz durch andere Plugins wird nicht vollständig erkannt.', 'ps-wiki'); ?></span>
					</td>
				</tr>
				<tr valign="top">
					<th scope="row"><label for="psource_wiki-network_member_search"><?php esc_html_e('Netzwerksuche für Mitglieder', 'ps-wiki'); ?></label></th>
					<td>
						<input type="checkbox" id="psource_wiki-network_member_search" name="wiki[network_member_search]" value="1" <?php checked($wiki->get_setting('network_member_search', 0), 1); ?> />
						<span class="description"><?php esc_html_e('Erlaubt angemeldeten Website-Mitgliedern, veröffentlichte und private Wikis dieser Website über die zentrale Netzwerksuche zu finden. Bei netzwerkweitem PS-Mitgliedschaften-Schutz können auch berechtigte Netzwerkmitglieder ohne Website-Mitgliedschaft veröffentlichte Wikis finden. Andere Leseschutz-Plugins müssen read_post oder die Wiki-Suchabfrage prüfen. Für das Add-on für spezielle Seiten ist eine aktuelle Version von PS Mitgliedschaften erforderlich. Passwortgeschützte Wikis bleiben ausgeschlossen.', 'ps-wiki'); ?></span>
					</td>
				</tr>
				<?php endif; ?>
				<?php if ( ! function_exists('classicpress_version') ) : ?>
				<tr valign="top">
					<th scope="row"><label for="psource_wiki-block_editor_enabled"><?php esc_html_e('Blockeditor und REST-API', 'ps-wiki'); ?></label></th>
					<td>
						<input type="checkbox" id="psource_wiki-block_editor_enabled" name="wiki[block_editor_enabled]" value="1" <?php checked($wiki->get_setting('block_editor_enabled', 0), 1); ?> />
						<span class="description"><?php esc_html_e('Aktiviert den WordPress-Blockeditor und die REST-API für Wikis und deren Kategorien und Tags. Backend- und REST-Änderungen unterliegen nicht der Frontend-Freigabe.', 'ps-wiki'); ?></span>
					</td>
				</tr>
				<?php endif; ?>
				<tr valign="top">
					<th scope="row"><label for="psource_wiki-review_edits"><?php _e('Änderungen vor Veröffentlichung prüfen', 'ps-wiki'); ?></label></th>
					<td>
						<input type="checkbox" id="psource_wiki-review_edits" name="wiki[review_edits]" value="1" <?php checked($wiki->get_setting('review_edits', 0), 1); disabled($wiki->network->is_locked('review_edits')); ?> />
						<span class="description"><?php _e('Änderungen an veröffentlichten Wikis aus dem Frontend werden zur Prüfung eingereicht. Die bisherige Seite bleibt sichtbar.', 'ps-wiki'); ?></span>
					</td>
				</tr>
				<tr valign="top">
					<th scope="row"><label for="psource_wiki-review_separate"><?php esc_html_e('Eigenes Recht für Wiki-Freigaben', 'ps-wiki'); ?></label></th>
					<td>
						<input type="checkbox" id="psource_wiki-review_separate" name="wiki[review_separate]" value="1" <?php checked($wiki->get_setting('review_separate', 0), 1); disabled($wiki->network->is_locked('review_separate')); ?> />
						<span class="description"><?php esc_html_e('Nur ausgewählte Rollen dürfen Änderungsvorschläge freigeben oder ablehnen. Zusätzlich benötigen sie Bearbeitungsrechte für die jeweilige Seite. Administratoren und Superadministratoren bleiben berechtigt. Ohne diese Option gilt das Veröffentlichungsrecht.', 'ps-wiki'); ?></span>
					</td>
				</tr>
				<tr valign="top">
					<th scope="row"><?php esc_html_e('Rollen für Wiki-Freigaben', 'ps-wiki'); ?></th>
					<td>
						<input type="hidden" name="wiki_review_roles_present" value="1" />
						<?php foreach ( get_editable_roles() as $role_key => $role ) : $role_obj = get_role($role_key); ?>
							<label><input type="checkbox" name="wiki_review_roles[<?php echo esc_attr($role_key); ?>]" value="1" <?php checked($role_obj && $role_obj->has_cap('review_wikis')); ?> /> <?php echo esc_html(translate_user_role($role['name'])); ?></label><br />
						<?php endforeach; ?>
					</td>
				</tr>
				<tr valign="top">
					<th scope="row"><label for="psource_wiki-allow_guest_creation"><?php esc_html_e('Eigenständige Wikis für alle', 'ps-wiki'); ?></label></th>
					<td>
						<input type="checkbox" id="psource_wiki-allow_guest_creation" name="wiki[allow_guest_creation]" value="1" <?php checked($wiki->get_setting('allow_guest_creation', 0), 1); disabled($wiki->network->is_locked('allow_guest_creation')); ?> />
						<span class="description"><?php esc_html_e('Auch Gäste dürfen neue Wikis ohne übergeordnete Seite einreichen. Ohne Veröffentlichungsrecht werden sie zur Prüfung vorgemerkt. Andernfalls dürfen nur Benutzer mit Beitragsbearbeitungsrecht eigenständige Wikis erstellen.', 'ps-wiki'); ?></span>
					</td>
				</tr>
				<tr valign="top">
					<th scope="row"><label for="psource_wiki-toc_auto"><?php _e('Inhaltsverzeichnis automatisch einfügen', 'ps-wiki'); ?></label></th>
					<td>
						<input type="checkbox" id="psource_wiki-toc_auto" name="wiki[toc_auto]" value="1" <?php checked($wiki->get_setting('toc_auto', 0), 1); disabled($wiki->network->is_locked('toc_auto')); ?> />
						<span class="description"><?php _e('Fügt am Anfang jeder Wiki-Seite automatisch ein Inhaltsverzeichnis (H2/H3) ein. Alternativ kannst du den Shortcode [ps_wiki_toc] an beliebiger Stelle nutzen.', 'ps-wiki'); ?></span>
					</td>
				</tr>
				<tr valign="top">
					<th scope="row"><label for="psource_wiki-autolink_enabled"><?php _e('Automatische Wiki-Verlinkung', 'ps-wiki'); ?></label></th>
					<td>
						<input type="checkbox" id="psource_wiki-autolink_enabled" name="wiki[autolink_enabled]" value="1" <?php checked($wiki->get_setting('autolink_enabled', 1), 1); disabled($wiki->network->is_locked('autolink_enabled')); ?> />
						<span class="description"><?php _e('Verwende [[Seitentitel]] im Text, um automatisch auf andere Wiki-Seiten zu verlinken. Beispiel: [[Wiki 1]] verlinkt auf die Seite "Wiki 1".', 'ps-wiki'); ?></span>
					</td>
				</tr>
				<tr valign="top">
					<th><label for="psource_wiki-slug"><?php _e('Wiki Slug', 'ps-wiki'); ?></label> </th>
					<td> /<input type="text" size="20" id="psource_wiki-slug" name="wiki[slug]" value="<?php echo $wiki->get_setting('slug'); ?>" /></td>
				</tr>
				   <tr valign="top">
					   <th><label for="psource_wiki-display_mode"><?php _e('Darstellung', 'ps-wiki'); ?></label></th>
					   <td>
						   <select id="psource_wiki-display_mode" name="wiki[display_mode]">
							   <option value="list" <?php selected($wiki->get_setting('display_mode'), 'list'); ?>><?php _e('Liste', 'ps-wiki'); ?></option>
							   <option value="grid" <?php selected($wiki->get_setting('display_mode'), 'grid'); ?>><?php _e('Grid', 'ps-wiki'); ?></option>
						   </select>
					   </td>
				   </tr>
				   <tr valign="top">
					   <th><label for="psource_wiki-excerpt_type"><?php _e('Auszugslänge', 'ps-wiki'); ?></label></th>
					   <td>
						   <input type="number" min="5" max="500" id="psource_wiki-excerpt_length" name="wiki[excerpt_length]" value="<?php echo esc_attr($wiki->get_setting('excerpt_length', 30)); ?>" style="width:60px;" />
						   <select id="psource_wiki-excerpt_type" name="wiki[excerpt_type]">
							   <option value="words" <?php selected($wiki->get_setting('excerpt_type', 'words'), 'words'); ?>><?php _e('Wörter', 'ps-wiki'); ?></option>
							   <option value="chars" <?php selected($wiki->get_setting('excerpt_type', 'words'), 'chars'); ?>><?php _e('Zeichen', 'ps-wiki'); ?></option>
						   </select>
						   <span class="description"><?php _e('Wie lang sollen die Auszüge in Listen und Grid sein?', 'ps-wiki'); ?></span>
					   </td>
				   </tr>
				<?php
				Wiki_Features::get_instance()->admin_page_settings(); ?>
			</table>
			<p class="submit">
			<input type="submit" class="button-primary" name="submit_settings" value="<?php _e('Änderungen speichern', 'ps-wiki') ?>" />
			</p>
		</form>
		<?php
	}

	function maybe_save_settings() {
		global $wiki;

		if ( isset($_POST['wiki_settings_nonce']) ) {
			if ( ! current_user_can('manage_options') ) {
				wp_die(__('Du hast keine Berechtigung, diese Einstellungen zu ändern.', 'ps-wiki'));
			}
			check_admin_referer('wiki_save_settings', 'wiki_settings_nonce');

			$local_settings = (array) get_option('wiki_settings');
			$wiki->settings = $local_settings;
			$posted_wiki = ( isset($_POST['wiki']) && is_array($_POST['wiki']) ) ? $_POST['wiki'] : array();

			$new_slug = isset($posted_wiki['slug']) ? untrailingslashit($posted_wiki['slug']) : $wiki->get_setting('slug');

			if ( $wiki->get_setting('slug') != $new_slug )
				update_option('wiki_flush_rewrites', 1);

					$wiki->settings['slug'] = $new_slug;
					// Darstellung speichern

						$wiki->settings['display_mode'] = isset($posted_wiki['display_mode']) && in_array($posted_wiki['display_mode'], array('list','grid')) ? $posted_wiki['display_mode'] : 'list';
						$wiki->settings['excerpt_length'] = isset($posted_wiki['excerpt_length']) ? max(5, intval($posted_wiki['excerpt_length'])) : 30;
						$wiki->settings['excerpt_type'] = isset($posted_wiki['excerpt_type']) && in_array($posted_wiki['excerpt_type'], array('words','chars')) ? $posted_wiki['excerpt_type'] : 'words';
						$wiki->settings['autolink_enabled'] = isset($posted_wiki['autolink_enabled']) ? 1 : 0;
						$wiki->settings['toc_auto'] = isset($posted_wiki['toc_auto']) ? 1 : 0;
						$wiki->settings['review_edits'] = isset($posted_wiki['review_edits']) ? 1 : 0;
						$wiki->settings['review_separate'] = isset($posted_wiki['review_separate']) ? 1 : 0;
						$wiki->settings['allow_guest_creation'] = isset($posted_wiki['allow_guest_creation']) ? 1 : 0;
						if ( ! function_exists('classicpress_version') ) {
							$wiki->settings['block_editor_enabled'] = isset($posted_wiki['block_editor_enabled']) ? 1 : 0;
						}
						if ( is_multisite() ) {
							$wiki->settings['network_listing_public'] = isset($posted_wiki['network_listing_public']) ? 1 : 0;
							$wiki->settings['network_member_search'] = isset($posted_wiki['network_member_search']) ? 1 : 0;
						}
						$wiki->settings = apply_filters('wiki_save_settings', $wiki->settings, $posted_wiki);
						$wiki->settings = $wiki->network->preserve_locked($local_settings, $wiki->settings);

			update_option('wiki_settings', $wiki->settings);

			if ( !function_exists('get_editable_roles') )
				require_once ABSPATH . 'wp-admin/includes/user.php';
			$roles = get_editable_roles();

			foreach ( $roles as $role_key => $role ) {
				$role_obj = get_role($role_key);

				if ( isset($_POST['edit_wiki_privileges'][$role_key]) )
					$role_obj->add_cap('edit_wiki_privileges');
				else
					$role_obj->remove_cap('edit_wiki_privileges');
				if ( isset($_POST['wiki_review_roles_present']) ) {
					$review_allowed = isset($_POST['wiki_review_roles'][$role_key]);
					if ( $review_allowed )
						$role_obj->add_cap('review_wikis');
					else
						$role_obj->remove_cap('review_wikis');
					if ( (bool) $role_obj->has_cap('review_wikis') !== $review_allowed ) {
						wp_die(esc_html__('Die Freigaberechte konnten nicht vollständig gespeichert werden. Bitte prüfe die Rolleneinstellungen.', 'ps-wiki'));
					}
				}
			}
			
			wp_redirect('edit.php?post_type=psource_wiki&page=psource_wiki&psource_wiki_settings_saved=1');
			exit;
		}
	}
}

new Wiki_Admin_Page_Settings();