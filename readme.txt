=== Cartwing – Side Cart for WooCommerce ===
Contributors: gotopil
Tags: side cart, mini cart, woocommerce cart, cart drawer, ajax cart
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.5.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A fast, accessible slide-out cart for WooCommerce built on the Store API. No cart fragments, no requests on page load.

== Description ==

Cartwing opens a clean cart drawer from the side of the screen, so shoppers can review, change and check out without leaving the page.

It is built for speed. The plugin does not use the WooCommerce cart fragments script and makes no request when a page loads. The cart is read from the WooCommerce Store API only when the drawer opens or right after a product is added, so every page stays fully cacheable.

= Features =

* Drawer opens from the right on left-to-right sites and from the left on right-to-left sites (or pick a side)
* Line items with image, name, options, a quantity stepper, price and remove with "Undo"
* Instant quantity changes that roll back if the store refuses them (for example, not enough stock)
* Collapsible coupon field, subtotal row, discount line, fees and an optional tax line (each can be switched off)
* Optional shipping line with your own label: a custom text such as "Calculated at checkout", the cheapest method, the chosen method and cost, or "From" the cheapest price
* Checkout button with an optional total ("Checkout · ₪1,017"), an optional "View cart" link and an optional secure payment row: pick the payment methods (Visa, Mastercard, Amex, Diners, Isracard, PayPal, Apple Pay, Google Pay, bit) shown as small badges on one line
* Design presets ("Clean" and "Minimal") for corner radius, spacing, header style and button shape, plus individual colors for every part of the drawer
* Optional free shipping progress bar, with the threshold read from your WooCommerce free shipping method or set by hand
* Optional single product recommendation from cross-sells or the same brand, skipping out of stock and zero price products
* Floating cart button with on/off switch, bottom left or right corner, vertical offset (to stay clear of chat or accessibility widgets), "hide when empty", page exclusions and mobile and desktop switches
* `[gt_side_cart_button]` shortcode, the `gtsc-open` CSS class, and cart links in your header open the drawer automatically
* Add to cart without reloading on product pages (simple and variable products, including custom variation pickers)
* Works with classic AJAX add to cart buttons and with WooCommerce blocks
* Your colors, corner radius, width, icon and every text; the drawer uses your theme font
* Accessible: dialog semantics, focus trap, Escape and backdrop close, focus return, screen reader announcements, 44px touch targets
* Mobile friendly: swipe to close, safe-area padding, 16px inputs (no iOS zoom), respects reduced motion
* Show or hide every part: title, item count, header icon, product images, variations, unit price, line price, quantity control, remove button, coupon field, each totals line, lock icon, "View cart", "Continue shopping" and "Empty cart" links
* Edit every text the shopper sees, including the empty cart message, button and link, coupon texts, undo and error messages
* Image size, shape (square, rounded, circle) and fit, three quantity control styles, three remove button styles (trash, cross, text link) and "newest first" order
* Header style, button shape, spacing, corner radius, drawer width, slide, fade or no animation, and page dimming color and strength
* Font sizes for the title, product names, variations, prices, totals and the checkout button, and colors for the header, names, prices, links, remove button and more
* Open on mouse hover (desktop only), close on outside click, count items or products on the badge, turn the cart off on chosen pages
* A cart button in any menu location, a "Side cart button" block, and the shortcode with `icon`, `label` and `count` attributes
* Settings screen grouped by task, with one-line help and a live preview of the drawer
* Settings import and export (JSON)
* Translations are delivered through translate.wordpress.org
* No tracking, no external requests, no upsells

= Rewards bar, free gifts, upsells and express checkout =

**Tiered rewards bar.** Under WooCommerce > Cartwing > Rewards, switch on "Show a tiered rewards bar". Set up to three steps, each with a cart amount and a reward: free shipping, a percentage discount, or a free gift (choose the gift product by its ID). The bar in the drawer shows how much more the shopper needs to spend to reach the next reward, using your own text with the `{remaining}` and `{reward}` placeholders. Rewards are applied to the real cart and checkout, not only displayed. The bar replaces the simple free shipping bar.

**Free gifts.** A step set to "Free gift" adds the chosen product to the cart at zero price when the cart reaches the step amount, and removes it again if the total drops below it. The gift line is labelled as a gift and its quantity cannot be changed.

**Upsells and recommendations.** Under the Growth section, switch on product recommendations. The drawer then suggests products from the cart items' upsells and cross-sells, or from the same brand, skipping out of stock products and products without a price. Choose the source, how many products to show (1 to 6) and the title, and shoppers can add a suggestion with one click.

**Express checkout.** Under Rewards, switch on "Show Apple Pay / Google Pay express buttons". The buttons only appear when an active payment method on your store (WooPayments, Stripe or PayPal Payments) offers express checkout; otherwise nothing is shown. Payment is handled by that gateway, not by Cartwing.

