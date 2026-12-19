<?php
/**
 * Writes conversions: overwrite, second page, apply, restore (D10, D11).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Write;

use ByeByeBuilder\Convert\ConversionResult;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Source\SourceAdapter;
use ByeByeBuilder\Types\BuilderTypes;

defined( 'ABSPATH' ) || exit;

/**
 * The only class that changes converted posts. Every write goes through
 * wp_update_post() / wp_insert_post() (revisions, cache purges, D44) and is
 * logged (D57). State lives in byebyebuilder_items, never in post meta.
 */
final class Writer {

	/**
	 * Page templates that only exist with the builder; not copied to second pages.
	 */
	private const BUILDER_TEMPLATES = array( 'elementor_canvas', 'elementor_header_footer', 'elementor_theme', '100-width.php', 'blank.php', 'side-navigation.php' );

	/**
	 * Meta never copied to a second page.
	 */
	private const COPY_EXCLUDE = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug', '_encloseme', '_pingme' );

	/**
	 * Creates the writer.
	 *
	 * @param SourceAdapter $adapter Builder adapter of the posts.
	 * @param int           $run_id  Run the writes belong to.
	 */
	public function __construct( private readonly SourceAdapter $adapter, private readonly int $run_id ) {}

	/**
	 * Why a post cannot be converted now, or null.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function blocker( \WP_Post $post ): ?string {
		$can_edit = current_user_can( 'edit_post', $post->ID );
		if ( ! $can_edit ) {
			return 'skipped – no permission to edit';
		}
		if ( ! function_exists( 'wp_check_post_lock' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php'; // REST requests and cron jobs do not load admin includes.
		}
		$locked_by = wp_check_post_lock( $post->ID );
		if ( false !== $locked_by ) {
			return 'skipped – being edited';
		}
		$interrupted = self::interrupted( $post->ID );
		if ( null !== $interrupted ) {
			return sprintf( 'skipped – an earlier write was interrupted (item %d); restore it first', $interrupted );
		}
		$active = Items::latest( 'post', $post->ID, Items::ACTIVE );
		if ( null !== $active ) {
			return sprintf( 'skipped – already converted (item %d); restore it first', (int) $active['id'] );
		}
		return null;
	}

	/**
	 * Item of a write that was cut off before it finished (fatal error,
	 * timeout), when it is the post's newest restorable item. Its snapshot may
	 * be the only copy of the original, so the post is not written again
	 * until that item is restored.
	 *
	 * @param int $post_id Post ID.
	 * @return int|null Item ID.
	 */
	public static function interrupted( int $post_id ): ?int {
		$newest         = Items::latest( 'post', $post_id, Items::RESTORABLE );
		$is_interrupted = null !== $newest && in_array( $newest['status'], Items::INTERRUPTED, true );
		return $is_interrupted ? (int) $newest['id'] : null;
	}

	/**
	 * Overwrite mode: snapshot, write blocks, switch the builder off.
	 *
	 * @param \WP_Post         $post   Post.
	 * @param ConversionResult $result Conversion.
	 * @return int Item ID.
	 * @throws \Throwable When the post cannot be written (the original is put back).
	 */
	public function overwrite( \WP_Post $post, ConversionResult $result ): int {
		self::require_valid( $result );
		$snapshot = Snapshot::take( $post, $this->adapter );
		$report   = $result->report() + $this->type_change( $post );
		$item_id  = Items::add( $this->run_id, 'post', $post->ID, 'converting', $report, $snapshot->columns() );
		$this->log_snapshot( 'snapshot.create', $post->ID, $item_id );
		try {
			$hash = $this->write_content( $post->ID, $result->markup, $item_id, 'overwrite' );
			$this->switch_off_builder( $post->ID, $item_id );
			$this->change_type( $post, $report, $item_id );
		} catch ( \Throwable $error ) {
			$this->fail( $item_id, $post->ID, $error, $snapshot );
			throw $error;
		}
		Items::update(
			$item_id,
			array(
				'status'       => 'converted',
				'written_hash' => $hash,
			)
		);
		/**
		 * Fires after a post was converted.
		 *
		 * @param int    $post_id Post ID.
		 * @param int    $item_id Item ID.
		 * @param string $mode    overwrite, copy or apply.
		 */
		do_action( 'byebyebuilder_post_converted', $post->ID, $item_id, 'overwrite' );
		return $item_id;
	}

