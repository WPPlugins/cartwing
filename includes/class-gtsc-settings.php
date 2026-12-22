<?php
/**
 * Settings schema, defaults and sanitizing.
 *
 * @package GT_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores the plugin options. Every field is described once in fields(),
 * which add-ons can extend with the gtsc_settings_fields filter.
 */
class GTSC_Settings {

	const OPTION = 'gtsc_settings';

	/**
	 * Cached merged options for this request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Settings sections.
	 *
	 * @return array Section id => label.
	 */
	public static function sections() {
		return apply_filters(
			'gtsc_settings_sections',
			array(
				'general'  => __( 'How the cart opens', 'cartwing' ),
				'button'   => __( 'Cart button', 'cartwing' ),
				'header'   => __( 'Drawer header', 'cartwing' ),
				'items'    => __( 'Products in the cart', 'cartwing' ),
				'contents' => __( 'Totals', 'cartwing' ),
				'checkout' => __( 'Buttons and checkout', 'cartwing' ),
				'empty'    => __( 'When the cart is empty', 'cartwing' ),
				'growth'   => __( 'Free shipping and recommendations', 'cartwing' ),
				'rewards'  => __( 'Rewards bar, free gift and express checkout', 'cartwing' ),
				'texts'    => __( 'Other texts', 'cartwing' ),
				'style'    => __( 'Look and feel', 'cartwing' ),
				'colors'   => __( 'Colors', 'cartwing' ),
				'tools'    => __( 'Advanced', 'cartwing' ),
			)
		);
	}

	/**
	 * One-line description of each section, shown under its title.
	 *
	 * @return array Section id => help text.
	 */
	public static function section_help() {
		return apply_filters(
			'gtsc_settings_section_help',
			array(
				'general'  => __( 'When the drawer opens, and how it closes.', 'cartwing' ),
				'button'   => __( 'The button shoppers tap to see their cart.', 'cartwing' ),
				'header'   => __( 'The top bar of the drawer.', 'cartwing' ),
				'items'    => __( 'What each product row shows.', 'cartwing' ),
				'contents' => __( 'The money lines above the checkout button.', 'cartwing' ),
				'checkout' => __( 'The buttons at the bottom of the drawer.', 'cartwing' ),
				'empty'    => __( 'What shoppers see when nothing is in the cart.', 'cartwing' ),
				'growth'   => __( 'Nudge shoppers to add a little more.', 'cartwing' ),
				'rewards'  => __( 'Unlock rewards step by step as the cart grows. The rewards are applied for real: free shipping, a discount line and a free gift product.', 'cartwing' ),
				'texts'    => __( 'Small messages and button labels. Leave a field empty to use the default.', 'cartwing' ),
				'style'    => __( 'Shape, size and motion. Start from a preset, then fine-tune.', 'cartwing' ),
				'colors'   => __( 'Leave optional colors empty and they follow your main colors.', 'cartwing' ),
				'tools'    => __( 'Backups and clean-up.', 'cartwing' ),
			)
		);
	}

	/**
	 * Payment icons that can be shown in the trust row.
	 *
	 * @return array
	 */
	public static function payment_icons() {
		return array(
			'visa'       => 'Visa',
			'mastercard' => 'Mastercard',
			'amex'       => 'American Express',
			'diners'     => 'Diners',
			'isracard'   => 'Isracard',
			'paypal'     => 'PayPal',
			'applepay'   => 'Apple Pay',
			'googlepay'  => 'Google Pay',
			'bit'        => 'bit',
		);
	}

	/**
	 * Design presets. Each preset sets the corner radius, spacing density,
	 * header style and button shape. Add-ons can add more with gtsc_design_presets.
	 *
	 * Keys: label, radius (px), density (comfortable|compact), header (bar|plain|centered),
	 * button (pill|rounded|square).
	 *
	 * @return array
	 */
	public static function presets() {
		$presets = array(
			'clean'   => array(
				'label'   => __( 'Clean', 'cartwing' ),
				'radius'  => 12,
				'density' => 'comfortable',
				'header'  => 'bar',
				'button'  => 'rounded',
			),
			'minimal' => array(
				'label'   => __( 'Minimal', 'cartwing' ),
				'radius'  => 2,
				'density' => 'compact',
				'header'  => 'plain',
				'button'  => 'square',
			),
		);
		/**
		 * Filters the design presets. Add presets with the same keys as the built-in ones.
		 *
		 * @param array $presets Preset id => definition.
		 */
		$presets = apply_filters( 'gtsc_design_presets', $presets );
		$clean   = array( 'label' => 'Clean', 'radius' => 12, 'density' => 'comfortable', 'header' => 'bar', 'button' => 'rounded' );
		foreach ( $presets as $id => $p ) {
			$presets[ $id ] = wp_parse_args( is_array( $p ) ? $p : array(), $clean );
		}
		return $presets;
	}

	/**
	 * The active preset definition.
	 *
	 * @param array $o Settings.
	 * @return array
	 */
	public static function preset( $o ) {
		$all = self::presets();
		$id  = isset( $o['preset'] ) ? $o['preset'] : 'clean';
		return isset( $all[ $id ] ) ? $all[ $id ] : $all['clean'];
	}

	/**
	 * Optional color overrides: setting key => CSS variable. Empty = derived from the base colors.
	 *
	 * @return array
	 */
	public static function color_vars() {
		return array(
			'c_muted'      => '--gtsc-muted',
			'c_line'       => '--gtsc-line',
			'c_head_bg'    => '--gtsc-head-bg',
			'c_head_text'  => '--gtsc-head-text',
			'c_name'       => '--gtsc-name',
			'c_price'      => '--gtsc-price',
			'c_btn_bg'     => '--gtsc-btn-bg',
			'c_btn_text'   => '--gtsc-btn-text',
			'c_link'       => '--gtsc-link',
			'c_qty_border' => '--gtsc-qty-border',
			'c_remove'     => '--gtsc-remove',
			'c_discount'   => '--gtsc-ok',
			'c_badge_bg'   => '--gtsc-badge-bg',
			'c_badge_text' => '--gtsc-badge-text',
			'c_fab_bg'     => '--gtsc-fab-bg',
			'c_fab_icon'   => '--gtsc-fab-icon',
			'c_progress'   => '--gtsc-progress',
			'c_toast_bg'   => '--gtsc-toast-bg',
			'c_toast_text' => '--gtsc-toast-text',
		);
	}

