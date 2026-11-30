<?php
/*
Plugin Name: PS Wiki
Plugin URI: https://psource.eimen.net/wiki/ps-wiki-dokumentation/
Description: Arbeitet gemeinsam an Inhalten, diskutiert, nutzt Crowdsourcing und erstellt bessere Inhalte – mit PS Wiki.
Author: PSOURCE
Version: 1.0.6
Author URI: https://psource.eimen.net/
Text Domain: ps-wiki
*/


require_once dirname(__FILE__) . '/lib/classes/WikiNotifications.php';
require_once dirname(__FILE__) . '/lib/classes/WikiReview.php';
require_once dirname(__FILE__) . '/lib/classes/WikiNetwork.php';
require_once dirname(__FILE__) . '/lib/classes/WikiNavigation.php';

class Wiki {
    // ...existing code...
	var $version = '1.0.6';
    var $db_prefix = '';
    var $settings = array();
    var $slug_tags = 'tags';
    var $slug_categories = 'categories';
    var $plugin_dir = '';
    var $plugin_url = '';
    /**
     * Instanz der Benachrichtigungs-Klasse
     */
    var $notifications = null;
	var $reviews = null;
	var $network = null;
	var $navigation = null;
	var $last_review_id = 0;
	var $last_draft_token = '';

	/**
	 * Bezieht sich auf unsere einzelne Instanz der Klasse
	 *
	 * @since 1.2.5
	 * @access private
	 */

	private static $_instance = null;

	/**
	 * Ruft die einzelne Instanz der Klasse ab
	 *
	 * @since 1.2.5
	 * @access public
	 */

	public static function get_instance() {
		if ( is_null(self::$_instance) ) {
			self::$_instance = new Wiki();
		}
		return self::$_instance;
	}

	/**
	 * Konstruktorfunktion
	 *
	 * @since 1.2.5
	 * @access private
	 */

	   private function __construct() {
		   $this->init_vars();
		   $this->notifications = new WikiNotifications($this);
		   $this->reviews = new WikiReview($this);
		   $this->network = new WikiNetwork();
		   $this->navigation = new WikiNavigation();
		   add_action('init', array(&$this, 'init'));
		   add_action('switch_blog', array($this, 'switch_blog'), 10, 3);
		   add_action('init', array(&$this, 'maybe_flush_rewrites'), 999);
		   add_action('template_redirect', array($this, 'prevent_editor_cache'), 0);
		   //add_action('current_screen', function(){ echo get_current_screen()->id; });
		   if ( function_exists('wp_initialize_site') ) {
			   add_action('wp_initialize_site', array($this, 'initialize_site'), 20, 2);
		   } else {
			   add_action('wpmu_new_blog', array(&$this, 'new_blog'), 10, 6);
		   }
		   add_action('admin_print_styles-settings_page_wiki', array(&$this, 'admin_styles'));
		   add_action('admin_print_scripts-settings_page_wiki', array(&$this, 'admin_scripts'));
		   add_action('add_meta_boxes_psource_wiki', array(&$this, 'meta_boxes') );
		   add_action('wp_insert_post', array(&$this, 'save_wiki_meta'), 10, 2 );
		   add_action('widgets_init', array(&$this, 'widgets_init'));
		   add_action('post_updated', array($this->notifications, 'send_notifications'), 50, 3);
		   add_filter('the_content', array(&$this, 'theme'), 999);  //auf wirklich niedrige Priorität gesetzt. Wir möchten, dass dies nach allen anderen Filtern ausgeführt wird, da es sonst zu unerwünschten Ausgaben kommen kann.
		   add_action('template_include', array(&$this, 'load_templates') );
		   add_filter('name_save_pre', array(&$this, 'name_save'));
		   add_filter('role_has_cap', array(&$this, 'role_has_cap'), 10, 3);
		   add_filter('user_has_cap', array(&$this, 'user_has_cap'), 10, 4);
		   add_filter('get_edit_post_link', array(&$this, 'get_edit_post_link'));
		   add_filter('comments_open', array(&$this, 'comments_open'), 10, 1);
		   add_filter('user_can_richedit', array(&$this, 'user_can_richedit'));
		   add_filter('wp_title', array(&$this, 'wp_title'), 10, 3);
		   add_filter('the_title', array(&$this, 'the_title'), 10, 2);
		   add_filter('404_template', array(&$this, 'not_found_template'));
		   add_action('pre_get_posts', array( &$this, 'pre_get_posts'));
		   add_filter('request', array(&$this, 'request'));
		   add_filter('body_class', array(&$this, 'body_class'), 10);
		   add_action('wp_enqueue_scripts', array( &$this, 'wp_enqueue_scripts'), 0);
		   // Mobile Tabs-Dropdown für kleine Bildschirme einbinden
		   add_action('wp_enqueue_scripts', function() {
			   if (is_singular('psource_wiki') || is_tax('psource_wiki_category')) {
				   wp_enqueue_script('psource-wiki-tabs-mobile', plugins_url('js/wiki-tabs-mobile.js', __FILE__), array(), '1.0', true);
			   }
		   });
	   }

	/**
	 * Wird beim Hinzufügen eines neuen Blogs in Multisite ausgeführt
	 *
	 * @param int $blog_id
	 * @param int $user_id,
	 * @param string $domain
	 * @param string $path
	 * @param int $site_id
	 * @param array $meta
	 */

	function new_blog( $blog_id, $user_id, $domain, $path, $site_id, $meta ) {
		if ( $this->network->is_network_active($site_id) ) {
			$this->setup_blog($blog_id);
		}
	}

	function initialize_site( $site, $args ) {
		$active_plugins = get_network_option($site->network_id, 'active_sitewide_plugins', array());
		if ( isset($active_plugins[plugin_basename(__FILE__)]) ) {
			$this->setup_blog((int) $site->blog_id);
		}
	}

	function switch_blog( $new_blog_id, $previous_blog_id, $context ) {
		$this->settings = $this->network->effective((array) get_option('wiki_settings'));
	}

	function prevent_editor_cache() {
		if ( (is_404() && 'psource_wiki' === get_query_var('post_type'))
			|| (is_singular('psource_wiki') && isset($_GET['action']) && 'edit' === $_GET['action']) ) {
			if ( ! defined('DONOTCACHEPAGE') ) {
				define('DONOTCACHEPAGE', true);
			}
			nocache_headers();
		}
	}

	/**
	 * Holt sich den Tabellennamen mit Präfixen
	 *
	 * @param string $table	Tabellenname
	 * @uses $wpdb
	 * @return string Tabellenname komplett mit Präfixen
	 */

	function tablename($table) {
		global $wpdb;
		return $wpdb->base_prefix.'wiki_'.$table;
	}



	/**
	 * Plugin-Variablen initialisieren
	 * @since 1.2.4
	 */

	function init_vars() {
		global $wpdb;

		$this->db_prefix = ( !empty($wpdb->base_prefix) ) ? $wpdb->base_prefix : $wpdb->prefix;
		$this->plugin_dir = plugin_dir_path(__FILE__);
		$this->plugin_url = plugin_dir_url(__FILE__);
	}

	function request( $query_vars ) {
		if (!is_admin() && isset($query_vars['post_type']) && 'psource_wiki' == $query_vars['post_type'] && (isset($query_vars['orderby']) && $query_vars['orderby'] == 'menu_order title') && $query_vars['posts_per_page'] == '-1') {
			$query_vars['orderby'] = 'menu_order';
			unset($query_vars['posts_per_page']);
			unset($query_vars['posts_per_archive_page']);
			return $query_vars;
		}
		return $query_vars;
	}

	function the_title( $title, $id = false ) {
		global $wp_query, $post;

		if (!$id && get_query_var('post_type') == 'psource_wiki' && $wp_query->is_404) {
			$post_type_object = get_post_type_object( get_query_var('post_type') );
			if (current_user_can($post_type_object->cap->publish_posts)) {
				return ucwords(get_query_var('name'));
			}
		}
		return $title;
	}

	function body_class($classes) {
		if (get_query_var('post_type') == 'psource_wiki') {
			if (!in_array('psource_wiki', $classes)) {
				$classes[] = 'psource_wiki';
			}

			if (is_singular() && !in_array('single-psource_wiki', $classes)) {
				$classes[] = 'single-psource_wiki';
			}
		}
		return $classes;
	}



	function not_found_template( $path ) {
		global $wp_query;

		if ( 'psource_wiki' != get_query_var('post_type') )
			return $path;
		$filter_parts = explode( '_', current_filter() );
		$type = reset( $filter_parts );
		$file = basename( $path );

		if ( empty( $path ) || "$type.php" == $file ) {
			// Eine spezifischere Vorlage wurde nicht gefunden, lade daher die Standardvorlage
			$path = $this->plugin_dir . "default-templates/$type-psource_wiki.php";
		}

		if ( file_exists( get_stylesheet_directory() . "/$type-psource_wiki.php" ) ) {
			$path = get_stylesheet_directory() . "/$type-psource_wiki.php";
		}
		return $path;
	}

	       function load_templates( $template ) {
		       global $wp_query, $post;

		       // Einzelansicht Wiki
		       if ( is_single() && 'psource_wiki' == get_post_type() ) {
			       $wiki_name = $post->post_name;
			       $wiki_id = (int) $post->ID;
			       $templates = array('psource_wiki.php');
			       if ( $wiki_name )
				       $templates[] = "psource_wiki-$wiki_name.php";
			       if ( $wiki_id )
				       $templates[] = "psource_wiki-$wiki_id.php";
			       if ( $new_template = locate_template($templates) ) {
				       remove_filter('the_content', array(&$this, 'theme'), 1);
				       return $new_template;
			       }
			       $plugin_template = $this->plugin_dir . 'default-templates/psource_wiki.php';
			       if ( file_exists($plugin_template) ) {
				       remove_filter('the_content', array(&$this, 'theme'), 1);
				       return $plugin_template;
			       }
		       }

		       return $template;
	       }

	function pre_get_posts( $query ) {
		if( $query->is_main_query() && !is_admin() && !empty($query->query_vars['psource_wiki']) && preg_match('/\//', $query->query_vars['psource_wiki']) == 0 ) {
			$query->query_vars['post_parent'] = 0;
		}
	}



	function user_can_richedit($wp_rich_edit) {
		global $wp_query;

		if (get_query_var('post_type') == 'psource_wiki') {
			return true;
		}
		return $wp_rich_edit;
	}

	/**
	 * Überprüft, ob Neuschreibungen geleert werden sollten, und löscht sie
	 *
	 * @since 1.2.4
	 */

	function maybe_flush_rewrites() {
		if ( !get_option('wiki_flush_rewrites') )
			return;
		flush_rewrite_rules();
		delete_option('wiki_flush_rewrites');
	}

	function comments_open($open) {
		global $wp_query, $psource_tab_check;

		$action = isset($_REQUEST['action'])?$_REQUEST['action']:'view';
		if (get_query_var('post_type') == 'psource_wiki' && ($action != 'discussion')) {
			if ($psource_tab_check == 0 && !isset($_POST['submit']) && !isset($_POST['Submit'])) {
				return false;
			}
		}
		return $open;
	}