	/**
	 * Phase A – Freeze (D14): snapshot, write the frozen markup, switch the
	 * builder off. Content in a post type of the builder gets a regular one, as
	 * it is never deleted and its post type goes with the builder (§10, D94).
	 *
	 * @param \WP_Post $post   Post.
	 * @param string   $markup Block markup.
	 * @param string   $reason builder (a builder page) or shortcodes (stray builder shortcodes).
	 * @return int Item ID.
	 * @throws \Throwable When the post cannot be written (the original is put back).
	 */
	public function freeze( \WP_Post $post, string $markup, string $reason ): int {
		$snapshot = Snapshot::take( $post, $this->adapter );
		$report   = array(
			'reason' => $reason,
		) + $this->type_change( $post );
		$item_id  = Items::add( $this->run_id, 'post', $post->ID, 'freezing', $report, $snapshot->columns() );
		$this->log_snapshot( 'snapshot.create', $post->ID, $item_id );
		try {
			$hash = $this->write_content( $post->ID, $markup, $item_id, 'freeze' );
			if ( 'builder' === $reason ) {
				$this->switch_off_builder( $post->ID, $item_id );
			}
			$this->change_type( $post, $report, $item_id );
		} catch ( \Throwable $error ) {
			$this->fail( $item_id, $post->ID, $error, $snapshot );
			throw $error;
		}
		Items::update(
			$item_id,
			array(
				'status'       => 'frozen',
				'written_hash' => $hash,
			)
		);
		/**
		 * Fires after a post was frozen to static HTML.
		 *
		 * @param int $post_id Post ID.
		 * @param int $item_id Item ID.
		 */
		do_action( 'byebyebuilder_post_frozen', $post->ID, $item_id );
		return $item_id;
	}

	/**
	 * What changes when a post is in a post type of the builder (D94):
	 * old type, added terms and both addresses. Empty for other posts.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private function type_change( \WP_Post $post ): array {
		if ( '' === BuilderTypes::target( $post->post_type ) ) {
			return array();
		}
		return array(
			'post_type_before' => $post->post_type,
			'terms_added'      => BuilderTypes::terms_for( $post->ID, $this->run_id ),
			'url_before'       => (string) get_permalink( $post ),
			'url_after'        => BuilderTypes::new_permalink( $post ),
		);
	}

	/**
	 * Gives a post of a builder's post type its regular type and terms.
	 *
	 * @param \WP_Post             $post    Post before the change.
	 * @param array<string, mixed> $report  Item report (see type_change()).
	 * @param int                  $item_id Item ID.
	 */
	private function change_type( \WP_Post $post, array $report, int $item_id ): void {
		$target = BuilderTypes::target( $post->post_type );
		if ( '' === $target ) {
			return;
		}
		$this->set_post_type( $post->ID, $target, $item_id );
		foreach ( (array) ( $report['terms_added'] ?? array() ) as $taxonomy => $terms ) {
			wp_set_object_terms( $post->ID, $terms, (string) $taxonomy, true );
		}
	}

	/**
	 * Changes a post's type (logged).
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type New post type.
	 * @param int    $item_id   Item ID.
	 */
	private function set_post_type( int $post_id, string $post_type, int $item_id ): void {
		$before = (string) get_post_type( $post_id );
		if ( $before === $post_type ) {
			return;
		}
		set_post_type( $post_id, $post_type );
		Logger::change(
			'post.type',
			$this->context(
				$post_id,
				$item_id,
				array(
					'from' => $before,
					'to'   => $post_type,
				)
			)
		);
	}

