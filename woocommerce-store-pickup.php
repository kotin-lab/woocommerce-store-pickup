<?php

/**
 * Plugin Name: WooCommerce Store Pickup
 * Plugin URI: https://github.com/kotin-lab
 * Description: Allows customers to choose store pickup with customizable pickup locations and enhanced checkout experience. Requires WooCommerce 3.0+.
 * Version: 1.0.0
 * Author: Ko Tin
 * Author URI: https://github.com/kotin-lab
 * Text Domain: wc-store-pickup
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.4
 * Requires PHP: 7.4
 * WC requires at least: 3.0.0
 * WC tested up to: 8.5.0
 * Network: false
 *
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package WC_Store_Pickup
 */

// Prevent direct access
if (!defined('ABSPATH')) {
  exit;
}

// Check if WooCommerce is active and handle dependency
add_action('plugins_loaded', 'wc_store_pickup_check_dependencies');

function wc_store_pickup_check_dependencies()
{
  if (!class_exists('WooCommerce')) {
    add_action('admin_notices', 'wc_store_pickup_woocommerce_missing_notice');
    return;
  }

  // Initialize plugin only if WooCommerce is active
  WC_Store_Pickup::get_instance();
}

/**
 * Admin notice for missing WooCommerce
 */
function wc_store_pickup_woocommerce_missing_notice()
{
?>
  <div class="notice notice-error">
    <p>
      <strong><?php _e('WooCommerce Store Pickup', 'wc-store-pickup'); ?></strong>
      <?php _e('requires WooCommerce to be installed and activated.', 'wc-store-pickup'); ?>
      <a href="<?php echo admin_url('plugin-install.php?s=woocommerce&tab=search&type=term'); ?>"
        class="button button-primary">
        <?php _e('Install WooCommerce', 'wc-store-pickup'); ?>
      </a>
    </p>
  </div>
  <?php
}

/**
 * Deactivation hook to clean up if WooCommerce is not available
 */
register_activation_hook(__FILE__, 'wc_store_pickup_activation_check');

function wc_store_pickup_activation_check()
{
  // Check if WooCommerce is installed
  if (!class_exists('WooCommerce')) {
    deactivate_plugins(plugin_basename(__FILE__));
    wp_die(
      '<h1>' . __('Plugin Activation Error', 'wc-store-pickup') . '</h1>' .
        '<p>' . __('WooCommerce Store Pickup requires WooCommerce to be installed and activated.', 'wc-store-pickup') . '</p>' .
        '<p><a href="' . admin_url('plugin-install.php?s=woocommerce&tab=search&type=term') . '" class="button button-primary">' . __('Install WooCommerce', 'wc-store-pickup') . '</a></p>',
      __('Plugin Activation Error', 'wc-store-pickup'),
      array('back_link' => true)
    );
  }

  // Check WooCommerce version
  if (version_compare(WC()->version, '3.0.0', '<')) {
    deactivate_plugins(plugin_basename(__FILE__));
    wp_die(
      '<h1>' . __('Plugin Activation Error', 'wc-store-pickup') . '</h1>' .
        '<p>' . sprintf(__('WooCommerce Store Pickup requires WooCommerce version 3.0.0 or higher. You are running version %s.', 'wc-store-pickup'), WC()->version) . '</p>' .
        '<p><a href="' . admin_url('update-core.php') . '" class="button button-primary">' . __('Update WooCommerce', 'wc-store-pickup') . '</a></p>',
      __('Plugin Activation Error', 'wc-store-pickup'),
      array('back_link' => true)
    );
  }

  // Check PHP version
  if (version_compare(PHP_VERSION, '7.4', '<')) {
    deactivate_plugins(plugin_basename(__FILE__));
    wp_die(
      '<h1>' . __('Plugin Activation Error', 'wc-store-pickup') . '</h1>' .
        '<p>' . sprintf(__('WooCommerce Store Pickup requires PHP version 7.4 or higher. You are running version %s.', 'wc-store-pickup'), PHP_VERSION) . '</p>' .
        '<p>' . __('Please contact your hosting provider to upgrade PHP.', 'wc-store-pickup') . '</p>',
      __('Plugin Activation Error', 'wc-store-pickup'),
      array('back_link' => true)
    );
  }
}

/**
 * Declare WooCommerce HPOS compatibility
 */
add_action('before_woocommerce_init', function () {
  if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
    \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
  }
});

// Define plugin constants
define('WC_STORE_PICKUP_VERSION', '1.0.0');
define('WC_STORE_PICKUP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WC_STORE_PICKUP_PLUGIN_URL', plugin_dir_url(__FILE__));

// Include REST API class
require_once WC_STORE_PICKUP_PLUGIN_DIR . 'class-wc-store-pickup-rest-api.php';

/**
 * Main WooCommerce Store Pickup Class
 */
class WC_Store_Pickup
{

  /**
   * Plugin instance
   */
  private static $instance = null;

  /**
   * Get plugin instance
   */
  public static function get_instance()
  {
    if (null === self::$instance) {
      self::$instance = new self();
    }
    return self::$instance;
  }

  /**
   * Constructor
   */
  private function __construct()
  {
    // Check WooCommerce version compatibility
    if (version_compare(WC()->version, '3.0.0', '<')) {
      add_action('admin_notices', array($this, 'woocommerce_version_notice'));
      return;
    }

    add_action('init', array($this, 'init'));
    add_action('admin_menu', array($this, 'add_admin_menu'));
    add_action('admin_enqueue_scripts', array($this, 'admin_scripts'));
    add_action('wp_footer', array($this, 'checkout_scripts'));
    add_action('woocommerce_before_checkout_form', array($this, 'add_shipping_pickup_choice'), 5);
    add_action('woocommerce_after_order_notes', array($this, 'add_pickup_locations_field'));
    add_action('woocommerce_checkout_update_order_meta', array($this, 'save_pickup_location'), 5);
    add_action('woocommerce_admin_order_data_after_shipping_address', array($this, 'display_pickup_location_admin'));
    add_action('woocommerce_email_order_details', array($this, 'add_pickup_info_to_email'), 10, 4);

    // Initialize REST API
    WC_Store_Pickup_REST_API::get_instance();

    // Add activation hook
    register_activation_hook(__FILE__, array($this, 'activate'));

    // Add deactivation hook
    register_deactivation_hook(__FILE__, array($this, 'deactivate'));

    // Add hooks for enhanced checkout experience
    add_action('woocommerce_checkout_process', array($this, 'validate_pickup_checkout'));
    add_filter('woocommerce_checkout_fields', array($this, 'modify_checkout_fields'));
    add_filter('woocommerce_checkout_fields', array($this, 'conditional_shipping_fields'));
    add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_scripts'));
  }

  /**
   * WooCommerce version compatibility notice
   */
  public function woocommerce_version_notice()
  {
  ?>
    <div class="notice notice-error">
      <p>
        <strong><?php _e('WooCommerce Store Pickup', 'wc-store-pickup'); ?></strong>
        <?php printf(__('requires WooCommerce version 3.0.0 or higher. You are running version %s.', 'wc-store-pickup'), WC()->version); ?>
        <a href="<?php echo admin_url('update-core.php'); ?>" class="button button-primary">
          <?php _e('Update WooCommerce', 'wc-store-pickup'); ?>
        </a>
      </p>
    </div>
  <?php
  }

  /**
   * Initialize plugin
   */
  public function init()
  {
    // Load text domain
    load_plugin_textdomain('wc-store-pickup', false, dirname(plugin_basename(__FILE__)) . '/languages/');
  }

  /**
   * Plugin activation
   */
  public function activate()
  {
    // Create default pickup locations
    $default_locations = array(
      array(
        'id' => 'main_store',
        'name' => 'Main Store',
        'address' => '123 Main Street, City, State 12345',
        'phone' => '(555) 123-4567',
        'hours' => 'Mon-Fri: 9AM-6PM, Sat: 10AM-4PM',
        'enabled' => true
      ),
      array(
        'id' => 'downtown_branch',
        'name' => 'Downtown Branch',
        'address' => '456 Downtown Ave, City, State 12345',
        'phone' => '(555) 987-6543',
        'hours' => 'Mon-Sat: 10AM-8PM, Sun: 12PM-5PM',
        'enabled' => true
      )
    );

    if (!get_option('wc_store_store_locations')) {
      update_option('wc_store_store_locations', $default_locations);
    }

    // Set default settings
    if (!get_option('wc_store_pickup_settings')) {
      update_option('wc_store_pickup_settings', array(
        'enabled' => 'yes',
        'title' => 'Store Pickup',
        'cost' => '0',
        'tax_status' => 'none'
      ));
    }
  }