= For developers =

PHP filters and actions:

* `gtsc_settings_fields` – add or change settings fields (each field has a `section`, `type`, `default` and `label`)
* `gtsc_settings_sections`, `gtsc_sanitize_settings`, `gtsc_settings_section_after`
* `gtsc_frontend_config` – change the configuration passed to JavaScript
* `gtsc_should_load` – load or skip the side cart on a page
* `gtsc_recommendations`, `gtsc_recommendations_limit` – change the recommended products
* `gtsc_design_presets` – add design presets (`label`, `radius`, `density` compact|comfortable, `header` bar|plain|centered, `button` pill|rounded|square)
* `gtsc_variation_labels` – a dictionary of variation texts to display differently, for example `array( 'Eau De Toilette Spray 50 ml' => '50 ml · EDT' )`
* `gtsc_header_end`, `gtsc_before_items`, `gtsc_after_items`, `gtsc_footer_before`, `gtsc_before_checkout_button`, `gtsc_after_checkout_button`, `gtsc_footer_after` – print static markup inside the drawer (for example express payment buttons or a "save for later" list)
* `gtsc_icons` – add or replace icons in the drawer icon set (24 px grid, 1.5 px stroke)
* `gtsc_trust_badge_html` – replace a payment badge with your own artwork
* `gtsc_settings_section_help` – the one-line help under each settings card
* `gtsc_loaded` – fires when the plugin is ready; add-ons should hook here

JavaScript (`window.GTSC`):

* `GTSC.open()`, `GTSC.close()`, `GTSC.refresh()`, `GTSC.getCart()`
* `GTSC.addFilter( 'gtsc_line_item_html', function ( html, item, cart ) { return html; } )`
* `GTSC.addFilter( 'gtsc_totals_rows', function ( rows, cart ) { return rows; } )` – each row is `{ key, label, value }`
* `GTSC.addFilter( 'gtsc_item_meta', function ( text, item, variation ) { return text; } )` – the options line under a product name (plain text, escaped by the plugin)
* CSS variables: `--gtsc-accent`, `--gtsc-surface`, `--gtsc-text`, `--gtsc-muted`, `--gtsc-line`, `--gtsc-btn-bg`, `--gtsc-btn-text`, `--gtsc-link`, `--gtsc-qty-border`, `--gtsc-badge-bg`, `--gtsc-badge-text`, `--gtsc-fab-bg`, `--gtsc-fab-icon`, `--gtsc-progress`, `--gtsc-toast-bg`, `--gtsc-toast-text`, `--gtsc-radius`, `--gtsc-btn-radius`
* Events on `document`: `gtsc:cart`, `gtsc:render`, `gtsc:open`, `gtsc:close`, `gtsc:added`

Filtered HTML is inserted as is, so escape any shopper data you add.

= Payment marks =