	function wp_title($title, $sep, $seplocation) {
		global $post, $wp_query;

		$tmp_title = "";
		$bc = 0;

		if (!$post && get_query_var('post_type') == 'psource_wiki' && $wp_query->is_404) {
			$post_type_object = get_post_type_object( get_query_var('post_type') );

			if (current_user_can($post_type_object->cap->publish_posts)) {
				$tmp_title = ucwords(get_query_var('name'));
				if ($seplocation == 'left') {
					$title = " {$sep} {$tmp_title}";
				}

				if ($seplocation == 'right') {
					$title = " {$tmp_title} {$sep} ";
				}
			}
		} else {
			if (isset($post->ancestors) && is_array($post->ancestors)) {
				foreach($post->ancestors as $parent_pid) {

					if ($bc >= $this->settings['breadcrumbs_in_title']) {
						break;
					}

					$parent_post = get_post($parent_pid);

					if ($seplocation == 'left') {
						$tmp_title .= " {$sep} ";
					}

					$tmp_title .= $parent_post->post_title;

					if ($seplocation == 'right') {
						$tmp_title .= " {$sep} ";
					}
					$bc++;
				}
			}

			$tmp_title = trim($tmp_title);

			if (!empty($tmp_title)) {
				if ($seplocation == 'left') {
					$title = "{$title} {$tmp_title} ";
				}

				if ($seplocation == 'right') {
					$title .= " {$tmp_title} ";
				}
			}
		}
		return $title;
	}

	/**
	 * Benennt $_POST-Daten von Formularnamen in DB-Post-Spalten um.
	 *
	 * Manipuliert $_POST direkt.
	 *
	 * @package ClassicPress
	 * @since 2.6.0
	 *
	 * @param bool $update Aktualisieren wir einen bereits bestehenden Beitrag?
	 * @param array $post_data Array von Post-Daten. Standardmäßig der Inhalt von $_POST.
	 * @return object|bool WP_Error bei Fehler, true bei Erfolg.
	 */

	function _translate_postdata( $update = false, $post_data = null ) {
		if ( empty($post_data) )
			$post_data = &$_POST;
		if ( $update )
			$post_data['ID'] = (int) $post_data['post_ID'];

		$post_data['post_content'] = isset($post_data['content']) ? $post_data['content'] : '';
		$post_data['post_excerpt'] = isset($post_data['excerpt']) ? $post_data['excerpt'] : '';
		$post_data['post_parent'] = isset($post_data['parent_id'])? $post_data['parent_id'] : '';

		if ( isset($post_data['trackback_url']) )
			$post_data['to_ping'] = $post_data['trackback_url'];
		if ( !isset($post_data['user_ID']) )
			$post_data['user_ID'] = $GLOBALS['user_ID'];
		if (!empty ( $post_data['post_author_override'] ) ) {
			$post_data['post_author'] = (int) $post_data['post_author_override'];
		} else {
			if (!empty ( $post_data['post_author'] ) ) {
				$post_data['post_author'] = (int) $post_data['post_author'];
			} else {
				$post_data['post_author'] = (int) $post_data['user_ID'];
			}
		}

		$ptype = get_post_type_object( $post_data['post_type'] );

		if ( isset($post_data['user_ID']) && ($post_data['post_author'] != $post_data['user_ID']) ) {
			if ( !current_user_can( $ptype->cap->edit_others_posts ) ) {
				if ( 'page' == $post_data['post_type'] ) {
					return new WP_Error( 'edit_others_pages', $update ?
						__( 'Du darfst als dieser Benutzer keine Seiten bearbeiten.', 'ps-wiki' ) :
						__( 'Du darfst als dieser Benutzer keine Seiten erstellen.', 'ps-wiki' )
					);
				} else {
					return new WP_Error( 'edit_others_posts', $update ?
						__( 'Du darfst als dieser Benutzer keine Beiträge bearbeiten.', 'ps-wiki' ) :
						__( 'Du darfst nicht als dieser Benutzer posten.', 'ps-wiki' )
					);
				}
			}
		}

		// What to do based on which button they pressed
		if ( isset($post_data['saveasdraft']) && '' != $post_data['saveasdraft'] )
			$post_data['post_status'] = 'draft';	
		if ( isset($post_data['saveasprivate']) && '' != $post_data['saveasprivate'] )
			$post_data['post_status'] = 'private';
		if ( isset($post_data['publish']) && ( '' != $post_data['publish'] ) && ( !isset($post_data['post_status']) || $post_data['post_status'] != 'private' ) )
			$post_data['post_status'] = 'publish';
		if ( isset($post_data['advanced']) && '' != $post_data['advanced'] )
			$post_data['post_status'] = 'draft';
		if ( isset($post_data['pending']) && '' != $post_data['pending'] )
			$post_data['post_status'] = 'pending';
		if ( isset( $post_data['ID'] ) )
			$post_id = $post_data['ID'];
		else
			$post_id = false;
		$previous_status = $post_id ? get_post_field( 'post_status', $post_id ) : false;

		// Posts 'submitted for approval' present are submitted to $_POST the same as if they were being published.
		// Change status from 'publish' to 'pending' if user lacks permissions to publish or to resave published posts.
		if ( isset($post_data['post_status']) && ('publish' == $post_data['post_status'] && !current_user_can( $ptype->cap->publish_posts )) )
		if ( $previous_status != 'publish' || !current_user_can( 'edit_post', $post_id ) )
			$post_data['post_status'] = 'pending';
		if ( ! isset($post_data['post_status']) )
			$post_data['post_status'] = $previous_status;
		if (!isset( $post_data['comment_status'] ))
			$post_data['comment_status'] = 'closed';
		if (!isset( $post_data['ping_status'] ))
			$post_data['ping_status'] = 'closed';
		foreach ( array('aa', 'mm', 'jj', 'hh', 'mn') as $timeunit ) {
			if ( !empty( $post_data['hidden_' . $timeunit] ) && $post_data['hidden_' . $timeunit] != $post_data[$timeunit] ) {
				$post_data['edit_date'] = '1';
				break;
			}
		}

		if ( !empty( $post_data['edit_date'] ) ) {
			$aa = $post_data['aa'];
			$mm = $post_data['mm'];
			$jj = $post_data['jj'];
			$hh = $post_data['hh'];
			$mn = $post_data['mn'];
			$ss = $post_data['ss'];
			$aa = ($aa <= 0 ) ? date('Y') : $aa;
			$mm = ($mm <= 0 ) ? date('n') : $mm;
			$jj = ($jj > 31 ) ? 31 : $jj;
			$jj = ($jj <= 0 ) ? date('j') : $jj;
			$hh = ($hh > 23 ) ? $hh -24 : $hh;
			$mn = ($mn > 59 ) ? $mn -60 : $mn;
			$ss = ($ss > 59 ) ? $ss -60 : $ss;

			$post_data['post_date'] = sprintf( "%04d-%02d-%02d %02d:%02d:%02d", $aa, $mm, $jj, $hh, $mn, $ss );
			$post_data['post_date_gmt'] = get_gmt_from_date( $post_data['post_date'] );
		}
		return $post_data;
	}



	/**
	 * Aktualisiert einen vorhandenen Beitrag mit den in $_POST bereitgestellten Werten.
	 *
	 * @since 1.5.0
	 *
	 * @param array $post_data Optional.
	 * @return int Post ID.
	 */

	function edit_fingerprint( $post ) {
		return hash('sha256', serialize(array(
			$post->post_modified_gmt,
			$post->post_title,
			$post->post_content,
			$post->post_status,
			$post->post_parent,
			$post->post_password,
		)));
	}

	function can_create_wiki( $parent_id, $user ) {
		if ( $parent_id ) {
			$parent = get_post($parent_id);
			return $parent && 'psource_wiki' === $parent->post_type && 'auto-draft' !== $parent->post_status
				&& user_can($user, 'edit_post', $parent_id);
		}
		return $this->get_setting('allow_guest_creation', 0) || user_can($user, 'edit_posts');
	}

	function edit_post( $post_data = null ) {
		$this->last_review_id = 0;
		if ( empty($post_data) )
			$post_data = &$_POST;
		$post_ID = isset($post_data['post_ID']) ? absint($post_data['post_ID']) : 0;
		$existing = get_post($post_ID);
		if ( ! $existing || 'psource_wiki' !== $existing->post_type ) {
			wp_die(__('Die Wiki-Seite wurde nicht gefunden.', 'ps-wiki'));
		}
		$ptype = get_post_type_object($existing->post_type);

		if ( 'auto-draft' === $existing->post_status ) {
			$token = isset($post_data['wiki_draft_token']) && is_string($post_data['wiki_draft_token']) ? $post_data['wiki_draft_token'] : '';
			$stored_token = get_post_meta($post_ID, '_ps_wiki_draft_token', true);
			if ( ! $token || ! is_string($stored_token) || ! hash_equals($stored_token, hash('sha256', $token))
				|| ! $this->can_create_wiki((int) $existing->post_parent, wp_get_current_user()) ) {
				wp_die(__('Du bist nicht berechtigt, diesen Wiki-Entwurf zu bearbeiten.', 'ps-wiki'));
			}
			if ( isset($post_data['parent_id']) && absint($post_data['parent_id']) !== (int) $existing->post_parent ) {
				wp_die(__('Das übergeordnete Wiki kann bei diesem Entwurf nicht geändert werden.', 'ps-wiki'));
			}
		} elseif ( ! current_user_can( $ptype->cap->edit_post, $post_ID ) ) {
			wp_die(__('Du bist nicht berechtigt, diese Wiki-Seite zu bearbeiten.', 'ps-wiki'));
		}
		if ( ! isset($post_data['wiki_edit_fingerprint']) || ! is_string($post_data['wiki_edit_fingerprint'])
			|| ! hash_equals($this->edit_fingerprint($existing), $post_data['wiki_edit_fingerprint']) || $this->check_post_lock($post_ID) ) {
			wp_die(__('Diese Wiki-Seite wurde zwischenzeitlich geändert oder wird gerade bearbeitet. Bitte kopiere deine Änderungen und lade die Seite erneut.', 'ps-wiki'));
		}
		if ( ! isset($post_data['post_title'], $post_data['content']) || ! is_string($post_data['post_title']) || ! is_string($post_data['content']) ) {
			wp_die(__('Titel oder Inhalt der Wiki-Seite fehlen.', 'ps-wiki'));
		}
		if ( 'publish' === $existing->post_status && $this->get_setting('review_edits', 0) ) {
			$summary = isset($post_data['wiki_change_summary']) && is_string($post_data['wiki_change_summary']) ? sanitize_text_field(wp_unslash($post_data['wiki_change_summary'])) : '';
			$review_id = $this->reviews->submit($existing, $post_data['post_title'], $post_data['content'], $summary);
			if ( is_wp_error($review_id) ) {
				wp_die(esc_html($review_id->get_error_message()));
			}
			$this->last_review_id = $review_id;
			return $post_ID;
		}
		$parent_id = $existing->post_parent;
		$status = $existing->post_status;
		if ( 'auto-draft' === $status ) {
			$status = current_user_can($ptype->cap->publish_posts) ? 'publish' : 'pending';
		}
		$result = wp_update_post(array(
			'ID' => $post_ID,
			'post_title' => $post_data['post_title'],
			'post_content' => $post_data['content'],
			'post_parent' => $parent_id,
			'post_status' => $status,
		), true);
		if ( is_wp_error($result) ) {
			wp_die(esc_html($result->get_error_message()));
		}
		if ( ! $result ) {
			wp_die(__('Die Wiki-Seite konnte nicht gespeichert werden.', 'ps-wiki'));
		}
		if ( 'auto-draft' === $existing->post_status && ! delete_post_meta($post_ID, '_ps_wiki_draft_token') ) {
			error_log('PS Wiki: Could not remove the temporary draft token for ' . (int) $post_ID);
		}
		update_post_meta( $post_ID, '_edit_last', get_current_user_id() );
		$this->set_post_lock( $post_ID );
		return $post_ID;
	}