	/**
	 * Second-page mode: a draft copy "{title} (Blocks)"; the original is untouched.
	 *
	 * @param \WP_Post         $post   Original.
	 * @param ConversionResult $result Conversion.
	 * @return int Item ID.
	 * @throws \Throwable When the copy cannot be created.
	 */
	public function copy( \WP_Post $post, ConversionResult $result ): int {
		self::require_valid( $result );
		$item_id = Items::add( $this->run_id, 'post', $post->ID, 'converting', $result->report() );
		try {
			$copy_id = $this->insert_copy( $post, $result->markup, $item_id );
		} catch ( \Throwable $error ) {
			$this->fail( $item_id, $post->ID, $error, null );
			throw $error;
		}
		Items::update(
			$item_id,
			array(
				'status'       => 'copied',
				'target_id'    => $copy_id,
				'written_hash' => self::hash( Snapshot::raw_content( $copy_id ) ),
			)
		);
		/** This action is documented in Writer::overwrite(). */
		do_action( 'byebyebuilder_post_converted', $post->ID, $item_id, 'copy' );
		return $item_id;
	}

	/**
	 * Copies the reviewed second page into the original (overwrite rules), then trashes the copy.
	 *
	 * @param array<string, mixed> $item Items row with status copied.
	 * @throws \RuntimeException When the item is not a copy or a post is missing.
	 * @throws \Throwable When the original cannot be written (it is put back).
	 */
	public function apply( array $item ): void {
		$item_id  = (int) $item['id'];
		$original = get_post( (int) $item['object_id'] );
		$copy     = get_post( (int) $item['target_id'] );
		$is_copy  = 'copied' === $item['status'];
		$has_both = $original instanceof \WP_Post && $copy instanceof \WP_Post;
		if ( ! $is_copy || ! $has_both ) {
			throw new \RuntimeException( sprintf( 'Item %d is not an applicable copy.', $item_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Integer.
		}
		$snapshot = Snapshot::take( $original, $this->adapter );
		$report   = (array) ( $item['report'] ?? array() ) + $this->type_change( $original );
		Items::update( $item_id, $snapshot->columns() + array( 'report' => $report ) );
		$this->log_snapshot( 'snapshot.create', $original->ID, $item_id );
		try {
			$hash = $this->write_content( $original->ID, Snapshot::raw_content( $copy->ID ), $item_id, 'apply' );
			$this->switch_off_builder( $original->ID, $item_id );
			$this->change_type( $original, $report, $item_id );
		} catch ( \Throwable $error ) {
			// The item stays `copied`, whose restore only trashes the copy, so the original is put back here.
			$this->roll_back( $original->ID, $item_id, $snapshot );
			throw $error;
		}
		$trashed = wp_trash_post( $copy->ID );
		if ( $trashed instanceof \WP_Post ) {
			Logger::change( 'post.trash', $this->context( $copy->ID, $item_id, array( 'reason' => 'applied to ' . $original->ID ) ) );
		}
		Items::update(
			$item_id,
			array(
				'status'       => 'applied',
				'written_hash' => $hash,
			)
		);
		/** This action is documented in Writer::overwrite(). */
		do_action( 'byebyebuilder_post_converted', $original->ID, $item_id, 'apply' );
	}

	/**
	 * Restores a post from its item: writes the snapshot back, or removes the copy.
	 *
	 * @param array<string, mixed> $item  Items row (converted, applied or copied).
	 * @param bool                 $force Restore even if the post was edited after conversion.
	 * @throws RestoreConflict When the post was edited after conversion and $force is false.
	 * @throws \RuntimeException When there is nothing to restore.
	 */
	public function restore( array $item, bool $force = false ): void {
		$item_id = (int) $item['id'];
		$status  = (string) $item['status'];
		if ( 'copied' === $status ) {
			$this->remove_copy( $item, $force );
			return;
		}
		$snapshot       = Snapshot::from_item( $item );
		$is_interrupted = in_array( $status, Items::INTERRUPTED, true );
		if ( $is_interrupted && null === $snapshot ) {
			// A cut-off copy: the original was never written.
			Items::update( $item_id, array( 'status' => 'failed' ) );
			return;
		}
		$restores  = in_array( $status, array( 'converted', 'applied', 'frozen', 'converting', 'freezing' ), true );
		$has_state = null !== $snapshot && $restores;
		if ( ! $has_state ) {
			throw new \RuntimeException( sprintf( 'Item %d has no snapshot to restore.', $item_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Integer.
		}
		$post_id = (int) $item['object_id'];
		$current = Snapshot::raw_content( $post_id );
		$edited  = self::hash( $current ) !== (string) $item['written_hash'];
		if ( $edited && ! $force ) {
			throw new RestoreConflict( $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Integer post ID.
		}
		$this->write_content( $post_id, $snapshot->content, $item_id, 'restore' );
		$snapshot->restore_meta( $post_id, $this->adapter );
		$type_before = (string) ( ( (array) ( $item['report'] ?? array() ) )['post_type_before'] ?? '' );
		if ( '' !== $type_before ) {
			foreach ( (array) ( $item['report']['terms_added'] ?? array() ) as $taxonomy => $terms ) {
				wp_remove_object_terms( $post_id, array_map( 'intval', (array) $terms ), (string) $taxonomy );
			}
			$this->set_post_type( $post_id, $type_before, $item_id );
		}
		clean_post_cache( $post_id );
		$differences = $snapshot->differences( $post_id, $this->adapter );
		if ( array() !== $differences ) {
			Logger::warning( 'snapshot.restore', $this->context( $post_id, $item_id, array( 'differences' => $differences ) ) );
		}
		Items::update( $item_id, array( 'status' => 'restored' ) );
		$this->log_snapshot( 'snapshot.restore', $post_id, $item_id, array( 'keys' => count( $snapshot->keys() ) ) );
		/**
		 * Fires after a post was restored from its snapshot.
		 *
		 * @param int $post_id Post ID.
		 * @param int $item_id Item ID.
		 */
		do_action( 'byebyebuilder_post_restored', $post_id, $item_id );
	}

	/**
	 * Writes post_content through wp_update_post() and returns the stored hash.
	 * If WordPress filters change the bytes of a restore, the exact snapshot is
	 * written directly so restore stays byte-identical (§16 gate).
	 *
	 * @param int    $post_id Post ID.
	 * @param string $content Content.
	 * @param int    $item_id Item ID.
	 * @param string $mode    overwrite, apply, freeze or restore.
	 * @throws \RuntimeException When the update fails.
	 */
	private function write_content( int $post_id, string $content, int $item_id, string $mode ): string {
		$before = Snapshot::raw_content( $post_id );
		// An empty page_template keeps WordPress from checking the stored template
		// against the active theme (a target theme template is not valid there yet).
		$updated = wp_update_post(
			wp_slash(
				array(
					'ID'            => $post_id,
					'post_content'  => $content,
					'page_template' => '',
				)
			),
			true
		);
		if ( is_wp_error( $updated ) ) {
			throw new \RuntimeException( esc_html( $updated->get_error_message() ) );
		}
		$after         = Snapshot::raw_content( $post_id );
		$must_be_exact = 'restore' === $mode && $after !== $content;
		if ( $must_be_exact ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Byte-identical restore after filters changed the content.
			$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $post_id ) );
			$after = $content;
			Logger::debug( 'post.restore_exact', $this->context( $post_id, $item_id, array( 'reason' => 'content filters changed the snapshot' ) ) );
		}
		clean_post_cache( $post_id );
		Logger::change(
			'post.update',
			$this->context(
				$post_id,
				$item_id,
				array(
					'mode'         => $mode,
					'bytes_before' => strlen( $before ),
					'bytes_after'  => strlen( $after ),
				)
			) + array(
				'before_hash' => self::hash( $before ),
				'after_hash'  => self::hash( $after ),
			)
		);
		return self::hash( $after );
	}

	/**
	 * Assigns a page template of the target theme (D24). Restoring puts the
	 * snapshot's template back (overwrite) or trashes the copy.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $template Template slug.
	 * @param int    $item_id  Item ID.
	 */
	public function page_template( int $post_id, string $template, int $item_id ): void {
		update_post_meta( $post_id, '_wp_page_template', $template );
		Logger::change(
			'meta.update',
			$this->context(
				$post_id,
				$item_id,
				array(
					'key'   => '_wp_page_template',
					'value' => $template,
				)
			)
		);
	}

	/**
	 * Builder edit flags off so WordPress renders the blocks (§9).
	 *
	 * @param int $post_id Post ID.
	 * @param int $item_id Item ID.
	 */
	private function switch_off_builder( int $post_id, int $item_id ): void {
		foreach ( $this->adapter->edit_mode_meta() as $key => $value ) {
			if ( null === $value ) {
				delete_post_meta( $post_id, $key );
				Logger::change( 'meta.delete', $this->context( $post_id, $item_id, array( 'key' => $key ) ) );
				continue;
			}
			update_post_meta( $post_id, $key, $value );
			Logger::change( 'meta.update', $this->context( $post_id, $item_id, array( 'key' => $key ) ) );
		}
		clean_post_cache( $post_id );
	}

	/**
	 * Inserts the second page with terms and non-builder meta.
	 *
	 * @param \WP_Post $post    Original.
	 * @param string   $markup  Block markup.
	 * @param int      $item_id Item ID.
	 * @throws \RuntimeException When the insert fails.
	 */
	private function insert_copy( \WP_Post $post, string $markup, int $item_id ): int {
		$copy_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => '' !== BuilderTypes::target( $post->post_type ) ? BuilderTypes::target( $post->post_type ) : $post->post_type,
					'post_status'    => 'draft',
					/* translators: %s: original title. */
					'post_title'     => sprintf( __( '%s (Blocks)', 'byebyebuilder' ), $post->post_title ),
					'post_content'   => $markup,
					'post_excerpt'   => $post->post_excerpt,
					'post_parent'    => $post->post_parent,
					'menu_order'     => $post->menu_order,
					'post_author'    => (int) $post->post_author,
					'comment_status' => $post->comment_status,
					'ping_status'    => $post->ping_status,
				)
			),
			true
		);
		if ( is_wp_error( $copy_id ) ) {
			throw new \RuntimeException( esc_html( $copy_id->get_error_message() ) );
		}
		Logger::change(
			'post.insert',
			$this->context(
				$copy_id,
				$item_id,
				array(
					'mode'        => 'copy',
					'original'    => $post->ID,
					'bytes_after' => strlen( $markup ),
				)
			) + array( 'after_hash' => self::hash( Snapshot::raw_content( $copy_id ) ) )
		);
		// Terms of a builder's post type are replaced by categories and tags below.
		$is_builders = '' !== BuilderTypes::target( $post->post_type );
		foreach ( $is_builders ? array() : get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( is_array( $terms ) && array() !== $terms ) {
				wp_set_object_terms( $copy_id, array_map( 'intval', $terms ), $taxonomy );
			}
		}
		foreach ( BuilderTypes::terms_for( $post->ID, $this->run_id ) as $taxonomy => $terms ) {
			wp_set_object_terms( $copy_id, $terms, $taxonomy );
		}
		$this->copy_meta( $post->ID, $copy_id, $item_id );
		clean_post_cache( $copy_id );
		return $copy_id;
	}

