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
}