  /**
   * Plugin deactivation
   */
  public function deactivate()
  {
    // Clean up any temporary data if needed
    // Note: We don't remove settings on deactivation, only on uninstall

    // Clear any scheduled events if we had any
    wp_clear_scheduled_hook('wc_store_pickup_daily_cleanup');
  }

  /**
   * Get pickup locations
   */
  public function get_store_locations()
  {
    $locations = get_option('wc_store_store_locations', array());
    return array_filter($locations, function ($location) {
      return isset($location['enabled']) && $location['enabled'] === true;
    });
  }

  /**
   * Add admin menu
   */
  public function add_admin_menu()
  {
    add_submenu_page(
      'woocommerce',
      __('Store Pickup Locations', 'wc-store-pickup'),
      __('Pickup Locations', 'wc-store-pickup'),
      'manage_woocommerce',
      'wc-store-pickup',
      array($this, 'admin_page')
    );
  }

  /**
   * Admin scripts
   */
  public function admin_scripts($hook)
  {
    if ('woocommerce_page_wc-store-pickup' !== $hook) {
      return;
    }

    wp_enqueue_style('wc-store-pickup-admin', WC_STORE_PICKUP_PLUGIN_URL . 'assets/admin.css', array(), WC_STORE_PICKUP_VERSION);
  }

  /**
   * Enqueue frontend scripts and styles
   */
  public function enqueue_frontend_scripts()
  {
    // Only load on checkout pages
    if (!is_checkout()) {
      return;
    }

    $settings = get_option('wc_store_pickup_settings', array());
    if (($settings['enabled'] ?? 'yes') !== 'yes') {
      return;
    }

    // Enqueue jQuery if not already loaded
    wp_enqueue_script('jquery');

    // Enqueue debug script for checkout troubleshooting
    wp_enqueue_script('store-pickup-debug', plugin_dir_url(__FILE__) . 'debug-checkout.js', array('jquery'), '1.0.0', true);

    // Add inline styles for the pickup interface
    wp_add_inline_style('woocommerce-general', '
      .woocommerce-shipping-pickup-choice {
        margin: 20px 0;
        padding: 20px;
        background: #f9f9f9;
        border: 1px solid #ddd;
        border-radius: 8px;
      }
      
      .shipping-pickup-options {
        display: flex;
        gap: 20px;
        margin-top: 15px;
      }
      
      .shipping-pickup-choice {
        flex: 1;
        cursor: pointer;
      }
      
      .shipping-pickup-choice input[type="radio"] {
        display: none;
      }
      
      .option-content {
        display: flex;
        align-items: center;
        padding: 20px;
        border: 2px solid #dee2e6;
        border-radius: 8px;
        background: white;
        transition: all 0.3s ease;
      }
      
      .shipping-pickup-choice:hover .option-content {
        border-color: var(--wd-primary-color);
        box-shadow: 0 2px 8px rgba(0, 124, 186, 0.1);
      }
      
      .shipping-pickup-choice input[type="radio"]:checked+.option-content {
        border-color: var(--wd-primary-color);
        background: rgba(60,159,81,0.075);
        box-shadow: 0 2px 12px rgba(0, 124, 186, 0.15);
      }
      
      #pickup-locations-section {
        margin: 20px 0;
        padding: 20px;
        background: #f8f9fa;
        border: 1px solid #e9ecef;
        border-radius: 8px;
      }
    ');
  }

  /**
   * Modify checkout fields to add pickup-related functionality
   */
  public function modify_checkout_fields($fields)
  {
    // Only modify on checkout pages
    if (!is_checkout()) {
      return $fields;
    }

    $settings = get_option('wc_store_pickup_settings', array());
    if (($settings['enabled'] ?? 'yes') !== 'yes') {
      return $fields;
    }

    // Add custom class to shipping fields for easier JavaScript targeting
    if (isset($fields['shipping'])) {
      foreach ($fields['shipping'] as $key => $field) {
        if (!isset($fields['shipping'][$key]['class'])) {
          $fields['shipping'][$key]['class'] = array();
        }
        $fields['shipping'][$key]['class'][] = 'store-pickup-conditional-field';
      }
    }

    return $fields;
  }

  /**
   * Conditionally modify shipping fields based on delivery method
   */
  public function conditional_shipping_fields($fields)
  {
    // Check if pickup delivery method is selected
    $delivery_method = isset($_POST['delivery_method']) ? sanitize_text_field($_POST['delivery_method']) : '';

    // Also check for pickup in shipping methods
    $chosen_methods = WC()->session->get('chosen_shipping_methods');
    $has_pickup_shipping = false;
    if (is_array($chosen_methods)) {
      foreach ($chosen_methods as $method) {
        if (strpos($method, 'local_pickup') !== false || strpos($method, 'store_pickup') !== false) {
          $has_pickup_shipping = true;
          break;
        }
      }
    }

    $is_pickup = ($delivery_method === 'pickup') || $has_pickup_shipping;

    // If pickup is selected, make shipping and billing address fields not required
    if ($is_pickup) {
      if (isset($fields['shipping'])) {
        foreach ($fields['shipping'] as $key => $field) {
          $fields['shipping'][$key]['required'] = false;
        }
      }

      // Also make billing address fields not required (except email and phone)
      if (isset($fields['billing'])) {
        foreach ($fields['billing'] as $key => $field) {
          // Keep email and phone as required for order processing
          if (!in_array($key, ['billing_email', 'billing_phone'])) {
            $fields['billing'][$key]['required'] = false;
          }
        }
      }
    }

    return $fields;
  }

  /**
   * Validate pickup checkout selection
   */
  public function validate_pickup_checkout()
  {
    // Check if we're in pickup mode
    $chosen_methods = WC()->session->get('chosen_shipping_methods');
    $is_pickup = false;

    if (is_array($chosen_methods)) {
      foreach ($chosen_methods as $method) {
        if (strpos($method, 'local_pickup') !== false || strpos($method, 'store_pickup') !== false) {
          $is_pickup = true;
          break;
        }
      }
    }

    // Also check for enhanced delivery method selection
    $delivery_method = isset($_POST['delivery_method']) ? sanitize_text_field($_POST['delivery_method']) : '';
    if ($delivery_method === 'pickup') {
      $is_pickup = true;
    }

    // If pickup is selected, validate pickup location
    if ($is_pickup) {
      $pickup_location = isset($_POST['pickup_location']) ? sanitize_text_field($_POST['pickup_location']) : '';

      // Get available pickup locations
      $store_locations = $this->get_store_locations();

      if (empty($pickup_location)) {
        // Auto-select first available location if none provided
        if (!empty($store_locations)) {
          $first_location = reset($store_locations);
          $_POST['pickup_location'] = $first_location['id'];
          $pickup_location = $first_location['id'];

          // Add a notice to inform the customer
          wc_add_notice(
            sprintf(__('We have automatically selected %s as your pickup location. You can change this if needed.', 'wc-store-pickup'), $first_location['name']),
            'notice'
          );
        } else {
          wc_add_notice(__('No pickup locations are currently available. Please contact us to arrange pickup.', 'wc-store-pickup'), 'error');
          return;
        }
      }

      // Validate that the pickup location exists and is enabled
      $valid_location = false;
      foreach ($store_locations as $location) {
        if ($location['id'] === $pickup_location) {
          $valid_location = true;
          break;
        }
      }

      if (!$valid_location) {
        wc_add_notice(__('Selected pickup location is not available.', 'wc-store-pickup'), 'error');
        return;
      }
    }
  }