The Visa, Mastercard, American Express, Diners Club, PayPal, Apple Pay and Google Pay badges use the brand marks published by Simple Icons (https://simpleicons.org, CC0 1.0). Isracard and bit are shown as plain text wordmarks. All marks are trademarks of their owners and are shown only to tell shoppers which payment methods the store accepts.

== Installation ==

1. Upload the plugin through Plugins > Add New > Upload Plugin, or install it from the plugin directory.
2. Activate it. WooCommerce must be active.
3. Adjust the options under WooCommerce > Cartwing.

== Frequently Asked Questions ==

= Does it slow my site down? =

No. Nothing is requested when a page loads, and the cart fragments script is not used. The cart count on the button comes from a small cookie that is kept up to date after every change.

= Does it work with page caching? =

Yes. The drawer is printed empty and filled by JavaScript from the WooCommerce Store API, so cached pages are safe.

= How do I open the cart from my menu? =

Links to the cart page inside your site header open the drawer automatically (you can turn this off). You can also give any menu item or link the CSS class `gtsc-open` (enable "CSS Classes" under Screen Options in Appearance > Menus), or use the `[gt_side_cart_button]` shortcode in a header builder.

= Why does my product page still reload when I add to cart? =

Simple and variable products are added without a reload, including variation swatches and custom pickers that fill the standard `attribute_*` fields. Hidden helper fields are ignored. If the form has visible extra fields, for example from a product add-ons plugin, or the store refuses the item, it is submitted normally so nothing is lost and WooCommerce shows its notice.

= Where does the free shipping amount come from? =

By default the lowest "minimum order amount" of your enabled free shipping methods. You can also enter an amount by hand.

= Is the drawer shown on the checkout page? =

No. On the checkout page the side cart is not loaded. On the cart page the floating button is hidden.

= Is there a Pro version? =

This plugin is complete and free. It includes hooks that let separate add-ons extend it.

== Screenshots ==

1. The side cart drawer with the free shipping progress bar, quantity controls and checkout button.
2. The side cart on a phone.
3. Design & Texts: pick a layout template and see the changes in a live preview.
4. Settings: choose how the cart opens and how it closes.
5. Free shipping progress bar and product recommendations settings.

== Changelog ==

= 1.5.1 =
* Review fixes: styles and scripts are now enqueued, the arbitrary Custom CSS setting is removed, bundled translation files are removed (translations come from translate.wordpress.org), and the readme now documents the rewards bar, free gifts, upsells and express checkout.

= 1.5.0 =
* Icons in the drawer always render fully (shapes get explicit closing tags).
* One text domain for all strings, translations bundled.

= 1.4.11 =
* Faster drawer: the cart is requested once, warmed on hover / touch before the click, and not requested again when it is fresh; the Store API nonce is printed with the page, so the first quantity change needs no extra request.
* New filter gtsc_payment_badge_keys to hide payment marks in the trust row.

= 1.4.10 =
* Trust row: more than 5 payment marks no longer collapse into "+N"; the text moves to its own line so all of them stay visible.

= 1.4.9 =
* Floating launchers: a theme can fix their corners itself (html[data-gotop-fixed]); the run-time "dodge" that lifted/shifted them (and re-ran on every animation) then stands down, so the button stays where the CSS puts it.

= 1.4.6 =
* Faster: the drawer opens the moment "Add to cart" is clicked and fills in when the cart answers (no extra request).
* A tap on "Add to cart" before the page has finished loading is held and replayed instead of being lost.
* New: GTSC.add() for themes' own product-card buttons.

= 1.4.5 =
* Design panel (Go Top Design) now translated into 19 languages.

= 1.4.3 =
* Shared Design module update (plural texts, layout picker fix).


= 1.3.0 =
* New: Design & Texts page with templates (Minimal, Luxe, Bold, Soft), colors, font, sizes, corners, shadow and spacing, with a live preview.
* New: position, offset and stacking order for floating parts, display rules (pages, categories, devices, logged-in visitors) and every front-end text editable.
* New: import, export and reset for design settings. Existing settings keep working unchanged.

= 1.2.1 =
* Fix: the floating cart button now moves up when a theme bottom bar (Storefront on phones) would cover it, so it no longer hides the theme's own icons.
* Arabic and German translations for the shopper-facing texts.

= 1.2.0 =
* Fixed: the shipping line in "custom text" mode now shows even when the subtotal row is off, and on stores where shipping is not yet calculated.
* New: show or hide every part of the drawer, edit every text, and pick sizes, shapes and colors per element.
* New: empty cart icon, message, button text and link; "Continue shopping" and two-tap "Empty cart" links.
* New: open on hover (desktop), close on outside click, slide, fade or no animation, page dimming color and strength, newest-first order, product or item count.
* New: cart button in a menu location, "Side cart button" block, shortcode attributes, custom CSS field, page exclusions.
* New: one icon set (24 px grid, 1.5 px stroke) and brand payment marks.
* New: settings screen grouped by task with a live drawer preview.

= 1.1.1 =
* Fix: variable products with custom pickers (Sizely radio tiles) reloaded the page instead of adding through the Store API.
* New: "buy now" submit buttons (filter gtsc_buy_now_names or data-gtsc-buy-now) add through the Store API and go to the checkout.
* New: add-to-cart errors are shown next to the button instead of reloading the page.
* New: checkout button text size setting (default 17px).
* New: filter gtsc_trust_badge_html to replace payment text badges with icons; filter gtsc_ignore_fields.

= 1.1.0 =
* New: switches for the subtotal row and the secure payment row; the coupon field and "View cart" link can still be turned off.
* New: secure payment row with a choice of Visa, Mastercard, Amex, Diners, Isracard, PayPal, Apple Pay, Google Pay and bit, an editable text, and badges that always stay on one line (up to 5, then "+N").
* New: individual colors for muted text, lines, checkout button, secondary links, quantity stepper, count badge, floating button, progress bar and the remove/undo message. Empty means "derived from the main colors", so the existing look is kept.
* New: design presets "Clean" (default) and "Minimal", with the `gtsc_design_presets` filter for more.
* New: floating button position bottom left, bottom right or automatic, with a vertical offset.
* New: cart links in the site header open the drawer (on by default). Openers work for elements added before or after the script loads.
* New: one-attribute variations show only the value; `gtsc_variation_labels` (PHP) and `gtsc_item_meta` (JS) filters to rewrite the options line.
* Improved: add to cart on product pages now handles variable products with hidden extra fields and custom variation pickers, and only falls back to a page reload on real errors.
* Changed: for new installs the shipping line and the secure payment row are off by default. Existing settings are kept.
* Removed: top corner positions for the floating button (existing sites move to the bottom of the same side).

= 1.0.0 =
* First release.