	function theme( $content ) {
		global $post;

		if ( !is_single() || 'psource_wiki' != get_post_type() )
			return $content;
		if ( post_password_required() )
			return $content;
		if ( function_exists('is_main_query') && !is_main_query() )
			return $content;

		$revision_id = isset($_REQUEST['revision'])?absint($_REQUEST['revision']):0;
		$left				= isset($_REQUEST['left'])?absint($_REQUEST['left']):0;
		$right				= isset($_REQUEST['right'])?absint($_REQUEST['right']):0;
		$action			= isset($_REQUEST['action'])?$_REQUEST['action']:'view';

		$new_content = '';

		if ($action != 'edit') {
			$new_content .= '<div class="psource_wiki psource_wiki_single">';

			if ( isset($_GET['restored']) ) {
				$new_content .= '<div class="psource_wiki_message">' . __('Revision erfolgreich wiederhergestellt', 'ps-wiki') . ' <a class="dismiss" href="#">x</a></div>';
			}
			if ( isset($_GET['wiki_review']) && 'submitted' === $_GET['wiki_review'] ) {
				$new_content .= '<div class="psource_wiki_message">' . esc_html__('Deine Änderung wurde zur Prüfung eingereicht und ist noch nicht veröffentlicht.', 'ps-wiki') . '</div>';
			}
			$new_content .= '<div class="psource_wiki_tabs psource_wiki_tabs_top">' . $this->tabs() . '<div class="psource_wiki_clear"></div></div>';
			// Autolink nur wenn Option aktiv
			$wiki_autolink = isset($this->settings['autolink_enabled']) ? $this->settings['autolink_enabled'] : 1;
			$wiki_content = $content;
			if ($wiki_autolink) {
				$wiki_content = ps_wiki_autolink_titles($wiki_content);
			}
			// Inhaltsverzeichnis automatisch einfügen, falls Option aktiv
			$wiki_toc_auto = isset($this->settings['toc_auto']) ? $this->settings['toc_auto'] : 0;
			if ($wiki_toc_auto) {
				if (function_exists('ps_wiki_generate_toc')) {
					$toc_data = ps_wiki_generate_toc($wiki_content);
					if (is_array($toc_data) && isset($toc_data['toc'], $toc_data['content'])) {
						$wiki_content = $toc_data['toc'] . $toc_data['content'];
					}
				}
			}
			$new_content .= $this->decider($wiki_content, $action, $revision_id, $left, $right);
		} else {
			$new_content .= $this->get_edit_form(false);
		}



		if ( !comments_open() ) {
			$new_content .= '<style type="text/css">'.
			'#comments { display: none; }'.
				'.comments { display: none; }'.
			'</style>';
		} else {
			$new_content .= '<style type="text/css">'.
			'.hentry { margin-bottom: 5px; }'.
			'</style>';
		}
		return $new_content;
	}

