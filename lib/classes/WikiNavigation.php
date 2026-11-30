<?php

class WikiNavigation {
	const PAGE_SIZE = 100;

	public function __construct() {
		add_shortcode('ps_wiki_tree', array($this, 'tree'));
		add_shortcode('ps_wiki_backlinks', array($this, 'backlinks'));
		add_shortcode('ps_wiki_missing', array($this, 'missing'));
		add_shortcode('ps_wiki_search', array($this, 'search_form'));
		add_action('wp_ajax_ps_wiki_suggest', array($this, 'suggestions'));
		add_action('wp_ajax_nopriv_ps_wiki_suggest', array($this, 'suggestions'));
	}

	private function readable($post) {
		if ( ! $post || 'psource_wiki' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return false;
		}
		if ( is_user_logged_in() ) {
			return current_user_can('read_post', $post->ID);
		}
		$user = new WP_User(0);
		$caps = map_meta_cap('read_post', 0, $post->ID);
		$allcaps = apply_filters('user_has_cap', array('read' => true), $caps, array('read_post', 0, $post->ID), $user);
		foreach ( $caps as $cap ) {
			if ( 'do_not_allow' === $cap || empty($allcaps[$cap]) ) {
				return false;
			}
		}
		return true;
	}

	private function link($post) {
		return '<a href="' . esc_url(get_permalink($post)) . '">' . esc_html($post->post_title) . '</a>';
	}

	public function tree() {
		$posts = get_posts(array(
			'post_type' => 'psource_wiki', 'post_status' => 'publish',
			'posts_per_page' => 501, 'orderby' => 'title', 'order' => 'ASC',
			'no_found_rows' => true,
		));
		$truncated = count($posts) > 500;
		$children = array();
		$visible = array();
		foreach ( array_slice($posts, 0, 500) as $post ) {
			if ( $this->readable($post) ) {
				$visible[$post->ID] = $post;
			}
		}
		foreach ( $visible as $post ) {
			$parent = isset($visible[$post->post_parent]) && $post->post_parent !== $post->ID ? (int) $post->post_parent : 0;
			$children[$parent][] = $post;
		}
		$html = $this->tree_level($children, 0, array());
		if ( ! $html ) {
			$html = '<p>' . esc_html__('Keine Wiki-Seiten gefunden.', 'ps-wiki') . '</p>';
		}
		if ( $truncated ) {
			$html .= '<p>' . esc_html__('Der Seitenbaum zeigt höchstens 500 Seiten. Verwende für weitere Seiten die Wiki-Suche.', 'ps-wiki') . '</p>';
		}
		return $html;
	}

	private function tree_level($children, $parent, $ancestors) {
		if ( empty($children[$parent]) || count($ancestors) >= 100 ) {
			return '';
		}
		$html = '<ul class="ps-wiki-tree">';
		foreach ( $children[$parent] as $post ) {
			if ( isset($ancestors[$post->ID]) ) {
				continue;
			}
			$path = $ancestors;
			$path[$post->ID] = true;
			$html .= '<li>' . $this->link($post) . $this->tree_level($children, $post->ID, $path) . '</li>';
		}
		return $html . '</ul>';
	}

	private function page_number() {
		return isset($_GET['ps_wiki_links_page']) && is_scalar($_GET['ps_wiki_links_page'])
			? min(10000, max(1, absint($_GET['ps_wiki_links_page']))) : 1;
	}

	private function page_links($page, $more) {
		$html = '<nav class="ps-wiki-link-pages" aria-label="' . esc_attr__('Wiki-Seiten blättern', 'ps-wiki') . '">';
		if ( $page > 1 ) {
			$html .= '<a href="' . esc_url(add_query_arg('ps_wiki_links_page', $page - 1)) . '">' . esc_html__('Zurück', 'ps-wiki') . '</a> ';
		}
		if ( $more && $page < 10000 ) {
			$html .= '<a href="' . esc_url(add_query_arg('ps_wiki_links_page', $page + 1)) . '">' . esc_html__('Weiter', 'ps-wiki') . '</a>';
		}
		return $html . '</nav>';
	}