  /**
   * Admin page
   */
  public function admin_page()
  {
    // Handle form submission
    if (isset($_POST['save_locations']) && wp_verify_nonce($_POST['_wpnonce'], 'wc_store_pickup_save')) {
      $this->save_locations();
      echo '<div class="notice notice-success"><p>' . __('Pickup locations saved successfully!', 'wc-store-pickup') . '</p></div>';
    }

    $locations = get_option('wc_store_store_locations', array());
    $settings = get_option('wc_store_pickup_settings', array());
  ?>
    <div class="wrap">
      <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

      <form method="post" action="">
        <?php wp_nonce_field('wc_store_pickup_save'); ?>

        <!-- Settings Section -->
        <div class="pickup-settings-section">
          <h2><?php _e('General Settings', 'wc-store-pickup'); ?></h2>
          <table class="form-table">
            <tr>
              <th scope="row"><?php _e('Enable Store Pickup', 'wc-store-pickup'); ?></th>
              <td>
                <input type="checkbox" name="settings[enabled]" value="yes"
                  <?php checked($settings['enabled'] ?? 'yes', 'yes'); ?> />
                <label><?php _e('Enable store pickup option', 'wc-store-pickup'); ?></label>
              </td>
            </tr>
            <tr>
              <th scope="row"><?php _e('Pickup Method Title', 'wc-store-pickup'); ?></th>
              <td>
                <input type="text" name="settings[title]"
                  value="<?php echo esc_attr($settings['title'] ?? 'Store Pickup'); ?>" class="regular-text" />
              </td>
            </tr>
            <tr>
              <th scope="row"><?php _e('Pickup Cost', 'wc-store-pickup'); ?></th>
              <td>
                <input type="number" name="settings[cost]" value="<?php echo esc_attr($settings['cost'] ?? '0'); ?>"
                  step="0.01" min="0" class="small-text" />
                <span class="description"><?php _e('Set to 0 for free pickup', 'wc-store-pickup'); ?></span>
              </td>
            </tr>
          </table>
        </div>

        <!-- Locations Section -->
        <div class="pickup-locations-section">
          <h2><?php _e('Pickup Locations', 'wc-store-pickup'); ?></h2>
          <div id="pickup-locations-container">
            <?php foreach ($locations as $index => $location): ?>
              <div class="pickup-location-item">
                <div class="location-header">
                  <h3><?php echo sprintf(__('Location %d', 'wc-store-pickup'), $index + 1); ?></h3>
                  <label class="location-toggle">
                    <input type="checkbox" name="locations[<?php echo $index; ?>][enabled]" value="1"
                      <?php checked($location['enabled'] ?? true, true); ?> />
                    <?php _e('Enabled', 'wc-store-pickup'); ?>
                  </label>
                </div>
                <table class="form-table">
                  <tr>
                    <th><label><?php _e('Store Name', 'wc-store-pickup'); ?></label></th>
                    <td><input type="text" name="locations[<?php echo $index; ?>][name]"
                        value="<?php echo esc_attr($location['name'] ?? ''); ?>" class="regular-text" required /></td>
                  </tr>
                  <tr>
                    <th><label><?php _e('Address', 'wc-store-pickup'); ?></label></th>
                    <td><textarea name="locations[<?php echo $index; ?>][address]" class="large-text" rows="3"
                        required><?php echo esc_textarea($location['address'] ?? ''); ?></textarea></td>
                  </tr>
                  <tr>
                    <th><label><?php _e('Phone', 'wc-store-pickup'); ?></label></th>
                    <td><input type="text" name="locations[<?php echo $index; ?>][phone]"
                        value="<?php echo esc_attr($location['phone'] ?? ''); ?>" class="regular-text" /></td>
                  </tr>
                  <tr>
                    <th><label><?php _e('Business Hours', 'wc-store-pickup'); ?></label></th>
                    <td><textarea name="locations[<?php echo $index; ?>][hours]" class="large-text"
                        rows="2"><?php echo esc_textarea($location['hours'] ?? ''); ?></textarea></td>
                  </tr>
                </table>
                <input type="hidden" name="locations[<?php echo $index; ?>][id]"
                  value="<?php echo esc_attr($location['id'] ?? ''); ?>" />
                <button type="button"
                  class="button remove-location"><?php _e('Remove Location', 'wc-store-pickup'); ?></button>
              </div>
            <?php endforeach; ?>
          </div>

          <button type="button" id="add-location"
            class="button"><?php _e('Add New Location', 'wc-store-pickup'); ?></button>
        </div>

        <br>
        <?php submit_button(__('Save All Settings', 'wc-store-pickup'), 'primary', 'save_locations'); ?>
      </form>
    </div>

    <script>
      jQuery(document).ready(function($) {
        var locationIndex = <?php echo count($locations); ?>;

        $('#add-location').click(function() {
          var template = `
                    <div class="pickup-location-item">
                        <div class="location-header">
                            <h3><?php _e('New Location', 'wc-store-pickup'); ?></h3>
                            <label class="location-toggle">
                                <input type="checkbox" name="locations[${locationIndex}][enabled]" value="1" checked />
                                <?php _e('Enabled', 'wc-store-pickup'); ?>
                            </label>
                        </div>
                        <table class="form-table">
                            <tr>
                                <th><label><?php _e('Store Name', 'wc-store-pickup'); ?></label></th>
                                <td><input type="text" name="locations[${locationIndex}][name]" value="" class="regular-text" required /></td>
                            </tr>
                            <tr>
                                <th><label><?php _e('Address', 'wc-store-pickup'); ?></label></th>
                                <td><textarea name="locations[${locationIndex}][address]" class="large-text" rows="3" required></textarea></td>
                            </tr>
                            <tr>
                                <th><label><?php _e('Phone', 'wc-store-pickup'); ?></label></th>
                                <td><input type="text" name="locations[${locationIndex}][phone]" value="" class="regular-text" /></td>
                            </tr>
                            <tr>
                                <th><label><?php _e('Business Hours', 'wc-store-pickup'); ?></label></th>
                                <td><textarea name="locations[${locationIndex}][hours]" class="large-text" rows="2"></textarea></td>
                            </tr>
                        </table>
                        <input type="hidden" name="locations[${locationIndex}][id]" value="location_${locationIndex}_${Date.now()}" />
                        <button type="button" class="button remove-location"><?php _e('Remove Location', 'wc-store-pickup'); ?></button>
                    </div>`;
          $('#pickup-locations-container').append(template);
          locationIndex++;
        });

        $(document).on('click', '.remove-location', function() {
          if (confirm('<?php _e('Are you sure you want to remove this location?', 'wc-store-pickup'); ?>')) {
            $(this).closest('.pickup-location-item').remove();
          }
        });
      });
    </script>
  <?php
  }

  /**
   * Save locations
   */
  private function save_locations()
  {
    $locations = array();
    $settings = array();

    // Save settings
    if (isset($_POST['settings'])) {
      $settings = array(
        'enabled' => isset($_POST['settings']['enabled']) ? 'yes' : 'no',
        'title' => sanitize_text_field($_POST['settings']['title'] ?? 'Store Pickup'),
        'cost' => floatval($_POST['settings']['cost'] ?? 0)
      );
      update_option('wc_store_pickup_settings', $settings);
    }

    // Save locations
    if (isset($_POST['locations']) && is_array($_POST['locations'])) {
      foreach ($_POST['locations'] as $location) {
        if (!empty($location['name']) && !empty($location['address'])) {
          $locations[] = array(
            'id' => sanitize_key($location['id'] ?? sanitize_title($location['name'])),
            'name' => sanitize_text_field($location['name']),
            'address' => sanitize_textarea_field($location['address']),
            'phone' => sanitize_text_field($location['phone'] ?? ''),
            'hours' => sanitize_textarea_field($location['hours'] ?? ''),
            'enabled' => isset($location['enabled']) && $location['enabled'] === '1'
          );
        }
      }
    }

    update_option('wc_store_store_locations', $locations);
  }