	function decider($content, $action, $revision_id = null, $left = null, $right = null, $stray_close = true) {
		global $post;

		$new_content = '';

		switch ($action) {
			case 'discussion':
				break;
			case 'backlinks':
				$new_content .= '<h2>' . esc_html__('Was verlinkt hierhin?', 'ps-wiki') . '</h2>';
				$new_content .= $this->navigation->backlinks(array('id' => $post->ID));
				break;
			case 'edit':
				set_include_path(get_include_path().PATH_SEPARATOR.ABSPATH.'wp-admin');

				$post_type_object = get_post_type_object($post->post_type);

				$p = $post;

				if ( empty($post->ID) )
					wp_die( __('Du hast versucht, ein nicht vorhandenes Element zu bearbeiten. Vielleicht wurde es gelöscht?', 'ps-wiki' ) );
				if ( !current_user_can($post_type_object->cap->edit_post, $post->ID) )
					wp_die( __('Du bist nicht berechtigt, dieses Element zu bearbeiten.', 'ps-wiki' ) );
				if ( 'trash' == $post->post_status )
					wp_die( __('Du kannst dieses Element nicht bearbeiten, da es sich im Papierkorb befindet. Bitte stelle es wieder her und versuche es erneut.', 'ps-wiki' ) );
				if ( null == $post_type_object )
					wp_die( __('Unbekannter Beitragstyp.') );

				$post_type = $post->post_type;

				if ( $last = $this->check_post_lock( $post->ID ) ) {
					add_action('admin_notices', '_admin_notice_post_locked' );
				} else {
					$this->set_post_lock( $post->ID );
					wp_enqueue_script('autosave');
				}
				$title = $post_type_object->labels->edit_item;
				$post = $this->post_to_edit($post->ID);
				$new_content = $this->get_edit_form(false);
				break;
			case 'restore':
				if ( ! $revision = wp_get_post_revision( $revision_id ) )
					break;
				if ( ! current_user_can( 'edit_post', $revision->post_parent ) )
					break;
				if ( ! $post = get_post( $revision->post_parent ) )
					break;
				// Überarbeitungen deaktiviert und wir betrachten keine automatische Speicherung
				if ( ( ! WP_POST_REVISIONS || !post_type_supports($post->post_type, 'revisions') ) && !wp_is_post_autosave( $revision ) ) {
					$redirect = get_permalink().'?action=edit';
					break;
				}
				check_admin_referer( "restore-post_$post->ID|$revision->ID" );
				wp_restore_post_revision( $revision->ID );
				$redirect = add_query_arg('restored', 1, get_permalink());
				break;
			case 'diff':
				if ( !$left_revision	= get_post( $left ) ) {
					break;
				}
				if ( !$right_revision = get_post( $right ) ) {
					break;
				}
				// Wenn wir eine Überarbeitung mit sich selbst vergleichen, leiten sie zur Ansichtsseite für diese Überarbeitung oder zur Bearbeitungsseite für diesen Beitrag weiter
				if ( $left_revision->ID == $right_revision->ID ) {
					$redirect = get_permalink().'?action=edit';
					break;
				}
				// Reverse Diffs nicht zulassen?
				if ( strtotime($right_revision->post_modified_gmt) < strtotime($left_revision->post_modified_gmt) ) {
					$redirect = add_query_arg( array( 'left' => $right, 'right' => $left ) );
					break;
				}
				if ( $left_revision->ID == $right_revision->post_parent ) // Rechts ist eine Überarbeitung von Links
					$post =& $left_revision;
				elseif ( $left_revision->post_parent == $right_revision->ID ) // Links ist eine Überarbeitung von Rechts
					$post =& $right_revision;
				elseif ( $left_revision->post_parent == $right_revision->post_parent ) // beide sind Revisionen des gemeinsamen Elternteils
					$post = get_post( $left_revision->post_parent );
				else
					break; // Vergleiche nicht zwei unabhängige Revisionen
				if ( ! WP_POST_REVISIONS || !post_type_supports($post->post_type, 'revisions') ) { // Revisions disabled
					if (
					// Wir sehen uns kein Autosave an
						( !wp_is_post_autosave( $left_revision ) && !wp_is_post_autosave( $right_revision ) )
					||
					// Wir vergleichen eine automatische Speicherung nicht mit dem aktuellen Beitrag
					( $post->ID !== $left_revision->ID && $post->ID !== $right_revision->ID )
					) {
					$redirect = get_permalink().'?action=edit';
					break;
					}
				}
				if (
					// Sie sind gleich
					$left_revision->ID == $right_revision->ID
					||
					// Auch keine Überarbeitung
					( !wp_get_post_revision( $left_revision->ID ) && !wp_get_post_revision( $right_revision->ID ) )
					) {
					break;
				}
				$post_title = '<a href="' . get_permalink().'?action=edit' . '">' . get_the_title() . '</a>';
				$h2 = sprintf( __( 'Vergleiche Revisionen von &#8220;%1$s&#8221;', 'wiki' ), $post_title );
				$title = __( 'Revisionen' );
				$left	 = $left_revision->ID;
				$right = $right_revision->ID;
			case 'history':
				$args = array( 'format' => 'form-table', 'parent' => false, 'right' => $right, 'left' => $left );
				if ( ! WP_POST_REVISIONS || !post_type_supports($post->post_type, 'revisions') ) {
					$args['type'] = 'autosave';
				}
				if (!isset($h2)) {
					$post_title = '<a href="' . get_permalink().'?action=edit' . '">' . get_the_title() . '</a>';
					$revisions = wp_get_post_revisions( $post->ID );
					$revision = array_shift($revisions);
					$revision_title = wp_post_revision_title( $revision, false );
					$h2 = sprintf( __( 'Revision für &#8220;%1$s&#8221; erstellt am %2$s', 'wiki' ), $post_title, $revision_title );
				}
				$new_content .= '<section class="psource-wiki-revision-view">';
				$new_content .= '<header class="psource-wiki-revision-header"><h2>'.$h2.'</h2></header>';
				$revision_authors = array();
				if ( 'diff' == $action ) {
					$revision_authors[] = array( 'label' => __( 'Von', 'ps-wiki' ), 'revision' => $left_revision );
					$revision_authors[] = array( 'label' => __( 'Bis', 'ps-wiki' ), 'revision' => $right_revision );
				} elseif ( isset( $revision ) && $revision ) {
					$revision_authors[] = array( 'label' => __( 'Bearbeitet von', 'ps-wiki' ), 'revision' => $revision );
				}
				if ( $revision_authors ) {
					$meta_class = count( $revision_authors ) === 1 ? ' is-single' : '';
					$new_content .= '<aside class="psource-wiki-revision-meta'.$meta_class.'" aria-label="'.esc_attr__( 'Bearbeiter der Revisionen', 'ps-wiki' ).'">';
					foreach ( $revision_authors as $author_data ) {
						$author_id = absint( $author_data['revision']->post_author );
						$author_name = get_the_author_meta( 'display_name', $author_id );
						$new_content .= '<div class="psource-wiki-revision-author">';
						$new_content .= get_avatar( $author_id, 36 );
						$new_content .= '<span class="psource-wiki-revision-author-copy">';
						$new_content .= '<span class="psource-wiki-revision-author-label">'.esc_html( $author_data['label'] ).'</span>';
						$new_content .= '<strong>'.esc_html( $author_name ).'</strong>';
						$new_content .= '<span>'.esc_html( wp_post_revision_title( $author_data['revision'], false ) ).'</span>';
						$new_content .= '</span></div>';
					}
					$new_content .= '</aside>';
				}
				$new_content .= '<div class="psource-wiki-revision-fields">';
				$new_content .= '<table class="form-table ie-fixed">';
				$new_content .= '<colgroup><col class="psource-wiki-revision-label-column" /><col /></colgroup>';

				if ( 'diff' == $action ) :
					$new_content .= '<tr id="revision" class="psource-wiki-revision-compare-head">';
					$new_content .= '<th scope="row"></th>';
					$new_content .= '<th scope="col" class="th-full">';
					$new_content .= '<span class="psource-wiki-revision-old">'.sprintf( __('Älter: %s', 'wiki'), wp_post_revision_title( $left_revision, false ) ).'</span>';
					$new_content .= '<span class="psource-wiki-revision-new">'.sprintf( __('Neuer: %s', 'wiki'), wp_post_revision_title( $right_revision, false ) ).'</span>';
					$new_content .= '</th>';
					$new_content .= '</tr>';
				endif;
				// get_post_to_edit-Filter verwenden?
				$identical = true;

				foreach ( _wp_post_revision_fields() as $field => $field_title ) :
					if ( 'diff' == $action ) {
						$left_content = apply_filters( "_wp_post_revision_field_$field", $left_revision->$field, $field, $left_revision->ID );
						$right_content = apply_filters( "_wp_post_revision_field_$field", $right_revision->$field, $field, $right_revision->ID );
						if ( !$rcontent = wp_text_diff( $left_content, $right_content ) )
							continue; // Es gibt keinen Unterschied zwischen links und rechts
						$identical = false;
					} else {
						add_filter( "_wp_post_revision_field_$field", 'htmlspecialchars' );
						$rcontent = apply_filters( "_wp_post_revision_field_$field", $revision->$field, $field, $revision->ID );
					}
					$new_content .= '<tr id="revision-field-' . $field . '">';
					$new_content .= '<th scope="row">'.esc_html( $field_title ).'</th>';
					$new_content .= '<td><div class="pre">'.$rcontent.'</div></td>';
					$new_content .= '</tr>';
				endforeach;

				if ( 'diff' == $action && $identical ) :
					$new_content .= '<tr><td colspan="2"><div class="updated"><p>'.__( 'Diese Revisionen sind identisch.', 'wiki' ). '</p></div></td></tr>';
				endif;

				$new_content .= '</table></div>';
				$new_content .= '<div class="psource_wiki_revisions psource-wiki-revisions">' . $this->list_post_revisions( $post, $args ) . '</div>';
				$new_content .= '</section>';
				$redirect = false;
				break;
			default:
				$top = "";
				$crumbs = array('<a href="'.esc_url(home_url($this->settings['slug'])).'" class="psource_wiki_crumbs">'.esc_html($this->settings['wiki_name']).'</a>');

				foreach(array_reverse(get_post_ancestors($post)) as $parent_pid) {
					$parent_post = get_post($parent_pid);
					if ( $parent_post ) {
						$crumbs[] = '<a href="'.esc_url(get_permalink($parent_pid)).'" class="psource_wiki_crumbs">'.esc_html($parent_post->post_title).'</a>';
					}
				}

				$crumbs[] = '<span class="psource_wiki_crumbs">'.esc_html($post->post_title).'</span>';
				$top .= join(get_option("psource_meta_seperator", " > "), $crumbs);
				$taxonomy = "";

				$category_list = get_the_term_list( 0, 'psource_wiki_category', __( 'Wiki-Kategorie:', 'ps-wiki' ) . ' <span class="psource_wiki-category">', '', '</span> ' );
				$tags_list = get_the_term_list( 0, 'psource_wiki_tag', __( 'Tags:', 'ps-wiki' ) . ' <span class="psource_wiki-tags">', ' ', '</span> ' );
				$taxonomy .= apply_filters('the_terms', $category_list, 'psource_wiki_category', __( 'Wiki-Kategorie:', 'ps-wiki' ) . ' <span class="psource_wiki-category">', '', '</span> ' );
				$taxonomy .= apply_filters('the_terms', $tags_list, 'psource_wiki_tag', __( 'Tags:', 'ps-wiki' ) . ' <span class="psource_wiki-tags">', ' ', '</span> ' );

				$children = get_posts(array(
					'post_parent' => $post->ID,
					'post_type' => 'psource_wiki',
					'orderby' => $this->settings['sub_wiki_order_by'],
					'order' => $this->settings['sub_wiki_order'],
					'numberposts' => 100000
				));

				$crumbs = array();

				foreach($children as $child) {
					$crumbs[] = '<a href="'.get_permalink($child->ID).'" class="psource_wiki_crumbs">'.$child->post_title.'</a>';
				}

				$bottom = "<h3>" . $this->settings['sub_wiki_name'] . "</h3> <ul><li>";
				$bottom .= join("</li><li>", $crumbs);

				if (count($crumbs) == 0) {
					$bottom = $taxonomy;
				} else {
					$bottom .= "</li></ul>";
					$bottom = "{$taxonomy} {$bottom}";
				}

				$revisions = wp_get_post_revisions($post->ID);

				if (current_user_can('edit_wiki', $post->ID)) {
					$bottom .= '<div class="psource_wiki-meta">';
					if (is_array($revisions) && count($revisions) > 0) {
					$revision = array_shift($revisions);
					}
					$bottom .= '</div>';
				}

				$notification_meta = get_post_meta($post->ID, 'psource_wiki_email_notification', true);

				if ( $notification_meta == 'enabled' && '' === $post->post_password && !$this->is_subscribed() ) {
					if (is_user_logged_in()) {
						$bottom .= '<div class="psource_wiki-subscribe"><a href="'.wp_nonce_url(add_query_arg(array('post_id' => $post->ID, 'subscribe' => 1)), "wiki-subscribe-wiki_$post->ID" ).'">'.__('Benachrichtige mich über Änderungen', 'ps-wiki').'</a></div>';
					} else {
						if (!empty($_COOKIE['psource_wiki_email']) && is_string($_COOKIE['psource_wiki_email'])) {
							$user_email = wp_unslash($_COOKIE['psource_wiki_email']);
						} else {
							$user_email = "";
						}

						$bottom .= '<div class="psource_wiki-subscribe">'.
						'<form action="" method="post">'.
						'<label>'.__('E-mail', 'ps-wiki').': <input type="email" name="email" id="email" value="'.esc_attr($user_email).'" /></label> &nbsp;'.
						'<input type="hidden" name="post_id" id="post_id" value="'.$post->ID.'" />'.
						'<input type="submit" name="subscribe" id="subscribe" value="'.__('Benachrichtige mich über Änderungen', 'ps-wiki').'" />'.
						'<input type="hidden" name="_wpnonce" id="_wpnonce" value="'.wp_create_nonce("wiki-subscribe-wiki_$post->ID").'" />'.
						'</form>'.
						'</div>';
					}
				}

				$new_content	= '<div class="psource_wiki_top">' . $top . '</div>'. $new_content;
				$new_content .= '<div class="psource_wiki_content">' . $content . '</div>';
				$new_content .= '<div class="psource_wiki_bottom">' . $bottom . '</div>';
				$redirect = false;
		}

		if ($stray_close) {
			$new_content .= '</div>';
		}

		// Ein leerer post_type bedeutet, dass entweder ein falsch formatiertes Objekt gefunden wurde oder kein gültiges übergeordnetes Element gefunden wurde.
		if ( isset($redirect) && !$redirect && empty($post->post_type) ) {
			$redirect = 'edit.php';
		}

		if ( !empty($redirect) ) {
			echo '<script type="text/javascript">'.
			'window.location = "'.$redirect.'";'.
			'</script>';
			exit;
		}
		return $new_content;
	}

	/**
	 * Standard-Beitragsinformationen, die beim Ausfüllen des Formulars „Beitrag schreiben“ verwendet werden.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type Ein Beitragstyp-String, standardmäßig „post“.
	 * @return object stdClass-Objekt, das alle standardmäßigen Beitragsdaten als Attribute enthält
	 */
	function get_default_post_to_edit( $post_type = 'post', $create_in_db = false, $parent_id = 0 ) {
		$this->last_draft_token = '';
		$post_title = '';

		if ( !empty( $_REQUEST['post_title'] ) )
			$post_title = esc_html( stripslashes( $_REQUEST['post_title'] ));

		$post_content = '';

		if ( !empty( $_REQUEST['content'] ) )
			$post_content = esc_html( stripslashes( $_REQUEST['content'] ));

		$post_excerpt = '';

		if ( !empty( $_REQUEST['excerpt'] ) )
			$post_excerpt = esc_html( stripslashes( $_REQUEST['excerpt'] ));

		if ( $create_in_db ) {
			if ( 'psource_wiki' !== $post_type || ! $this->can_create_wiki((int) $parent_id, wp_get_current_user()) ) {
				wp_die(__('Du bist nicht berechtigt, hier ein neues Wiki zu erstellen.', 'ps-wiki'));
			}
			$post_id = wp_insert_post( array( 'post_parent' => $parent_id, 'post_title' => __( 'Automatischer Entwurf', 'ps-wiki' ), 'post_type' => $post_type, 'post_status' => 'auto-draft' ), true );
			if ( is_wp_error($post_id) || ! $post_id ) {
				wp_die(__('Der Wiki-Entwurf konnte nicht erstellt werden.', 'ps-wiki'));
			}
			$post = get_post( $post_id );
			$this->last_draft_token = wp_generate_password(48, false, false);
			if ( ! add_post_meta($post_id, '_ps_wiki_draft_token', hash('sha256', $this->last_draft_token), true) ) {
				$this->last_draft_token = '';
				if ( ! wp_delete_post($post_id, true) ) {
					error_log('PS Wiki: Could not remove incomplete draft ' . (int) $post_id);
				}
				wp_die(__('Der Wiki-Entwurf konnte nicht abgesichert werden.', 'ps-wiki'));
			}

			if ( current_theme_supports( 'post-formats' ) && post_type_supports( $post->post_type, 'post-formats' ) && get_option( 'default_post_format' ) )
			set_post_format( $post, get_option( 'default_post_format' ) );

			// Wiki-Privilegien kopieren
			$privileges = get_post_meta($post->post_parent, 'psource_wiki_privileges', true);
			if ( is_array($privileges) ) {
				update_post_meta($post->ID, 'psource_wiki_privileges', $privileges);
			}
		} else {
			$post->ID = 0;
			$post->post_author = '';
			$post->post_date = '';
			$post->post_date_gmt = '';
			$post->post_password = '';
			$post->post_type = $post_type;
			$post->post_status = 'draft';
			$post->to_ping = '';
			$post->pinged = '';
			$post->comment_status = get_option( 'default_comment_status' );
			$post->ping_status = get_option( 'default_ping_status' );
			$post->post_pingback = get_option( 'default_pingback_flag' );
			$post->post_category = get_option( 'default_category' );
			$post->page_template = 'default';
			$post->post_parent = 0;
			$post->menu_order = 0;
		}

		$post->post_content = apply_filters( 'default_content', $post_content, $post );
		$post->post_title		= apply_filters( 'default_title', $post_title, $post	 );
		$post->post_excerpt = apply_filters( 'default_excerpt', $post_excerpt, $post );
		$post->post_name = '';

		return $post;
	}

