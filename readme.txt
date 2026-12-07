=== RentalBench ===
Tags: rentals, inventory, storefront, bookings, woocommerce
Requires at least: 6.7
Requires PHP: 8.2
Tested up to: 7.1
Stable tag: 0.2.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add a rental storefront and connect staff to RentalBench from WordPress.

== Description ==

Add your published RentalBench storefront to a WordPress page. Customers can browse featured products by location, filter rentals and consumables by stock or category, compare variant photos, build a cart, sign in, place an order, view order history, and download order PDFs.

Staff can connect an existing RentalBench account to view date-filtered dashboards, rental calendars, and bookings for individual units. From WordPress admin, staff can manage rental and consumable inventory, view customer order and document history, review teammate activity, create orders, and record inspections and returns. The public storefront requires a published RentalBench storefront. The PHP OpenSSL extension supports storefront sessions. Use HTTPS for hosted sites.

With WooCommerce 11.2 or newer, add rental booking to your existing simple and variable product pages. Map a product or variation to RentalBench inventory, then let shoppers select dates and check availability before opening RentalBench checkout. WooCommerce handles retail purchases through its own checkout.

Visit the [RentalBench website](https://rentalbench.com/) or follow the [WooCommerce setup guide](https://rentalbench.com/docs/integrations/woocommerce).

== Installation ==

1. Activate the plugin.
2. In Settings → RentalBench, enter your published storefront slug.
3. In RentalBench, enable your preferred payment methods.
4. Add the RentalBench storefront block or `[rentalbench_storefront]` shortcode to the page where customers should shop.
5. For online checkout, save the published storefront as the checkout return page. Connect online checkout with a RentalBench workspace administrator account.

= WooCommerce booking =
1. Publish a RentalBench storefront and enable full online payment.
2. Connect a RentalBench workspace administrator, then open RentalBench → WooCommerce rentals and choose Connect WooCommerce.
3. For each rental-only WooCommerce listing, clear the regular and sale prices and open Manage rental mapping. Map the product or its enabled variations to RentalBench inventory and a pickup location.
4. With a block theme, add the RentalBench booking block to the Single Product template.

== External services ==

The optional WooCommerce module contacts RentalBench after an administrator connects it. When a shopper checks dates, it sends the mapped product reference, pickup and return times, and quantity. Clicking Book rental requests a short-lived link for RentalBench's hosted checkout. Customer account, billing, and payment details are entered on the hosted checkout. WooCommerce retains its existing retail checkout.

The plugin connects to https://app.rentalbench.com when a visitor uses the configured storefront. It sends the storefront and selected location, cart selections, sign-in or registration details, and order details as required for the visitor’s action. RentalBench handles inventory, account authentication, carts, and orders. Storefront product images are served by RentalBench and its image storage provider. For acceptance testing on a disposable WordPress staging site, a developer can explicitly configure the plugin to use https://staging.rentalbench.com.

The site uses a first-party cookie for the storefront session and temporarily stores encrypted customer and cart credentials in WordPress. The cookie expires after one day. When staff connect from WordPress admin, the plugin sends the site address to RentalBench for approval. WordPress temporarily stores the staff credential encrypted and sends customer and order details to RentalBench under that staff member’s permissions.

After an order validation error, WordPress saves the staff member's form details, including any billing or delivery address, in an encrypted record that expires after five minutes. WordPress deletes the copy when it restores the form to the same staff connection.

When staff check availability while creating an order, WordPress sends the selected location and rental dates to RentalBench. RentalBench returns availability and line pricing for that location.

When staff use Account settings, WordPress sends submitted profile details, profile images, or passwords to RentalBench for the requested change. RentalBench verifies the current password for email and password changes. RentalBench returns the connected user’s sessions and linked-provider details. WordPress sends the selected session identifier to RentalBench when staff end another session.

When staff browse Teammates or open a profile from record history, WordPress requests the selected location and teammate from RentalBench. RentalBench returns permitted staff contact details and recent activity at that location.

Inventory spreadsheets, product images, and storefront hero images selected by connected staff are sent to RentalBench and stored with the corresponding import, inventory, or webstore record.

When a workspace administrator saves location or team settings, WordPress sends the submitted location details, opening hours, team roles, or invitation email address to RentalBench. RentalBench stores the workspace settings and sends the invitation email.

The rental unit scanner processes camera frames locally in the browser. When staff apply a scan, WordPress sends the decoded rental label or entered SKU and the selected order action to RentalBench.

Customers can update their contact details, saved addresses, and password in their storefront account. Customers with an active signature request open the RentalBench signing page from their order. Where Google sign-in is available, customers go to Google for authentication and return to the connected storefront page. The plugin temporarily stores the sign-in request in WordPress and sends the authorization response to RentalBench to establish the customer session.

* Google APIs Terms of Service: https://developers.google.com/terms
* Google Privacy Policy: https://policies.google.com/privacy

For sign-in email changes, WordPress sends the requested address and entered codes to RentalBench. RentalBench uses Loops to deliver a code to the current address first and then to the new address. WordPress displays progress and the final address from RentalBench.

* Loops Terms of Use: https://loops.so/terms
* Loops Privacy Policy: https://loops.so/privacy

* RentalBench Privacy Policy: https://rentalbench.com/privacy
* RentalBench Terms of Service: https://rentalbench.com/terms

When online payment is enabled, customers enter card and payment information on Stripe Checkout. RentalBench sends the order amount, merchant payment account, customer email, and return page to Stripe to create the checkout. The WordPress plugin receives the order status and a hosted checkout link from RentalBench.

When workspace administrators save their subscription billing details, WordPress sends the submitted invoice name, address, and any tax identifier to RentalBench. RentalBench synchronizes the invoice details with Stripe. Administrators can open Stripe-hosted invoices, new subscription checkout, and the subscription portal from WordPress.

When workspace administrators update general settings, WordPress sends the workspace name, logo, or default payment method to RentalBench. To start or manage a storefront payment account, RentalBench requests a Stripe Connect link and can share workspace information and a contact email with Stripe. Stripe collects business and bank information on its own pages and returns administrators to the approved WordPress site. WordPress displays payment-account status from RentalBench.

If a workspace administrator confirms workspace deletion from Billing, WordPress sends the workspace identifier and typed name to RentalBench to close access and schedule erasure.

* Stripe Terms of Service: https://stripe.com/legal
* Stripe Privacy Policy: https://stripe.com/privacy

When workspace administrators check or verify a domain, WordPress sends the hostname to RentalBench. For a domain registration, RentalBench checks pricing with Cloudflare Registrar and sends the reviewed domain and price to Stripe Checkout. After payment, RentalBench provides the domain and required registrant contact information to Cloudflare Registrar.

* Cloudflare Domain Registration Agreement: https://www.cloudflare.com/domain-registration-agreement/
* Cloudflare Privacy Policy: https://www.cloudflare.com/privacypolicy/

== Third-party code ==

The scanner bundles the readable QR decoder source from paulmillr/qr version 0.7.2 under the MIT license. The plugin includes the license in `assets/vendor/qr/LICENSE-MIT`.

* Source: https://github.com/paulmillr/qr/tree/0.7.2

== Changelog ==

= 0.2.2 =
* Validate staff form fields before dispatch and verify the current workspace name before requesting deletion.

= 0.2.1 =
* Maintenance release for RentalBench for WordPress.

= 0.2.0 =
* Add optional WooCommerce rental product mapping, availability checks, and hosted rental checkout.

= 0.1.0 =
* Initial customer storefront and connected staff operations.