	/**
	 * Optional font sizes: setting key => CSS variable (px). Empty = the design default.
	 *
	 * @return array
	 */
	public static function size_vars() {
		return array(
			'title_size'  => '--gtsc-title-size',
			'name_size'   => '--gtsc-name-size',
			'price_size'  => '--gtsc-price-size',
			'meta_size'   => '--gtsc-meta-size',
			'totals_size' => '--gtsc-totals-size',
		);
	}

	/**
	 * "Use the preset" choice for style overrides.
	 *
	 * @param array $choices Choices.
	 * @return array
	 */
	private static function with_preset( $choices ) {
		return array_merge( array( '' => __( 'From the preset', 'cartwing' ) ), $choices );
	}

	/**
	 * Field schema. Types: checkbox, select, text, textarea, number, color, multicheck, css.
	 * 'optional' => true on color and number fields allows an empty value ("automatic").
	 * Text fields with 'i18n' => true store '' to mean "use the translated default".
	 * 'ui' => 'seg' shows a select as a segmented control; 'show_if' => 'key=value' shows
	 * the row only while another field has that value.
	 *
	 * @return array
	 */
	public static function fields() {
		$rw_types = array(
			'shipping' => __( 'Free shipping', 'cartwing' ),
			'discount' => __( 'Percent off the cart', 'cartwing' ),
			'gift'     => __( 'Free gift product', 'cartwing' ),
		);
		$size = function ( $section, $label, $min = 10, $max = 32 ) {
			return array( 'section' => $section, 'type' => 'number', 'optional' => true, 'default' => '', 'min' => $min, 'max' => $max, 'unit' => 'px', 'label' => $label, 'desc' => __( 'Leave empty for the default size.', 'cartwing' ) );
		};
		$txt  = function ( $section, $default, $label, $desc = '', $show_if = '' ) {
			return array( 'section' => $section, 'type' => 'text', 'i18n' => true, 'default' => $default, 'label' => $label, 'desc' => $desc, 'show_if' => $show_if );
		};
		$tog  = function ( $section, $default, $label, $desc = '', $show_if = '' ) {
			return array( 'section' => $section, 'type' => 'checkbox', 'default' => $default, 'label' => $label, 'desc' => $desc, 'show_if' => $show_if );
		};
		$col  = function ( $label, $desc = '' ) {
			return array( 'section' => 'colors', 'type' => 'color', 'optional' => true, 'default' => '', 'label' => $label, 'desc' => $desc );
		};

		$f = array(
			// How the cart opens.
			'enabled'            => $tog( 'general', 1, __( 'Turn on the side cart', 'cartwing' ), __( 'Switch off to hide the drawer and the button everywhere.', 'cartwing' ) ),
			'after_add'          => array(
				'section' => 'general',
				'type'    => 'select',
				'default' => 'open',
				'label'   => __( 'After a product is added to the cart', 'cartwing' ),
				'desc'    => __( 'Opening the drawer shows the shopper the product went in.', 'cartwing' ),
				'choices' => array(
					'open'  => __( 'Open the side cart', 'cartwing' ),
					'badge' => __( 'Only update the cart count', 'cartwing' ),
					'none'  => __( 'Do nothing', 'cartwing' ),
				),
			),
			'open_hover'         => $tog( 'general', 0, __( 'Open when the mouse rests on the cart button', 'cartwing' ), __( 'Desktop only. Phones and tablets always open with a tap.', 'cartwing' ) ),
			'close_overlay'      => $tog( 'general', 1, __( 'Close when the shopper clicks outside the drawer', 'cartwing' ) ),
			'side'               => array(
				'section' => 'general',
				'type'    => 'select',
				'ui'      => 'seg',
				'default' => 'auto',
				'label'   => __( 'Drawer side', 'cartwing' ),
				'desc'    => __( 'Automatic uses the right side on English sites and the left side on Hebrew sites.', 'cartwing' ),
				'choices' => array(
					'auto'  => __( 'Automatic', 'cartwing' ),
					'left'  => __( 'Left', 'cartwing' ),
					'right' => __( 'Right', 'cartwing' ),
				),
			),
			'intercept_forms'    => $tog( 'general', 1, __( 'Add to cart without a page reload on product pages', 'cartwing' ), __( 'Simple and variable products. Forms with extra fields are submitted normally.', 'cartwing' ) ),
			'off_pages'          => array( 'section' => 'general', 'type' => 'text', 'default' => '', 'label' => __( 'Turn off the side cart on these pages', 'cartwing' ), 'desc' => __( 'Page or post IDs, separated by commas. The checkout page is always excluded.', 'cartwing' ), 'placeholder' => '12, 34' ),

			// Cart button.
			'fab'                => $tog( 'button', 1, __( 'Show a floating cart button', 'cartwing' ), __( 'A round button that stays in a corner of the screen.', 'cartwing' ) ),
			'fab_position'       => array(
				'section' => 'button',
				'type'    => 'select',
				'default' => 'auto',
				'show_if' => 'fab=1',
				'label'   => __( 'Button position', 'cartwing' ),
				'desc'    => __( 'Pick the corner that does not clash with chat or accessibility buttons.', 'cartwing' ),
				'choices' => array(
					'auto'         => __( 'Automatic (bottom, same side as the drawer)', 'cartwing' ),
					'bottom-right' => __( 'Bottom right', 'cartwing' ),
					'bottom-left'  => __( 'Bottom left', 'cartwing' ),
				),
			),
			'fab_shape'          => array(
				'section' => 'button',
				'type'    => 'select',
				'ui'      => 'seg',
				'default' => 'circle',
				'show_if' => 'fab=1',
				'label'   => __( 'Button shape', 'cartwing' ),
				'choices' => array(
					'circle'  => __( 'Circle', 'cartwing' ),
					'rounded' => __( 'Rounded', 'cartwing' ),
					'square'  => __( 'Square', 'cartwing' ),
				),
			),
			'fab_size'           => array( 'section' => 'button', 'type' => 'number', 'default' => 56, 'min' => 40, 'max' => 80, 'unit' => 'px', 'show_if' => 'fab=1', 'label' => __( 'Button size', 'cartwing' ) ),
			'fab_offset_x'       => array( 'section' => 'button', 'type' => 'number', 'default' => 20, 'min' => 0, 'max' => 200, 'unit' => 'px', 'show_if' => 'fab=1', 'label' => __( 'Distance from the side', 'cartwing' ) ),
			'fab_offset_y'       => array( 'section' => 'button', 'type' => 'number', 'default' => 20, 'min' => 0, 'max' => 400, 'unit' => 'px', 'show_if' => 'fab=1', 'label' => __( 'Distance from the bottom', 'cartwing' ) ),
			'fab_hide_empty'     => $tog( 'button', 0, __( 'Hide the button while the cart is empty', 'cartwing' ), '', 'fab=1' ),
			'fab_mobile'         => $tog( 'button', 1, __( 'Show on phones', 'cartwing' ), '', 'fab=1' ),
			'fab_desktop'        => $tog( 'button', 1, __( 'Show on computers', 'cartwing' ), '', 'fab=1' ),
			'fab_hide_pages'     => array( 'section' => 'button', 'type' => 'text', 'default' => '', 'show_if' => 'fab=1', 'label' => __( 'Hide the button on these pages', 'cartwing' ), 'desc' => __( 'Page or post IDs, separated by commas. It is always hidden on the cart page.', 'cartwing' ), 'placeholder' => '12, 34' ),
			'icon'               => array(
				'section' => 'button',
				'type'    => 'select',
				'ui'      => 'seg',
				'default' => 'bag',
				'label'   => __( 'Icon', 'cartwing' ),
				'choices' => array(
					'bag'    => __( 'Bag', 'cartwing' ),
					'cart'   => __( 'Cart', 'cartwing' ),
					'basket' => __( 'Basket', 'cartwing' ),
				),
			),
			'count_type'         => array(
				'section' => 'button',
				'type'    => 'select',
				'ui'      => 'seg',
				'default' => 'qty',
				'label'   => __( 'Number on the button', 'cartwing' ),
				'desc'    => __( 'Two bottles of the same perfume count as 2 items, or as 1 product.', 'cartwing' ),
				'choices' => array(
					'qty'   => __( 'Items', 'cartwing' ),
					'lines' => __( 'Products', 'cartwing' ),
					'none'  => __( 'Hide', 'cartwing' ),
				),
			),
			'menu_location'      => array(
				'section' => 'button',
				'type'    => 'select',
				'default' => '',
				'label'   => __( 'Add a cart button to a menu', 'cartwing' ),
				'desc'    => __( 'Or use the [gt_side_cart_button] shortcode, the "Side cart button" block, or the CSS class gtsc-open on any link.', 'cartwing' ),
				'choices' => self::menu_locations(),
			),
			'header_links'       => $tog( 'button', 1, __( 'Open the drawer from cart links in the header', 'cartwing' ), __( 'Cart links in your theme header open the side cart instead of the cart page.', 'cartwing' ) ),

			// Header.
			'title'              => $txt( 'header', __( 'Your cart', 'cartwing' ), __( 'Drawer title', 'cartwing' ), '', 'show_title=1' ),
			'show_title'         => $tog( 'header', 1, __( 'Show the title', 'cartwing' ) ),
			'show_head_count'    => $tog( 'header', 1, __( 'Show the number of items next to the title', 'cartwing' ) ),
			'show_head_icon'     => $tog( 'header', 0, __( 'Show the cart icon before the title', 'cartwing' ) ),
			'head_style'         => array(
				'section' => 'header',
				'type'    => 'select',
				'default' => '',
				'label'   => __( 'Header style', 'cartwing' ),
				'choices' => self::with_preset(
					array(
						'bar'      => __( 'Title and a line under it', 'cartwing' ),
						'plain'    => __( 'Small title, no line', 'cartwing' ),
						'centered' => __( 'Centered title', 'cartwing' ),
					)
				),
			),
			'title_size'         => $size( 'header', __( 'Title text size', 'cartwing' ), 12, 32 ),

			// Items.
			'show_img'           => $tog( 'items', 1, __( 'Show product images', 'cartwing' ) ),
			'img_size'           => array( 'section' => 'items', 'type' => 'number', 'default' => 72, 'min' => 40, 'max' => 120, 'unit' => 'px', 'show_if' => 'show_img=1', 'label' => __( 'Image size', 'cartwing' ) ),
			'img_shape'          => array(
				'section' => 'items',
				'type'    => 'select',
				'ui'      => 'seg',
				'default' => 'rounded',
				'show_if' => 'show_img=1',
				'label'   => __( 'Image shape', 'cartwing' ),
				'choices' => array(
					'square'  => __( 'Square', 'cartwing' ),
					'rounded' => __( 'Rounded', 'cartwing' ),
					'circle'  => __( 'Circle', 'cartwing' ),
				),
			),
			'img_fit'            => array(
				'section' => 'items',
				'type'    => 'select',
				'ui'      => 'seg',
				'default' => 'cover',
				'show_if' => 'show_img=1',
				'label'   => __( 'Image fit', 'cartwing' ),
				'desc'    => __( '"Whole image" suits bottles and packshots on white.', 'cartwing' ),
				'choices' => array(
					'cover'   => __( 'Fill the frame', 'cartwing' ),
					'contain' => __( 'Whole image', 'cartwing' ),
				),
			),
			'link_items'         => $tog( 'items', 1, __( 'Link product names to the product page', 'cartwing' ) ),
			'show_meta'          => $tog( 'items', 1, __( 'Show the variation (for example size or color)', 'cartwing' ) ),
			'show_price'         => $tog( 'items', 1, __( 'Show the line price', 'cartwing' ) ),
			'show_unit_price'    => $tog( 'items', 0, __( 'Show the price of one item under the name', 'cartwing' ), __( 'Helpful when shoppers buy more than one of a product.', 'cartwing' ) ),
			'show_qty'           => $tog( 'items', 1, __( 'Let shoppers change the quantity', 'cartwing' ) ),
			'qty_style'          => array(
				'section' => 'items',
				'type'    => 'select',
				'ui'      => 'seg',
				'default' => 'pill',
				'show_if' => 'show_qty=1',
				'label'   => __( 'Quantity control', 'cartwing' ),
				'choices' => array(
					'pill'    => __( 'Pill', 'cartwing' ),
					'box'     => __( 'Box', 'cartwing' ),
					'minimal' => __( 'Minimal', 'cartwing' ),
				),
			),
			'show_remove'        => $tog( 'items', 1, __( 'Show a remove button', 'cartwing' ), __( 'Shoppers get 5 seconds to undo.', 'cartwing' ) ),
			'remove_style'       => array(
				'section' => 'items',
				'type'    => 'select',
				'ui'      => 'seg',
				'default' => 'trash',
				'show_if' => 'show_remove=1',
				'label'   => __( 'Remove button', 'cartwing' ),
				'choices' => array(
					'trash' => __( 'Trash icon', 'cartwing' ),
					'x'     => __( 'Cross icon', 'cartwing' ),
					'text'  => __( 'Text link', 'cartwing' ),
				),
			),
			'reverse_items'      => $tog( 'items', 0, __( 'Show the newest product first', 'cartwing' ) ),
			'name_size'          => $size( 'items', __( 'Product name size', 'cartwing' ), 11, 24 ),
			'meta_size'          => $size( 'items', __( 'Variation text size', 'cartwing' ), 10, 20 ),
			'price_size'         => $size( 'items', __( 'Price size', 'cartwing' ), 11, 24 ),

			// Totals.
			'show_subtotal'      => $tog( 'contents', 1, __( 'Show the subtotal', 'cartwing' ) ),
			'subtotal_label'     => $txt( 'contents', __( 'Subtotal', 'cartwing' ), __( 'Subtotal label', 'cartwing' ), '', 'show_subtotal=1' ),
			'show_discount'      => $tog( 'contents', 1, __( 'Show a discount line when a coupon is applied', 'cartwing' ) ),
			'show_shipping'      => $tog( 'contents', 0, __( 'Show a shipping line', 'cartwing' ), __( 'Works with or without the subtotal.', 'cartwing' ) ),
			'shipping_label'     => $txt( 'contents', __( 'Shipping', 'cartwing' ), __( 'Shipping line label', 'cartwing' ), '', 'show_shipping=1' ),
			'shipping_mode'      => array(
				'section' => 'contents',
				'type'    => 'select',
				'default' => 'text',
				'show_if' => 'show_shipping=1',
				'label'   => __( 'Shipping line shows', 'cartwing' ),
				'choices' => array(
					'text'     => __( 'A custom text', 'cartwing' ),
					'cheapest' => __( 'The cheapest available method', 'cartwing' ),
					'chosen'   => __( 'The chosen method and its cost', 'cartwing' ),
					'from'     => __( '"From" the cheapest price when there are several methods', 'cartwing' ),
				),
			),
			'shipping_text'      => $txt( 'contents', __( 'Calculated at checkout', 'cartwing' ), __( 'Custom shipping text', 'cartwing' ), '', 'shipping_mode=text' ),
			'shipping_hide_noad' => $tog( 'contents', 1, __( 'Hide the shipping cost until the shopper has an address', 'cartwing' ), __( 'Applies to the price modes. The custom text is always shown.', 'cartwing' ), 'show_shipping=1' ),
			'shipping_as_item'   => $tog( 'contents', 0, __( 'Show shipping as an item in the cart list', 'cartwing' ), __( 'A row with a delivery icon, the method name, a note and the cost, under the products.', 'cartwing' ), 'show_shipping=1' ),
			'shipping_note'      => $txt( 'contents', '', __( 'Shipping note', 'cartwing' ), __( 'Short line under the shipping item, e.g. how the cost is calculated.', 'cartwing' ), 'shipping_as_item=1' ),
			'show_tax'           => $tog( 'contents', 0, __( 'Show a tax line', 'cartwing' ) ),
			'show_fees'          => $tog( 'contents', 1, __( 'Show fees', 'cartwing' ) ),
			'show_coupon'        => $tog( 'contents', 1, __( 'Show the coupon field', 'cartwing' ), __( 'Only when coupons are on in WooCommerce. It opens when the shopper taps it.', 'cartwing' ) ),
			'totals_size'        => $size( 'contents', __( 'Totals text size', 'cartwing' ), 11, 24 ),

			// Buttons and checkout.
			'checkout_label'     => $txt( 'checkout', __( 'Checkout', 'cartwing' ), __( 'Checkout button text', 'cartwing' ) ),
			'checkout_total'     => $tog( 'checkout', 1, __( 'Show the total on the checkout button', 'cartwing' ) ),
			'checkout_font_size' => array( 'section' => 'checkout', 'type' => 'number', 'default' => 17, 'min' => 12, 'max' => 28, 'unit' => 'px', 'label' => __( 'Checkout button text size', 'cartwing' ) ),
			'checkout_icon'      => $tog( 'checkout', 1, __( 'Show a lock icon on the checkout button', 'cartwing' ) ),
			'view_cart'          => $tog( 'checkout', 1, __( 'Show a "View cart" link', 'cartwing' ) ),
			'view_cart_label'    => $txt( 'checkout', __( 'View cart', 'cartwing' ), __( '"View cart" link text', 'cartwing' ), '', 'view_cart=1' ),
			'continue_btn'       => $tog( 'checkout', 0, __( 'Show a "Continue shopping" link', 'cartwing' ), __( 'Closes the drawer, or goes to the page below.', 'cartwing' ) ),
			'continue_label'     => $txt( 'checkout', __( 'Continue shopping', 'cartwing' ), __( '"Continue shopping" text', 'cartwing' ), '', 'continue_btn=1' ),
			'continue_url'       => array( 'section' => 'checkout', 'type' => 'url', 'default' => '', 'show_if' => 'continue_btn=1', 'label' => __( '"Continue shopping" goes to', 'cartwing' ), 'desc' => __( 'Leave empty to just close the drawer.', 'cartwing' ), 'placeholder' => 'https://' ),
			'clear_btn'          => $tog( 'checkout', 0, __( 'Show an "Empty cart" link', 'cartwing' ), __( 'Asks once more before it removes everything.', 'cartwing' ) ),
			'trust'              => $tog( 'checkout', 0, __( 'Show a secure payment row under the button', 'cartwing' ) ),
			'trust_icons'        => array( 'section' => 'checkout', 'type' => 'multicheck', 'default' => array( 'visa', 'mastercard', 'applepay', 'googlepay' ), 'choices' => self::payment_icons(), 'icons' => include GTSC_DIR . 'includes/payment-marks.php', 'show_if' => 'trust=1', 'label' => __( 'Payment methods to show', 'cartwing' ), 'desc' => __( 'Up to 5 fit on one line, the rest appear as "+N".', 'cartwing' ) ),
			'trust_text'         => $txt( 'checkout', __( 'Secure checkout', 'cartwing' ), __( 'Secure payment text', 'cartwing' ), '', 'trust=1' ),

			// Empty cart.
			'empty_text'         => $txt( 'empty', __( 'Your cart is empty', 'cartwing' ), __( 'Empty cart title', 'cartwing' ) ),
			'empty_sub'          => $txt( 'empty', __( 'Find something you love and it will wait for you here.', 'cartwing' ), __( 'Empty cart message', 'cartwing' ) ),
			'empty_icon'         => $tog( 'empty', 1, __( 'Show the cart icon', 'cartwing' ) ),
			'empty_btn'          => $tog( 'empty', 1, __( 'Show a button', 'cartwing' ) ),
			'empty_cta'          => $txt( 'empty', __( 'Continue shopping', 'cartwing' ), __( 'Button text', 'cartwing' ), '', 'empty_btn=1' ),
			'empty_url'          => array( 'section' => 'empty', 'type' => 'url', 'default' => '', 'show_if' => 'empty_btn=1', 'label' => __( 'Button goes to', 'cartwing' ), 'desc' => __( 'Leave empty for the shop page.', 'cartwing' ), 'placeholder' => 'https://' ),

			// Growth.
			'fs_enabled'         => $tog( 'growth', 0, __( 'Show a free shipping progress bar', 'cartwing' ) ),
			'fs_source'          => array(
				'section' => 'growth',
				'type'    => 'select',
				'default' => 'auto',
				'show_if' => 'fs_enabled=1',
				'label'   => __( 'Free shipping threshold', 'cartwing' ),
				'choices' => array(
					'auto'   => __( 'Detect from my WooCommerce free shipping method', 'cartwing' ),
					'manual' => __( 'Use the amount below', 'cartwing' ),
				),
			),
			'fs_amount'          => array( 'section' => 'growth', 'type' => 'number', 'default' => 0, 'min' => 0, 'max' => 1000000, 'step' => '0.01', 'show_if' => 'fs_source=manual', 'label' => __( 'Threshold amount', 'cartwing' ) ),
			'fs_text'            => $txt( 'growth', __( 'You are {remaining} away from free shipping', 'cartwing' ), __( 'Progress text', 'cartwing' ), __( '{remaining} is replaced with the amount left.', 'cartwing' ), 'fs_enabled=1' ),
			'fs_done_text'       => $txt( 'growth', __( 'You have free shipping!', 'cartwing' ), __( 'Text when reached', 'cartwing' ), '', 'fs_enabled=1' ),
			'rec_enabled'        => $tog( 'growth', 0, __( 'Show product recommendations (upsells and cross-sells)', 'cartwing' ) ),
			'rec_source'         => array(
				'section' => 'growth',
				'type'    => 'select',
				'default' => 'cross_sells',
				'show_if' => 'rec_enabled=1',
				'label'   => __( 'Recommendation source', 'cartwing' ),
				'choices' => array(
					'cross_sells' => __( 'Cross-sells of the products in the cart', 'cartwing' ),
					'upsells'     => __( 'Upsells of the products in the cart', 'cartwing' ),
					'both'        => __( 'Upsells first, then cross-sells', 'cartwing' ),
					'brand'       => __( 'Another product of the same brand', 'cartwing' ),
				),
			),
			'rec_title'          => $txt( 'growth', __( 'You may also like', 'cartwing' ), __( 'Recommendation title', 'cartwing' ), '', 'rec_enabled=1' ),
			'rec_count'          => array( 'section' => 'growth', 'type' => 'number', 'default' => 1, 'min' => 1, 'max' => 6, 'show_if' => 'rec_enabled=1', 'label' => __( 'How many products to suggest', 'cartwing' ), 'desc' => __( 'With more than one they appear as a swipeable row.', 'cartwing' ) ),

			// Tiered rewards.
			'rw_enabled'         => $tog( 'rewards', 0, __( 'Show a tiered rewards bar', 'cartwing' ), __( 'Up to 3 steps, for example free shipping, then 10% off, then a free gift. It replaces the free shipping bar above.', 'cartwing' ) ),
			'rw1_amount'        => array( 'section' => 'rewards', 'type' => 'number', 'default' => 0, 'min' => 0, 'max' => 1000000, 'step' => '0.01', 'show_if' => 'rw_enabled=1', 'label' => sprintf( /* translators: %d: step number */ __( 'Step %d: cart amount', 'cartwing' ), 1 ), 'desc' => __( 'Cart subtotal needed to unlock this step. 0 turns the step off.', 'cartwing' ) ),
			'rw1_type'          => array( 'section' => 'rewards', 'type' => 'select', 'default' => 'shipping', 'show_if' => 'rw_enabled=1', 'label' => sprintf( /* translators: %d: step number */ __( 'Step %d: reward', 'cartwing' ), 1 ), 'choices' => $rw_types ),
			'rw1_value'         => array( 'section' => 'rewards', 'type' => 'number', 'default' => '0', 'min' => 0, 'max' => 100, 'unit' => '%', 'show_if' => 'rw1_type=discount', 'label' => sprintf( /* translators: %d: step number */ __( 'Step %d: discount percent', 'cartwing' ), 1 ) ),
			'rw1_gift'          => array( 'section' => 'rewards', 'type' => 'number', 'default' => 0, 'min' => 0, 'max' => 99999999, 'show_if' => 'rw1_type=gift', 'label' => sprintf( /* translators: %d: step number */ __( 'Step %d: gift product ID', 'cartwing' ), 1 ), 'desc' => __( 'Find the ID under Products (hover a product). It is added to the cart for free once the amount is reached and removed if the cart drops below it.', 'cartwing' ) ),
			'rw1_label'         => $txt( 'rewards', '', sprintf( /* translators: %d: step number */ __( 'Step %d: name shown on the bar', 'cartwing' ), 1 ), __( 'Leave empty for an automatic name such as "Free shipping" or "10% off".', 'cartwing' ), 'rw_enabled=1' ),
			'rw2_amount'        => array( 'section' => 'rewards', 'type' => 'number', 'default' => 0, 'min' => 0, 'max' => 1000000, 'step' => '0.01', 'show_if' => 'rw_enabled=1', 'label' => sprintf( /* translators: %d: step number */ __( 'Step %d: cart amount', 'cartwing' ), 2 ), 'desc' => __( 'Cart subtotal needed to unlock this step. 0 turns the step off.', 'cartwing' ) ),
			'rw2_type'          => array( 'section' => 'rewards', 'type' => 'select', 'default' => 'discount', 'show_if' => 'rw_enabled=1', 'label' => sprintf( /* translators: %d: step number */ __( 'Step %d: reward', 'cartwing' ), 2 ), 'choices' => $rw_types ),
			'rw2_value'         => array( 'section' => 'rewards', 'type' => 'number', 'default' => '10', 'min' => 0, 'max' => 100, 'unit' => '%', 'show_if' => 'rw2_type=discount', 'label' => sprintf( /* translators: %d: step number */ __( 'Step %d: discount percent', 'cartwing' ), 2 ) ),
			'rw2_gift'          => array( 'section' => 'rewards', 'type' => 'number', 'default' => 0, 'min' => 0, 'max' => 99999999, 'show_if' => 'rw2_type=gift', 'label' => sprintf( /* translators: %d: step number */ __( 'Step %d: gift product ID', 'cartwing' ), 2 ), 'desc' => __( 'Find the ID under Products (hover a product). It is added to the cart for free once the amount is reached and removed if the cart drops below it.', 'cartwing' ) ),
			'rw2_label'         => $txt( 'rewards', '', sprintf( /* translators: %d: step number */ __( 'Step %d: name shown on the bar', 'cartwing' ), 2 ), __( 'Leave empty for an automatic name such as "Free shipping" or "10% off".', 'cartwing' ), 'rw_enabled=1' ),
			'rw3_amount'        => array( 'section' => 'rewards', 'type' => 'number', 'default' => 0, 'min' => 0, 'max' => 1000000, 'step' => '0.01', 'show_if' => 'rw_enabled=1', 'label' => sprintf( /* translators: %d: step number */ __( 'Step %d: cart amount', 'cartwing' ), 3 ), 'desc' => __( 'Cart subtotal needed to unlock this step. 0 turns the step off.', 'cartwing' ) ),
			'rw3_type'          => array( 'section' => 'rewards', 'type' => 'select', 'default' => 'gift', 'show_if' => 'rw_enabled=1', 'label' => sprintf( /* translators: %d: step number */ __( 'Step %d: reward', 'cartwing' ), 3 ), 'choices' => $rw_types ),
			'rw3_value'         => array( 'section' => 'rewards', 'type' => 'number', 'default' => '0', 'min' => 0, 'max' => 100, 'unit' => '%', 'show_if' => 'rw3_type=discount', 'label' => sprintf( /* translators: %d: step number */ __( 'Step %d: discount percent', 'cartwing' ), 3 ) ),
			'rw3_gift'          => array( 'section' => 'rewards', 'type' => 'number', 'default' => 0, 'min' => 0, 'max' => 99999999, 'show_if' => 'rw3_type=gift', 'label' => sprintf( /* translators: %d: step number */ __( 'Step %d: gift product ID', 'cartwing' ), 3 ), 'desc' => __( 'Find the ID under Products (hover a product). It is added to the cart for free once the amount is reached and removed if the cart drops below it.', 'cartwing' ) ),
			'rw3_label'         => $txt( 'rewards', '', sprintf( /* translators: %d: step number */ __( 'Step %d: name shown on the bar', 'cartwing' ), 3 ), __( 'Leave empty for an automatic name such as "Free shipping" or "10% off".', 'cartwing' ), 'rw_enabled=1' ),
			'rw_text'            => $txt( 'rewards', __( 'Spend {remaining} more to get {reward}', 'cartwing' ), __( 'Rewards bar text', 'cartwing' ), __( '{remaining} is the amount left, {reward} is the next reward.', 'cartwing' ), 'rw_enabled=1' ),
			'rw_done_text'       => $txt( 'rewards', __( 'You unlocked every reward!', 'cartwing' ), __( 'Text when every step is reached', 'cartwing' ), '', 'rw_enabled=1' ),
			'rw_gift_note'       => $txt( 'rewards', __( 'Free gift', 'cartwing' ), __( 'Label on the gift line', 'cartwing' ), '', 'rw_enabled=1' ),

			// Express checkout.
			'express'            => $tog( 'rewards', 0, __( 'Show Apple Pay / Google Pay express buttons', 'cartwing' ), __( 'Only appears when an active payment method supports express checkout (WooPayments, Stripe or PayPal Payments) and only on devices that support it. The button takes the shopper to the checkout, where your payment method opens its express payment sheet.', 'cartwing' ) ),

			// Other texts.
			'coupon_label'       => $txt( 'texts', __( 'Have a coupon?', 'cartwing' ), __( 'Coupon link', 'cartwing' ) ),
			'coupon_ph'          => $txt( 'texts', __( 'Coupon code', 'cartwing' ), __( 'Coupon field placeholder', 'cartwing' ) ),
			'apply_label'        => $txt( 'texts', __( 'Apply', 'cartwing' ), __( 'Coupon button', 'cartwing' ) ),
			'discount_label'     => $txt( 'texts', __( 'Discount', 'cartwing' ), __( 'Discount line', 'cartwing' ) ),
			'tax_label'          => $txt( 'texts', __( 'Tax', 'cartwing' ), __( 'Tax line', 'cartwing' ) ),
			'free_label'         => $txt( 'texts', __( 'Free', 'cartwing' ), __( 'Free shipping price', 'cartwing' ) ),
			'remove_label'       => $txt( 'texts', __( 'Remove', 'cartwing' ), __( 'Remove link text', 'cartwing' ), __( 'Used when the remove button is a text link.', 'cartwing' ) ),
			'removed_text'       => $txt( 'texts', __( 'Item removed', 'cartwing' ), __( 'Removed item message', 'cartwing' ) ),
			'undo_label'         => $txt( 'texts', __( 'Undo', 'cartwing' ), __( 'Undo button', 'cartwing' ) ),
			'clear_label'        => $txt( 'texts', __( 'Empty cart', 'cartwing' ), __( '"Empty cart" link', 'cartwing' ) ),
			'clear_confirm'      => $txt( 'texts', __( 'Tap again to remove everything', 'cartwing' ), __( '"Empty cart" confirmation', 'cartwing' ) ),
			'rec_add'            => $txt( 'texts', __( 'Add', 'cartwing' ), __( 'Recommendation add button', 'cartwing' ) ),
			'rec_view'           => $txt( 'texts', __( 'View', 'cartwing' ), __( 'Recommendation view button', 'cartwing' ) ),
			'added_text'         => $txt( 'texts', __( 'Added to your cart', 'cartwing' ), __( 'Added to cart message', 'cartwing' ), __( 'Read aloud to screen reader users.', 'cartwing' ) ),
			'error_text'         => $txt( 'texts', __( 'Something went wrong. Please try again.', 'cartwing' ), __( 'Error message', 'cartwing' ) ),
			'close_label'        => $txt( 'texts', __( 'Close cart', 'cartwing' ), __( 'Close button (read aloud)', 'cartwing' ) ),

			// Look and feel.
			'preset'             => array( 'section' => 'style', 'type' => 'select', 'ui' => 'seg', 'default' => 'clean', 'choices' => wp_list_pluck( self::presets(), 'label' ), 'label' => __( 'Design preset', 'cartwing' ), 'desc' => __( 'Sets the corners, spacing, header and button shape in one go.', 'cartwing' ) ),
			'btn_shape'          => array(
				'section' => 'style',
				'type'    => 'select',
				'default' => '',
				'label'   => __( 'Button shape', 'cartwing' ),
				'choices' => self::with_preset(
					array(
						'rounded' => __( 'Rounded', 'cartwing' ),
						'pill'    => __( 'Pill', 'cartwing' ),
						'square'  => __( 'Square', 'cartwing' ),
					)
				),
			),
			'density'            => array(
				'section' => 'style',
				'type'    => 'select',
				'default' => '',
				'label'   => __( 'Spacing', 'cartwing' ),
				'choices' => self::with_preset(
					array(
						'comfortable' => __( 'Comfortable', 'cartwing' ),
						'compact'     => __( 'Compact', 'cartwing' ),
					)
				),
			),
			'radius'             => array( 'section' => 'style', 'type' => 'number', 'optional' => true, 'default' => '', 'min' => 0, 'max' => 32, 'unit' => 'px', 'label' => __( 'Corner radius', 'cartwing' ), 'desc' => __( 'Leave empty to use the preset.', 'cartwing' ) ),
			'width'              => array( 'section' => 'style', 'type' => 'number', 'default' => 420, 'min' => 300, 'max' => 640, 'unit' => 'px', 'label' => __( 'Drawer width on computers', 'cartwing' ), 'desc' => __( 'On phones the drawer takes most of the screen.', 'cartwing' ) ),
			'animation'          => array(
				'section' => 'style',
				'type'    => 'select',
				'ui'      => 'seg',
				'default' => 'slide',
				'label'   => __( 'Opening animation', 'cartwing' ),
				'desc'    => __( 'Visitors who ask their device for less motion always get a simple fade.', 'cartwing' ),
				'choices' => array(
					'slide' => __( 'Slide', 'cartwing' ),
					'fade'  => __( 'Fade', 'cartwing' ),
					'none'  => __( 'None', 'cartwing' ),
				),
			),
			'overlay_opacity'    => array( 'section' => 'style', 'type' => 'number', 'default' => 40, 'min' => 0, 'max' => 90, 'unit' => '%', 'label' => __( 'Page dimming behind the drawer', 'cartwing' ) ),

			// Colors.
			'accent'             => array( 'section' => 'colors', 'type' => 'color', 'default' => '#111111', 'label' => __( 'Main color', 'cartwing' ), 'desc' => __( 'Buttons, progress bar and focus rings.', 'cartwing' ) ),
			'accent_text'        => array( 'section' => 'colors', 'type' => 'color', 'default' => '#ffffff', 'label' => __( 'Text on the main color', 'cartwing' ) ),
			'surface'            => array( 'section' => 'colors', 'type' => 'color', 'default' => '#ffffff', 'label' => __( 'Drawer background', 'cartwing' ) ),
			'text'               => array( 'section' => 'colors', 'type' => 'color', 'default' => '#1d1d1f', 'label' => __( 'Text color', 'cartwing' ) ),
			'overlay'            => array( 'section' => 'colors', 'type' => 'color', 'default' => '#000000', 'label' => __( 'Page dimming color', 'cartwing' ) ),
			'c_head_bg'          => $col( __( 'Header background', 'cartwing' ) ),
			'c_head_text'        => $col( __( 'Header text', 'cartwing' ) ),
			'c_name'             => $col( __( 'Product names', 'cartwing' ) ),
			'c_price'            => $col( __( 'Prices', 'cartwing' ) ),
			'c_muted'            => $col( __( 'Secondary text', 'cartwing' ), __( 'Variations and small print.', 'cartwing' ) ),
			'c_line'             => $col( __( 'Lines and borders', 'cartwing' ) ),
			'c_btn_bg'           => $col( __( 'Checkout button background', 'cartwing' ) ),
			'c_btn_text'         => $col( __( 'Checkout button text', 'cartwing' ) ),
			'c_link'             => $col( __( 'Links', 'cartwing' ) ),
			'c_qty_border'       => $col( __( 'Quantity control border', 'cartwing' ) ),
			'c_remove'           => $col( __( 'Remove button', 'cartwing' ) ),
			'c_discount'         => $col( __( 'Discount and success', 'cartwing' ) ),
			'c_badge_bg'         => $col( __( 'Count badge background', 'cartwing' ) ),
			'c_badge_text'       => $col( __( 'Count badge text', 'cartwing' ) ),
			'c_fab_bg'           => $col( __( 'Floating button background', 'cartwing' ) ),
			'c_fab_icon'         => $col( __( 'Floating button icon', 'cartwing' ) ),
			'c_progress'         => $col( __( 'Progress bar fill', 'cartwing' ) ),
			'c_toast_bg'         => $col( __( 'Message background', 'cartwing' ), __( 'The "Item removed" message.', 'cartwing' ) ),
			'c_toast_text'       => $col( __( 'Message text', 'cartwing' ) ),

			// Advanced.
			'disable_fragments'  => $tog( 'tools', 0, __( 'Turn off the WooCommerce cart fragments script', 'cartwing' ), __( 'Speeds up every page. Leave off if your theme header shows a mini cart.', 'cartwing' ) ),
			'delete_data'        => $tog( 'tools', 0, __( 'Delete all plugin settings when the plugin is deleted', 'cartwing' ) ),
		);

		/**
		 * Filters the settings schema. Add-ons can add fields (with a 'section' key) or change defaults.
		 *
		 * @param array $f Field key => definition.
		 */
		return apply_filters( 'gtsc_settings_fields', $f );
	}