	function enqueue_comment_hotkeys_js() {
		if ( 'true' == get_user_option( 'comment_shortcuts' ) )
		wp_enqueue_script( 'jquery-table-hotkeys' );
	}

		/**
		 * Holt sich einen vorhandenen Beitrag und formatiert ihn zur Bearbeitung.
		 *
		 * @since 1.0.0
		 *
		 * @param unknown_type $id
		 * @return unknown
		 */

	function post_to_edit( $id ) {
		$post = get_post( $id, OBJECT, 'edit' );

		if ( $post->post_type == 'page' )
			$post->page_template = get_post_meta( $id, '_wp_page_template', true );
		return $post;
	}

		/**
		 * Überprüft, ob der Beitrag gerade von einem anderen Benutzer bearbeitet wird.
		 *
		 * @since 2.5.0
		 *
		 * @param int $post_id ID des Beitrags, der auf Bearbeitung geprüft werden soll
		 * @return bool|int False: nicht gesperrt oder vom aktuellen Benutzer gesperrt. Int: Benutzer-ID des Benutzers mit Sperre.
		 */

	function check_post_lock( $post_id ) {
		if ( !$post = get_post( $post_id ) )
			return false;

		if ( !$lock = get_post_meta( $post->ID, '_edit_lock', true ) )
			return false;

		$lock = explode( ':', $lock );
		$time = $lock[0];
		$user = isset( $lock[1] ) ? $lock[1] : get_post_meta( $post->ID, '_edit_last', true );

		$time_window = apply_filters( 'wp_check_post_lock_window', AUTOSAVE_INTERVAL * 2 );

		if ( $time && $time > time() - $time_window && $user != get_current_user_id() )
			return $user;
		return false;
		}

		/**
		 * Markiert den Beitrag als derzeit vom aktuellen Benutzer bearbeitet
		 *
		 * @since 2.5.0
		 *
		 * @param int $post_id ID des Beitrags, der bearbeitet werden soll
		 * @return bool Gibt false zurück, wenn der Beitrag nicht existiert oder es keinen aktuellen Benutzer gibt
		 */
		function set_post_lock( $post_id ) {

		if ( !$post = get_post( $post_id ) )
			return false;

		if ( 0 == ($user_id = get_current_user_id()) )
			return false;

		$now = time();
		$lock = "$now:$user_id";

		update_post_meta( $post->ID, '_edit_lock', $lock );
	}

	/**
	 * Sicheres Abrufen einer Einstellung
	 *
	 * @param string $key
	 * @param mixed $default Der zurückzugebende Wert, wenn der Einstellungsschlüssel nicht gesetzt ist
	 * @since 1.2.3
	 */

	function get_setting( $key, $default = false ) {
		return isset($this->settings[$key]) ? $this->settings[$key] : $default;
	}

	function new_wiki_form() {
		global $wp_version, $wp_query, $edit_post, $post_id, $post_ID;

		$slug_parts = preg_split('/\//', $wp_query->query_vars['psource_wiki']);
		$parent_post = null;

		if (count($slug_parts) > 1) {
			for ($i=count($slug_parts)-1; $i>=0; $i--) {
				$parent_post = get_posts(array('name' => $slug_parts[$i], 'post_type' => 'psource_wiki', 'post_status' => 'publish'));
				if (is_array($parent_post) && count($parent_post) > 0) {
					break;
				}
			}
			$parent_post = !empty($parent_post) ? $parent_post[0] : null;
		}
		$parent_id = $parent_post ? (int) $parent_post->ID : 0;
		if ( ! $this->can_create_wiki($parent_id, wp_get_current_user()) ) {
			echo '<p>' . esc_html__('Du bist nicht berechtigt, hier ein neues Wiki zu erstellen.', 'ps-wiki') . '</p>';
			return '';
		}

		echo '<div class="psource_wiki psource_wiki_single">';
		echo '<div class="psource_wiki_tabs psource_wiki_tabs_top"><div class="psource_wiki_clear"></div></div>';
		echo '<h3>'.__('BEARBEITEN', 'ps-wiki').'</h3>';
		echo '<form action="" method="post">';
		$edit_post = $this->get_default_post_to_edit(get_query_var('post_type'), true, $parent_id);
		$post_id = $edit_post->ID;
		$post_ID = $post_id;

		echo	'<input type="hidden" name="parent_id" id="parent_id" value="'.$parent_id.'" />';
		echo	'<input type="hidden" name="wiki_draft_token" value="'.esc_attr($this->last_draft_token).'" />';
		echo	'<input type="hidden" name="original_publish" id="original_publish" value="Publish" />';
		echo	'<input type="hidden" name="publish" id="publish" value="Publish" />';
		echo	'<input type="hidden" name="post_type" id="post_type" value="'.$edit_post->post_type.'" />';
		echo	'<input type="hidden" name="post_ID" id="wiki_id" value="'.$edit_post->ID.'" />';
		echo	'<input type="hidden" name="wiki_edit_fingerprint" value="'.esc_attr($this->edit_fingerprint(get_post($edit_post->ID))).'" />';
		echo	'<input type="hidden" name="post_status" id="wiki_id" value="published" />';
		echo	'<input type="hidden" name="comment_status" id="comment_status" value="open" />';
		echo	'<input type="hidden" name="action" id="wiki_action" value="editpost" />';
		echo	'<div><input type="hidden" name="post_title" id="wiki_title" value="'.ucwords(get_query_var('name')).'" class="psource_wiki_title" size="30" /></div>';
		echo	'<div>';
		wp_editor($edit_post->post_content, 'wikicontent', array('textarea_name' => 'content'));
		echo	'</div>';
		echo	'<input type="hidden" name="_wpnonce" id="_wpnonce" value="'.wp_create_nonce("wiki-editpost_{$edit_post->ID}").'" />';

		if (is_user_logged_in()) {
			echo	 $this->get_meta_form();
		}

		echo	'<div class="psource_wiki_clear">';
		echo	'<input type="submit" name="save" id="btn_save" value="'.__('Speichern', 'ps-wiki').'" />&nbsp;';
		echo	'<a href="'.get_permalink().'">'.__('Abbrechen', 'ps-wiki').'</a>';
		echo	'</div>';
		echo	'</form>';
		echo	'</div>';
		echo '<style type="text/css">'.
			'#comments { display: none; }'.
			'.comments { display: none; }'.
		'</style>';

		return '';
	}

	function get_edit_form($showheader = false) {
		global $post, $wp_version, $edit_post, $post_id, $post_ID;

		if ( ! current_user_can('edit_post', $post->ID) ) {
			return __('Du hast keine Berechtigung zum Anzeigen dieser Seite.', 'ps-wiki');
		}

		$return = '';
		$stack = debug_backtrace();

		// Jet pack compatibility
		if (isset($stack[3]) && isset($stack[3]['class'])
			&& isset($stack[3]['function']) && $stack[3]['class'] == 'Jetpack_PostImages'
			&& $stack[3]['function'] == 'from_html') return $showheader;
		if ($showheader) {
			$return .= '<div class="psource_wiki psource_wiki_single">';
			$return .= '<div class="psource_wiki_tabs psource_wiki_tabs_top">' . $this->tabs() . '<div class="psource_wiki_clear"></div></div>';
		}

		$return .= '<h2>'.__('Bearbeiten', 'wiki').'</h2>';
		$return .=	'<form action="'.get_permalink().'" method="post">';

		if (isset($_REQUEST['eaction']) && $_REQUEST['eaction'] == 'create') {
			$edit_post = $this->get_default_post_to_edit($post->post_type, true, $post->ID);
			$return .=	 '<input type="hidden" name="parent_id" id="parent_id" value="'.$post->ID.'" />';
			$return .=	 '<input type="hidden" name="wiki_draft_token" value="'.esc_attr($this->last_draft_token).'" />';
			$return .=	 '<input type="hidden" name="original_publish" id="original_publish" value="Publish" />';
			$return .=	 '<input type="hidden" name="publish" id="publish" value="Publish" />';
		} else {
			$edit_post = $post;
			$return .=	 '<input type="hidden" name="parent_id" id="parent_id" value="'.$edit_post->post_parent.'" />';
			$return .=	 '<input type="hidden" name="original_publish" id="original_publish" value="Update" />';
		}

		$post_id = $edit_post->ID;
		$post_ID = $post_id;

		$return .=	'<input type="hidden" name="post_type" id="post_type" value="'.$edit_post->post_type.'" />';
		$return .=	'<input type="hidden" name="post_ID" id="wiki_id" value="'.$edit_post->ID.'" />';
		$return .=	'<input type="hidden" name="wiki_edit_fingerprint" value="'.esc_attr($this->edit_fingerprint(get_post($edit_post->ID))).'" />';

		if ( 'private' == $edit_post->post_status ) {
				$edit_post->post_password = '';
				$visibility = 'private';
					$visibility_trans = __('Privat', 'ps-wiki' );
		} elseif ( !empty( $edit_post->post_password ) ) {
				$visibility = 'password';
				$visibility_trans = __('Passwortgeschützt', 'ps-wiki' );
		} else {
				$visibility = 'public';
				$visibility_trans = __('Öffentlich', 'ps-wiki' );
		}

		$return .= '<input type="hidden" name="post_status" id="wiki_post_status" value="'.$edit_post->post_status.'" />';
		$return .= '<input type="hidden" name="visibility" id="wiki_visibility" value="'.$visibility.'" />';
		$return .= '<input type="hidden" name="comment_status" id="comment_status" value="'.$edit_post->comment_status.'" />';
		$return .= '<input type="hidden" name="action" id="wiki_action" value="editpost" />';
		$return .= '<div><input type="text" name="post_title" id="wiki_title" value="'.esc_attr($edit_post->post_title).'" class="psource_wiki_title" size="30" /></div>';
		$return .= '<div>';

		if ( @ob_start() ) {
			// Die Ausgabepufferung ist aktiviert, erfasst die Ausgabe von wp_editor() und hängt sie an die $return-Variable an
			wp_editor($edit_post->post_content, 'wikicontent', array('textarea_name' => 'content'));
			$return .= ob_get_clean();
		} else {
			/*
			Das ist hacky, aber ohne Ausgabepufferung mussten wir eine Kopie der eingebauten Klasse _WP_Editors erstellen und
            die Methode editor() so geändert werden, dass die Ausgabe zurückgegeben wird, anstatt sie zu wiederholen. Das einzig schlechte daran ist, dass wir
            auch die media_buttons-Aktion entfernen mussten, damit Plugins/Themen nicht daran gebunden werden können
			*/
			require_once $this->plugin_dir . 'lib/classes/WPEditor.php';
			$return .= WikiEditor::editor($edit_post->post_content, 'wikicontent', array('textarea_name' => 'content'));
		}

		$return .= '</div>';
		$return .= '<input type="hidden" name="_wpnonce" id="_wpnonce" value="'.wp_create_nonce("wiki-editpost_{$edit_post->ID}").'" />';

		$review_required = 'publish' === get_post_status($edit_post->ID) && $this->get_setting('review_edits', 0);
		if ( $review_required ) {
			$return .= '<p><label for="wiki_change_summary">'.esc_html__('Änderungszusammenfassung', 'ps-wiki').'</label><br />';
			$return .= '<input type="text" name="wiki_change_summary" id="wiki_change_summary" maxlength="255" class="widefat" /></p>';
			$return .= '<p>'.esc_html__('Deine Änderung wird vor der Veröffentlichung geprüft. Kategorien, Benachrichtigungen und Berechtigungen können dabei nicht geändert werden.', 'ps-wiki').'</p>';
		} elseif (is_user_logged_in()) {
			$return .= $this->get_meta_form(true);
		}

		$return .= '<div class="psource_wiki_clear psource_wiki_form_buttons">';
		$return .= '<input type="submit" name="save" id="btn_save" value="'.__('Speichern', 'ps-wiki').'" />&nbsp;';
		$return .= '<a href="'.get_permalink().'">'.__('Abbrechen', 'ps-wiki').'</a>';
		$return .= '</div>';
		$return .= '</form>';

		if ($showheader) {
			$return .= '</div>';
		}

		$return .= '<style type="text/css">'.
			'#comments { display: none; }'.
			'.comments { display: none; }'.
		'</style>';

		return $return;
	}