	/**
	 * Copies non-builder meta (raw values) to the second page.
	 *
	 * @param int $from    Original.
	 * @param int $to      Copy.
	 * @param int $item_id Item ID.
	 */
	private function copy_meta( int $from, int $to, int $item_id ): void {
		/**
		 * Meta keys not copied to second pages (builder keys are always excluded).
		 *
		 * @param string[] $exclude Keys.
		 * @param int      $from    Original post ID.
		 */
		$exclude = (array) apply_filters( 'byebyebuilder_copy_meta_exclude', self::COPY_EXCLUDE, $from );
		$copied  = array();
		global $wpdb;
		foreach ( Snapshot::meta_rows( $from ) as $row ) {
			$key         = $row['key'];
			$is_builder  = $this->adapter->owns_meta( $key );
			$is_excluded = in_array( $key, $exclude, true );
			$is_template = '_wp_page_template' === $key && in_array( (string) $row['value'], self::BUILDER_TEMPLATES, true );
			if ( $is_builder || $is_excluded || $is_template ) {
				continue;
			}
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Raw copy keeps serialized values exact.
			$wpdb->insert(
				$wpdb->postmeta,
				array(
					'post_id'    => $to,
					'meta_key'   => $key,
					'meta_value' => $row['value'],
				)
			);
			// phpcs:enable
			$copied[ $key ] = true;
		}
		wp_cache_delete( $to, 'post_meta' );
		if ( array() !== $copied ) {
			Logger::change( 'meta.update', $this->context( $to, $item_id, array( 'keys' => array_keys( $copied ) ) ) );
		}
	}