	/**
	 * Registered menu locations as choices.
	 *
	 * @return array
	 */
	public static function menu_locations() {
		$out = array( '' => __( 'None', 'cartwing' ) );
		foreach ( (array) get_registered_nav_menus() as $loc => $label ) {
			$out[ sanitize_key( $loc ) ] = wp_strip_all_tags( $label );
		}
		return $out;
	}

	/**
	 * Resolved style options: preset values with the per-setting overrides applied.
	 *
	 * @param array $o Settings.
	 * @return array density, header, button, radius.
	 */
	public static function style( $o ) {
		$p = self::preset( $o );
		return array(
			'density' => ! empty( $o['density'] ) ? $o['density'] : $p['density'],
			'header'  => ! empty( $o['head_style'] ) ? $o['head_style'] : $p['header'],
			'button'  => ! empty( $o['btn_shape'] ) ? $o['btn_shape'] : $p['button'],
			'radius'  => ( '' === $o['radius'] || null === $o['radius'] ) ? (int) $p['radius'] : (int) $o['radius'],
		);
	}

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		$out = array();
		foreach ( self::fields() as $key => $field ) {
			$out[ $key ] = ( ! empty( $field['i18n'] ) ) ? '' : ( isset( $field['default'] ) ? $field['default'] : '' );
		}
		return $out;
	}

	/**
	 * Stored options merged with defaults. Empty i18n texts resolve to the translated default.
	 *
	 * @return array
	 */
	public static function get() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$saved  = get_option( self::OPTION, array() );
		$o      = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		// 1.0 floating button positions.
		$legacy = array( 'bottom-end' => 'auto', 'top-end' => 'auto', 'bottom-start' => 'opposite', 'top-start' => 'opposite' );
		if ( isset( $legacy[ $o['fab_position'] ] ) ) {
			$o['fab_position'] = $legacy[ $o['fab_position'] ];
		}
		foreach ( self::fields() as $key => $field ) {
			if ( ! empty( $field['i18n'] ) && '' === trim( (string) $o[ $key ] ) ) {
				$o[ $key ] = $field['default'];
			}
		}
		// Too early (e.g. woocommerce_init runs before translations load on init:1): do not cache untranslated defaults.
		if ( did_action( 'wp_loaded' ) || is_textdomain_loaded( 'cartwing' ) ) {
			self::$cache = $o;
		}
		return $o;
	}

	/**
	 * Clears the request cache (after saving).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Sanitizes a full options array.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		foreach ( self::fields() as $key => $field ) {
			$raw = isset( $input[ $key ] ) ? $input[ $key ] : null;
			$def = isset( $field['default'] ) ? $field['default'] : '';
			switch ( $field['type'] ) {
				case 'checkbox':
					$out[ $key ] = empty( $raw ) ? 0 : 1;
					break;
				case 'select':
					$v           = is_scalar( $raw ) ? sanitize_key( (string) $raw ) : '';
					$out[ $key ] = isset( $field['choices'][ $v ] ) ? $v : $def;
					break;
				case 'multicheck':
					$raw         = is_array( $raw ) ? array_map( 'sanitize_key', $raw ) : array();
					$out[ $key ] = array_values( array_intersect( array_keys( $field['choices'] ), $raw ) );
					break;
				case 'number':
					if ( ! empty( $field['optional'] ) && ( null === $raw || '' === trim( (string) $raw ) ) ) {
						$out[ $key ] = '';
						break;
					}
					$v = is_numeric( $raw ) ? (float) $raw : (float) $def;
					if ( isset( $field['min'] ) ) {
						$v = max( (float) $field['min'], $v );
					}
					if ( isset( $field['max'] ) ) {
						$v = min( (float) $field['max'], $v );
					}
					$out[ $key ] = empty( $field['step'] ) ? (int) round( $v ) : round( $v, 2 );
					break;
				case 'color':
					$v           = is_scalar( $raw ) ? sanitize_hex_color( (string) $raw ) : '';
					$out[ $key ] = $v ? $v : ( empty( $field['optional'] ) ? $def : '' );
					break;
				case 'textarea':
					$out[ $key ] = is_scalar( $raw ) ? sanitize_textarea_field( (string) $raw ) : '';
					break;
				case 'url':
					$out[ $key ] = is_scalar( $raw ) ? esc_url_raw( trim( (string) $raw ) ) : '';
					break;
				default:
					$v = is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
					// Store '' for an untouched translatable default so the text follows the site language.
					if ( ! empty( $field['i18n'] ) && $v === $def ) {
						$v = '';
					}
					$out[ $key ] = $v;
			}
		}
		foreach ( array( 'fab_hide_pages', 'off_pages' ) as $ids ) {
			if ( isset( $out[ $ids ] ) ) {
				$out[ $ids ] = implode( ',', array_filter( array_map( 'absint', explode( ',', $out[ $ids ] ) ) ) );
			}
		}
		self::flush();
		delete_transient( 'gtsc_fs_threshold' );

		/**
		 * Filters sanitized settings before they are saved.
		 *
		 * @param array $out   Sanitized values.
		 * @param array $input Raw input.
		 */
		return apply_filters( 'gtsc_sanitize_settings', $out, $input );
	}
}
