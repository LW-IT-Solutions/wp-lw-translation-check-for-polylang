<?php
/**
 * Plugin Name: LW Translation Check for Polylang
 * Description: Find missing and unpublished translations and links to the wrong language on Polylang sites, and relink lost translations after confirmation.
 * Version: 0.4.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: LW IT Solutions
 * Author URI: https://www.lukaswojcik.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: lw-translation-check-for-polylang
 *
 * @package MultilingualPublishingCheck
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
define( 'MLPC_VERSION', '0.4.0' );
require_once __DIR__ . '/includes/class-mlpc-checker.php';

add_action( 'admin_menu', 'mlpc_admin_menu' );
add_action( 'admin_enqueue_scripts', 'mlpc_admin_assets' );
add_action( 'wp_ajax_mlpc_scan', 'mlpc_scan' );
add_action( 'wp_ajax_mlpc_link', 'mlpc_link' );

/** Register the tools screen. */
function mlpc_admin_menu() {
	add_management_page( __( 'LW Translation Check for Polylang', 'lw-translation-check-for-polylang' ), __( 'Translation Check', 'lw-translation-check-for-polylang' ), 'manage_options', 'lw-translation-check-for-polylang', 'mlpc_admin_page' );
}

/** Load local assets only on our screen.
 * @param string $hook Current screen.
 */
function mlpc_admin_assets( $hook ) {
	if ( 'tools_page_lw-translation-check-for-polylang' !== $hook || ! MLPC_Checker::ready() ) {
		return;
	}
	wp_enqueue_style( 'mlpc-admin', plugins_url( 'assets/admin.css', __FILE__ ), array( 'dashicons' ), MLPC_VERSION );
	wp_enqueue_script( 'mlpc-admin', plugins_url( 'assets/admin.js', __FILE__ ), array(), MLPC_VERSION, true );
	wp_localize_script(
		'mlpc-admin',
		'MLPC',
		array(
			'url'   => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'mlpc' ),
			'text'  => array(
				'loading' => __( 'Reading the next batch…', 'lw-translation-check-for-polylang' ),
				'error'   => __( 'The request failed. Please retry or reload the page.', 'lw-translation-check-for-polylang' ),
				'empty'   => __( 'No findings in this batch.', 'lw-translation-check-for-polylang' ),
				'done'    => __( 'End of the content list.', 'lw-translation-check-for-polylang' ),
				'more'    => __( 'More content is available. Continue with the next batch.', 'lw-translation-check-for-polylang' ),
				'edit'    => __( 'Edit', 'lw-translation-check-for-polylang' ),
				/* translators: 1: batch number, 2: items inspected in this batch, 3: links inspected in this batch. */
				'line'    => __( 'Batch %1$d — items inspected: %2$d — links inspected: %3$d', 'lw-translation-check-for-polylang' ),
				'suggest' => __( 'Possible translation', 'lw-translation-check-for-polylang' ),
				'link'    => __( 'Link as translation', 'lw-translation-check-for-polylang' ),
				'title'   => __( 'Link as translation', 'lw-translation-check-for-polylang' ),
				'confirm' => __( 'Link these two items as translations of each other? Polylang will show them in the language switcher and use them for hreflang. This can be undone in the Polylang box of the editor.', 'lw-translation-check-for-polylang' ),
				'cancel'  => __( 'Cancel', 'lw-translation-check-for-polylang' ),
				'none'    => __( 'No likely candidate within seven days of the publication date.', 'lw-translation-check-for-polylang' ),
				'open'    => __( 'Open the translation', 'lw-translation-check-for-polylang' ),
				'groupOf' => __( 'Translation group', 'lw-translation-check-for-polylang' ),
				'noLang'  => __( 'no language', 'lw-translation-check-for-polylang' ),
				'allOk'   => __( 'Nothing to review in this batch.', 'lw-translation-check-for-polylang' ),
				/* translators: 1: items inspected, 2: links inspected. */
				'total'   => __( 'Findings so far (items inspected: %1$d, links inspected: %2$d):', 'lw-translation-check-for-polylang' ),
				/* translators: 1: items inspected, 2: links inspected. */
				'totalAll' => __( 'All findings (items inspected: %1$d, links inspected: %2$d):', 'lw-translation-check-for-polylang' ),
				/* translators: 1: items inspected, 2: items of this type. */
				'progress' => __( '%1$d of %2$d items inspected', 'lw-translation-check-for-polylang' ),
				'stopped'  => __( 'Scan stopped. The findings so far stay in the list.', 'lw-translation-check-for-polylang' ),
				/* translators: 1: number of items, 2: number of findings. */
				'finished' => __( 'All %1$d items inspected: %2$d findings.', 'lw-translation-check-for-polylang' ),
				/* translators: %d: number of items. */
				'clean'    => __( 'All %d items inspected. Every translation is linked and published, and no link points to the wrong language.', 'lw-translation-check-for-polylang' ),
				'filterAll' => __( 'All', 'lw-translation-check-for-polylang' ),
				/* translators: 1: findings shown, 2: all findings. */
				'shown'    => __( '%1$d of %2$d findings shown.', 'lw-translation-check-for-polylang' ),
				'noMatch'  => __( 'No finding matches the filter.', 'lw-translation-check-for-polylang' ),
				'published' => __( 'published', 'lw-translation-check-for-polylang' ),
				'notPub'   => __( 'not published', 'lw-translation-check-for-polylang' ),
				'missing'  => __( 'missing', 'lw-translation-check-for-polylang' ),
				/* translators: 1: language, 2: published, 3: not published, 4: missing. */
				'langLine' => __( '%1$s: %2$d published, %3$d not published, %4$d missing', 'lw-translation-check-for-polylang' ),
				'now'      => __( 'Current link', 'lw-translation-check-for-polylang' ),
				'better'   => __( 'Link to use', 'lw-translation-check-for-polylang' ),
				'copyUrl'  => __( 'Copy address', 'lw-translation-check-for-polylang' ),
				'copied'   => __( 'Copied', 'lw-translation-check-for-polylang' ),
				/* translators: %d: points. */
				'points'   => __( '%d of 6 points', 'lw-translation-check-for-polylang' ),
				'labels'  => array(
					'content' => __( 'Content', 'lw-translation-check-for-polylang' ),
					'lang'    => __( 'Language', 'lw-translation-check-for-polylang' ),
					'finding' => __( 'Finding', 'lw-translation-check-for-polylang' ),
				),
				'codes'   => mlpc_codes(),
				'match'   => array(
					'strong'   => __( 'strong match', 'lw-translation-check-for-polylang' ),
					'likely'   => __( 'likely match', 'lw-translation-check-for-polylang' ),
					'possible' => __( 'possible match', 'lw-translation-check-for-polylang' ),
				),
			),
		)
	);
}

