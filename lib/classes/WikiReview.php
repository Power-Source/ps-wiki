<?php

class WikiReview {
	const POST_TYPE = 'ps_wiki_review';

	private $wiki;

	public function __construct($wiki) {
		$this->wiki = $wiki;
		add_action('admin_menu', array($this, 'admin_menu'));
		add_action('admin_post_ps_wiki_review', array($this, 'handle_action'));
	}

	public function register_post_type() {
		register_post_type(self::POST_TYPE, array(
			'public' => false,
			'show_ui' => false,
			'show_in_rest' => false,
			'supports' => array('title', 'editor', 'author', 'excerpt'),
		));
	}

	public function submit($post, $title, $content, $summary) {
		$review_id = wp_insert_post(array(
			'post_type' => self::POST_TYPE,
			'post_status' => 'pending',
			'post_parent' => $post->ID,
			'post_author' => get_current_user_id(),
			'post_title' => $title,
			'post_content' => $content,
			'post_excerpt' => wp_slash($summary),
		), true);
		if ( is_wp_error($review_id) ) {
			return $review_id;
		}
		if ( ! $review_id ) {
			return new WP_Error('wiki_review_create_failed', __('Die Änderung konnte nicht eingereicht werden.', 'ps-wiki'));
		}
		if ( ! add_post_meta($review_id, '_ps_wiki_review_base', $this->wiki->edit_fingerprint($post), true) ) {
			if ( ! wp_delete_post($review_id, true) ) {
				error_log('PS Wiki: Could not remove incomplete review ' . (int) $review_id);
			}
			return new WP_Error('wiki_review_base_failed', __('Die Ausgangsversion konnte nicht gespeichert werden.', 'ps-wiki'));
		}
		return $review_id;
	}

	private function can_review($post) {
		return $post && 'psource_wiki' === $post->post_type
			&& current_user_can($this->review_capability()) && current_user_can('edit_post', $post->ID);
	}

	private function review_capability() {
		return $this->wiki->get_setting('review_separate', 0) ? 'review_wikis' : 'publish_wikis';
	}

	private function admin_url() {
		return current_user_can('edit_wikis')
			? add_query_arg(array('post_type' => 'psource_wiki', 'page' => 'ps_wiki_reviews'), admin_url('edit.php'))
			: add_query_arg('page', 'ps_wiki_reviews', admin_url('index.php'));
	}

	public function resolve($review_id, $decision) {
		$review = get_post($review_id);
		if ( ! $review || self::POST_TYPE !== $review->post_type || 'pending' !== $review->post_status ) {
			return new WP_Error('wiki_review_missing', __('Dieser Änderungsvorschlag ist nicht mehr offen.', 'ps-wiki'));
		}
		$post = get_post($review->post_parent);
		if ( ! $this->can_review($post) ) {
			return new WP_Error('wiki_review_forbidden', __('Du darfst diesen Änderungsvorschlag nicht prüfen.', 'ps-wiki'));
		}
		if ( ! in_array($decision, array('approve', 'reject'), true) ) {
			return new WP_Error('wiki_review_decision', __('Die gewählte Aktion ist ungültig.', 'ps-wiki'));
		}
		if ( 'approve' === $decision ) {
			$base = get_post_meta($review_id, '_ps_wiki_review_base', true);
			if ( 'publish' !== $post->post_status || ! is_string($base) || ! hash_equals($base, $this->wiki->edit_fingerprint($post)) ) {
				return new WP_Error('wiki_review_conflict', __('Die Wiki-Seite hat sich seit der Einreichung geändert. Bitte den Vorschlag erneut auf Grundlage der aktuellen Seite einreichen.', 'ps-wiki'));
			}
			$fields = array('psource_wiki_tags', 'psource_wiki_category', 'psource_wiki_privileges_meta', 'psource_wiki_notifications_meta');
			$saved = array();
			foreach ( $fields as $field ) {
				if ( isset($_POST[$field]) ) {
					$saved[$field] = $_POST[$field];
					unset($_POST[$field]);
				}
			}
			try {
				$result = wp_update_post(array(
					'ID' => $post->ID,
					'post_title' => wp_slash($review->post_title),
					'post_content' => wp_slash($review->post_content),
				), true);
			} finally {
				foreach ( $saved as $field => $value ) {
					$_POST[$field] = $value;
				}
			}
			if ( is_wp_error($result) ) {
				return $result;
			}
			if ( ! $result ) {
				return new WP_Error('wiki_review_save_failed', __('Die Wiki-Seite konnte nicht aktualisiert werden.', 'ps-wiki'));
			}
		}
		$result = wp_update_post(array(
			'ID' => $review_id,
			'post_status' => 'approve' === $decision ? 'private' : 'draft',
		), true);
		if ( is_wp_error($result) || ! $result ) {
			return new WP_Error('wiki_review_close_failed', 'approve' === $decision
				? __('Die Wiki-Seite wurde aktualisiert, aber der Vorschlag konnte nicht abgeschlossen werden.', 'ps-wiki')
				: __('Der Vorschlag konnte nicht abgelehnt werden.', 'ps-wiki'));
		}
		return $post->ID;
	}

