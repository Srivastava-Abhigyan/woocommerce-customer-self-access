# 🛒 WooCommerce Customer Self Access

[![WordPress Plugin](https://img.shields.io/badge/WordPress-5.0+-21759b.svg)](https://wordpress.org/)
[![WooCommerce](https://img.shields.io/badge/WooCommerce-3.0+-96588a.svg)](https://woocommerce.com/)
[![License: GPL v2](https://img.shields.io/badge/License-GPL%20v2-blue.svg)](https://www.gnu.org/licenses/old-licenses/gpl-2.0.en.html)

**WooCommerce Customer Self Access** is a powerful WordPress plugin designed for modern, headless e-commerce architectures. It bridges a critical gap in the WooCommerce REST API by allowing authenticated customers to securely manage their own account data without requiring administrative permissions.

---

## 🌟 Why Use This Plugin?

By default, the WooCommerce REST API requires `edit_users` or administrative capabilities to manage customer data. This makes it challenging to build "Customer Dashboard" features in headless frontend applications (like React, Vue, or Next.js). 

This plugin extends the API to allow users to **Read, Update, and Delete** their own information securely using their personal JWT Token.

---

## 🔥 Key Features

- **🔐 Enterprise-Grade Security**: Fully integrated with JWT (JSON Web Token) authentication.
- **👤 User-Centric Permissions**: Strict ownership verification ensures users can *only* see and edit their own data.
- **🛠️ Full CRUD Support**: Seamlessly Create, Read, Update, and Delete customer profiles via custom endpoints.
- **📋 Rich Data Integrity**: Support for billing, shipping, and custom meta-data fields.
- **🛡️ Safe Deletion Logic**: Built-in safeguards to prevent account deletion if active orders exist (customizable).
- **🔌 Developer Friendly**: Extensible with WordPress hooks (`wc_customer_self_delete_before`, etc.) and detailed logging.

---

## 🚀 Quick Start

### 1. Requirements
- **WordPress**: 5.0+
- **WooCommerce**: 3.0+
- **PHP**: 7.4+
- **Dependency**: [JWT Authentication for WP-API](https://wordpress.org/plugins/jwt-authentication-for-wp-rest-api/)

### 2. Installation & Config

1. **Install JWT Plugin**: Activate the dependency plugin and add these to your `wp-config.php`:
   ```php
   define('JWT_AUTH_SECRET_KEY', 'your-random-secure-string');
   define('JWT_AUTH_CORS_ENABLE', true);
   ```
2. **Setup this Plugin**:
   - Upload the plugin folder to `/wp-content/plugins/`
   - Activate **WooCommerce Customer Self Access** via the WordPress Admin.

---

## 📂 API Documentation

All requests must include a valid JWT token in the header:
`Authorization: Bearer <YOUR_JWT_TOKEN>`

### Endpoints Reference

| Method | Endpoint | Purpose |
| :--- | :--- | :--- |
| `GET` | `/wc/v3/customers/self` | Fetch current user's profile |
| `PUT` | `/wc/v3/customers/self` | Update current user's profile |
| `DELETE` | `/wc/v3/customers/self` | Permanently delete account |
| `GET` | `/wc/v3/customers/{id}/verify` | Fetch specific profile (Ownership Verified) |

> [!TIP]
> Use the `/verify` endpoints when your frontend already knows the User ID to ensure strict validation.

---

## 🛠 Usage Examples

### Fetch Profile
```bash
curl -X GET "https://yoursite.com/wp-json/wc/v3/customers/self" \
  -H "Authorization: Bearer YOUR_TOKEN"
```

### Update Shipping Address
```bash
curl -X PUT "https://yoursite.com/wp-json/wc/v3/customers/self" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "shipping": {
      "address_1": "789 Tech Boulevard",
      "city": "Austin",
      "state": "TX"
    }
  }'
```

---

## 🛡 Security & Validation

- **Ownership Check**: Every request validates that the `current_user_id` matches the requested resource.
- **Data Sanitization**: All inputs are sanitized using WordPress standards (`sanitize_text_field`, `sanitize_email`).
- **Deletion Handbrake**: Account deletion requires a double confirmation:
  1. `force: true`
  2. `confirmation: "DELETE_ACCOUNT"`

---

## ⚓ Hooks for Developers

Customize the plugin behavior with these actions:

```php
// Perform cleanup before a user deletes their account
add_action('wc_customer_self_delete_before', function($user_id, $customer_data) {
    // e.g., Cancel active subscriptions or notify admin
}, 10, 2);
```

---

## ⚖️ License & Support

Distributed under the **GPL v2 or later License**. 

For bugs or feature requests, please open an issue in the [GitHub Repository](#).