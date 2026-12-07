<?php
/**
 * Plugin Name: RentalBench
 * Plugin URI: https://rentalbench.com/
 * Description: Add a RentalBench storefront and run staff order operations from WordPress.
 * Version: 0.2.2
 * Requires at least: 6.7
 * Requires PHP: 8.2
 * WC requires at least: 11.2
 * WC tested up to: 11.3
 * Author: Applicodo SRL
 * Author URI: https://applicodo.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: rentalbench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/class-api.php';
require_once __DIR__ . '/includes/class-credential-store.php';
require_once __DIR__ . '/includes/class-storefront-session.php';
require_once __DIR__ . '/includes/class-storefront-account.php';
require_once __DIR__ . '/includes/class-storefront-google.php';
require_once __DIR__ . '/includes/class-storefront.php';
require_once __DIR__ . '/includes/class-staff-period.php';
require_once __DIR__ . '/includes/class-staff-screen.php';
require_once __DIR__ . '/includes/class-staff-record-history.php';
require_once __DIR__ . '/includes/class-staff-scans.php';
require_once __DIR__ . '/includes/class-staff-custom-fields.php';
require_once __DIR__ . '/includes/class-staff-field-definitions.php';
require_once __DIR__ . '/includes/class-staff-workspace.php';
require_once __DIR__ . '/includes/class-staff-workspace-locations.php';
require_once __DIR__ . '/includes/class-staff-workspace-team.php';
require_once __DIR__ . '/includes/class-staff-workspace-webstore.php';
require_once __DIR__ . '/includes/class-staff-webstore-editor.php';
require_once __DIR__ . '/includes/class-staff-webstore-domains.php';
require_once __DIR__ . '/includes/class-staff-billing.php';
require_once __DIR__ . '/includes/class-staff-payment-account.php';
require_once __DIR__ . '/includes/class-staff-workspace-general.php';
require_once __DIR__ . '/includes/class-staff-workspace-closure.php';
require_once __DIR__ . '/includes/class-staff-account-profile.php';
require_once __DIR__ . '/includes/class-staff-account.php';
require_once __DIR__ . '/includes/class-staff-billing-profile.php';
require_once __DIR__ . '/includes/class-staff-billing-plans.php';
require_once __DIR__ . '/includes/class-staff-comments.php';
require_once __DIR__ . '/includes/class-staff-notifications.php';
require_once __DIR__ . '/includes/class-staff-activity.php';
require_once __DIR__ . '/includes/class-staff-orders.php';
require_once __DIR__ . '/includes/class-staff-order-items.php';
require_once __DIR__ . '/includes/class-staff-order-management.php';
require_once __DIR__ . '/includes/class-staff-records.php';
require_once __DIR__ . '/includes/class-staff-customer-details.php';
require_once __DIR__ . '/includes/class-staff-customer-history.php';
require_once __DIR__ . '/includes/class-staff-tax.php';
require_once __DIR__ . '/includes/class-staff-order-documents.php';
require_once __DIR__ . '/includes/class-staff-order-financials.php';
require_once __DIR__ . '/includes/class-staff-inventory-forms.php';
require_once __DIR__ . '/includes/class-staff-upload.php';
require_once __DIR__ . '/includes/class-staff-inventory-imports.php';
require_once __DIR__ . '/includes/class-staff-inventory-images.php';
require_once __DIR__ . '/includes/class-staff-product-bookings.php';
require_once __DIR__ . '/includes/class-staff-inventory.php';
require_once __DIR__ . '/includes/class-staff-form-input.php';
require_once __DIR__ . '/includes/class-staff.php';
require_once __DIR__ . '/includes/class-payment-settings.php';
require_once __DIR__ . '/includes/class-plugin.php';
require_once __DIR__ . '/includes/class-woo-commerce.php';
require_once __DIR__ . '/includes/class-woo-commerce-admin.php';

Plugin::register( __FILE__ );
Staff::register();
Payment_Settings::register();
Woo_Commerce::register();