	private function scanned_posts($page) {
		return get_posts(array(
			'post_type' => 'psource_wiki', 'post_status' => 'publish',
			'posts_per_page' => self::PAGE_SIZE + 1, 'offset' => ($page - 1) * self::PAGE_SIZE,
			'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true,
		));
	}

	private function titles($content) {
		preg_match_all('/\[\[([^\]|]+)(?:\|[^\]]*)?\]\]/', $content, $matches);
		return array_unique(array_map('trim', $matches[1]));
	}

	public function backlinks($atts) {
		$atts = shortcode_atts(array('id' => 0), $atts, 'ps_wiki_backlinks');
		$target = get_post(absint($atts['id']) ?: get_the_ID());
		if ( ! $this->readable($target) ) {
			return '<p>' . esc_html__('Die Wiki-Seite ist nicht verfügbar.', 'ps-wiki') . '</p>';
		}
		$page = $this->page_number();
		$posts = $this->scanned_posts($page);
		$items = array();
		$target_title = mb_strtolower($target->post_title);
		foreach ( array_slice($posts, 0, self::PAGE_SIZE) as $post ) {
			if ( $post->ID === $target->ID || ! $this->readable($post) ) {
				continue;
			}
			foreach ( $this->titles($post->post_content) as $title ) {
				if ( mb_strtolower($title) === $target_title ) {
					$items[] = '<li>' . $this->link($post) . '</li>';
					break;
				}
			}
		}
		$html = $items ? '<ul>' . implode('', $items) . '</ul>' : '<p>' . esc_html__('In diesem Abschnitt wurden keine Rückverweise gefunden.', 'ps-wiki') . '</p>';
		return $html . $this->page_links($page, count($posts) > self::PAGE_SIZE);
	}

	public function missing() {
		$page = $this->page_number();
		$posts = $this->scanned_posts($page);
		$missing = array();
		$resolved = array();
		$truncated = false;
		foreach ( array_slice($posts, 0, self::PAGE_SIZE) as $post ) {
			if ( ! $this->readable($post) ) {
				continue;
			}
			foreach ( $this->titles($post->post_content) as $title ) {
				if ( '' === $title ) {
					continue;
				}
				$key = mb_strtolower($title);
				if ( ! array_key_exists($key, $resolved) ) {
					if ( count($resolved) >= 200 ) {
						$truncated = true;
						break 2;
					}
					$targets = get_posts(array('post_type' => 'psource_wiki', 'post_status' => 'publish', 'title' => $title, 'numberposts' => 1));
					$resolved[$key] = ! empty($targets) && $this->readable($targets[0]);
				}
				if ( ! $resolved[$key] ) {
					if ( ! isset($missing[$key]) ) {
						$missing[$key] = array('title' => $title, 'sources' => array());
					}
					$missing[$key]['sources'][$post->ID] = $post;
				}
			}
		}
		$items = array();
		foreach ( $missing as $entry ) {
			$sources = array();
			foreach ( $entry['sources'] as $source ) {
				$sources[] = $this->link($source);
			}
			$items[] = '<li>' . esc_html($entry['title']) . ' – ' . implode(', ', $sources) . '</li>';
		}
		$html = $items ? '<ul>' . implode('', $items) . '</ul>' : '<p>' . esc_html__('In diesem Abschnitt wurden keine fehlenden Links gefunden.', 'ps-wiki') . '</p>';
		if ( $truncated ) {
			$html .= '<p>' . esc_html__('Dieser Abschnitt enthält mehr als 200 verschiedene Linkziele und wurde nur teilweise ausgewertet.', 'ps-wiki') . '</p>';
		}
		return $html . $this->page_links($page, count($posts) > self::PAGE_SIZE);
	}

