<?php
/**
 * Tiered rewards (free shipping, percent off, free gift) and express checkout detection.
 *
 * @package GT_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

/**
 * Applies the rewards bar steps to the real cart.
 */
class GTSC_Rewards {

	/**
	 * Re-entrancy guard for gift syncing.
	 *
	 * @var bool
	 */
	private static $busy = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		$o = GTSC_Settings::get();
		if ( empty( $o['rw_enabled'] ) ) {
			return;
		}
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'discount_fee' ) );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'free_shipping' ), 50 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'gift_prices' ), 20 );
		add_action( 'woocommerce_after_calculate_totals', array( __CLASS__, 'sync_gifts' ), 20 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'gift_label' ), 10, 2 );
		add_filter( 'woocommerce_store_api_product_quantity_editable', array( __CLASS__, 'gift_not_editable' ), 10, 3 );
	}

	/**
	 * Valid steps, sorted by amount.
	 *
	 * @return array[] amount, type, value, gift, label.
	 */
	public static function tiers() {
		static $cache = null;
		if ( null !== $cache && did_action( 'wp_loaded' ) ) {
			return $cache;
		}
		$o   = GTSC_Settings::get();
		$out = array();
		for ( $i = 1; $i <= 3; $i++ ) {
			$amt  = (float) $o[ 'rw' . $i . '_amount' ];
			$type = $o[ 'rw' . $i . '_type' ];
			if ( $amt <= 0 ) {
				continue;
			}
			$val  = (float) $o[ 'rw' . $i . '_value' ];
			$gift = (int) $o[ 'rw' . $i . '_gift' ];
			if ( ( 'discount' === $type && $val <= 0 ) || ( 'gift' === $type && ( ! $gift || ! wc_get_product( $gift ) ) ) ) {
				continue;
			}
			$label = trim( (string) $o[ 'rw' . $i . '_label' ] );
			if ( '' === $label ) {
				if ( 'shipping' === $type ) {
					$label = __( 'Free shipping', 'cartwing' );
				} elseif ( 'discount' === $type ) {
					/* translators: %s: percent number */
					$label = sprintf( __( '%s%% off', 'cartwing' ), wc_format_localized_decimal( $val ) );
				} else {
					$label = __( 'Free gift', 'cartwing' );
				}
			}
			$out[] = array( 'amount' => $amt, 'type' => $type, 'value' => $val, 'gift' => $gift, 'label' => $label );
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $a['amount'] <=> $b['amount'];
			}
		);
		$cache = $out;
		return $out;
	}

	/**
	 * Cart amount the steps are measured against (items after coupons, gifts excluded).
	 *
	 * @param WC_Cart|null $cart Cart.
	 * @return float
	 */
	public static function amount( $cart = null ) {
		$cart = $cart ? $cart : ( function_exists( 'WC' ) ? WC()->cart : null );
		if ( ! $cart ) {
			return 0.0;
		}
		$inc = 'incl' === get_option( 'woocommerce_tax_display_cart' );
		$sum = 0.0;
		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty( $item['gtsc_gift'] ) || empty( $item['data'] ) ) {
				continue;
			}
			if ( isset( $item['line_subtotal'] ) && ( $item['line_subtotal'] > 0 || $item['line_total'] > 0 ) ) {
				$sum += (float) $item['line_subtotal'] + ( $inc ? (float) $item['line_subtotal_tax'] : 0 );
			} else {
				$sum += (float) wc_get_price_to_display( $item['data'], array( 'qty' => $item['quantity'] ) );
			}
		}
		$disc = (float) $cart->get_discount_total() + ( $inc ? (float) $cart->get_discount_tax() : 0 );
		return max( 0.0, $sum - $disc );
	}

	/**
	 * Steps reached.
	 *
	 * @param string       $type Type filter.
	 * @param WC_Cart|null $cart Cart.
	 * @return array[]
	 */
	private static function reached( $type, $cart = null ) {
		$amt = self::amount( $cart );
		return array_values(
			array_filter(
				self::tiers(),
				static function ( $t ) use ( $type, $amt ) {
					return $t['type'] === $type && $amt + 0.00001 >= $t['amount'];
				}
			)
		);
	}

	/**
	 * Adds the percent-off line as a negative fee.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function discount_fee( $cart ) {
		$r = self::reached( 'discount', $cart );
		if ( ! $r ) {
			return;
		}
		$best = end( $r );
		$base = 0.0;
		foreach ( $cart->get_cart() as $item ) {
			if ( empty( $item['gtsc_gift'] ) ) {
				$base += (float) $item['line_total'];
			}
		}
		$off = round( $base * $best['value'] / 100, wc_get_price_decimals() );
		if ( $off > 0 ) {
			$cart->add_fee( $best['label'], -$off, true );
		}
	}

	/**
	 * Makes every shipping rate free once the shipping step is reached.
	 *
	 * @param array $rates Rates.
	 * @return array
	 */
	public static function free_shipping( $rates ) {
		if ( ! self::reached( 'shipping' ) ) {
			return $rates;
		}
		foreach ( $rates as $rate ) {
			if ( 'local_pickup' === $rate->get_method_id() ) {
				continue;
			}
			$rate->set_cost( 0 );
			$rate->set_taxes( array() );
		}
		return $rates;
	}

	/**
	 * Gift lines cost nothing.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function gift_prices( $cart ) {
		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty( $item['gtsc_gift'] ) && ! empty( $item['data'] ) ) {
				$item['data']->set_price( 0 );
			}
		}
	}

	/**
	 * Adds or removes gift lines to match the steps reached.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function sync_gifts( $cart ) {
		if ( self::$busy || ! $cart ) {
			return;
		}
		self::$busy = true;
		$want = array();
		foreach ( self::reached( 'gift', $cart ) as $t ) {
			$want[ $t['gift'] ] = true;
		}
		$has     = array();
		$changed = false;
		$paid    = 0;
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( empty( $item['gtsc_gift'] ) ) {
				++$paid;
				continue;
			}
			$pid = (int) $item['gtsc_gift'];
			if ( ! isset( $want[ $pid ] ) || isset( $has[ $pid ] ) || ! $paid ) {
				$cart->remove_cart_item( $key );
				$changed = true;
				continue;
			}
			$has[ $pid ] = true;
			if ( 1 !== (int) $item['quantity'] ) {
				$cart->set_quantity( $key, 1, false );
				$changed = true;
			}
		}
		if ( $paid ) {
			foreach ( array_keys( $want ) as $pid ) {
				if ( isset( $has[ $pid ] ) ) {
					continue;
				}
				$p = wc_get_product( $pid );
				if ( ! $p || ! $p->is_purchasable() || ! $p->is_in_stock() || $p->is_type( 'variable' ) ) {
					continue;
				}
				$parent = $p->is_type( 'variation' ) ? $p->get_parent_id() : $pid;
				$var    = $p->is_type( 'variation' ) ? $pid : 0;
				$added  = $cart->add_to_cart( $parent, 1, $var, $p->is_type( 'variation' ) ? $p->get_variation_attributes() : array(), array( 'gtsc_gift' => $pid ) );
				$changed = $changed || (bool) $added;
			}
		}
		if ( $changed ) {
			$cart->calculate_totals();
		}
		self::$busy = false;
	}

	/**
	 * "Free gift" note on the gift line (cart, checkout, Store API item_data).
	 *
	 * @param array $data Item data.
	 * @param array $item Cart item.
	 * @return array
	 */
	public static function gift_label( $data, $item ) {
		if ( ! empty( $item['gtsc_gift'] ) ) {
			$o      = GTSC_Settings::get();
			$data[] = array( 'key' => '', 'name' => '', 'value' => $o['rw_gift_note'], 'display' => $o['rw_gift_note'] );
		}
		return $data;
	}

	/**
	 * Gift quantity is fixed.
	 *
	 * @param bool       $editable Editable.
	 * @param WC_Product $product  Product.
	 * @param array      $item     Cart item.
	 * @return bool
	 */
	public static function gift_not_editable( $editable, $product, $item ) {
		return ! empty( $item['gtsc_gift'] ) ? false : $editable;
	}

	/**
	 * Steps for the front end (amounts in display currency units).
	 *
	 * @return array[]
	 */
	public static function front_tiers() {
		return array_map(
			static function ( $t ) {
				return array( 'a' => (float) $t['amount'], 'type' => $t['type'], 'label' => $t['label'] );
			},
			self::tiers()
		);
	}

	/**
	 * Active gateways that offer Apple Pay / Google Pay express checkout.
	 *
	 * @return bool
	 */
	public static function express_available() {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return false;
		}
		$gw = WC()->payment_gateways()->get_available_payment_gateways();
		if ( isset( $gw['woocommerce_payments'] ) ) {
			$s = get_option( 'woocommerce_woocommerce_payments_settings', array() );
			if ( isset( $s['payment_request'] ) && 'yes' === $s['payment_request'] ) {
				return true;
			}
		}
		if ( isset( $gw['stripe'] ) ) {
			$s = get_option( 'woocommerce_stripe_settings', array() );
			if ( ( isset( $s['payment_request'] ) && 'yes' === $s['payment_request'] ) || ( isset( $s['express_checkout'] ) && 'yes' === $s['express_checkout'] ) ) {
				return true;
			}
		}
		if ( isset( $gw['ppcp-gateway'] ) || isset( $gw['ppcp-applepay'] ) || isset( $gw['ppcp-googlepay'] ) ) {
			return isset( $gw['ppcp-applepay'] ) || isset( $gw['ppcp-googlepay'] );
		}
		/**
		 * Filters whether an express payment method (Apple Pay / Google Pay) is available.
		 *
		 * @param bool  $available Available.
		 * @param array $gw        Available gateways.
		 */
		return (bool) apply_filters( 'gtsc_express_available', false, $gw );
	}
}