  /**
   * Checkout scripts
   */
  public function checkout_scripts()
  {
    if (!is_checkout()) {
      return;
    }

    $settings = get_option('wc_store_pickup_settings', array());
    if (($settings['enabled'] ?? 'yes') !== 'yes') {
      return;
    }

    $pickup_locations = $this->get_store_locations();
    if (empty($pickup_locations)) {
      return;
    }
  ?>
    <script type="text/javascript">
      jQuery(document).ready(function($) {
        // Check if enhanced checkout is active (from child theme)
        if (typeof wc_enhanced_checkout !== 'undefined') {
          // Enhanced checkout is active, disable this plugin's JS to prevent conflicts

          return; // Ensure this plugin's JS doesn't run if enhanced-checkout.js is active
        }

        var isUpdating = false; // Flag to prevent infinite loops
        var hasEnhancedUI = $('#shipping-pickup-choice-section').length > 0;

        function initializeCheckoutFlow() {
          if (isUpdating) return; // Prevent initialization during updates

          if (hasEnhancedUI) {
            initializeEnhancedUI();
          } else {
            toggleShippingPickupDisplay();
          }
          validatePickupSelection();
        }

        function initializeEnhancedUI() {
          $('body').addClass('enhanced-shipping-pickup');

          // Handle enhanced delivery method selection
          $('input[name="delivery_method"]').change(function() {
            var selectedMethod = $(this).val();
            handleDeliveryMethodChange(selectedMethod);
          });

          // Set initial state based on current selection
          var initialMethod = $('input[name="delivery_method"]:checked').val() || 'shipping';
          handleDeliveryMethodChange(initialMethod);
        }

        function handleDeliveryMethodChange(method) {
          if (method === 'pickup') {
            // Select store pickup shipping method
            selectStorePickupShippingMethod();
            $('.woocommerce-shipping-fields').slideUp(300);
            $('#pickup-locations-section').slideDown(300);
            $('input[name="pickup_location"]').prop('required', true);
            $('body').addClass('checkout-pickup-mode');

            // Update billing section title for pickup
            updateBillingTitle('pickup');

            // Hide billing address fields (except email and phone)
            hideBillingAddressFields();

            // Auto-select first pickup location if none is selected
            if (!$('input[name="pickup_location"]:checked').length) {
              $('input[name="pickup_location"]:first').prop('checked', true);

            }

            // Select store pickup shipping method
            selectStorePickupShippingMethod();

            // Trigger checkout update to sync with WooCommerce
            $('body').trigger('update_checkout');
          } else {
            // Select first non-pickup shipping method
            selectRegularShippingMethod();
            $('.woocommerce-shipping-fields').slideDown(300);
            $('#pickup-locations-section').slideUp(300);
            $('input[name="pickup_location"]').prop('required', false);
            $('input[name="pickup_location"]').prop('checked', false);
            $('body').removeClass('checkout-pickup-mode');

            // Restore billing section title for shipping
            updateBillingTitle('shipping');

            // Show billing address fields
            showBillingAddressFields();

            // Trigger checkout update to sync with WooCommerce
            $('body').trigger('update_checkout');
          }
        }

        function selectStorePickupShippingMethod() {
          // Find and select store pickup method
          var pickupMethod = $(
            'input[name^="shipping_method"][value*="store_pickup"], input[name^="shipping_method"][value*="local_pickup"]'
          ).first();
          if (pickupMethod.length) {
            pickupMethod.prop('checked', true);
            // Trigger change event to ensure WooCommerce updates
            pickupMethod.trigger('change');
            return true;
          }
          return false;
        }

        function selectRegularShippingMethod() {
          // Find and select first non-pickup method
          var regularMethod = $('input[name^="shipping_method"]').filter(function() {
            var value = $(this).val();
            return value && !value.includes('store_pickup') && !value.includes('local_pickup');
          }).first();

          if (regularMethod.length) {
            regularMethod.prop('checked', true);
            // Trigger change event to ensure WooCommerce updates
            regularMethod.trigger('change');
            return true;
          }
          return false;
        }

        function toggleShippingPickupDisplay() {
          var selectedMethod = $('input[name^="shipping_method"]:checked').val();
          var isLocalPickup = selectedMethod && (selectedMethod.includes('local_pickup') || selectedMethod.includes(
            'store_pickup'));

          if (isLocalPickup) {
            $('.woocommerce-shipping-fields').slideUp(300);
            $('#pickup-locations-section').slideDown(300);
            $('input[name="pickup_location"]').prop('required', true);
            $('body').addClass('checkout-pickup-mode');

            // Auto-select first pickup location if none is selected
            if (!$('input[name="pickup_location"]:checked').length) {
              $('input[name="pickup_location"]:first').prop('checked', true);

            }

            // Update billing section title for pickup
            updateBillingTitle('pickup');

            // Hide billing address fields (except email and phone)
            hideBillingAddressFields();

            // Update enhanced UI if present
            if (hasEnhancedUI) {
              $('input[name="delivery_method"][value="pickup"]').prop('checked', true);
            }
          } else {
            $('.woocommerce-shipping-fields').slideDown(300);
            $('#pickup-locations-section').slideUp(300);
            $('input[name="pickup_location"]').prop('required', false);
            $('input[name="pickup_location"]').prop('checked', false);
            $('body').removeClass('checkout-pickup-mode');

            // Restore billing section title for shipping
            updateBillingTitle('shipping');

            // Show billing address fields
            showBillingAddressFields();

            // Update enhanced UI if present
            if (hasEnhancedUI) {
              $('input[name="delivery_method"][value="shipping"]').prop('checked', true);
            }
          }
        }

        function updateBillingTitle(mode) {
          var billingTitle = $('.woocommerce-billing-fields h3');

          if (billingTitle.length) {
            // Store original title if not already stored
            if (!billingTitle.data('original-title')) {
              billingTitle.data('original-title', billingTitle.text());
            }

            if (mode === 'pickup') {
              billingTitle.text('<?php _e('Billing details', 'wc-store-pickup'); ?>');
            } else {
              // Restore original title (usually "Billing & Shipping" or "Billing details")
              var originalTitle = billingTitle.data('original-title');
              if (originalTitle) {
                billingTitle.text(originalTitle);
              }
            }
          }
        }

        function hideBillingAddressFields() {
          // Define billing address fields to hide (keep email and phone visible)
          var fieldsToHide = [
            'billing_first_name',
            'billing_last_name',
            'billing_company',
            'billing_address_1',
            'billing_address_2',
            'billing_city',
            'billing_postcode',
            'billing_country',
            'billing_state',
            'highway_gate', // Main highway gate field name
            'highway_gate_field', // Alternative field name
            'billing_highway_gate' // Another possible variation
          ];



          fieldsToHide.forEach(function(fieldName) {
            var field = $('#' + fieldName + '_field');
            if (field.length) {

              // Store original required state
              var input = field.find('input, select, textarea');
              if (input.length && input.prop('required')) {

                input.attr('data-original-required', 'true');
                input.prop('required', false);
              }

              field.slideUp(300);
            } else {

            }
          });

          // Also check for any other required fields that might be hidden
          $('.woocommerce-billing-fields .form-row:hidden').each(function() {
            var hiddenField = $(this);
            var input = hiddenField.find('input[required], select[required], textarea[required]');
            if (input.length) {

              input.each(function() {
                var $this = $(this);
                if ($this.prop('required')) {
                  $this.attr('data-original-required', 'true');
                  $this.prop('required', false);
                }
              });
            }
          });
        }

        function showBillingAddressFields() {


          // Define billing address fields to show
          var fieldsToShow = [
            'billing_first_name',
            'billing_last_name',
            'billing_company',
            'billing_address_1',
            'billing_address_2',
            'billing_city',
            'billing_postcode',
            'billing_country',
            'billing_state',
            'highway_gate', // Main highway gate field name
            'highway_gate_field',
            'billing_highway_gate'
          ];

          fieldsToShow.forEach(function(fieldName) {
            var field = $('#' + fieldName + '_field');
            if (field.length) {

              // Restore original required state
              var input = field.find('input, select, textarea');
              if (input.length && input.attr('data-original-required') === 'true') {

                input.prop('required', true);
                input.removeAttr('data-original-required');
              }

              field.slideDown(300);
            }
          });
        }

        function validatePickupSelection() {
          var selectedMethod = $('input[name^="shipping_method"]:checked').val();
          var deliveryMethod = $('input[name="delivery_method"]:checked').val();
          var isLocalPickup = (selectedMethod && (selectedMethod.includes('local_pickup') || selectedMethod.includes(
            'store_pickup'))) || deliveryMethod === 'pickup';
          var pickupLocation = $('input[name="pickup_location"]:checked').val();

          $('.pickup-validation-error').remove();

          if (isLocalPickup && !pickupLocation) {
            // Auto-select first location if available
            var firstLocation = $('input[name="pickup_location"]:first');
            if (firstLocation.length) {
              firstLocation.prop('checked', true);
              return true;
            }

            $('#pickup-locations-section').append(
              '<div class="pickup-validation-error woocommerce-error" style="margin-top: 10px;">Please select a pickup location.</div>'
            );
            return false;
          }
          return true;
        }

        // Enhanced delivery method change handlers
        $(document).on('change', 'input[name="delivery_method"]', function() {
          if (!isUpdating) {
            var selectedMethod = $(this).val();
            handleDeliveryMethodChange(selectedMethod);
          }
        });

        // Event handlers
        $(document.body).on('change', 'input[name^="shipping_method"]', function() {
          if (!isUpdating) {
            toggleShippingPickupDisplay();
          }
        });

        $(document.body).on('change', 'input[name="pickup_location"]', function() {
          validatePickupSelection();
        }); // Simplified form submission handler - single point of control
        $(document.body).on('checkout_place_order', function(e) {


          var deliveryMethod = $('input[name="delivery_method"]:checked').val();
          var selectedMethod = $('input[name^="shipping_method"]:checked').val();
          var isPickup = deliveryMethod === 'pickup' || (selectedMethod && (selectedMethod.includes('local_pickup') ||
            selectedMethod.includes('store_pickup')));

          if (isPickup) {


            // Remove required attribute from all hidden billing fields
            $('.woocommerce-billing-fields .form-row:hidden input[required]').each(function() {

              $(this).prop('required', false);
            });

            // Specifically handle highway gate field variations
            $('input[name*="highway_gate"], input[id*="highway_gate"]').each(function() {
              var $field = $(this);
              if ($field.closest('.form-row').is(':hidden') || !$field.is(':visible')) {

                $field.prop('required', false);
              }
            });

            var pickupLocation = $('input[name="pickup_location"]:checked').val();

            if (!pickupLocation) {
              // Auto-select first available location silently
              var firstLocation = $('input[name="pickup_location"]:first');
              if (firstLocation.length) {

                firstLocation.prop('checked', true);
              }
            }
          }

          // Always allow submission - let server-side handle validation

          return true;
        });

        $(document.body).on('updated_checkout', function() {
          isUpdating = true;
          hasEnhancedUI = $('#shipping-pickup-choice-section').length > 0; // Recheck after update

          // Re-initialize after checkout update
          initializeCheckoutFlow();

          // Ensure pickup locations are shown if pickup method is selected
          setTimeout(function() {
            var selectedMethod = $('input[name^="shipping_method"]:checked').val();
            var deliveryMethod = $('input[name="delivery_method"]:checked').val();

            if ((selectedMethod && (selectedMethod.includes('local_pickup') || selectedMethod.includes(
                'store_pickup'))) ||
              deliveryMethod === 'pickup') {
              $('#pickup-locations-section').show();
              // Auto-select first location if none selected
              if (!$('input[name="pickup_location"]:checked').length) {
                $('input[name="pickup_location"]:first').prop('checked', true);
              }
            }

            isUpdating = false;
          }, 100);
        });

        initializeCheckoutFlow();
      });
    </script>

    <style>
      #pickup-locations-section {
        background: #f8f9fa;
        border: 1px solid #e9ecef;
        border-radius: 8px;
        padding: 20px;
        margin: 20px 0;
        display: none;
      }

