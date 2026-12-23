<?php
/**
 * Read-only checks on Polylang translation groups, plus one confirmed write: linking two translations.
 *
 * @package MultilingualPublishingCheck
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Translation checks with explicit scope and bounded work per batch. */
class MLPC_Checker {
	/** Content items per batch. */
	const BATCH = 10;

	/** Anchors checked per content item. */
	const LINKS = 100;

	/** Candidates shown per missing language. */
	const SUGGESTIONS = 3;

	/** Resolved link targets of the current request.
	 * @var array
	 */
	private static $targets = array();

	/** Whether the Polylang functions this plugin uses are available.
	 * @return bool
	 */
	public static function available() {
		foreach ( array( 'pll_languages_list', 'pll_get_post_language', 'pll_get_post_translations', 'pll_get_post', 'pll_save_post_translations', 'pll_is_translated_post_type', 'pll_home_url' ) as $function ) {
			if ( ! function_exists( $function ) ) {
				return false;
			}
		}
		return true;
	}

	/** Whether Polylang is available and has at least two languages to compare.
	 * @return bool
	 */
	public static function ready() {
		return self::available() && count( self::languages() ) >= 2;
	}

	/** Site languages in Polylang order.
	 * @return array Slug => name.
	 */
	public static function languages() {
		$slugs = pll_languages_list( array( 'fields' => 'slug' ) );
		$names = pll_languages_list( array( 'fields' => 'name' ) );
		if ( ! is_array( $slugs ) || ! $slugs ) {
			return array();
		}
		return ( is_array( $names ) && count( $names ) === count( $slugs ) ) ? array_combine( $slugs, $names ) : array_combine( $slugs, $slugs );
	}

