# WooCommerce Store Pickup Plugin

A comprehensive WooCommerce plugin that allows customers to choose between shipping and store pickup options during checkout, with a fully customizable admin interface for managing pickup locations.

## Features

### For Customers

- **Flexible Checkout Options**: Choose between standard shipping or store pickup
- **Dynamic Form**: Shipping address fields automatically hide when pickup is selected
- **Store Location Selection**: Choose from available pickup locations with detailed information
- **Location Details**: View store address, phone, and business hours
- **Order Confirmation**: Receive pickup details in order confirmation emails
- **Pickup Instructions**: Clear guidance on the pickup process

### For Store Owners

- **Admin Interface**: Easy-to-use interface in WooCommerce settings
- **Multiple Locations**: Add unlimited pickup locations
- **Location Management**: Enable/disable locations individually
- **Detailed Information**: Store name, address, phone, and business hours
- **Order Management**: View pickup details in admin order pages
- **Email Integration**: Pickup information included in order emails
- **Flexible Pricing**: Set pickup cost (including free pickup)

## Installation

1. **Upload Plugin Files**:

   - Upload the `woocommerce-store-pickup` folder to `/wp-content/plugins/`
   - Or install via WordPress admin (Plugins → Add New → Upload)

2. **Activate Plugin**:

   - Go to Plugins → Installed Plugins
   - Find "WooCommerce Store Pickup" and click "Activate"

3. **Configure Settings**:
   - Go to WooCommerce → Pickup Locations
   - Configure your pickup locations and settings

## Configuration

### General Settings

- **Enable Store Pickup**: Toggle the pickup option on/off
- **Pickup Method Title**: Customize the title shown to customers
- **Pickup Cost**: Set the cost for pickup (0 for free)

### Pickup Locations

- **Store Name**: The name of your pickup location
- **Address**: Full address of the pickup location
- **Phone**: Contact number for the location
- **Business Hours**: Operating hours for pickup
- **Enable/Disable**: Toggle individual locations

## How It Works

### Checkout Flow

1. Customer visits checkout page
2. Shipping method section displays standard shipping and store pickup options
3. When customer selects "Store Pickup":
   - Shipping address fields are hidden
   - Pickup location selector appears
   - Customer chooses from available locations
   - Location details are displayed
4. Order is completed with pickup information saved

### Admin Features

- View pickup details in order admin pages
- Pickup information included in order notes
- Email notifications include pickup details
- Easy location management interface

## Customization

### Hooks and Filters

The plugin provides several hooks for customization:

```php
// Modify pickup locations before display
add_filter('wc_store_store_locations', 'custom_pickup_locations');

// Customize pickup email content
add_action('wc_store_pickup_email_content', 'custom_pickup_email');

// Modify checkout validation
add_filter('wc_store_pickup_validate_checkout', 'custom_validation');
```

### CSS Customization

Override plugin styles in your theme:

```css
/* Pickup location section */
#pickup-locations-section {
  /* Your custom styles */
}

/* Location details */
.pickup-location-details {
  /* Your custom styles */
}
```

## Requirements

- WordPress 5.0 or higher
- WooCommerce 3.0 or higher
- PHP 7.4 or higher

## Compatibility

- ✅ WooCommerce 8.x
- ✅ WordPress 6.x
- ✅ WooCommerce Blocks
- ✅ Most WooCommerce themes
- ✅ Multisite installations

## Support

### Common Issues

**Q: Pickup option not showing at checkout**
A: Ensure the plugin is activated and pickup is enabled in settings. Also check that you have at least one enabled pickup location.

**Q: Shipping fields not hiding**
A: This may be a theme compatibility issue. Check browser console for JavaScript errors.

**Q: Pickup details not in emails**
A: Ensure you're using WooCommerce default email templates or that your custom templates include the pickup hooks.

### Troubleshooting

1. **Clear Cache**: Clear any caching plugins after configuration
2. **Check Theme**: Test with a default WooCommerce theme
3. **Plugin Conflicts**: Deactivate other plugins to identify conflicts
4. **JavaScript Errors**: Check browser console for errors

## Development

### File Structure

```
woocommerce-store-pickup/
├── woocommerce-store-pickup.php (Main plugin file)
├── assets/
│   └── admin.css (Admin interface styles)
└── readme.md (This file)
```

### Database Options

- `wc_store_store_locations`: Stores pickup location data
- `wc_store_pickup_settings`: Stores general plugin settings

### Order Meta

- `_pickup_location_id`: Selected location ID
- `_pickup_location_data`: Complete location data
- `_is_pickup_order`: Flag indicating pickup order

## REST API

The plugin provides a public REST API for accessing store location data. All endpoints are available at `/wp-json/wc-store-pickup/v1/`.

### Public Endpoints (No authentication required)

- `GET /locations` - Get all store locations
- `GET /locations/{id}` - Get specific store location

### Example Usage

```javascript
// Get all enabled locations
fetch("/wp-json/wc-store-pickup/v1/locations")
  .then((response) => response.json())
  .then((data) => {
    console.log("Store locations:", data.data)
  })
```

For detailed API documentation and examples, see `rest-api-examples.md`.

## Changelog

### Version 1.0.0

- Initial release
- Basic pickup functionality
- Admin interface for location management
- Email integration
- Checkout form customization
- REST API for location management

## License

This plugin is licensed under the GPL v2 or later.

## Credits

Developed for enhanced WooCommerce checkout experience with store pickup capabilities.