      #pickup-locations-section h3 {
        margin-top: 0;
        color: #495057;
        font-size: 1.2em;
      }

      @keyframes fadeIn {
        from {
          opacity: 0;
          transform: translateY(10px);
        }

        to {
          opacity: 1;
          transform: translateY(0);
        }
      }

      .woocommerce-shipping-pickup-choice {
        background: #f8f9fa;
        border: 2px solid #e9ecef;
        border-radius: 12px;
        padding: 25px;
        margin: 20px 0;
      }

      .woocommerce-shipping-pickup-choice h3 {
        margin-top: 0;
        margin-bottom: 20px;
        color: #2c3e50;
        font-size: 1.3em;
        text-align: center;
      }

      .shipping-pickup-options {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 15px;
      }

      @media (max-width: 768px) {
        .shipping-pickup-options {
          grid-template-columns: 1fr;
        }
      }

      .shipping-pickup-choice {
        display: block;
        cursor: pointer;
        margin: 0;
      }

      .shipping-pickup-choice input[type="radio"] {
        display: none;
      }

      .option-content {
        display: flex;
        align-items: center;
        padding: 20px;
        border: 2px solid #dee2e6;
        border-radius: 8px;
        background: white;
        transition: all 0.3s ease;
      }

      .shipping-pickup-choice:hover .option-content {
        border-color: var(--wd-primary-color);
        box-shadow: 0 2px 8px rgba(0, 124, 186, 0.1);
      }

      .shipping-pickup-choice input[type="radio"]:checked+.option-content {
        border-color: var(--wd-primary-color);
        background: rgba(60, 159, 81, 0.075);
        box-shadow: 0 2px 12px rgba(0, 124, 186, 0.15);
      }

      .option-icon {
        font-size: 2em;
        margin-right: 15px;
      }

      .option-text strong {
        font-size: 1.1em;
        color: #2c3e50;
        display: block;
        margin-bottom: 5px;
      }

      .option-text p {
        margin: 0;
        color: #6c757d;
        font-size: 0.9em;
      }

      /* Hide original shipping method selection when enhanced UI is active */
      body.enhanced-shipping-pickup .woocommerce-shipping-methods {
        display: none !important;
      }

      .checkout-pickup-mode .woocommerce-shipping-fields {
        opacity: 0.5;
        pointer-events: none;
      }

      /* Hide specific billing address fields when in pickup mode */
      body.checkout-pickup-mode #billing_first_name_field,
      body.checkout-pickup-mode #billing_last_name_field,
      body.checkout-pickup-mode #billing_company_field,
      body.checkout-pickup-mode #billing_address_1_field,
      body.checkout-pickup-mode #billing_address_2_field,
      body.checkout-pickup-mode #billing_city_field,
      body.checkout-pickup-mode #billing_postcode_field,
      body.checkout-pickup-mode #billing_country_field,
      body.checkout-pickup-mode #billing_state_field,
      body.checkout-pickup-mode #highway_gate_field {
        display: none !important;
      }

      /* Ensure email and phone fields remain visible in pickup mode */
      body.checkout-pickup-mode #billing_email_field,
      body.checkout-pickup-mode #billing_phone_field {
        display: block !important;
      }

      /* Style for billing section title transition */
      .woocommerce-billing-fields h3 {
        transition: all 0.3s ease;
      }

      .pickup-validation-error {
        color: #e2401c !important;
        background-color: #ffe6e6 !important;
        border: 1px solid #e2401c !important;
        padding: 10px !important;
        border-radius: 4px !important;
        margin: 10px 0 !important;
      }

      .woocommerce-shipping-pickup-choice .shipping-pickup-options .shipping-option.selected,
      .woocommerce-shipping-pickup-choice .shipping-pickup-options .pickup-option.selected {
        transform: scale(1.02);
      }

      /* Red highlight animation for pickup location section */
      .pickup-location-error-highlight {
        border-color: #dc3545 !important;
      }

      /* Enhanced styling for pickup location section error state */
      .pickup-location-error-highlight h3 {
        color: #dc3545 !important;
        font-weight: bold !important;
      }
    </style>
  <?php
  }



  /**
   * Save pickup location to order
   */
  public function save_pickup_location($order_id)
  {
    // Check if pickup_location was submitted
    if (!empty($_POST['pickup_location'])) {
      $pickup_location_id = sanitize_text_field($_POST['pickup_location']);

      $pickup_locations = $this->get_store_locations();

      $selected_location = null;
      foreach ($pickup_locations as $location) {
        if ($location['id'] === $pickup_location_id) {
          $selected_location = $location;
          break;
        }
      }

      if ($selected_location) {
        // Save pickup location data to order meta
        update_post_meta($order_id, '_pickup_location_id', $pickup_location_id);
        update_post_meta($order_id, '_pickup_location_data', $selected_location);
        update_post_meta($order_id, '_is_pickup_order', 'yes');

        $order = wc_get_order($order_id);
        $order->add_order_note(
          sprintf(
            __('Customer selected pickup at: %s - %s', 'wc-store-pickup'),
            $selected_location['name'],
            $selected_location['address']
          )
        );
      }
    } else {
      // Check if this is actually a pickup order based on shipping method
      $chosen_methods = WC()->session->get('chosen_shipping_methods');
      $is_pickup = false;

      if (is_array($chosen_methods)) {
        foreach ($chosen_methods as $method) {
          if (strpos($method, 'local_pickup') !== false || strpos($method, 'store_pickup') !== false) {
            $is_pickup = true;
            break;
          }
        }
      }
    }
  }

  /**
   * Display pickup location in admin order page
   */
  public function display_pickup_location_admin($order)
  {
    if (get_post_meta($order->get_id(), '_is_pickup_order', true) === 'yes') {
      $pickup_data = get_post_meta($order->get_id(), '_pickup_location_data', true);

      if ($pickup_data) {
        echo '<div class="pickup-location-info" style="background: rgba(60,159,81,0.075); border: 1px solid rgb(60,159,81); border-radius: 5px; padding: 15px; margin-top: 10px;">';
        echo '<h3 style="margin-top: 0;">🏪 ' . __('Pickup Location', 'wc-store-pickup') . '</h3>';
        echo '<p><strong>' . __('Store:', 'wc-store-pickup') . '</strong> ' . esc_html($pickup_data['name']) . '</p>';
        echo '<p><strong>' . __('Address:', 'wc-store-pickup') . '</strong> ' . esc_html($pickup_data['address']) . '</p>';
        if (!empty($pickup_data['phone'])) {
          echo '<p><strong>' . __('Phone:', 'wc-store-pickup') . '</strong> ' . esc_html($pickup_data['phone']) . '</p>';
        }
        if (!empty($pickup_data['hours'])) {
          echo '<p><strong>' . __('Hours:', 'wc-store-pickup') . '</strong> ' . esc_html($pickup_data['hours']) . '</p>';
        }
        echo '</div>';
      }
    }
  }

  /**
   * Add pickup info to order emails
   */
  public function add_pickup_info_to_email($order, $sent_to_admin, $plain_text, $email)
  {
    if (get_post_meta($order->get_id(), '_is_pickup_order', true) === 'yes') {
      $pickup_data = get_post_meta($order->get_id(), '_pickup_location_data', true);

      if ($pickup_data && !$sent_to_admin) {
        if ($plain_text) {
          echo "\n" . strtoupper(__('Pickup Information', 'wc-store-pickup')) . "\n";
          echo str_repeat('-', 20) . "\n";
          echo __('Pickup Location:', 'wc-store-pickup') . ' ' . $pickup_data['name'] . "\n";
          echo __('Address:', 'wc-store-pickup') . ' ' . $pickup_data['address'] . "\n";
          if (!empty($pickup_data['phone'])) {
            echo __('Phone:', 'wc-store-pickup') . ' ' . $pickup_data['phone'] . "\n";
          }
          if (!empty($pickup_data['hours'])) {
            echo __('Hours:', 'wc-store-pickup') . ' ' . $pickup_data['hours'] . "\n";
          }
          echo "\n" . __('We will email you when your order is ready for pickup!', 'wc-store-pickup') . "\n\n";
        } else {
          echo '<div style="background: #f8f9fa; border: 1px solid #e9ecef; border-radius: 8px; padding: 20px; margin: 20px 0;">';
          echo '<h2 style="color: #495057; margin-top: 0;">🏪 ' . __('Pickup Information', 'wc-store-pickup') . '</h2>';
          echo '<p><strong>' . __('Pickup Location:', 'wc-store-pickup') . '</strong> ' . esc_html($pickup_data['name']) . '</p>';
          echo '<p><strong>' . __('Address:', 'wc-store-pickup') . '</strong> ' . esc_html($pickup_data['address']) . '</p>';
          if (!empty($pickup_data['phone'])) {
            echo '<p><strong>' . __('Phone:', 'wc-store-pickup') . '</strong> ' . esc_html($pickup_data['phone']) . '</p>';
          }
          if (!empty($pickup_data['hours'])) {
            echo '<p><strong>' . __('Hours:', 'wc-store-pickup') . '</strong> ' . esc_html($pickup_data['hours']) . '</p>';
          }
          echo '<p style="color: #6c757d; font-style: italic;"><em>' . __('We will email you when your order is ready for pickup!', 'wc-store-pickup') . '</em></p>';
          echo '</div>';
        }
      }
    }
  }

  /**
   * Add enhanced shipping/pickup choice section before customer details
   */
  public function add_shipping_pickup_choice()
  {
    $settings = get_option('wc_store_pickup_settings', array());

    if (($settings['enabled'] ?? 'yes') !== 'yes') {
      return;
    }

    $pickup_locations = $this->get_store_locations();
    if (empty($pickup_locations)) {
      return;
    }

    // Always show both options when plugin is enabled and pickup locations exist
    // This ensures users always have the choice between shipping and pickup
    $has_shipping = true;  // Always allow shipping option
    $has_pickup = true;    // Always allow pickup if locations are available

  ?>
    <div id="shipping-pickup-choice-section" class="woocommerce-shipping-pickup-choice">
      <h3><?php _e('🚚 How would you like to receive your order?', 'wc-store-pickup'); ?></h3>
      <div class="shipping-pickup-options">
        <?php if ($has_shipping): ?>
          <div class="shipping-option">
            <label class="shipping-pickup-choice">
              <input type="radio" name="delivery_method" value="shipping" checked>
              <div class="option-content">
                <div class="option-icon">🚚</div>
                <div class="option-text">
                  <strong><?php _e('Ship to me', 'wc-store-pickup'); ?></strong>
                  <p><?php _e('Delivery to your address', 'wc-store-pickup'); ?></p>
                </div>
              </div>
            </label>
          </div>
        <?php endif; ?>

        <?php if ($has_pickup): ?>
          <div class="pickup-option">
            <label class="shipping-pickup-choice">
              <input type="radio" name="delivery_method" value="pickup">
              <div class="option-content">
                <div class="option-icon">🏪</div>
                <div class="option-text">
                  <strong><?php _e('Store Pickup', 'wc-store-pickup'); ?></strong>
                  <p><?php _e('Pick up from one of our store', 'wc-store-pickup'); ?></p>
                </div>
              </div>
            </label>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <style>
      .woocommerce-shipping-pickup-choice {
        background: #f8f9fa;
        border: 2px solid #e9ecef;
        border-radius: 12px;
        padding: 25px;
        margin: 20px 0;
      }

      .woocommerce-shipping-pickup-choice h3 {
        margin-top: 0;
        margin-bottom: 20px;
        color: #2c3e50;
        font-size: 1.3em;
        text-align: center;
      }

      .shipping-pickup-options {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 15px;
      }

      @media (max-width: 768px) {
        .shipping-pickup-options {
          grid-template-columns: 1fr;
        }
      }

      .shipping-pickup-choice {
        display: block;
        cursor: pointer;
        margin: 0;
      }

      .shipping-pickup-choice input[type="radio"] {
        display: none;
      }

      .option-content {
        display: flex;
        align-items: center;
        padding: 20px;
        border: 2px solid #dee2e6;
        border-radius: 8px;
        background: white;
        transition: all 0.3s ease;
      }

      .shipping-pickup-choice:hover .option-content {
        border-color: var(--wd-primary-color);
        box-shadow: 0 2px 8px rgba(0, 124, 186, 0.1);
      }

      .shipping-pickup-choice input[type="radio"]:checked+.option-content {
        border-color: var(--wd-primary-color);
        background: rgba(60, 159, 81, 0.075);
        box-shadow: 0 2px 12px rgba(0, 124, 186, 0.15);
      }

      .option-icon {
        font-size: 2em;
        margin-right: 15px;
      }

      .option-text strong {
        font-size: 1.1em;
        color: #2c3e50;
        display: block;
        margin-bottom: 5px;
      }

      .option-text p {
        margin: 0;
        color: #6c757d;
        font-size: 0.9em;
      }

      /* Hide original shipping method selection when enhanced UI is active */
      body.enhanced-shipping-pickup .woocommerce-shipping-methods {
        display: none !important;
      }

      /* Hide shipping address when in pickup mode */
      body.checkout-pickup-mode .woocommerce-shipping-fields {
        display: none !important;
      }

      /* Also hide shipping address section and shipping to different address checkbox */
      body.checkout-pickup-mode #ship-to-different-address-checkbox,
      body.checkout-pickup-mode .woocommerce-shipping-fields,
      body.checkout-pickup-mode .shipping_address {
        display: none !important;
      }

      /* Hide "Ship to a different address?" section completely */
      body.checkout-pickup-mode .woocommerce-additional-fields__field-wrapper .form-row:has(#ship-to-different-address-checkbox) {
        display: none !important;
      }

      /* Additional selectors to ensure all shipping-related fields are hidden */
      body.checkout-pickup-mode .woocommerce-shipping-totals,
      body.checkout-pickup-mode .woocommerce-checkout-shipping,
      body.checkout-pickup-mode h3:contains("Ship to a different address"),
      body.checkout-pickup-mode label[for="ship-to-different-address-checkbox"] {
        display: none !important;
      }

      /* Hide billing address fields when in pickup mode (except email and phone) */
      body.checkout-pickup-mode #billing_first_name_field,
      body.checkout-pickup-mode #billing_last_name_field,
      body.checkout-pickup-mode #billing_company_field,
      body.checkout-pickup-mode #billing_address_1_field,
      body.checkout-pickup-mode #billing_address_2_field,
      body.checkout-pickup-mode #billing_city_field,
      body.checkout-pickup-mode #billing_state_field,
      body.checkout-pickup-mode #billing_postcode_field,
      body.checkout-pickup-mode #billing_country_field,
      body.checkout-pickup-mode #highway_gate_field {
        display: none !important;
      }

      /* Ensure email and phone fields remain visible and properly styled */
      body.checkout-pickup-mode #billing_email_field,
      body.checkout-pickup-mode #billing_phone_field {
        display: block !important;
      }
    </style>

    <script type="text/javascript">
      jQuery(document).ready(function($) {
        var isUpdating = false;

        function handleDeliveryMethodChange() {
          var selectedMethod = $('input[name="delivery_method"]:checked').val();

          if (selectedMethod === 'pickup') {
            // Show pickup locations and hide shipping address completely
            $('#pickup-locations-section').slideDown(400);
            $('.woocommerce-shipping-fields').hide();
            $('#ship-to-different-address-checkbox').closest('.form-row').hide();
            $('input[name="pickup_location"]').prop('required', true);
            $('body').addClass('checkout-pickup-mode');

            // Remove required attribute from shipping fields
            $('.woocommerce-shipping-fields input, .woocommerce-shipping-fields select').each(function() {
              var $this = $(this);
              if ($this.prop('required')) {
                $this.attr('data-original-required', 'true');
              }
              $this.prop('required', false);
            });

            // Hide billing address fields (except email and phone)
            $('.woocommerce-billing-fields .form-row').each(function() {
              var $field = $(this);
              var fieldId = $field.attr('id');

              // Keep email and phone fields visible as they're needed for order processing
              if (fieldId && !fieldId.includes('_email') && !fieldId.includes('_phone')) {
                $field.hide();
                // Store original required state and remove required attribute
                var $input = $field.find('input, select');
                $input.each(function() {
                  var $this = $(this);
                  if ($this.prop('required')) {
                    $this.attr('data-original-required', 'true');
                  }
                  $this.prop('required', false);
                });
              }
            });

            // Uncheck "ship to different address" checkbox
            $('#ship-to-different-address-checkbox').prop('checked', false);

            // Select store pickup shipping method
            selectStorePickupShippingMethod();
          } else {
            // Hide pickup locations and show shipping address
            $('#pickup-locations-section').slideUp(400);
            $('.woocommerce-shipping-fields').show();
            $('#ship-to-different-address-checkbox').closest('.form-row').show();
            $('input[name="pickup_location"]').prop('required', false);
            $('input[name="pickup_location"]').prop('checked', false);
            $('body').removeClass('checkout-pickup-mode');

            // Show all billing address fields
            $('.woocommerce-billing-fields .form-row').show();

            // Restore required attributes for shipping fields if "ship to different address" is checked
            if ($('#ship-to-different-address-checkbox').is(':checked')) {
              $('.woocommerce-shipping-fields input[data-original-required], .woocommerce-shipping-fields select[data-original-required]')
                .prop('required', true);
            }

            // Restore required attributes for billing fields
            $('.woocommerce-billing-fields .form-row').each(function() {
              var $field = $(this);
              var $input = $field.find('input, select');
              $input.each(function() {
                var $this = $(this);
                if ($this.attr('data-original-required') === 'true') {
                  $this.prop('required', true);
                  $this.removeAttr('data-original-required');
                }
              });
            });

            // Select regular shipping method
            selectRegularShippingMethod();
          }

          // Trigger checkout update
          if (!isUpdating) {
            $('body').trigger('update_checkout');
          }
        }

        function selectStorePickupShippingMethod() {
          var pickupMethod = $(
            'input[name^="shipping_method"][value*="store_pickup"], input[name^="shipping_method"][value*="local_pickup"]'
          ).first();
          if (pickupMethod.length) {
            pickupMethod.prop('checked', true);
          }
        }

        function selectRegularShippingMethod() {
          var regularMethod = $('input[name^="shipping_method"]').filter(function() {
            var value = $(this).val();
            return value && !value.includes('store_pickup') && !value.includes('local_pickup');
          }).first();

          if (regularMethod.length) {
            regularMethod.prop('checked', true);
          }
        }

        // Event handlers
        $(document).on('change', 'input[name="delivery_method"]', handleDeliveryMethodChange);

        // Handle the "Ship to different address" checkbox to ensure it doesn't interfere
        $(document).on('change', '#ship-to-different-address-checkbox', function() {
          var selectedMethod = $('input[name="delivery_method"]:checked').val();
          if (selectedMethod === 'pickup') {
            // If pickup is selected, always keep this unchecked and hidden
            $(this).prop('checked', false);
            $('.woocommerce-shipping-fields').hide();
          }
        });

        $(document.body).on('updated_checkout', function() {
          isUpdating = true;
          setTimeout(function() {
            isUpdating = false;
            // Re-apply the correct state after checkout update
            // handleDeliveryMethodChange();
          }, 100);
        });

        // Initialize on page load
        handleDeliveryMethodChange();
      });
    </script>
  <?php
  }

  /**
   * Add pickup locations field after customer details
   */
  public function add_pickup_locations_field()
  {
    $settings = get_option('wc_store_pickup_settings', array());

    if (($settings['enabled'] ?? 'yes') !== 'yes') {
      return;
    }

    $store_locations = $this->get_store_locations();
    if (empty($store_locations)) {
      return;
    }

  ?>
    <!-- Store Locations Section (Hidden by default) -->
    <div id="pickup-locations-section" class="pickup-locations-wrapper" style="display: none;">
      <h3>🏪 <?php _e('Choose Store Location', 'wc-store-pickup'); ?></h3>

      <div class="pickup-location-cards">
        <?php foreach ($store_locations as $index => $location): ?>
          <div class="pickup-location-card">
            <label class="pickup-location-choice">
              <input type="radio" name="pickup_location" value="<?php echo esc_attr($location['id']); ?>"
                <?php echo $index === 0 ? 'checked="checked"' : ''; ?> required>
              <div class="location-card-content">
                <div class="location-icon">🏪</div>
                <div class="location-info">
                  <h4 class="location-name"><?php echo esc_html($location['name']); ?></h4>
                  <p class="location-address">
                    <span class="address-icon">📍</span>
                    <?php echo esc_html($location['address']); ?>
                  </p>
                  <?php if (!empty($location['phone'])): ?>
                    <p class="location-phone">
                      <span class="phone-icon">📞</span>
                      <?php echo esc_html($location['phone']); ?>
                    </p>
                  <?php endif; ?>
                  <?php if (!empty($location['hours'])): ?>
                    <p class="location-hours">
                      <span class="hours-icon">🕒</span>
                      <?php echo esc_html($location['hours']); ?>
                    </p>
                  <?php endif; ?>
                </div>
                <div class="location-check-mark">✓</div>
              </div>
            </label>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <style>
      /* Pickup Locations Section Styles */
      .pickup-locations-wrapper {
        background: #f8f9fa;
        border: 2px solid #e9ecef;
        border-radius: 12px;
        padding: 25px;
        margin: 20px 0;
      }

      .pickup-locations-wrapper h3 {
        margin-top: 0;
        margin-bottom: 20px;
        color: #2c3e50;
        font-size: 1.2em;
      }

      .pickup-location-cards {
        display: grid;
        grid-template-columns: 1fr;
        gap: 15px;
      }

      .pickup-location-card {
        margin: 0;
      }

      .pickup-location-choice {
        display: block;
        cursor: pointer;
        margin: 0;
      }

      .pickup-location-choice input[type="radio"] {
        display: none;
      }

      .location-card-content {
        display: flex;
        align-items: flex-start;
        padding: 20px;
        border: 2px solid #dee2e6;
        border-radius: 8px;
        background: white;
        transition: all 0.3s ease;
      }

      .pickup-location-choice:hover .location-card-content {
        border-color: var(--wd-primary-color);
        box-shadow: 0 2px 8px rgba(0, 124, 186, 0.1);
      }

      .pickup-location-choice input[type="radio"]:checked+.location-card-content {
        border-color: var(--wd-primary-color);
        background: rgba(60, 159, 81, 0.075);
        box-shadow: 0 2px 12px rgba(0, 124, 186, 0.15);
      }

      .location-icon {
        font-size: 2em;
        margin-right: 15px;
        flex-shrink: 0;
      }

      .location-info {
        flex: 1;
      }

      .location-check-mark {
        font-size: 1.5em;
        color: var(--wd-primary-color);
        font-weight: bold;
        margin-left: 15px;
        opacity: 0;
        transform: scale(0.5);
        transition: all 0.3s ease;
        flex-shrink: 0;
      }

      .pickup-location-choice input[type="radio"]:checked+.location-card-content .location-check-mark {
        opacity: 1;
        transform: scale(1);
      }

      .location-name {
        margin: 0 0 8px 0;
        color: #2c3e50;
        font-size: 1.1em;
        font-weight: 600;
      }

      .location-address,
      .location-phone,
      .location-hours {
        margin: 5px 0;
        color: #495057;
        font-size: 0.9em;
        display: flex;
        align-items: center;
      }

      .address-icon,
      .phone-icon,
      .hours-icon {
        margin-right: 8px;
        font-size: 0.9em;
      }

      @media (max-width: 768px) {
        .pickup-location-cards {
          gap: 10px;
        }

        .location-card-content {
          padding: 15px;
        }

        .location-icon {
          font-size: 1.5em;
          margin-right: 10px;
        }
      }

      .pickup-validation-error {
        color: #e2401c !important;
        background-color: #ffe6e6 !important;
        border: 1px solid #e2401c !important;
        padding: 10px !important;
        border-radius: 4px !important;
        margin: 10px 0 !important;
      }

      .pickup-info-notice {
        background: #e7f3ff;
        border: 1px solid #b8daff;
        border-radius: 8px;
        padding: 20px;
        margin-top: 20px;
      }

      /* Validation error styles */
      .pickup-validation-error {
        color: #e74c3c !important;
        background-color: #ffeaea !important;
        border: 1px solid #e74c3c !important;
        padding: 12px !important;
        border-radius: 6px !important;
        margin: 15px 0 !important;
        font-weight: 500;
      }

      /* Animation for smooth transitions */
      @keyframes slideDown {
        from {
          opacity: 0;
          max-height: 0;
          transform: translateY(-10px);
        }

        to {
          opacity: 1;
          max-height: 500px;
          transform: translateY(0);
        }
      }

      @keyframes slideUp {
        from {
          opacity: 1;
          max-height: 500px;
          transform: translateY(0);
        }

        to {
          opacity: 0;
          max-height: 0;
          transform: translateY(-10px);
        }
      }
    </style>

    <script type="text/javascript">
      jQuery(document).ready(function($) {
        function validatePickupSelection() {
          var selectedLocation = $('input[name="pickup_location"]:checked').val();
          $('.pickup-validation-error').remove();

          if (!selectedLocation) {
            $('#pickup-locations-section').append(
              '<div class="pickup-validation-error woocommerce-error" style="margin-top: 10px;"><?php _e('Please select a pickup location.', 'wc-store-pickup'); ?></div>'
            );
            return false;
          }
          return true;
        }

        // Event handlers for pickup location selection
        $(document).on('change', 'input[name="pickup_location"]', function() {
          validatePickupSelection();
        });
      });
    </script>
<?php
  }
}

