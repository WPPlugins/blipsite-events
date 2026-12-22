<?php
/**
 * Copies Planning Center images into the Media Library.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Planning Center image URLs are signed and expire, so we keep our own copy.
 */
class BLIPEV_Images {

	/**
	 * Stable identity of a Planning Center image URL (its "key" parameter, which
	 * survives re-signing), so we only download when the picture really changed.
	 *
	 * @param string $url Image URL.
	 * @return string
	 */
	public static function image_key( $url ) {
		$query = wp_parse_url( $url, PHP_URL_QUERY );
		if ( $query ) {
			parse_str( $query, $q );
			if ( ! empty( $q['key'] ) ) {
				return (string) $q['key'];
			}
		}
		return strtok( $url, '?' );
	}

	/**
	 * Make sure the post has the image as its featured image.
	 *
	 * @param int    $post_id Post id.
	 * @param string $url     Planning Center image URL (may be empty).
	 * @param string $title   Used for the file name and alt text.
	 * @return int|WP_Error Attachment id, 0 when none.
	 */
	public static function sync_featured_image( $post_id, $url, $title ) {
		$current_key = (string) get_post_meta( $post_id, '_blipev_image_key', true );
		$current_att = (int) get_post_thumbnail_id( $post_id );

		if ( '' === $url ) {
			if ( $current_att && get_post_meta( $current_att, '_blipev_owned', true ) ) {
				delete_post_thumbnail( $post_id );
				wp_delete_attachment( $current_att, true );
			}
			delete_post_meta( $post_id, '_blipev_image_key' );
			return 0;
		}

		$key = self::image_key( $url );
		if ( $key === $current_key && $current_att && get_post( $current_att ) ) {
			return $current_att;
		}

		$allowed_host = apply_filters( 'blipev_image_hosts', array( 'images.planningcenteronline.com', 'images.planningcenterusercontent.com' ) );
		$host         = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! in_array( $host, (array) $allowed_host, true ) ) {
			return new WP_Error( 'blipev_image_host', 'Unexpected image host: ' . $host );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$mime = function_exists( 'mime_content_type' ) ? mime_content_type( $tmp ) : 'image/jpeg';
		$ext  = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
		);
		if ( ! isset( $ext[ $mime ] ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'blipev_image_type', 'Planning Center image was not a supported picture.' );
		}

		$file = array(
			'name'     => sanitize_file_name( sanitize_title( $title ) . '.' . $ext[ $mime ] ),
			'tmp_name' => $tmp,
		);
		$att  = media_handle_sideload( $file, $post_id, $title );
		if ( is_wp_error( $att ) ) {
			wp_delete_file( $tmp );
			return $att;
		}

		update_post_meta( $att, '_blipev_owned', 1 );
		update_post_meta( $att, '_wp_attachment_image_alt', $title );
		set_post_thumbnail( $post_id, $att );
		update_post_meta( $post_id, '_blipev_image_key', $key );

		if ( $current_att && $current_att !== $att && get_post_meta( $current_att, '_blipev_owned', true ) ) {
			wp_delete_attachment( $current_att, true );
		}
		return $att;
	}
}
