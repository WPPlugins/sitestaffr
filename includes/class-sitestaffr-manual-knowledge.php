<?php
/**
 * Facts the owner adds by hand ("Facts you added"): saving one, and asking the middleware to embed it.
 *
 * The body of wp-admin's Knowledge handler (SiteStaffr_Admin::ajax_add_manual_knowledge()) and its
 * embed call, moved here verbatim so the SiteStaffr App's Agent tab (plugin #656) saves a fact, and
 * answers a question the agent couldn't, through the same code: the same sanitizing, the same
 * required text, the same one embed call. The wp-admin handler keeps its nonce and capability checks
 * and calls add().
 *
 * @package SiteStaffr
 * @since   1.73.1
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Manual_Knowledge {

	/** Most facts the App lists, newest first; count() still counts them all. */
	const LIST_LIMIT = 200;

	/** The knowledge table's post_title column (VARCHAR(255)); a longer title is refused in words. */
	const TITLE_MAX = 255;

	/** How long a title the App fills in from a question may be, well inside TITLE_MAX. */
	const TITLE_PREFILL = 200;

	/**
	 * Save a hand-added fact, resolve the question it answers, and embed it.
	 *
	 * @param int    $post_id           WordPress post the fact belongs to (0 for standalone).
	 * @param mixed  $title             Raw title (unslashed); '' takes the post's title or "Manual Knowledge".
	 * @param mixed  $text              Raw text (unslashed). Required.
	 * @param string $resolves_question A coaching question, exactly as read; '' for none.
	 * @return int|WP_Error The new chunk's id, or the refusal's message.
	 */
	public static function add( $post_id, $title, $text, $resolves_question = '' ) {
		$post_id = (int) $post_id;
		$title   = is_string( $title ) ? sanitize_text_field( $title ) : '';
		$text    = is_string( $text ) ? sanitize_textarea_field( $text ) : '';

		if ( empty( $text ) ) {
			return new WP_Error( 'text_required', __( 'Knowledge text is required.', 'sitestaffr' ) );
		}

		if ( empty( $title ) ) {
			$title = $post_id > 0 ? get_the_title( $post_id ) : __( 'Manual Knowledge', 'sitestaffr' );
		}

		// The column holds 255 characters; past that the insert fails and the owner would read only
		// "Failed to save". Say what to change instead.
		if ( self::length( $title ) > self::TITLE_MAX ) {
			/* translators: %d: most characters a title can have. */
			return new WP_Error( 'title_too_long', sprintf( __( 'Title must be %d characters or fewer.', 'sitestaffr' ), self::TITLE_MAX ) );
		}

		$chunk_id = SiteStaffr_Knowledge_Manager::insert_manual_chunk( $post_id, $title, $text );

		if ( false === $chunk_id ) {
			return new WP_Error( 'save_failed', __( 'Failed to save knowledge entry.', 'sitestaffr' ) );
		}

		// Answering a coaching question takes it off the Dashboard panel. Keyed straight from
		// the input: question_key() is its own sanitizer, and sanitize_text_field() first could
		// change the question into one with a different key that never matches.
		if ( is_string( $resolves_question ) && '' !== $resolves_question && class_exists( 'SiteStaffr_Dashboard_Report' ) ) {
			$resolves_question = SiteStaffr_Dashboard_Report::question_key( $resolves_question );
		} else {
			$resolves_question = '';
		}
		if ( '' !== $resolves_question && class_exists( 'SiteStaffr_Coaching' ) ) {
			SiteStaffr_Coaching::resolve( $resolves_question );
		}

		$embed_payload = array(
			'chunks' => array(
				array(
					'text'        => $text,
					'post_id'     => $post_id,
					'chunk_index' => 0,
				),
			),
		);

		$embed_response = self::call_middleware_embed( $embed_payload );
		if ( ! is_wp_error( $embed_response ) && ! empty( $embed_response['embeddings'][0]['vector'] ) ) {
			global $wpdb;
			$table       = SiteStaffr_Database::get_knowledge_table();
			$embedding   = SiteStaffr_Knowledge_Manager::vector_to_binary( $embed_response['embeddings'][0]['vector'] );
			$chunk_title = isset( $embed_response['embeddings'][0]['title'] ) ? sanitize_text_field( $embed_response['embeddings'][0]['title'] ) : '';
			// chunk_title is VARCHAR(200): a longer one would fail the whole update, embedding too.
			$chunk_title = self::cut( $chunk_title, 200 );

			$update_data    = array( 'embedding' => $embedding );
			$update_formats = array( '%s' );
			if ( '' !== $chunk_title ) {
				$update_data['chunk_title'] = $chunk_title;
				$update_formats[]           = '%s';
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				$update_data,
				array( 'id' => $chunk_id ),
				$update_formats,
				array( '%d' )
			);
		}

		return (int) $chunk_id;
	}

	/**
	 * Change a standalone fact: the new text is saved (and embedded) as add() saves it, then the old
	 * entry is removed. wp-admin has no edit; this is its add and its delete, in that order, so a
	 * refused or failed save leaves the old fact as it was. When the old entry is already gone by the
	 * time it is removed (a double tap, or another phone changing it at the same moment), the new
	 * copy is removed too, so one edit never leaves two facts.
	 *
	 * @param int   $chunk_id A fact from facts().
	 * @param mixed $title    Raw title (unslashed).
	 * @param mixed $text     Raw text (unslashed).
	 * @return int|WP_Error The new chunk's id.
	 */
	public static function replace( $chunk_id, $title, $text ) {
		if ( null === self::find( $chunk_id ) ) {
			return new WP_Error( 'not_found', __( 'Could not delete this entry. It may have already been removed.', 'sitestaffr' ) );
		}
		$new_id = self::add( 0, $title, $text );
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}
		if ( ! SiteStaffr_Knowledge_Manager::delete_manual_chunk( (int) $chunk_id ) ) {
			SiteStaffr_Knowledge_Manager::delete_manual_chunk( (int) $new_id );
			return new WP_Error( 'not_found', __( 'This fact was already changed or removed. Check What it knows.', 'sitestaffr' ) );
		}
		return $new_id;
	}

	/**
	 * Remove a standalone fact, as wp-admin's delete does.
	 *
	 * @param int $chunk_id A fact from facts().
	 * @return true|WP_Error
	 */
	public static function remove( $chunk_id ) {
		if ( null === self::find( $chunk_id ) || ! SiteStaffr_Knowledge_Manager::delete_manual_chunk( (int) $chunk_id ) ) {
			return new WP_Error( 'not_found', __( 'Could not delete this entry. It may have already been removed.', 'sitestaffr' ) );
		}
		return true;
	}

	/**
	 * The standalone facts the owner added (post 0, source manual), newest first, at most LIST_LIMIT.
	 *
	 * @return array<int,array{id:int,title:string,text:string}>
	 */
	public static function facts() {
		$out = array();
		foreach ( SiteStaffr_Knowledge_Manager::get_manual_facts( self::LIST_LIMIT ) as $chunk ) {
			$out[] = self::fact_from( $chunk );
		}
		return $out;
	}

	/** How many standalone facts there are, past LIST_LIMIT too. */
	public static function count() {
		return SiteStaffr_Knowledge_Manager::count_manual_facts();
	}

	/**
	 * One standalone fact by id, looked up on its own, so a fact past LIST_LIMIT stays editable;
	 * null when the id is not a standalone fact (a page's chunk, or gone).
	 *
	 * @param mixed $chunk_id Id.
	 * @return array|null
	 */
	public static function find( $chunk_id ) {
		$chunk_id = is_scalar( $chunk_id ) ? (int) $chunk_id : 0;
		if ( $chunk_id <= 0 ) {
			return null;
		}
		$chunk = SiteStaffr_Knowledge_Manager::get_manual_fact( $chunk_id );
		return null === $chunk ? null : self::fact_from( $chunk );
	}

	/**
	 * A title the App fills in from a visitor's question: the question, cut at a word inside
	 * TITLE_PREFILL characters with an ellipsis, so it always saves.
	 *
	 * @param string $question The question as read.
	 * @return string
	 */
	public static function title_from( $question ) {
		$question = trim( preg_replace( '/\s+/u', ' ', (string) $question ) );
		if ( self::length( $question ) <= self::TITLE_PREFILL ) {
			return $question;
		}
		$cut   = self::cut( $question, self::TITLE_PREFILL - 1 );
		$space = strrpos( $cut, ' ' );
		if ( false !== $space && $space > 0 ) {
			$cut = substr( $cut, 0, $space );
		}
		return rtrim( $cut, " ,.;:-" ) . "\u{2026}";
	}

	/** A knowledge row as the App reads it. */
	private static function fact_from( array $chunk ) {
		return array(
			'id'    => (int) $chunk['id'],
			'title' => (string) $chunk['post_title'],
			'text'  => (string) $chunk['content'],
		);
	}

	/** Characters, not bytes, as the column counts them. */
	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );
	}

	/** The first $max characters. */
	private static function cut( $text, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( (string) $text, 0, $max, 'UTF-8' ) : substr( (string) $text, 0, $max );
	}

	/**
	 * Ask the middleware to embed chunks (signed with the site's secret).
	 *
	 * @param array $payload Request body.
	 * @return array|WP_Error Response data or error.
	 */
	public static function call_middleware_embed( $payload ) {
		if ( ! defined( 'SITESTAFFR_MIDDLEWARE_URL' ) || empty( SITESTAFFR_MIDDLEWARE_URL ) ) {
			return new \WP_Error( 'no_middleware', __( 'Middleware not configured.', 'sitestaffr' ) );
		}

		// Per-site secret first (registered sites), then global fallback.
		$api_secret = get_option( 'sitestaffr_site_api_secret', '' );
		if ( empty( $api_secret ) ) {
			$api_secret = get_option( 'sitestaffr_api_secret', '' );
		}
		if ( empty( $api_secret ) ) {
			return new \WP_Error( 'no_secret', __( 'API secret not configured.', 'sitestaffr' ) );
		}

		$body      = wp_json_encode( $payload );
		$timestamp = (string) time();
		$signature = base64_encode( hash_hmac( 'sha256', $timestamp . '.' . $body, $api_secret, true ) );

		$response = wp_remote_post(
			rtrim( SITESTAFFR_MIDDLEWARE_URL, '/' ) . '/api/knowledge/embed',
			array(
				'timeout' => 60,
				'headers' => array(
					'Content-Type'           => 'application/json',
					'X-SiteStaffr-Signature' => $signature,
					'X-SiteStaffr-Timestamp' => $timestamp,
					'X-SiteStaffr-Site-URL'  => esc_url_raw( sitestaffr_canonical_site_url() ),
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || empty( $data['success'] ) ) {
			$msg      = isset( $data['message'] ) ? $data['message'] : __( 'Embedding request failed.', 'sitestaffr' );
			$err_code = isset( $data['error'] ) ? $data['error'] : 'embed_failed';
			return new \WP_Error( $err_code, $msg, array( 'status' => $code ) );
		}

		return $data;
	}
}