	function get_meta_form( $frontend = false ) {
		global $post;

		$content	= '';

		$content .= ( $frontend ) ? '<h3 class="psource_wiki_header">' . __('Wiki Kategorien/Tags', 'ps-wiki') . '</h3>' : '';
		$content .= '<div class="psource_wiki_meta_box">'. Wiki_Features::get_instance()->wiki_taxonomies(false) . '</div>';

		$content .= ( $frontend ) ? '<h3 class="psource_wiki_header">' . __('Wiki-Benachrichtigungen', 'ps-wiki') . '</h3>' : '';
		$content .= '<div class="psource_wiki_meta_box">' . $this->notifications_meta_box($post, false) . '</div>';

		if ( current_user_can('edit_wiki_privileges') ) {
			$content .= ( $frontend ) ? '<h3 class="psource_wiki_header">' . __('Wiki-Berechtigungen', 'ps-wiki') . '</h3>' : '';
			$content .= '<div class="psource_wiki_meta_box">' . Wiki_Features::get_instance()->privileges_meta_box($post, false) . '</div>';
		}
		return $content;
	}

	function tabs() {
		global $post, $psource_tab_check, $wp_query;

		$psource_tab_check = 1;
		$permalink = get_permalink();
		$classes = array();
		$classes['page'] = array('psource_wiki_link_page');
		$classes['discussion'] = array('psource_wiki_link_discussion');
		$classes['history'] = array('psource_wiki_link_history');
		$classes['backlinks'] = array('psource_wiki_link_backlinks');
		$classes['edit'] = array('psource_wiki_link_edit');
		$classes['advanced_edit'] = array('psource_wiki_link_advanced_edit');
		$classes['create'] = array('psource_wiki_link_create');

		if (!isset($_REQUEST['action'])) {
			$classes['page'][] = 'current';
		}

		if (isset($_REQUEST['action'])) {
			switch ($_REQUEST['action']) {
				case 'page':
					$classes['page'][] = 'current';
					break;
				case 'discussion':
					$classes['discussion'][] = 'current';
					break;
				case 'restore':
				case 'diff':
				case 'history':
					$classes['history'][] = 'current';
					break;
				case 'backlinks':
					$classes['backlinks'][] = 'current';
					break;
				case 'edit':
					if (isset($_REQUEST['eaction']) && $_REQUEST['eaction'] == 'create')
					$classes['create'][] = 'current';
					else
					$classes['edit'][] = 'current';
					break;
			}
		}

		$tabs	 = '<ul class="left">';
		$tabs .= '<li class="'.join(' ', $classes['page']).'" ><a href="' . $permalink . '" >' . __('Wiki-Seite', 'ps-wiki') . '</a></li>';

		if (comments_open()) {
			$tabs .= '<li class="'.join(' ', $classes['discussion']).'" ><a href="' . add_query_arg('action', 'discussion', $permalink) . '">' . __('Diskussion', 'ps-wiki') . '</a></li>';
		}

		$tabs .= '<li class="'.join(' ', $classes['history']).'" ><a href="' . add_query_arg('action', 'history', $permalink) . '">' . __('Verlauf', 'ps-wiki') . '</a></li>';
		$tabs .= '<li class="'.join(' ', $classes['backlinks']).'"><a href="' . esc_url(add_query_arg('action', 'backlinks', $permalink)) . '">' . esc_html__('Rückverweise', 'ps-wiki') . '</a></li>';
		$tabs .= '</ul>';

		$post_type_object = get_post_type_object( get_query_var('post_type') );

		if ($post && current_user_can($post_type_object->cap->edit_post, $post->ID)) {
			$tabs .= '<ul class="right">';
			$tabs .= '<li class="'.join(' ', $classes['edit']).'" ><a href="' . add_query_arg('action', 'edit', $permalink) . '">' . __('Bearbeiten', 'ps-wiki') . '</a></li>';
			if (is_user_logged_in()) {
			$tabs .= '<li class="'.join(' ', $classes['advanced_edit']).'" ><a href="' . get_edit_post_link() . '" >' . __('Erweitertes bearbeiten', 'ps-wiki') . '</a></li>';
			}
			$sub_wiki_name = $this->get_setting('sub_wiki_name');
			if (empty($sub_wiki_name)) {
				$sub_wiki_name = __('Sub-Wiki', 'ps-wiki');
			}
			$tabs .= '<li class="'.join(' ', $classes['create']).'"><a href="' . add_query_arg(array('action' => 'edit', 'eaction' => 'create'), $permalink) . '">'.sprintf(__('Neues %s', 'ps-wiki'), $sub_wiki_name).'</a></li>';
			$tabs .= '</ul>';
		}
		$psource_tab_check = 0;

		return $tabs;
	}

	function get_edit_post_link($url, $id = 0, $context = 'display') {
		global $post;
		return $url;
	}

	/**
	 * Liste der Überarbeitungen eines Beitrags anzeigen.
	 *
	 * Kann entweder eine UL mit Edit-Links oder eine TABLE mit Diff-Schnittstelle ausgeben, und
    * Aktionslinks wiederherstellen.
	 *
	 * Zweites Argument steuert Parameter:
	 *	 (bool)		parent : die übergeordnete Version (die "Aktuelle Revision") in die Liste aufnehmen.
	 *	 (string) format : 'list' oder 'form-table'.	'list' outputs UL, 'form-table'
	 *										gibt TABLE mit UI aus.
	 *	 (int)		right	 : welche Revision gerade angezeigt wird - verwendet in
    *                                         Formulartabellenformat.
	 *	 (int)		left	 : welche Revision wird derzeit gegen rechts unterschieden -
	 *										 im Formulartabellenformat verwendet.
	 *
	 * @package ClassicPress
	 * @subpackage Post_Revisions
	 * @since 2.6.0
	 *
	 * @uses wp_get_post_revisions()
	 * @uses wp_post_revision_title()
	 * @uses get_edit_post_link()
	 * @uses get_the_author_meta()
	 *
	 * @todo Aufteilung in zwei Funktionen (Liste, Formulartabelle) ?
	 *
	 * @param int|object $post_id Post ID or post object.
	 * @param string|array $args Siehe Beschreibung {@link wp_parse_args()}.
	 * @return null
	 */
	function list_post_revisions( $post_id = 0, $args = null ) {
		if ( !$post = get_post( $post_id ) )
			return;

		$content = '';
		$defaults = array( 'parent' => false, 'right' => false, 'left' => false, 'format' => 'list', 'type' => 'all' );

		extract( wp_parse_args( $args, $defaults ), EXTR_SKIP );

		switch ( $type ) {
			case 'autosave' :
				if ( !$autosave = wp_get_post_autosave( $post->ID ) )
					return;

				$revisions = array( $autosave );
				break;

			case 'revision' : // nur Überarbeitungen - Autosave später entfernen
			case 'all' :
			default :
				if ( !$revisions = wp_get_post_revisions( $post->ID ) )
					 return;
				break;
		}

		/* Übersetzer: Post-Revision: 1: wann, 2: Name des Autors */
		$titlef = _x( '%1$s von %2$s', 'post revision' );

		if ( $parent )
			array_unshift( $revisions, $post );

		$rows = '';
		$class = false;
		$can_edit_post = current_user_can( 'edit_wiki', $post->ID );

		foreach ( $revisions as $revision ) {
			/*if ( !current_user_can( 'read_post', $revision->ID ) )
			continue;*/
			if ( 'revision' === $type && wp_is_post_autosave( $revision ) )
				continue;

			$date = wp_post_revision_title( $revision, false );
			$name = get_the_author_meta( 'display_name', $revision->post_author );

			if ( 'form-table' == $format ) {
				if ( $left )
					$left_checked = $left == $revision->ID ? ' checked="checked"' : '';
				else
					$left_checked = (isset($right_checked) && $right_checked) ? ' checked="checked"' : ''; // [sic] (the next one)
				$right_checked = $right == $revision->ID ? ' checked="checked"' : '';

				$class = $class ? '' : " class='alternate'";

				if ( $post->ID != $revision->ID && $can_edit_post && current_user_can( 'read_post', $revision->ID ) )
					$actions = '<a class="psource-wiki-restore-link" href="' . wp_nonce_url( add_query_arg( array( 'revision' => $revision->ID, 'action' => 'restore' ) ), "restore-post_$post->ID|$revision->ID" ) . '">' . __( 'Wiederherstellen', 'ps-wiki' ) . '</a>';
				else
					$actions = ' ';
				$rows .= "<tr$class data-revision-id='" . absint( $revision->ID ) . "'>\n";
				$rows .= "\t<td class='revision-selector' data-label='" . esc_attr_x( 'Von', 'revisions column name', 'ps-wiki' ) . "'><input type='radio' name='left' value='{$revision->ID}' {$left_checked} aria-label='" . esc_attr( sprintf( __( '%s als ältere Revision wählen', 'ps-wiki' ), $date ) ) . "' /></td>\n";
				$rows .= "\t<td class='revision-selector' data-label='" . esc_attr_x( 'Bis', 'revisions column name', 'ps-wiki' ) . "'><input type='radio' name='right' value='{$revision->ID}' {$right_checked} aria-label='" . esc_attr( sprintf( __( '%s als neuere Revision wählen', 'ps-wiki' ), $date ) ) . "' /></td>\n";
				$rows .= "\t<td class='revision-date' data-label='" . esc_attr_x( 'Datum erstellt', 'revisions column name', 'ps-wiki' ) . "'>$date</td>\n";
				$rows .= "\t<td class='revision-author' data-label='" . esc_attr__( 'Autor', 'ps-wiki' ) . "'>" . esc_html( $name ) . "</td>\n";
				$rows .= "\t<td class='action-links' data-label='" . esc_attr__( 'Aktionen', 'ps-wiki' ) . "'>$actions</td>\n";
				$rows .= "</tr>\n";
			} else {
				$title = sprintf( $titlef, $date, $name );
				$rows .= "\t<li>$title</li>\n";
			}
		}

		if ( 'form-table' == $format ) :
			$content .= '<form class="psource-wiki-revisions-form" action="'.esc_url( get_permalink() ).'" method="get">';
			$content .= '<div class="psource-wiki-revisions-toolbar">';
			$content .= '<h3>'.esc_html__( 'Revisionen', 'ps-wiki' ).'</h3>';
			$content .= '<div class="psource-wiki-revisions-controls">';
			$content .= '<p class="psource-wiki-revisions-status" aria-live="polite"></p>';
			$content .= '<input type="submit" class="button-secondary" value="'.esc_attr( __('Revisionen vergleichen', 'ps-wiki' ) ).'" />';
			$content .= '</div>';
			$content .= '<input type="hidden" name="action" value="diff" />';
			$content .= '<input type="hidden" name="post_type" value="'.esc_attr($post->post_type).'" />';
			$content .= '</div>';
			$content .= '<div class="psource-wiki-revisions-table-wrap">';
			$content .= '<table class="widefat post-revisions" cellspacing="0" id="post-revisions">';
			$content .= '<thead>';
			$content .= '<tr>';
			$content .= '<th scope="col">'._x( 'Von', 'revisions column name', 'ps-wiki' ).'</th>';
			$content .= '<th scope="col">'._x( 'Bis', 'revisions column name', 'ps-wiki' ).'</th>';
			$content .= '<th scope="col">'._x( 'Datum erstellt', 'revisions column name', 'ps-wiki' ).'</th>';
			$content .= '<th scope="col">'.__( 'Autor', 'wiki', 'ps-wiki' ).'</th>';
			$content .= '<th scope="col" class="action-links">'.__( 'Aktionen', 'ps-wiki' ).'</th>';
			$content .= '</tr>';
			$content .= '</thead>';
			$content .= '<tbody>';
			$content .= $rows;
			$content .= '</tbody>';
			$content .= '</table>';
			$content .= '</div>';
			$content .= '</form>';
		else :
			$content .= "<ul class='post-revisions'>\n";
			$content .= $rows;
			$content .= "</ul>";
		endif;

		return $content;
	}

