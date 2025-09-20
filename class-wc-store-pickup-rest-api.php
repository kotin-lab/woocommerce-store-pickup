<?php

/**
 * WooCommerce Store Pickup REST API Class
 *
 * Handles REST API endpoints for store pickup locations
 *
 * @package WC_Store_Pickup
 * @since 1.0.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
  exit;
}

/**
 * REST API Class for Store Pickup
 */
class WC_Store_Pickup_REST_API
{

  /**
   * API namespace
   */
  const NAMESPACE = 'wc-store-pickup/v1';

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
    add_action('rest_api_init', array($this, 'register_routes'));
    add_action('init', array($this, 'init'));
  }

  /**
   * Register REST API routes
   */
  public function register_routes()
  {
    // GET route for all store locations
    register_rest_route(
      self::NAMESPACE,
      '/locations',
      array(
        'methods' => WP_REST_Server::READABLE,
        'callback' => array($this, 'get_locations'),
        'permission_callback' => '__return_true', // Public access
        'args' => array(
          'enabled_only' => array(
            'description' => 'Return only enabled locations',
            'type' => 'boolean',
            'default' => true,
            'sanitize_callback' => 'rest_sanitize_boolean',
          ),
          'include_meta' => array(
            'description' => 'Include additional metadata',
            'type' => 'boolean',
            'default' => false,
            'sanitize_callback' => 'rest_sanitize_boolean',
          ),
        ),
      )
    );

    // GET route for a specific store location
    register_rest_route(
      self::NAMESPACE,
      '/locations/(?P<id>[a-zA-Z0-9_-]+)',
      array(
        'methods' => WP_REST_Server::READABLE,
        'callback' => array($this, 'get_location'),
        'permission_callback' => '__return_true', // Public access
        'args' => array(
          'id' => array(
            'description' => 'Unique identifier for the location',
            'type' => 'string',
            'required' => true,
            'sanitize_callback' => 'sanitize_text_field',
          ),
        ),
      )
    );
  }

  public function init()
  {
    add_filter('woocommerce_rest_pre_insert_shop_order_object', array($this, 'validate_custom_fields'), 10, 3);
    add_action('woocommerce_rest_insert_shop_order_object', array($this, 'save_order_custom_fields'), 10, 3);
    add_filter('woocommerce_rest_prepare_shop_order_object', array($this, 'get_order_store_pickup_location'), 10, 3);
  }

  /**
   * Get all store locations
   */
  public function get_locations($request)
  {
    $enabled_only = $request->get_param('enabled_only');
    $include_meta = $request->get_param('include_meta');

    $locations = get_option('wc_store_store_locations', array());

    // Filter enabled locations if requested
    if ($enabled_only) {
      $locations = array_filter($locations, function ($location) {
        return isset($location['enabled']) && $location['enabled'] === true;
      });
    }

    // Prepare response data
    $response_data = array();
    foreach ($locations as $location) {
      $formatted_location = $this->format_location_for_response($location, $include_meta);
      if ($formatted_location) {
        $response_data[] = $formatted_location;
      }
    }

    return new WP_REST_Response(
      array(
        'success' => true,
        'data' => $response_data,
      ),
      200
    );
  }

  /**
   * Get a specific store location
   */
  public function get_location($request)
  {
    $location_id = $request->get_param('id');
    $locations = get_option('wc_store_store_locations', array());

    foreach ($locations as $location) {
      if (isset($location['id']) && $location['id'] === $location_id) {
        $formatted_location = $this->format_location_for_response($location, true);
        if ($formatted_location) {
          return new WP_REST_Response(
            array(
              'success' => true,
              'data' => $formatted_location,
              'timestamp' => current_time('timestamp'),
            ),
            200
          );
        }
      }
    }

    return new WP_Error(
      'location_not_found',
      'Location not found',
      array('status' => 404)
    );
  }

  /**
   * Format location data for API response
   */
  private function format_location_for_response($location, $include_meta = false)
  {
    if (!is_array($location) || empty($location['id'])) {
      return null;
    }

    $formatted = array(
      'id' => $location['id'],
      'name' => $location['name'] ?? '',
      'address' => $location['address'] ?? '',
      'phone' => $location['phone'] ?? '',
      'hours' => $location['hours'] ?? '',
      'enabled' => $location['enabled'] ?? true,
    );

    if ($include_meta) {
      $formatted['meta'] = array(
        'created_at' => $location['created_at'] ?? '',
        'updated_at' => $location['updated_at'] ?? '',
      );
    }

    return $formatted;
  }

  /**
   * Get API documentation/schema
   */
  public function get_api_schema()
  {
    return array(
      'namespace' => self::NAMESPACE,
      'endpoints' => array(
        'GET /locations' => array(
          'description' => 'Get all store locations',
          'parameters' => array(
            'enabled_only' => 'boolean (default: true)',
            'include_meta' => 'boolean (default: false)',
          ),
        ),
        'GET /locations/{id}' => array(
          'description' => 'Get a specific store location',
          'parameters' => array(
            'id' => 'string (required)',
          ),
        ),
      ),
    );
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
   * Validate custom fields when creating/updating orders via REST API
   */
  public function validate_custom_fields($order, $request, $creating)
  {
    $delivery_method = $request->get_param('delivery_method');
    $pickup_location = $request->get_param('pickup_location');

    // Always store delivery method if provided
    if (!empty($delivery_method)) {
      $order->update_meta_data('_delivery_method', sanitize_text_field($delivery_method));
    }

    if ($delivery_method !== 'pickup') {
      return $order;
    }

    if (empty($pickup_location)) {
      throw new WC_REST_Exception(
        'required_pickup_location',
        __('Pickup location is required', 'wc-store-pickup'),
        400
      );
    }

    $store_locations = $this->get_store_locations();

    // Validate that the selected pickup location is a valid and enabled store location
    $valid_location = false;
    $selected_location_data = null;
    foreach ($store_locations as $location) {
      if ($location['id'] === $pickup_location) {
        $valid_location = true;
        $selected_location_data = $location;
        break;
      }
    }

    if (!$valid_location) {
      throw new WC_REST_Exception(
        'invalid_pickup_location',
        __('Selected pickup location is not available or invalid', 'wc-store-pickup'),
        400
      );
    }

    // Store pickup location data to order
    $order->update_meta_data('_pickup_location_id', sanitize_text_field($pickup_location));
    $order->update_meta_data('_pickup_location_data', $selected_location_data);
    $order->update_meta_data('_is_pickup_order', 'yes');

    return $order;
  }

  /**
   * Save order custom fields after order is created via REST API
   */
  public function save_order_custom_fields($order, $request, $creating)
  {
    $delivery_method = $request->get_param('delivery_method');
    $pickup_location = $request->get_param('pickup_location');

    // Add order note for pickup orders
    if ($delivery_method === 'pickup' && !empty($pickup_location)) {
      $pickup_location_data = $order->get_meta('_pickup_location_data');
      if ($pickup_location_data && isset($pickup_location_data['name'])) {
        $order->add_order_note(
          sprintf(
            __('Order created via REST API - Customer selected pickup at: %s - %s', 'wc-store-pickup'),
            $pickup_location_data['name'],
            $pickup_location_data['address'] ?? ''
          )
        );
      }
    }
  }

  /**
   * Add pickup location info to order data REST API response
   * "pickup_location": array|null
   */
  public function get_order_store_pickup_location($response, $order, $request)
  {
    if ($order->get_meta('_is_pickup_order') === 'yes') {
      $pickup_data = $order->get_meta('_pickup_location_data');
      error_log(print_r($pickup_data, true));

      $response->data['pickup_location'] = array(
        'id' => $pickup_data['id'],
        'name' => $pickup_data['name'] ?? '',
        'address' => $pickup_data['address'] ?? '',
        'phone' => $pickup_data['phone'] ?? '',
        'hours' => $pickup_data['hours'] ?? '',
        'enabled' => $pickup_data['enabled'] ?? true,
      );
    } else {
      $response->data['pickup_location'] = null;
    }

    return $response;
  }
}