	/** Public post types that Polylang translates.
	 * @return array Post type names.
	 */
	public static function post_types() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
			if ( 'attachment' !== $type && pll_is_translated_post_type( $type ) ) {
				$types[] = $type;
			}
		}
		return $types;
	}

	/** Number of items of a type that a scan covers, in all languages.
	 * @param string $type Post type.
	 * @return int
	 */
	public static function count( $type ) {
		$counts = wp_count_posts( $type );
		$sum    = 0;
		foreach ( self::statuses() as $status ) {
			$sum += isset( $counts->$status ) ? (int) $counts->$status : 0;
		}
		return $sum;
	}

	/** Origins (scheme, host, port) of this site and of per-language domains, for links in the report.
	 * @return array List of origins such as https://example.com.
	 */
	public static function origins() {
		$origins = array();
		$urls    = array( home_url( '/' ) );
		foreach ( pll_languages_list( array( 'fields' => 'slug' ) ) as $slug ) {
			$urls[] = (string) pll_home_url( $slug );
		}
		foreach ( $urls as $url ) {
			$parts = wp_parse_url( $url );
			if ( ! empty( $parts['scheme'] ) && ! empty( $parts['host'] ) ) {
				$origins[] = strtolower( $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) );
			}
		}
		return array_values( array_unique( $origins ) );
	}

	/** Statuses included in a scan.
	 * @return array
	 */
	private static function statuses() {
		return array( 'publish', 'future', 'draft', 'pending', 'private' );
	}

	/** Inspect one batch of content items.
	 * @param string $type Post type.
	 * @param int    $page Batch number, starting at 1.
	 * @return array Report data.
	 */
	public static function batch( $type, $page ) {
		$query     = new WP_Query(
			array(
				'post_type'           => $type,
				'post_status'         => self::statuses(),
				'posts_per_page'      => self::BATCH + 1,
				'offset'              => ( $page - 1 ) * self::BATCH,
				'orderby'             => 'ID',
				'order'               => 'ASC',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
				'lang'                => '',
			)
		);
		$languages = self::languages();
		$rows      = array();
		$count     = 0;
		$links     = 0;
		$langs     = array();
		foreach ( $languages as $slug => $name ) {
			$langs[ $slug ] = array(
				'name'      => (string) $name,
				'published' => 0,
				'pending'   => 0,
				'missing'   => 0,
			);
		}
		foreach ( array_slice( $query->posts, 0, self::BATCH ) as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			++$count;
			$lang = pll_get_post_language( $post->ID, 'slug' );
			if ( ! $lang ) {
				$rows[] = self::row( $post, $languages, 'nolang', __( 'No language assigned. This item cannot be linked to translations or shown in a language switcher.', 'lw-translation-check-for-polylang' ) );
				continue;
			}
			$group = self::group( $post->ID, $lang );
			if ( self::anchor( $group ) === $post->ID ) {
				$rows = array_merge( $rows, self::group_rows( $group, $languages ) );
				// Per language: is this group published, not yet published or missing there?
				foreach ( self::coverage( $group, $languages ) as $state ) {
					$key = 'publish' === $state['state'] ? 'published' : ( 'missing' === $state['state'] ? 'missing' : 'pending' );
					if ( isset( $langs[ $state['slug'] ] ) ) {
						++$langs[ $state['slug'] ][ $key ];
					}
				}
			}
			$result = self::link_rows( $post, $lang, $languages );
			$links += $result['links'];
			$rows   = array_merge( $rows, $result['rows'] );
		}
		$total = 0;
		if ( 1 === $page ) {
			// Number of items of this type, for the progress of "Scan all items"; only counted with the first batch.
			$all   = new WP_Query(
				array(
					'post_type'              => $type,
					'post_status'            => self::statuses(),
					'posts_per_page'         => 1,
					'fields'                 => 'ids',
					'lang'                   => '',
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			$total = (int) $all->found_posts;
		}
		return array(
			'batch' => $page,
			'posts' => $count,
			'links' => $links,
			'more'  => count( $query->posts ) > self::BATCH,
			'rows'  => $rows,
			'langs' => $langs,
			'total' => $total,
		);
	}

	/** Existing members of a translation group.
	 * @param int    $id   Post ID.
	 * @param string $lang Language of the post.
	 * @return array Language slug => WP_Post.
	 */
	private static function group( $id, $lang ) {
		$group        = array();
		$ids          = pll_get_post_translations( $id );
		$ids          = is_array( $ids ) ? $ids : array();
		$ids[ $lang ] = $id;
		foreach ( $ids as $slug => $member ) {
			$post = get_post( (int) $member );
			if ( $post ) {
				$group[ $slug ] = $post;
			}
		}
		return $group;
	}

	/** The member that reports group findings, so that each group is reported once.
	 * @param array $group Group members.
	 * @return int Lowest ID among the scanned statuses.
	 */
	private static function anchor( $group ) {
		$anchor = 0;
		foreach ( $group as $post ) {
			if ( in_array( $post->post_status, self::statuses(), true ) && ( ! $anchor || $post->ID < $anchor ) ) {
				$anchor = $post->ID;
			}
		}
		return $anchor;
	}

	/** Missing and unpublished translations of a group with at least one published member.
	 * @param array $group     Group members.
	 * @param array $languages Site languages.
	 * @return array Rows.
	 */
	private static function group_rows( $group, $languages ) {
		$reference = null;
		foreach ( $languages as $slug => $name ) {
			if ( isset( $group[ $slug ] ) && 'publish' === $group[ $slug ]->post_status ) {
				$reference = $slug;
				break;
			}
		}
		if ( null === $reference ) {
			return array();
		}
		$coverage = self::coverage( $group, $languages );
		$rows     = array();
		foreach ( $group as $slug => $post ) {
			if ( 'publish' !== $post->post_status ) {
				$rows[] = self::row(
					$post,
					$languages,
					'status',
					self::status_message( $post, self::name( $reference, $languages ) ),
					array( 'coverage' => $coverage )
				);
			}
		}
		$missing = array_diff_key( $languages, $group );
		if ( $missing ) {
			$create = array();
			foreach ( $missing as $slug => $name ) {
				$url = self::new_translation_url( $group[ $reference ], $slug );
				if ( '' !== $url ) {
					$create[] = array(
						'slug' => (string) $slug,
						'name' => (string) $name,
						'url'  => $url,
					);
				}
			}
			$row = self::row(
				$group[ $reference ],
				$languages,
				'missing',
				/* translators: %s: comma-separated language names. */
				sprintf( __( 'Published, but there is no linked translation in: %s.', 'lw-translation-check-for-polylang' ), implode( ', ', $missing ) ),
				array(
					'coverage' => $coverage,
					'create'   => $create,
				)
			);
			foreach ( array_keys( $missing ) as $slug ) {
				$row['candidates'] = array_merge( $row['candidates'], self::candidates( $group[ $reference ], $group, $slug, $languages ) );
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/** State of each site language in a group, for the overview of the row.
	 * @param array $group     Group members.
	 * @param array $languages Site languages.
	 * @return array List of slug, name and state (publish, future, draft, pending, private, trash, other or missing).
	 */
	private static function coverage( $group, $languages ) {
		$list = array();
		foreach ( $languages as $slug => $name ) {
			$state = 'missing';
			if ( isset( $group[ $slug ] ) ) {
				$state = in_array( $group[ $slug ]->post_status, array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ), true ) ? $group[ $slug ]->post_status : 'other';
			}
			$list[] = array(
				'slug'  => (string) $slug,
				'name'  => (string) $name,
				'state' => $state,
				'label' => 'missing' === $state ? __( 'missing', 'lw-translation-check-for-polylang' ) : self::status( $group[ $slug ] ),
			);
		}
		return $list;
	}

	/** Address of Polylang's own "add translation" screen for a missing language, or an empty string.
	 * Opens the editor only; nothing is saved until the editor saves.
	 * @param WP_Post $post Published group member.
	 * @param string  $slug Missing language.
	 * @return string
	 */
	private static function new_translation_url( $post, $slug ) {
		if ( ! function_exists( 'PLL' ) ) {
			return '';
		}
		$polylang = PLL();
		$model    = $polylang instanceof PLL_Base ? $polylang->model : null;
		$links    = $polylang instanceof PLL_Base && isset( $polylang->links ) ? $polylang->links : null;
		// is_callable() and not method_exists(): Polylang provides some model methods through __call().
		if ( ! $links || ! is_object( $model ) || ! is_callable( array( $links, 'get_new_post_translation_link' ) ) || ! is_callable( array( $model, 'get_language' ) ) ) {
			return '';
		}
		$language = $model->get_language( $slug );
		if ( ! $language ) {
			return '';
		}
		// Current Polylang expects the post object; older versions pass the ID through get_post(), which accepts the object too.
		$url = $links->get_new_post_translation_link( $post, $language, 'raw' );
		return is_string( $url ) ? $url : '';
	}

	/** Content in another language that may be the lost translation of a group.
	 * @param WP_Post $reference Published group member.
	 * @param array   $group     Group members.
	 * @param string  $slug      Missing language.
	 * @param array   $languages Site languages.
	 * @return array Candidates, best first.
	 */
	private static function candidates( $reference, $group, $slug, $languages ) {
		$time  = strtotime( $reference->post_date );
		$posts = array();
		// Two queries, each ordered towards the reference date, so the closest items come first on both sides.
		foreach ( array( 'before', 'after' ) as $side ) {
			$query = new WP_Query(
				array(
					'post_type'      => $reference->post_type,
					'post_status'    => self::statuses(),
					'lang'           => $slug,
					'posts_per_page' => 15,
					'no_found_rows'  => true,
					'orderby'        => 'date',
					'order'          => 'before' === $side ? 'DESC' : 'ASC',
					'date_query'     => array(
						array(
							'after'     => gmdate( 'Y-m-d H:i:s', 'before' === $side ? $time - 7 * DAY_IN_SECONDS : $time ),
							'before'    => gmdate( 'Y-m-d H:i:s', 'before' === $side ? $time : $time + 7 * DAY_IN_SECONDS ),
							'inclusive' => true,
						),
					),
				)
			);
			foreach ( $query->posts as $post ) {
				$posts[ $post->ID ] = $post;
			}
		}
		$thumb  = (int) get_post_thumbnail_id( $reference );
		$digits = self::numbers( $reference->post_title );
		$found  = array();
		foreach ( $posts as $post ) {
			if ( pll_get_post_language( $post->ID, 'slug' ) !== $slug || ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$other = self::group( $post->ID, $slug );
			if ( array_intersect_key( $other, $group ) ) {
				continue;
			}
			$distance = abs( strtotime( $post->post_date ) - $time );
			$score    = $distance <= DAY_IN_SECONDS ? 2 : 1;
			$reasons  = array( $distance <= DAY_IN_SECONDS ? __( 'date within one day', 'lw-translation-check-for-polylang' ) : __( 'date within seven days', 'lw-translation-check-for-polylang' ) );
			$points   = array( $score );
			if ( self::same_image( $thumb, (int) get_post_thumbnail_id( $post ) ) ) {
				$score    += 3;
				$reasons[] = __( 'same featured image', 'lw-translation-check-for-polylang' );
				$points[]  = 3;
			}
			if ( $digits && array_intersect( $digits, self::numbers( $post->post_title ) ) ) {
				++$score;
				$reasons[] = __( 'same number in the title', 'lw-translation-check-for-polylang' );
				$points[]  = 1;
			}
			$found[] = array(
				'match'     => $score,
				'score'     => $score,
				'distance'  => $distance,
				'source'    => $reference->ID,
				'id'        => $post->ID,
				'lang'      => self::name( $slug, $languages ),
				'lang_slug' => (string) $slug,
				'title'     => self::title( $post ),
				'status'    => self::status( $post ),
				'edit'      => (string) get_edit_post_link( $post->ID, 'raw' ),
				'reasons'   => $reasons,
				'points'    => $points,
			);
		}
		usort(
			$found,
			function ( $a, $b ) {
				return $b['score'] === $a['score'] ? $a['distance'] - $b['distance'] : $b['score'] - $a['score'];
			}
		);
		return array_map(
			function ( $candidate ) {
				unset( $candidate['score'], $candidate['distance'] );
				return $candidate;
			},
			array_slice( $found, 0, self::SUGGESTIONS )
		);
	}

	/** Links from a post to another language version when a translation in the post's own language is published.
	 * @param WP_Post $post      Content item.
	 * @param string  $lang      Its language.
	 * @param array   $languages Site languages.
	 * @return array Rows and anchor count.
	 */
	private static function link_rows( $post, $lang, $languages ) {
		$rows    = array();
		$count   = 0;
		$anchors = self::anchors( $post->post_content );
		foreach ( $anchors as $anchor ) {
			if ( $count >= self::LINKS ) {
				/* translators: %d: number of links. */
				$rows[] = self::row( $post, $languages, 'limit', sprintf( __( 'Only the first %d links of this item were checked.', 'lw-translation-check-for-polylang' ), self::LINKS ) );
				break;
			}
			++$count;
			$href   = $anchor['href'];
			$target = is_string( $href ) ? self::resolve( $href ) : 0;
			if ( ! $target || $target === $post->ID ) {
				continue;
			}
			$target_lang = pll_get_post_language( $target, 'slug' );
			if ( ! $target_lang || $target_lang === $lang ) {
				continue;
			}
			$translation = (int) pll_get_post( $target, $lang );
			if ( ! $translation || 'publish' !== get_post_status( $translation ) ) {
				continue;
			}
			$rows[] = self::row(
				$post,
				$languages,
				'wronglang',
				sprintf(
					/* translators: 1: link position, 2: language of the link target, 3: its title, 4: language of this item. */
					__( 'Link %1$d points to “%3$s” (%2$s), although the translation in %4$s is published.', 'lw-translation-check-for-polylang' ),
					$count,
					self::name( $target_lang, $languages ),
					self::title( get_post( $target ) ),
					self::name( $lang, $languages )
				),
				array(
					'fix_url'   => (string) get_permalink( $translation ),
					'fix_title' => self::title( get_post( $translation ) ),
					'fix_lang'  => (string) $lang,
					'link_url'  => mb_substr( (string) $href, 0, 500 ),
					'link_lang' => (string) $target_lang,
					'link_text' => $anchor['text'],
				)
			);
		}
		return array(
			'rows'  => $rows,
			'links' => $count,
		);
	}

	/** Links in stored content with their visible text, up to one more than the per-item limit.
	 * @param string $html Post content.
	 * @return array List of href (string or null) and text (at most 120 characters).
	 */
	private static function anchors( $html ) {
		$found     = array();
		$count     = 0;
		$open      = null;
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $count <= self::LINKS && $processor->next_token() ) {
			$token = $processor->get_token_type();
			if ( '#tag' === $token && 'A' === $processor->get_tag() ) {
				if ( null !== $open ) {
					$found[] = $open;
					$open    = null;
					++$count;
				}
				if ( ! $processor->is_tag_closer() ) {
					$href = $processor->get_attribute( 'href' );
					$open = array(
						'href' => is_string( $href ) ? $href : null,
						'text' => '',
					);
				}
				continue;
			}
			if ( null === $open || mb_strlen( $open['text'] ) >= 120 ) {
				continue;
			}
			if ( '#text' === $token ) {
				$open['text'] .= $processor->get_modifiable_text();
			} elseif ( '#tag' === $token && 'IMG' === $processor->get_tag() && '' === trim( $open['text'] ) ) {
				$alt           = $processor->get_attribute( 'alt' );
				$open['text'] .= is_string( $alt ) ? $alt : '';
			}
		}
		if ( null !== $open ) {
			$found[] = $open;
		}
		foreach ( $found as $i => $anchor ) {
			// The tag processor returns text and attributes already decoded.
			$text                = trim( (string) preg_replace( '/\s+/u', ' ', $anchor['text'] ) );
			$found[ $i ]['text'] = mb_substr( $text, 0, 120 );
		}
		return $found;
	}

	/** Post ID behind a link to this site, without requesting the URL.
	 * @param string $href Link target as stored.
	 * @return int Post ID or 0.
	 */
	private static function resolve( $href ) {
		$href = trim( $href );
		if ( '' === $href || '#' === $href[0] ) {
			return 0;
		}
		$parts = wp_parse_url( $href );
		if ( false === $parts || ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) ) {
			return 0;
		}
		if ( isset( $parts['host'] ) && ! in_array( strtolower( rtrim( $parts['host'], '.' ) ), self::hosts(), true ) ) {
			return 0;
		}
		$url  = isset( $parts['host'] ) ? $href : WP_Http::make_absolute_url( $href, home_url( '/' ) );
		$host = isset( $parts['host'] ) ? strtolower( rtrim( $parts['host'], '.' ) ) : '';
		if ( '' !== $host && strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) !== $host ) {
			// WordPress matches URLs of the home host only. A language domain or subdomain uses the same paths.
			$path  = isset( $parts['path'] ) ? $parts['path'] : '/';
			$query = isset( $parts['query'] ) ? '?' . $parts['query'] : '';
			$url   = WP_Http::make_absolute_url( $path . $query, home_url( '/' ) );
			if ( ! preg_match( '/[?&](p|page_id|attachment_id)=\d/', $query ) && untrailingslashit( strtok( $url, '?' ) ) === untrailingslashit( home_url() ) ) {
				return self::front_page( $host );
			}
		}
		$url = strtok( $url, '#' );
		if ( ! isset( self::$targets[ $url ] ) ) {
			self::$targets[ $url ] = (int) url_to_postid( $url );
		}
		return self::$targets[ $url ];
	}

	/** Static front page of the language that has its own domain.
	 * @param string $host Lower-case host name of a language domain.
	 * @return int Post ID or 0.
	 */
	private static function front_page( $host ) {
		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( ! $front ) {
			return 0;
		}
		foreach ( pll_languages_list( array( 'fields' => 'slug' ) ) as $slug ) {
			if ( strtolower( (string) wp_parse_url( pll_home_url( $slug ), PHP_URL_HOST ) ) === $host ) {
				return (int) pll_get_post( $front, $slug );
			}
		}
		return 0;
	}

	/** Hosts of this site, including per-language domains.
	 * @return array Lower-case host names.
	 */
	private static function hosts() {
		static $hosts = null;
		if ( null === $hosts ) {
			$hosts = array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
			foreach ( pll_languages_list( array( 'fields' => 'slug' ) ) as $slug ) {
				$hosts[] = strtolower( (string) wp_parse_url( pll_home_url( $slug ), PHP_URL_HOST ) );
			}
			$hosts = array_values( array_unique( array_filter( $hosts ) ) );
		}
		return $hosts;
	}

	/** Link two content items as translations after the administrator confirmed it.
	 * @param int $source    Item whose group is missing a language.
	 * @param int $candidate Item to add to that group.
	 * @return string|WP_Error Confirmation text or error.
	 */
	public static function link( $source, $candidate ) {
		$a = get_post( $source );
		$b = get_post( $candidate );
		if ( ! $a || ! $b || $a->ID === $b->ID ) {
			return new WP_Error( 'mlpc_missing', __( 'Content not found.', 'lw-translation-check-for-polylang' ) );
		}
		if ( ! in_array( $a->post_status, self::statuses(), true ) || ! in_array( $b->post_status, self::statuses(), true ) ) {
			return new WP_Error( 'mlpc_status', __( 'Only published, scheduled, draft, pending or private items can be linked.', 'lw-translation-check-for-polylang' ) );
		}
		if ( ! current_user_can( 'edit_post', $a->ID ) || ! current_user_can( 'edit_post', $b->ID ) ) {
			return new WP_Error( 'mlpc_permission', __( 'You need permission to edit both items.', 'lw-translation-check-for-polylang' ) );
		}
		if ( $a->post_type !== $b->post_type || ! pll_is_translated_post_type( $a->post_type ) ) {
			return new WP_Error( 'mlpc_type', __( 'Both items must be of the same translated content type.', 'lw-translation-check-for-polylang' ) );
		}
		$lang_a = pll_get_post_language( $a->ID, 'slug' );
		$lang_b = pll_get_post_language( $b->ID, 'slug' );
		if ( ! $lang_a || ! $lang_b || $lang_a === $lang_b ) {
			return new WP_Error( 'mlpc_language', __( 'Both items need a language, and the languages must differ.', 'lw-translation-check-for-polylang' ) );
		}
		$group_a = self::group( $a->ID, $lang_a );
		$group_b = self::group( $b->ID, $lang_b );
		if ( array_intersect_key( $group_a, $group_b ) ) {
			return new WP_Error( 'mlpc_conflict', __( 'Both translation groups already contain a language in common. Nothing was changed.', 'lw-translation-check-for-polylang' ) );
		}
		$merged = array();
		foreach ( $group_a + $group_b as $slug => $post ) {
			$merged[ $slug ] = $post->ID;
		}
		pll_save_post_translations( $merged );
		if ( (int) pll_get_post( $a->ID, $lang_b ) !== $b->ID ) {
			return new WP_Error( 'mlpc_failed', __( 'Polylang did not save the translation link.', 'lw-translation-check-for-polylang' ) );
		}
		$names = array_intersect_key( self::languages(), $merged );
		/* translators: %s: comma-separated language names. */
		return sprintf( __( 'Linked. The translation group now contains: %s. Run the scan again to refresh the report.', 'lw-translation-check-for-polylang' ), implode( ', ', $names ) );
	}

	/** One report row.
	 * @param WP_Post $post      Content item.
	 * @param array   $languages Site languages.
	 * @param string  $code      Rule identifier.
	 * @param string  $message   Finding.
	 * @param array   $extra     More fields for the display (coverage, address of a fix).
	 * @return array Row.
	 */
	private static function row( $post, $languages, $code, $message, $extra = array() ) {
		$lang = pll_get_post_language( $post->ID, 'slug' );
		return array(
			'post_id'     => $post->ID,
			'title'       => self::title( $post ),
			'lang'        => $lang ? self::name( $lang, $languages ) : '—',
			'lang_slug'   => $lang ? (string) $lang : '',
			'status'      => self::status( $post ),
			'post_status' => $post->post_status,
			'edit'        => self::edit_url( $post ),
			'view'        => 'publish' === $post->post_status ? (string) get_permalink( $post ) : '',
			'code'        => $code,
			'message'     => $message,
			'candidates'  => array(),
		) + $extra;
	}

	/** Address to fix a content item: the editor, or the trash list for an item in the trash, which the editor refuses to open.
	 * @param WP_Post $post Content item.
	 * @return string
	 */
	private static function edit_url( $post ) {
		$url = (string) get_edit_post_link( $post->ID, 'raw' );
		if ( '' === $url || 'trash' !== $post->post_status ) {
			return $url;
		}
		return add_query_arg(
			array(
				'post_status' => 'trash',
				'post_type'   => $post->post_type,
			),
			admin_url( 'edit.php' )
		);
	}

	/** Language name for a slug.
	 * @param string $slug      Language slug.
	 * @param array  $languages Site languages.
	 * @return string
	 */
	private static function name( $slug, $languages ) {
		return isset( $languages[ $slug ] ) ? $languages[ $slug ] : $slug;
	}

	/** Title or placeholder.
	 * @param WP_Post $post Content item.
	 * @return string
	 */
	private static function title( $post ) {
		return '' !== $post->post_title ? $post->post_title : __( '(no title)', 'lw-translation-check-for-polylang' );
	}

	/** Finding text for a translation that is not published, one whole sentence per status.
	 * @param WP_Post $post     Unpublished translation.
	 * @param string  $language Name of the language of the published version.
	 * @return string
	 */
	private static function status_message( $post, $language ) {
		switch ( $post->post_status ) {
			case 'future':
				/* translators: 1: language of the published version, 2: publication date of this translation. */
				return sprintf( __( 'Published in %1$s, but this translation is scheduled for %2$s.', 'lw-translation-check-for-polylang' ), $language, self::when( $post ) );
			case 'draft':
				/* translators: %s: language of the published version. */
				return sprintf( __( 'Published in %s, but this translation is a draft.', 'lw-translation-check-for-polylang' ), $language );
			case 'pending':
				/* translators: %s: language of the published version. */
				return sprintf( __( 'Published in %s, but this translation is pending review.', 'lw-translation-check-for-polylang' ), $language );
			case 'private':
				/* translators: %s: language of the published version. */
				return sprintf( __( 'Published in %s, but this translation is private.', 'lw-translation-check-for-polylang' ), $language );
			case 'trash':
				/* translators: %s: language of the published version. */
				return sprintf( __( 'Published in %s, but this translation is in the trash.', 'lw-translation-check-for-polylang' ), $language );
		}
		/* translators: 1: language of the published version, 2: status name of this translation. */
		return sprintf( __( 'Published in %1$s, but this translation has the status %2$s.', 'lw-translation-check-for-polylang' ), $language, $post->post_status );
	}

	/** Publication date and time in the site's formats.
	 * @param WP_Post $post Content item.
	 * @return string
	 */
	private static function when( $post ) {
		return mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $post->post_date );
	}

	/** Readable status, with the date for scheduled content.
	 * @param WP_Post $post Content item.
	 * @return string
	 */
	private static function status( $post ) {
		switch ( $post->post_status ) {
			case 'publish':
				return __( 'published', 'lw-translation-check-for-polylang' );
			case 'future':
				/* translators: %s: publication date. */
				return sprintf( __( 'scheduled for %s', 'lw-translation-check-for-polylang' ), self::when( $post ) );
			case 'draft':
				return __( 'draft', 'lw-translation-check-for-polylang' );
			case 'pending':
				return __( 'pending review', 'lw-translation-check-for-polylang' );
			case 'private':
				return __( 'private', 'lw-translation-check-for-polylang' );
			case 'trash':
				return __( 'in the trash', 'lw-translation-check-for-polylang' );
		}
		return $post->post_status;
	}

	/** Whether two featured images are the same file or Polylang translations of one another.
	 * @param int $a Attachment ID.
	 * @param int $b Attachment ID.
	 * @return bool
	 */
	private static function same_image( $a, $b ) {
		if ( ! $a || ! $b ) {
			return false;
		}
		if ( $a === $b ) {
			return true;
		}
		$group = pll_get_post_translations( $a );
		return is_array( $group ) && in_array( $b, array_map( 'intval', $group ), true );
	}

	/** Numbers in a title, for matching "Part 3" with "Teil 3".
	 * @param string $title Title.
	 * @return array
	 */
	private static function numbers( $title ) {
		return preg_match_all( '/\d+/', $title, $matches ) ? array_unique( $matches[0] ) : array();
	}
}