/** Render the tools screen. */
function mlpc_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! MLPC_Checker::ready() ) {
		echo '<div class="wrap"><h1>' . esc_html__( 'LW Translation Check for Polylang', 'lw-translation-check-for-polylang' ) . '</h1><div class="notice notice-warning inline"><p>'
			. esc_html__( 'This check needs Polylang (free or Pro) with at least two languages. Activate Polylang and add the languages under Languages, then reload this page.', 'lw-translation-check-for-polylang' ) . '</p></div></div>';
		return;
	}
	$codes = mlpc_codes();
	?>
	<div class="wrap mlpc-wrap">
		<h1 class="mlpc-title"><span class="dashicons dashicons-translation" aria-hidden="true"></span> <?php esc_html_e( 'LW Translation Check for Polylang', 'lw-translation-check-for-polylang' ); ?></h1>
		<p class="mlpc-lead"><?php esc_html_e( 'Finds published content without a linked translation, translations that are still drafts, scheduled or private, content without a language, and links that point to another language although a translation in the right language is published.', 'lw-translation-check-for-polylang' ); ?></p>
		<ul class="mlpc-legend" aria-label="<?php esc_attr_e( 'Kinds of findings', 'lw-translation-check-for-polylang' ); ?>">
			<?php foreach ( $codes as $code => $code_info ) : ?>
				<?php
				if ( 'limit' === $code ) {
					continue;
				}
				?>
				<li><span class="mlpc-badge mlpc-code-<?php echo esc_attr( $code ); ?>"><span class="dashicons <?php echo esc_attr( $code_info['icon'] ); ?>" aria-hidden="true"></span><?php echo esc_html( $code_info['label'] ); ?></span> <span class="mlpc-legend-text"><?php echo esc_html( $code_info['text'] ); ?></span></li>
			<?php endforeach; ?>
		</ul>
		<details class="mlpc-details">
			<summary><?php esc_html_e( 'What the scan reads and changes', 'lw-translation-check-for-polylang' ); ?></summary>
			<p><?php esc_html_e( 'The scan only reads. It changes nothing unless you click “Link as translation” for a suggested item and confirm. Suggestions come from the same content type in the missing language, dated within seven days, and rank higher with the same featured image or the same number in the title.', 'lw-translation-check-for-polylang' ); ?></p>
			<p><?php esc_html_e( 'Scope: saved content of the selected type, including drafts, scheduled, pending and private items you can edit. Links are resolved on this site without requesting any URL; menus, widgets, shortcodes and dynamic blocks are not rendered. Each batch inspects up to 10 items and at most 100 links per item.', 'lw-translation-check-for-polylang' ); ?></p>
		</details>
		<div class="mlpc-actions">
			<label for="mlpc-type"><?php esc_html_e( 'Content type', 'lw-translation-check-for-polylang' ); ?></label>
			<select id="mlpc-type">
				<?php foreach ( MLPC_Checker::post_types() as $type ) : ?>
					<?php $object = get_post_type_object( $type ); ?>
					<option value="<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $object ? $object->labels->name : $type ); ?></option>
				<?php endforeach; ?>
			</select>
			<button class="button button-primary" id="mlpc-start"><span class="dashicons dashicons-search" aria-hidden="true"></span> <?php esc_html_e( 'Start / restart scan', 'lw-translation-check-for-polylang' ); ?></button>
			<button class="button" id="mlpc-next" disabled><?php esc_html_e( 'Next batch', 'lw-translation-check-for-polylang' ); ?> <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></button>
			<button class="button" id="mlpc-all" hidden><span class="dashicons dashicons-controls-forward" aria-hidden="true"></span> <?php esc_html_e( 'Scan all items', 'lw-translation-check-for-polylang' ); ?></button>
			<button class="button" id="mlpc-stop" hidden><span class="dashicons dashicons-controls-pause" aria-hidden="true"></span> <?php esc_html_e( 'Stop', 'lw-translation-check-for-polylang' ); ?></button>
			<span class="spinner" id="mlpc-spinner"></span>
		</div>
		<div class="mlpc-progress" id="mlpc-progress" hidden>
			<div class="mlpc-progress-bar"><span class="mlpc-progress-fill" id="mlpc-progress-fill"></span></div>
			<span class="mlpc-progress-text" id="mlpc-progress-text"></span>
		</div>
		<div id="mlpc-status" class="mlpc-status" role="status" aria-live="polite"></div>
		<section class="mlpc-langs" id="mlpc-langs" aria-labelledby="mlpc-langs-title" hidden>
			<h2 class="mlpc-langs-title" id="mlpc-langs-title"><?php esc_html_e( 'Translations per language', 'lw-translation-check-for-polylang' ); ?></h2>
			<p class="mlpc-langs-lead"><?php esc_html_e( 'Translation groups inspected so far: which languages are published, not yet published or missing.', 'lw-translation-check-for-polylang' ); ?></p>
			<ul class="mlpc-langs-list" id="mlpc-langs-list"></ul>
		</section>
		<div id="mlpc-summary" class="mlpc-summary" hidden></div>
		<div class="mlpc-filter" id="mlpc-filter" hidden>
			<label for="mlpc-search"><?php esc_html_e( 'Search findings', 'lw-translation-check-for-polylang' ); ?></label>
			<span class="mlpc-search-field">
				<input type="search" id="mlpc-search" class="regular-text" autocomplete="off" aria-describedby="mlpc-search-key" placeholder="<?php esc_attr_e( 'Title, message or address', 'lw-translation-check-for-polylang' ); ?>">
				<kbd id="mlpc-search-key" title="<?php esc_attr_e( 'Press / to search', 'lw-translation-check-for-polylang' ); ?>"><span aria-hidden="true">/</span><span class="screen-reader-text"><?php esc_html_e( 'Press / to search', 'lw-translation-check-for-polylang' ); ?></span></kbd>
			</span>
			<span class="mlpc-shown" id="mlpc-shown" aria-live="polite"></span>
		</div>
		<div class="mlpc-table">
			<table class="widefat striped" id="mlpc-table">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Content', 'lw-translation-check-for-polylang' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Language', 'lw-translation-check-for-polylang' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Finding', 'lw-translation-check-for-polylang' ); ?></th>
				</tr></thead>
				<tbody id="mlpc-results">
					<tr class="mlpc-placeholder"><td colspan="3"><span class="dashicons dashicons-translation" aria-hidden="true"></span><strong><?php esc_html_e( 'No scan yet', 'lw-translation-check-for-polylang' ); ?></strong> <?php esc_html_e( 'Choose a content type and start the scan. It reads 10 items per batch.', 'lw-translation-check-for-polylang' ); ?></td></tr>
				</tbody>
			</table>
		</div>
		<p class="description"><?php esc_html_e( 'Findings are review prompts. Some content is meant to exist in one language only, and a link to another language can be intentional.', 'lw-translation-check-for-polylang' ); ?></p>
	</div>
	<?php
}