	public function admin_menu() {
		$parent = current_user_can('edit_wikis') ? 'edit.php?post_type=psource_wiki' : 'index.php';
		add_submenu_page($parent, __('Änderungsvorschläge', 'ps-wiki'), __('Änderungsvorschläge', 'ps-wiki'), $this->review_capability(), 'ps_wiki_reviews', array($this, 'display'));
	}

	public function handle_action() {
		$review_id = isset($_POST['review_id']) ? absint($_POST['review_id']) : 0;
		$decision = isset($_POST['decision']) && is_string($_POST['decision']) ? sanitize_key($_POST['decision']) : '';
		check_admin_referer('ps_wiki_review_' . $review_id);
		$result = $this->resolve($review_id, $decision);
		if ( is_wp_error($result) ) {
			wp_die(esc_html($result->get_error_message()));
		}
		wp_safe_redirect(add_query_arg('result', $decision, $this->admin_url()));
		exit;
	}

	public function display() {
		if ( ! current_user_can($this->review_capability()) ) {
			wp_die(esc_html__('Du darfst keine Änderungsvorschläge prüfen.', 'ps-wiki'));
		}
		$review_id = isset($_GET['review']) ? absint($_GET['review']) : 0;
		$base_url = $this->admin_url();
		echo '<div class="wrap"><h1>' . esc_html__('Änderungsvorschläge', 'ps-wiki') . '</h1>';
		if ( isset($_GET['result']) && in_array($_GET['result'], array('approve', 'reject'), true) ) {
			echo '<div class="notice notice-success"><p>' . esc_html__('Der Änderungsvorschlag wurde bearbeitet.', 'ps-wiki') . '</p></div>';
		}
		if ( $review_id ) {
			$review = get_post($review_id);
			$post = $review && self::POST_TYPE === $review->post_type ? get_post($review->post_parent) : null;
			if ( ! $review || 'pending' !== $review->post_status || ! $this->can_review($post) ) {
				wp_die(esc_html__('Dieser Änderungsvorschlag ist nicht verfügbar.', 'ps-wiki'));
			}
			echo '<p><a href="' . esc_url($base_url) . '">' . esc_html__('Zurück zur Übersicht', 'ps-wiki') . '</a></p>';
			echo '<h2>' . esc_html(get_the_title($post)) . '</h2>';
			echo '<p><strong>' . esc_html__('Zusammenfassung:', 'ps-wiki') . '</strong> ' . esc_html($review->post_excerpt) . '</p>';
			echo '<h3>' . esc_html__('Titel', 'ps-wiki') . '</h3>';
			$title_diff = wp_text_diff($post->post_title, $review->post_title);
			echo $title_diff ? $title_diff : '<p>' . esc_html__('Keine Änderung.', 'ps-wiki') . '</p>';
			echo '<h3>' . esc_html__('Inhalt', 'ps-wiki') . '</h3>';
			$content_diff = wp_text_diff($post->post_content, $review->post_content);
			echo $content_diff ? $content_diff : '<p>' . esc_html__('Keine Änderung.', 'ps-wiki') . '</p>';
			echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
			wp_nonce_field('ps_wiki_review_' . $review_id);
			echo '<input type="hidden" name="action" value="ps_wiki_review" /><input type="hidden" name="review_id" value="' . (int) $review_id . '" />';
			echo '<button class="button button-primary" name="decision" value="approve">' . esc_html__('Freigeben', 'ps-wiki') . '</button> ';
			echo '<button class="button" name="decision" value="reject">' . esc_html__('Ablehnen', 'ps-wiki') . '</button></form></div>';
			return;
		}
		$paged = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
		$reviews = new WP_Query(array(
			'post_type' => self::POST_TYPE,
			'post_status' => 'pending',
			'posts_per_page' => 20,
			'paged' => $paged,
		));
		echo '<ul>';
		foreach ( $reviews->posts as $review ) {
			$post = get_post($review->post_parent);
			if ( ! $this->can_review($post) ) {
				continue;
			}
			echo '<li><a href="' . esc_url(add_query_arg('review', $review->ID, $base_url)) . '">' . esc_html(get_the_title($post)) . '</a> – ' . esc_html(get_the_date('', $review)) . '</li>';
		}
		echo '</ul>';
		if ( $reviews->max_num_pages > 1 ) {
			echo paginate_links(array('base' => add_query_arg('paged', '%#%', $base_url), 'format' => '', 'current' => $paged, 'total' => $reviews->max_num_pages));
		}
		echo '</div>';
	}
}