// Register store pickup shipping method
add_action('woocommerce_shipping_init', 'wc_store_pickup_shipping_init');
add_filter('woocommerce_shipping_methods', 'wc_store_pickup_add_shipping_method');

function wc_store_pickup_shipping_init()
{
  if (!class_exists('WC_Store_Pickup_Shipping_Method')) {
    class WC_Store_Pickup_Shipping_Method extends WC_Shipping_Method
    {

      public $cost;

      public function __construct($instance_id = 0)
      {
        $this->id = 'store_pickup';
        $this->instance_id = absint($instance_id);
        $this->method_title = __('Store Pickup', 'wc-store-pickup');
        $this->method_description = __('Allow customers to pickup orders from your store locations.', 'wc-store-pickup');
        $this->supports = array(
          'shipping-zones',
          'instance-settings',
        );

        $this->init();
      }

      public function init()
      {
        $this->init_form_fields();
        $this->init_settings();

        $this->title = $this->get_option('title', __('Store Pickup', 'wc-store-pickup'));
        $this->cost = $this->get_option('cost', '0');
        $this->enabled = $this->get_option('enabled', 'yes');

        add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
      }

      public function init_form_fields()
      {
        $this->instance_form_fields = array(
          'enabled' => array(
            'title' => __('Enable/Disable', 'wc-store-pickup'),
            'type' => 'checkbox',
            'label' => __('Enable store pickup', 'wc-store-pickup'),
            'default' => 'yes'
          ),
          'title' => array(
            'title' => __('Method Title', 'wc-store-pickup'),
            'type' => 'text',
            'description' => __('This controls the title which the user sees during checkout.', 'wc-store-pickup'),
            'default' => __('Store Pickup', 'wc-store-pickup'),
            'desc_tip' => true
          ),
          'cost' => array(
            'title' => __('Cost', 'wc-store-pickup'),
            'type' => 'number',
            'custom_attributes' => array(
              'step' => '0.01',
              'min' => '0'
            ),
            'description' => __('Optional cost for pickup. Leave blank or set to 0 for free pickup.', 'wc-store-pickup'),
            'default' => '0',
            'desc_tip' => true
          )
        );
      }

      public function calculate_shipping($package = array())
      {
        if ($this->enabled !== 'yes') {
          return;
        }

        $cost = floatval($this->cost);

        $this->add_rate(array(
          'id' => $this->get_rate_id(),
          'label' => $this->title,
          'cost' => $cost,
          'package' => $package,
        ));
      }
    }
  }
}

function wc_store_pickup_add_shipping_method($methods)
{
  $methods['store_pickup'] = 'WC_Store_Pickup_Shipping_Method';
  return $methods;
}

/**
 * Add plugin action links
 */
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'wc_store_pickup_action_links');

function wc_store_pickup_action_links($links)
{
  $settings_link = '<a href="' . admin_url('admin.php?page=wc-store-pickup') . '">' . __('Settings', 'wc-store-pickup') . '</a>';
  array_unshift($links, $settings_link);

  $docs_link = '<a href="#" target="_blank">' . __('Documentation', 'wc-store-pickup') . '</a>';
  array_push($links, $docs_link);

  return $links;
}

// Initialize the plugin
// Removed direct initialization - now handled by dependency check