/**
 * Kinds of findings: name, icon and a short explanation for the legend and the report.
 *
 * @return array Code => label, icon, text.
 */
function mlpc_codes() {
	return array(
		'missing'   => array(
			'label' => __( 'Missing translation', 'lw-translation-check-for-polylang' ),
			'icon'  => 'dashicons-plus-alt2',
			'text'  => __( 'published, but not linked in every language', 'lw-translation-check-for-polylang' ),
		),
		'status'    => array(
			'label' => __( 'Not published', 'lw-translation-check-for-polylang' ),
			'icon'  => 'dashicons-clock',
			'text'  => __( 'a translation is a draft, scheduled, pending or private', 'lw-translation-check-for-polylang' ),
		),
		'nolang'    => array(
			'label' => __( 'No language', 'lw-translation-check-for-polylang' ),
			'icon'  => 'dashicons-warning',
			'text'  => __( 'content without a language', 'lw-translation-check-for-polylang' ),
		),
		'wronglang' => array(
			'label' => __( 'Wrong-language link', 'lw-translation-check-for-polylang' ),
			'icon'  => 'dashicons-admin-links',
			'text'  => __( 'a link goes to another language version', 'lw-translation-check-for-polylang' ),
		),
		'limit'     => array(
			'label' => __( 'Partly checked', 'lw-translation-check-for-polylang' ),
			'icon'  => 'dashicons-info-outline',
			'text'  => '',
		),
	);
}