	public function search_form() {
		$id = wp_unique_id('ps-wiki-search-');
		$terms = get_terms(array('taxonomy' => 'psource_wiki_category', 'hide_empty' => true));
		$tags = get_terms(array('taxonomy' => 'psource_wiki_tag', 'hide_empty' => true));
		wp_enqueue_script('ps-wiki-search', plugins_url('js/wiki-search.js', dirname(__DIR__, 2) . '/wiki.php'), array(), '1.0', true);
		$query = isset($_GET['s']) && is_string($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
		$category = isset($_GET['psource_wiki_category']) && is_string($_GET['psource_wiki_category']) ? sanitize_title(wp_unslash($_GET['psource_wiki_category'])) : '';
		$tag = isset($_GET['psource_wiki_tag']) && is_string($_GET['psource_wiki_tag']) ? sanitize_title(wp_unslash($_GET['psource_wiki_tag'])) : '';
		$html = '<form role="search" method="get" action="' . esc_url(home_url('/')) . '" class="ps-wiki-search" data-suggest-url="' . esc_url(admin_url('admin-ajax.php')) . '">';
		$html .= '<label for="' . esc_attr($id) . '">' . esc_html__('Wiki suchen', 'ps-wiki') . '</label> ';
		$html .= '<input id="' . esc_attr($id) . '" name="s" type="search" list="' . esc_attr($id) . '-suggestions" value="' . esc_attr($query) . '" autocomplete="off" />';
		$html .= '<datalist id="' . esc_attr($id) . '-suggestions"></datalist><input type="hidden" name="post_type" value="psource_wiki" /> ';
		$html .= '<label for="' . esc_attr($id) . '-category">' . esc_html__('Kategorie', 'ps-wiki') . '</label> ';
		$html .= '<select id="' . esc_attr($id) . '-category" name="psource_wiki_category"><option value="">' . esc_html__('Alle Kategorien', 'ps-wiki') . '</option>';
		if ( ! is_wp_error($terms) ) {
			foreach ( $terms as $term ) {
				$html .= '<option value="' . esc_attr($term->slug) . '"' . selected($category, $term->slug, false) . '>' . esc_html($term->name) . '</option>';
			}
		}
		$html .= '</select> ';
		$html .= '<label for="' . esc_attr($id) . '-tag">' . esc_html__('Schlagwort', 'ps-wiki') . '</label> ';
		$html .= '<select id="' . esc_attr($id) . '-tag" name="psource_wiki_tag"><option value="">' . esc_html__('Alle Schlagwörter', 'ps-wiki') . '</option>';
		if ( ! is_wp_error($tags) ) {
			foreach ( $tags as $term ) {
				$html .= '<option value="' . esc_attr($term->slug) . '"' . selected($tag, $term->slug, false) . '>' . esc_html($term->name) . '</option>';
			}
		}
		$html .= '</select> <button type="submit">' . esc_html__('Suchen', 'ps-wiki') . '</button>';
		if ( is_wp_error($terms) || is_wp_error($tags) ) {
			$html .= '<p>' . esc_html__('Die Wiki-Filter konnten nicht vollständig geladen werden.', 'ps-wiki') . '</p>';
		}
		$html .= '</form>';
		return $html;
	}

	public function find_suggestions($query) {
		$query = trim($query);
		if ( mb_strlen($query) < 2 || mb_strlen($query) > 100 ) {
			return array();
		}
		$title_search = function($search, $wp_query) use ($query) {
			global $wpdb;
			if ( ! $wp_query->get('ps_wiki_title_suggestions') ) {
				return $search;
			}
			return $search . $wpdb->prepare(" AND {$wpdb->posts}.post_title LIKE %s", '%' . $wpdb->esc_like($query) . '%');
		};
		add_filter('posts_search', $title_search, 10, 2);
		try {
			$posts = get_posts(array(
				'post_type' => 'psource_wiki', 'post_status' => 'publish', 's' => $query,
				'ps_wiki_title_suggestions' => true, 'suppress_filters' => false,
				'posts_per_page' => 30, 'orderby' => 'title', 'order' => 'ASC', 'no_found_rows' => true,
			));
		} finally {
			remove_filter('posts_search', $title_search, 10);
		}
		$titles = array();
		foreach ( $posts as $post ) {
			if ( $this->readable($post) && false !== mb_stripos($post->post_title, $query) ) {
				$titles[] = $post->post_title;
				if ( count($titles) >= 8 ) {
					break;
				}
			}
		}
		return $titles;
	}

	public function suggestions() {
		$query = isset($_GET['q']) && is_string($_GET['q']) ? sanitize_text_field(wp_unslash($_GET['q'])) : '';
		wp_send_json($this->find_suggestions($query));
	}
}