	/**
	 * Restore in copy mode: the original was never touched, so the copy is trashed.
	 *
	 * @param array<string, mixed> $item  Items row.
	 * @param bool                 $force Trash even if the copy was edited.
	 * @throws RestoreConflict When the copy was edited and $force is false.
	 */
	private function remove_copy( array $item, bool $force ): void {
		$item_id = (int) $item['id'];
		$copy_id = (int) $item['target_id'];
		$copy    = get_post( $copy_id );
		if ( $copy instanceof \WP_Post ) {
			$edited = self::hash( Snapshot::raw_content( $copy_id ) ) !== (string) $item['written_hash'];
			if ( $edited && ! $force ) {
				throw new RestoreConflict( $copy_id ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Integer post ID.
			}
			wp_trash_post( $copy_id );
			Logger::change( 'post.trash', $this->context( $copy_id, $item_id, array( 'reason' => 'restore' ) ) );
		}
		Items::update( $item_id, array( 'status' => 'restored' ) );
		/** This action is documented in Writer::restore(). */
		do_action( 'byebyebuilder_post_restored', (int) $item['object_id'], $item_id );
	}

	/**
	 * Marks the item failed and puts the original back if anything was written.
	 *
	 * @param int           $item_id  Item ID.
	 * @param int           $post_id  Post ID.
	 * @param \Throwable    $error    Error.
	 * @param Snapshot|null $snapshot Snapshot taken before the write.
	 */
	private function fail( int $item_id, int $post_id, \Throwable $error, ?Snapshot $snapshot ): void {
		if ( null !== $snapshot ) {
			$this->roll_back( $post_id, $item_id, $snapshot );
		}
		Items::update(
			$item_id,
			array(
				'status' => 'failed',
				'error'  => $error->getMessage(),
			)
		);
		Logger::error( 'post.convert', $error, $this->context( $post_id, $item_id ) );
	}

	/**
	 * Puts the original back if anything was written since the snapshot.
	 *
	 * @param int      $post_id  Post ID.
	 * @param int      $item_id  Item ID.
	 * @param Snapshot $snapshot Snapshot taken before the write.
	 */
	private function roll_back( int $post_id, int $item_id, Snapshot $snapshot ): void {
		$changed = array() !== $snapshot->differences( $post_id, $this->adapter );
		if ( ! $changed ) {
			return;
		}
		$this->write_content( $post_id, $snapshot->content, $item_id, 'restore' );
		$snapshot->restore_meta( $post_id, $this->adapter );
		clean_post_cache( $post_id );
	}

	/**
	 * Logs a snapshot action.
	 *
	 * @param string               $action  Action.
	 * @param int                  $post_id Post ID.
	 * @param int                  $item_id Item ID.
	 * @param array<string, mixed> $details Details.
	 */
	private function log_snapshot( string $action, int $post_id, int $item_id, array $details = array() ): void {
		Logger::change( $action, $this->context( $post_id, $item_id, $details ) );
	}

	/**
	 * Log context for a post.
	 *
	 * @param int                  $post_id Post ID.
	 * @param int                  $item_id Item ID.
	 * @param array<string, mixed> $details Details.
	 * @return array<string, mixed>
	 */
	private function context( int $post_id, int $item_id, array $details = array() ): array {
		return array(
			'run_id'      => $this->run_id,
			'item_id'     => $item_id,
			'object_type' => 'post',
			'object_id'   => $post_id,
			'details'     => $details,
		);
	}

	/**
	 * Refuses markup that failed the round-trip check (§3 step 6).
	 *
	 * @param ConversionResult $result Result.
	 * @throws \RuntimeException When invalid.
	 */
	private static function require_valid( ConversionResult $result ): void {
		if ( ! $result->is_valid() ) {
			throw new \RuntimeException( 'Round-trip check failed: ' . esc_html( implode( '; ', array_slice( $result->errors, 0, 3 ) ) ) );
		}
	}

	/**
	 * Content hash stored in items.written_hash.
	 *
	 * @param string $content Content.
	 */
	public static function hash( string $content ): string {
		return hash( 'sha256', $content );
	}
}