	function user_has_cap( $allcaps, $caps = null, $args = null, $user = null ) {
		global $blog_id, $post;

		if ( ! $user || ! is_array($caps) ) {
			return $allcaps;
		}

		$capable = false;

		if (preg_match('/(_wiki|_wikis)/i', join(',', $caps )) > 0) {
			if (in_array('administrator', $user->roles) || ($user->ID && is_super_admin($user->ID))) {

				foreach ($caps as $cap) {
					$allcaps[$cap] = 1;
				}
				return $allcaps;
			}

			foreach ($caps as $cap) {
				$capable = false;
				switch ($cap) {
					case 'review_wikis':
						break;
					case 'read_wiki':
						$capable = true;
						break;
					case 'edit_others_wikis':
					case 'edit_published_wikis':
					case 'edit_wikis':
					case 'edit_wiki':

						if (isset($args[2])) {
							$edit_post = get_post($args[2]);
						} else if (isset($_REQUEST['post_ID'])) {
							$edit_post = get_post($_REQUEST['post_ID']);
						} else {
							$edit_post = $post;
						}

						if ($edit_post) {
							$current_privileges = get_post_meta($edit_post->ID, 'psource_wiki_privileges', true);

							if ( empty($current_privileges) ) {
								$current_privileges = array('edit_posts');
							}

							if ($edit_post->post_status == 'auto-draft') {
								$capable = $user->ID > 0 && (int) $edit_post->post_author === (int) $user->ID
									&& $this->can_create_wiki((int) $edit_post->post_parent, $user);
							} else if ($user->ID == 0) {
								if (in_array('anyone', $current_privileges)) {
									$capable = true;
								}
							} else {
								if (in_array('edit_posts', $current_privileges) && user_can($user, 'edit_posts')) {
									$capable = true;
								} else if (in_array('site', $current_privileges) && user_can($user, 'read')) {
									$capable = true;
								} else if (in_array('network', $current_privileges) && $user->ID > 0) {
									$capable = true;
								} else if (in_array('anyone', $current_privileges)) {
									$capable = true;
								}
							}
						} else if (user_can($user, 'edit_posts')) {
							$capable = true;
						}
						break;

					default:

						if (isset($args[1]) && isset($args[2])) {
							if (user_can($user, preg_replace('/_wiki/i', '_post', $cap), $args[1], $args[2])) {
								$capable = true;
							}
						} else if (isset($args[1])) {
							if (user_can($user, preg_replace('/_wiki/i', '_post', $cap), $args[1])) {
								$capable = true;
							}
						} else if (user_can($user, preg_replace('/_wiki/i', '_post', $cap))) {
							$capable = true;
						}
						break;
				}

				if ($capable) {
					$allcaps[$cap] = 1;

				}
			}
		}
		return $allcaps;
	}

	function role_has_cap($capabilities, $cap, $name) {
		// nichts zu tun
		return $capabilities;
	}

