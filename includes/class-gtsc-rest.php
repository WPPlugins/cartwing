<?php
/**
 * Read-only REST endpoint for the recommendation slot.
 *
 * GET /wp-json/gtsc/v1/recommendations?ids=12,34
 * Public product data only (same as the shop pages), so no nonce is needed.
 *
 * @package GT_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST routes.
 */
class GTSC_REST {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Registers routes.
	 */
	public static function routes() {
		register_rest_route(
			'gtsc/v1',
			'/recommendations',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'recommendations' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'ids' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Whether a product can be recommended.
	 *
	 * @param WC_Product|false $p Product.
	 * @return bool
	 */
	private static function ok( $p ) {
		return $p && $p->is_visible() && $p->is_purchasable() && $p->is_in_stock() && (float) $p->get_price() > 0 && 'publish' === $p->get_status();
	}

	/**
	 * Returns recommendation candidates for the given cart product IDs.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function recommendations( $request ) {
		$o   = GTSC_Settings::get();
		$ids = array_slice( array_unique( array_filter( array_map( 'absint', explode( ',', (string) $request['ids'] ) ) ) ), 0, 50 );
		if ( empty( $o['rec_enabled'] ) || ! $ids ) {
			return rest_ensure_response( array() );
		}

		// Map variations to their parents.
		$parents = array();
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( $p ) {
				$parents[] = $p->get_parent_id() ? $p->get_parent_id() : $p->get_id();
			}
		}
		$parents    = array_unique( $parents );
		$candidates = array();

		if ( 'brand' === $o['rec_source'] && taxonomy_exists( 'product_brand' ) ) {
			$terms = wp_get_object_terms( $parents, 'product_brand', array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) && $terms ) {
				$candidates = wc_get_products(
					array(
						'status'       => 'publish',
						'limit'        => 12,
						'return'       => 'ids',
						'exclude'      => $parents,
						'stock_status' => 'instock',
						'orderby'      => 'popularity',
						'tax_query'    => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- small, limited query.
							array(
								'taxonomy' => 'product_brand',
								'field'    => 'term_id',
								'terms'    => array_map( 'absint', $terms ),
							),
						),
					)
				);
			}
		} else {
			foreach ( $parents as $pid ) {
				$p = wc_get_product( $pid );
				if ( $p ) {
					if ( 'upsells' === $o['rec_source'] || 'both' === $o['rec_source'] ) {
						$candidates = array_merge( $candidates, $p->get_upsell_ids() );
					}
					if ( 'upsells' !== $o['rec_source'] ) {
						$candidates = array_merge( $candidates, $p->get_cross_sell_ids() );
					}
				}
			}
			$candidates = array_diff( array_unique( array_map( 'absint', $candidates ) ), $parents );
		}

		$limit = (int) apply_filters( 'gtsc_recommendations_limit', max( 1, min( 6, (int) $o['rec_count'] ) ) );
		$out   = array();
		foreach ( $candidates as $cid ) {
			$p = wc_get_product( $cid );
			if ( ! self::ok( $p ) ) {
				continue;
			}
			$img   = wp_get_attachment_image_src( $p->get_image_id(), 'woocommerce_thumbnail' );
			$out[] = array(
				'id'        => $p->get_id(),
				'name'      => wp_strip_all_tags( $p->get_name() ),
				'permalink' => esc_url_raw( $p->get_permalink() ),
				'image'     => $img ? esc_url_raw( $img[0] ) : esc_url_raw( wc_placeholder_img_src( 'woocommerce_thumbnail' ) ),
				'price'     => html_entity_decode( wp_strip_all_tags( $p->get_price_html() ), ENT_QUOTES, 'UTF-8' ),
				'addable'   => $p->is_type( 'simple' ) ? 1 : 0,
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}

		/**
		 * Filters the recommended products shown in the drawer.
		 *
		 * @param array $out     List of product arrays (id, name, permalink, image, price, addable).
		 * @param int[] $parents Product IDs in the cart.
		 * @param array $o       Settings.
		 */
		$out = apply_filters( 'gtsc_recommendations', $out, $parents, $o );

		$response = rest_ensure_response( array_values( (array) $out ) );
		$response->header( 'Cache-Control', 'public, max-age=300' );
		return $response;
	}
}