/** Stop unless the user is an administrator. Nonces never substitute for permissions. */
function mlpc_require_admin() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Administrator permission required.', 'lw-translation-check-for-polylang' ) ), 403 );
	}
}

/** Stop unless Polylang is active with at least two languages. */
function mlpc_require_polylang() {
	if ( ! MLPC_Checker::ready() ) {
		wp_send_json_error( array( 'message' => __( 'Polylang with at least two languages is required.', 'lw-translation-check-for-polylang' ) ), 409 );
	}
}

/** Return one bounded batch. */
function mlpc_scan() {
	mlpc_require_admin();
	check_ajax_referer( 'mlpc', 'nonce' );
	mlpc_require_polylang();
	$page = isset( $_POST['batch'] ) && is_scalar( $_POST['batch'] ) ? absint( wp_unslash( $_POST['batch'] ) ) : 1;
	$type = isset( $_POST['post_type'] ) && is_string( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';
	if ( $page < 1 || $page > 1000000 || ! in_array( $type, MLPC_Checker::post_types(), true ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'lw-translation-check-for-polylang' ) ), 400 );
	}
	wp_send_json_success( MLPC_Checker::batch( $type, $page ) );
}

/** Link two items as translations after confirmation in the browser. */
function mlpc_link() {
	mlpc_require_admin();
	check_ajax_referer( 'mlpc', 'nonce' );
	mlpc_require_polylang();
	$source    = isset( $_POST['source'] ) && is_scalar( $_POST['source'] ) ? absint( wp_unslash( $_POST['source'] ) ) : 0;
	$candidate = isset( $_POST['candidate'] ) && is_scalar( $_POST['candidate'] ) ? absint( wp_unslash( $_POST['candidate'] ) ) : 0;
	$result    = MLPC_Checker::link( $source, $candidate );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
	}
	wp_send_json_success( array( 'message' => $result ) );
}