	/**
	 * Installieren
	 *
	 * @$uses	$wpdb
	 */
	function install() {
		global $wpdb;

		if ( get_option('wiki_version', false) == $this->version )
			return true;

		// Upgrade-/Erstellungsfunktionen für ClassicPress-Datenbanken
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// Holt sich die richtige Zeichensortierung
		$charset_collate = '';

		if ( ! empty($wpdb->charset) )
			$charset_collate .= "DEFAULT CHARSET $wpdb->charset";
		if ( ! empty($wpdb->collate) )
			$charset_collate .= " COLLATE $wpdb->collate";

		// Richtet die Abonnementtabelle ein
		dbDelta("
			CREATE TABLE {$this->db_prefix}wiki_subscriptions (
				ID BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				blog_id BIGINT(20) NOT NULL,
				wiki_id BIGINT(20) NOT NULL,
				user_id BIGINT(20),
				email VARCHAR(255),
				PRIMARY KEY  (ID)
			) ENGINE=InnoDB $charset_collate;");

		$table = $this->db_prefix . 'wiki_subscriptions';
		$found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
		if ( $found !== $table ) {
			error_log('PS Wiki: Subscription table setup failed: ' . $wpdb->last_error);
			return false;
		}
		if ( ! $this->setup_blog() ) {
			return false;
		}
		update_option('wiki_version', $this->version);
		if ( get_option('wiki_version', false) != $this->version ) {
			error_log('PS Wiki: Could not save the site setup version.');
			return false;
		}
		return true;
	}

	/**
	 * Richtet ein Blog ein - aufgerufen von install() und new_blog()
	 *
	 * @param int $blog (Optional) Wenn multisite blog_id übergeben wird, ansonsten NULL.
	 */
	function setup_blog( $blog_id = NULL ) {
		$previous_settings = $this->settings;
		if ( !is_null($blog_id) )
			switch_to_blog($blog_id);
		// Administratorberechtigungen festlegen
		$role = get_role('administrator');
		if ( ! $role ) {
			if ( !is_null($blog_id) ) {
				restore_current_blog();
			}
			error_log('PS Wiki: Administrator role is unavailable; site setup will be retried.');
			return false;
		}
		$role->add_cap('edit_wiki_privileges');
		if ( ! $role->has_cap('edit_wiki_privileges') ) {
			if ( !is_null($blog_id) ) {
				restore_current_blog();
			}
			error_log('PS Wiki: Could not assign the administrator permission.');
			return false;
		}

		// Standardeinstellungen festlegen
		$default_settings = array(
			'slug' => 'wiki',
			'breadcrumbs_in_title' => 0,
			'wiki_name' => __('Wikis', 'ps-wiki'),
			'sub_wiki_name' => __('Sub-Wikis', 'ps-wiki'),
			'sub_wiki_order_by' => 'menu_order',
			'sub_wiki_order' => 'ASC',
			'autolink_enabled' => 1,
			'toc_auto' => 0
		);
		$default_settings = $this->network->defaults($default_settings);

		// Migriert und löscht den Namen der alten Einstellungsoption, was nicht sehr intuitiv ist
		$old_settings = get_option('wiki_default');
		if ( $old_settings )
			$settings = $old_settings;
		else
			$settings = get_option('wiki_settings');
		// Einstellungen zusammenführen
		if ( is_array($settings) )
			$settings = wp_parse_args($settings, $default_settings);
		else
			$settings = $default_settings;
		// Update settings
		$this->settings = $this->network->effective($settings);

		update_option('wiki_settings', $settings);
		update_option('wiki_flush_rewrites', 1);
		$success = get_option('wiki_settings') == $settings && (int) get_option('wiki_flush_rewrites') === 1;
		if ( $success && $old_settings && ! delete_option('wiki_default') && get_option('wiki_default') ) {
			$success = false;
			error_log('PS Wiki: Could not remove migrated legacy settings.');
		}
		if ( ! $success ) {
			error_log('PS Wiki: Could not save site settings or the rewrite flag.');
		}

		if ( !is_null($blog_id) ) {
			restore_current_blog();
			$this->settings = $previous_settings;
			refresh_blog_details($blog_id);
		}
		return $success;
	}

	/**
	 * Initialisiert das Plugin
	 *
	 * @see		http://codex.wordpress.org/Plugin_API/Action_Reference
	 * @see		http://adambrown.info/p/wp_hooks/hook/init
	 */
	function init() {
		global $wpdb, $wp_rewrite, $current_user, $blog_id, $wp_roles;

		$this->install();	//Wir führen dies hier aus, weil Aktivierungs-Hooks beim Aktualisieren nicht ausgelöst werden - siehe http://wp.mu/8kv

		$this->settings = $this->network->effective((array) get_option('wiki_settings'));

		if ( is_admin() ) {
			$this->init_admin_pages();
		}

		if (preg_match('/mu\-plugin/', $this->plugin_dir) > 0)
			load_muplugin_textdomain('ps-wiki', dirname(plugin_basename(__FILE__)).'/languages');
		else
			load_plugin_textdomain('ps-wiki', false, dirname(plugin_basename(__FILE__)).'/languages');
		// Taxonomien MÜSSEN vor benutzerdefinierten Beitragstypen registriert werden
		Wiki_Features::get_instance()->register_taxonomies();

		$this->register_post_types();
		$this->reviews->register_post_type();

		if ( ! is_admin() && isset($_POST['action'], $_POST['post_type'])
			&& 'editpost' === $_POST['action'] && 'psource_wiki' === $_POST['post_type'] ) {
			$post_id = isset($_POST['post_ID']) ? absint($_POST['post_ID']) : 0;
			if ( ! $post_id || ! isset($_POST['_wpnonce']) || ! is_string($_POST['_wpnonce'])
				|| ! wp_verify_nonce($_POST['_wpnonce'], 'wiki-editpost_' . $post_id) ) {
				wp_die(__('Die Bearbeitung konnte nicht überprüft werden. Bitte lade die Seite erneut.', 'ps-wiki'));
			}
			$post_id = $this->edit_post($_POST);
			$redirect = get_permalink($post_id);
			if ( $this->last_review_id ) {
				$redirect = add_query_arg('wiki_review', 'submitted', $redirect);
			}
			wp_safe_redirect($redirect);
			exit();
		}

		if (isset($_REQUEST['subscribe'], $_REQUEST['_wpnonce'], $_REQUEST['post_id'])
			&& is_string($_REQUEST['_wpnonce']) && is_scalar($_REQUEST['post_id'])
			&& wp_verify_nonce($_REQUEST['_wpnonce'], "wiki-subscribe-wiki_{$_REQUEST['post_id']}")) {
			$subscription_post = get_post(absint($_REQUEST['post_id']));
			if ( ! $subscription_post || 'psource_wiki' !== $subscription_post->post_type || 'publish' !== $subscription_post->post_status
				|| '' !== $subscription_post->post_password || 'enabled' !== get_post_meta($subscription_post->ID, 'psource_wiki_email_notification', true) ) {
				wp_die(__('Für diese Wiki-Seite können keine Benachrichtigungen abonniert werden.', 'ps-wiki'));
			}
			if (isset($_REQUEST['email'])) {
				if ( ! is_string($_REQUEST['email']) ) {
					wp_die(__('Bitte gib eine gültige E-Mail-Adresse ein.', 'ps-wiki'));
				}
				$email = sanitize_email(wp_unslash($_REQUEST['email']));
				if ( ! is_email($email) ) {
					wp_die(__('Bitte gib eine gültige E-Mail-Adresse ein.', 'ps-wiki'));
				}
				if ($wpdb->insert("{$this->db_prefix}wiki_subscriptions",
					array('blog_id' => $blog_id,
					'wiki_id' => absint($_REQUEST['post_id']),
					'email' => $email))) {
					setcookie('psource_wiki_email', $email, time()+3600*24*365, '/', '', is_ssl(), true);
					wp_redirect(get_permalink($_REQUEST['post_id']));
					exit();
				}
				wp_die(__('Das Abonnement konnte nicht gespeichert werden.', 'ps-wiki'));
			} elseif (is_user_logged_in()) {
				$result = $wpdb->insert("{$this->db_prefix}wiki_subscriptions", array(
					'blog_id' => $blog_id,
					'wiki_id' => $_REQUEST['post_id'],
					'user_id' => $current_user->ID
				));

				if ( false !== $result ) {
					wp_redirect(get_permalink($_REQUEST['post_id']));
					exit();
				}
				wp_die(__('Das Abonnement konnte nicht gespeichert werden.', 'ps-wiki'));
			}
		}

		if (isset($_GET['action']) && $_GET['action'] == 'cancel-wiki-subscription') {
			$sid = isset($_GET['sid']) ? absint($_GET['sid']) : 0;
			$token = isset($_GET['token']) && is_string($_GET['token']) ? wp_unslash($_GET['token']) : '';
			if ( ! $sid || ! hash_equals($this->notifications->cancellation_token($sid, $blog_id), $token) ) {
				wp_die(__('Dieser Abmeldelink ist ungültig.', 'ps-wiki'));
			}
			$result = $wpdb->delete("{$this->db_prefix}wiki_subscriptions", array('ID' => $sid, 'blog_id' => $blog_id), array('%d', '%d'));
			if ( false === $result ) {
				wp_die(__('Das Abonnement konnte nicht gekündigt werden.', 'ps-wiki'));
			}
			wp_safe_redirect(home_url('/'));
			exit();
		}
	}

	/**
	 * Initialisiert die Plugin-Admin-Seiten
	 */
	function init_admin_pages() {
		$files = $this->get_dir_files($this->plugin_dir . 'admin-pages');
		foreach ( $files as $file )
		include_once $file;
	}

	/**
	 * Holt sich alle Dateien aus einem bestimmten Verzeichnis
	 * @param string $dir Der vollständige Pfad des Verzeichnisses
	 * @param string $ext Holt sich nur Dateien mit einer bestimmten Erweiterung. Auf NULL setzen, um alle Dateien zu erhalten.
	 */
	function get_dir_files( $dir, $ext = 'php' ) {
		$files = array();
		$dir = trailingslashit($dir);

		if ( !is_null($ext) )
			$ext = '.' . $ext;

		if ( !is_readable($dir) )
			return false;

		$files = glob($dir . '*' . $ext);
		return ( empty($files) ) ? false : $files;
	}

	/**
	 * Registriert benutzerdefinierte Beitragstypen des Plugins
	 * @since 1.0.0
	 */
	function register_post_types() {
		$slug = $this->settings['slug'];
		register_post_type('psource_wiki', array(
				'labels' => array(
					'name' 				 => __('Wikis', 'ps-wiki'),
					'singular_name' 	 => __('Wiki', 'ps-wiki'),
					'add_new' 			 => __('Wiki hinzufügen', 'ps-wiki'),
					'add_new_item'  	 => __('Neues Wiki hinzufügen', 'ps-wiki'),
					'edit_item'			 => __('Wiki bearbeiten', 'ps-wiki'),
					'new_item' 			 => __('Neues Wiki', 'ps-wiki'),
					'view_item' 		 => __('Wiki anzeigen', 'ps-wiki'),
					'search_items'  	 => __('Suche Wiki', 'ps-wiki'),
					'not_found' 		 =>	 __('Kein Wiki gefunden', 'ps-wiki'),
					'not_found_in_trash' => __('Im Papierkorb wurden keine Wikis gefunden', 'ps-wiki'),
					'menu_name' 		 => __('Wikis', 'ps-wiki')
				),

				'public' => true,
				'show_in_rest' => ! function_exists('classicpress_version') && (bool) $this->get_setting('block_editor_enabled', 0),
				'capability_type' => 'wiki',
				'hierarchical' => true,
				'map_meta_cap' => true,
				'query_var' => true,

				'supports' => array(
					'title',
					'editor',
					'author',
					'revisions',
					'comments',
					'page-attributes',
					'thumbnail',
				),

				'has_archive' => true,
				'rewrite' => array(
					'slug' => $slug,
					'with_front' => false
				),

				'menu_icon' => $this->plugin_url . '/images/icon.png',
				'taxonomies' => array(
					'psource_wiki_category',
					'psource_wiki_tag',
				),
			)
		);
	}

	function wp_enqueue_scripts() {
		if ( !is_singular('psource_wiki') && !is_post_type_archive('psource_wiki') && !is_tax('psource_wiki_category') ) { return; }
		wp_enqueue_script('utils');
		wp_enqueue_script('jquery');
		wp_scripts()->add_data('jquery', 'group', 0);
		wp_enqueue_script('psource_wiki-js', $this->plugin_url . 'js/wiki.js', array('jquery'), $this->version);
		wp_enqueue_style('psource_wiki-css', $this->plugin_url . 'css/style.css', null, $this->version);
		wp_enqueue_style('psource_wiki-print-css', $this->plugin_url . 'css/print.css', null, $this->version, 'print');
		wp_localize_script('psource_wiki-js', 'Wiki', array(
			'restoreMessage' => __('Bist Du sicher, dass Sie diese Version wiederherstellen möchtest?', 'ps-wiki'),
			'comparePrompt' => __('Wähle zwei unterschiedliche Revisionen aus.', 'ps-wiki'),
			'compareSelection' => __('Vergleich: %1$s bis %2$s', 'ps-wiki'),
			'compareLoading' => __('Vergleich wird geladen …', 'ps-wiki'),
		));
	}

	   // Benachrichtigungs-Logik ausgelagert nach WikiNotifications
	   function is_subscribed() {
		   return $this->notifications->is_subscribed();
	   }

	function meta_boxes() {
		global $post, $current_user;

		if ($post->post_author == $current_user->ID || current_user_can('edit_posts')) {
			add_meta_box('psource-wiki-notifications', __('Wiki-E-Mail-Benachrichtigungen', 'ps-wiki'), array(&$this, 'notifications_meta_box'), 'psource_wiki', 'side');
		}
	}

	function post_type_link($permalink, $post_id, $leavename) {
		$post = get_post($post_id);
		$rewritecode = array(
			'%psource_wiki%'
		);

		if ($post->post_type == 'psource_wiki' && '' != $permalink) {
			$ptype = get_post_type_object($post->post_type);

			if ($ptype->hierarchical) {
			$uri = get_page_uri($post);
			$uri = untrailingslashit($uri);
			$uri = strrev( stristr( strrev( $uri ), '/' ) );
			$uri = untrailingslashit($uri);

				if (!empty($uri)) {
					$uri .= '/';
					$permalink = str_replace('%psource_wiki%', "{$uri}%psource_wiki%", $permalink);
				}

			}

			$rewritereplace = array(
				($post->post_name == "")?(isset($post->id)?$post->id:0):$post->post_name
			);
			$permalink = str_replace($rewritecode, $rewritereplace, $permalink);
		} else {
			// wenn nicht die Pretty Permalink-Option verwendet
		}
		return $permalink;
	}

	function name_save($post_name) {
    	if (isset($_POST['post_type']) && $_POST['post_type'] == 'psource_wiki' && empty($post_name)) {
        	$post_name = $_POST['post_title'];
    	}
    	return $post_name;
	}

	   // Benachrichtigungs-Logik ausgelagert nach WikiNotifications
	   function notifications_meta_box($post, $echo = true) {
		   return $this->notifications->notifications_meta_box($post, $echo);
	   }

	function save_wiki_meta($post_id, $post = null) {
		//Schnellbearbeitung überspringen
		if ( defined('DOING_AJAX') )
			return;

		if ( $post && $post->post_type == "psource_wiki" && isset( $_POST['psource_wiki_notifications_meta'] )
			&& is_user_logged_in() && current_user_can('edit_post', $post_id)
			&& isset($_POST['_wpnonce']) && is_string($_POST['_wpnonce'])
			&& (wp_verify_nonce($_POST['_wpnonce'], 'wiki-editpost_' . $post_id) || wp_verify_nonce($_POST['_wpnonce'], 'update-post_' . $post_id)) ) {
			$meta = get_post_custom($post_id);
			$email_notify = isset($_POST['psource_wiki_email_notification']) && 'enabled' === $_POST['psource_wiki_email_notification'] ? 'enabled' : 0;
			update_post_meta($post_id, 'psource_wiki_email_notification', $email_notify);
			//für jedes andere Plugin, in das man sich einklinken kann
			do_action( 'psource_wiki_save_notifications_meta', $post_id, $meta );
		}
	}

	function widgets_init() {
		include_once 'lib/classes/WikiWidget.php';
		register_widget('WikiWidget');
	}


}

$wiki = Wiki::get_instance();

if ( file_exists($wiki->plugin_dir . 'premium/wiki-features.php') ) {
	require_once $wiki->plugin_dir . 'premium/wiki-features.php';
}

require_once dirname(__FILE__) . '/lib/functions-wiki-autolink.php';

// Archiv-Titel für Wiki-Kategorien anpassen
add_filter('get_the_archive_title', function($title) {
	if (is_tax('psource_wiki_category')) {
		$term = get_queried_object();
		if ($term && !is_wp_error($term)) {
			return esc_html($term->name);
		}
	}
	return $title;
});


