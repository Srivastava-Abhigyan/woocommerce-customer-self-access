<?php
/**
 * Plugin Name: WooCommerce Customer Self Access
 * Description: Allows customers to access / update / delete their own data via REST API and JWT Token Authentication.
 * Version: 1.0.0
 * Author: XYZ
 */

if (!defined('ABSPATH')) {
    exit;
}

class WC_Customer_Self_Access {
    
    public function __construct() {
        add_action('rest_api_init', array($this, 'register_routes'));
        add_filter('woocommerce_rest_customer_object_query', array($this, 'modify_customer_query'), 10, 2);
    }
    
    public function register_routes() {
        // GET routes for reading customer data
        register_rest_route('wc/v3', '/customers/self', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_self_customer'),
            'permission_callback' => array($this, 'check_self_permission')
        ));
        
        register_rest_route('wc/v3', '/customers/(?P<id>\d+)/verify', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_verified_customer'),
            'permission_callback' => array($this, 'check_verified_permission'),
            'args' => array(
                'id' => array(
                    'validate_callback' => function($param) {
                        return is_numeric($param);
                    }
                ),
            ),
        ));
        
        // PUT/POST routes for updating customer data
        register_rest_route('wc/v3', '/customers/self', array(
            'methods' => array('PUT', 'POST'),
            'callback' => array($this, 'update_self_customer'),
            'permission_callback' => array($this, 'check_self_permission'),
            'args' => $this->get_update_args()
        ));
        
        register_rest_route('wc/v3', '/customers/(?P<id>\d+)/verify', array(
            'methods' => array('PUT', 'POST'),
            'callback' => array($this, 'update_verified_customer'),
            'permission_callback' => array($this, 'check_verified_permission'),
            'args' => array_merge(
                array(
                    'id' => array(
                        'validate_callback' => function($param) {
                            return is_numeric($param);
                        }
                    )
                ),
                $this->get_update_args()
            )
        ));
        
        // DELETE routes for deleting customer accounts
        register_rest_route('wc/v3', '/customers/self', array(
            'methods' => 'DELETE',
            'callback' => array($this, 'delete_self_customer'),
            'permission_callback' => array($this, 'check_self_permission'),
            'args' => array(
                'force' => array(
                    'type' => 'boolean',
                    'default' => false,
                    'description' => 'Required to be true, as customers cannot be trashed.'
                ),
                'reassign' => array(
                    'type' => 'integer',
                    'description' => 'Reassign posts and links to new User ID.'
                ),
                'confirmation' => array(
                    'type' => 'string',
                    'required' => true,
                    'description' => 'Must be "DELETE_ACCOUNT" to confirm deletion.'
                )
            )
        ));
        
        register_rest_route('wc/v3', '/customers/(?P<id>\d+)/verify', array(
            'methods' => 'DELETE',
            'callback' => array($this, 'delete_verified_customer'),
            'permission_callback' => array($this, 'check_verified_delete_permission'),
            'args' => array(
                'id' => array(
                    'validate_callback' => function($param) {
                        return is_numeric($param);
                    }
                ),
                'force' => array(
                    'type' => 'boolean',
                    'default' => false,
                    'description' => 'Required to be true, as customers cannot be trashed.'
                ),
                'reassign' => array(
                    'type' => 'integer',
                    'description' => 'Reassign posts and links to new User ID.'
                ),
                'confirmation' => array(
                    'type' => 'string',
                    'required' => true,
                    'description' => 'Must be "DELETE_ACCOUNT" to confirm deletion.'
                )
            )
        ));
    }
    
    public function check_self_permission($request) {
        return is_user_logged_in();
    }
    
    public function check_verified_permission($request) {
        if (!is_user_logged_in()) {
            return new WP_Error('not_logged_in', 'You must be logged in.', array('status' => 401));
        }
        
        $current_user_id = get_current_user_id();
        $requested_id = intval($request->get_param('id'));
        
        if ($current_user_id !== $requested_id && !current_user_can('manage_woocommerce')) {
            return new WP_Error('access_denied', 'You can only access your own data.', array('status' => 403));
        }
        
        return true;
    }
    
    public function check_verified_delete_permission($request) {
        if (!is_user_logged_in()) {
            return new WP_Error('not_logged_in', 'You must be logged in.', array('status' => 401));
        }
        
        $current_user_id = get_current_user_id();
        $requested_id = intval($request->get_param('id'));
        
        if ($current_user_id !== $requested_id && !current_user_can('delete_users')) {
            return new WP_Error('access_denied', 'You can only delete your own account.', array('status' => 403));
        }
        
        if ($request->get_param('confirmation') !== 'DELETE_ACCOUNT') {
            return new WP_Error('confirmation_required', 'Account deletion requires confirmation parameter.', array('status' => 400));
        }
        
        return true;
    }
    
    public function get_self_customer($request) {
        $current_user_id = get_current_user_id();
        return $this->get_customer_data($current_user_id);
    }
    
    public function get_verified_customer($request) {
        $customer_id = intval($request->get_param('id'));
        return $this->get_customer_data($customer_id);
    }
    
    public function update_self_customer($request) {
        $current_user_id = get_current_user_id();
        return $this->update_customer_data($current_user_id, $request);
    }
    
    public function update_verified_customer($request) {
        $customer_id = intval($request->get_param('id'));
        return $this->update_customer_data($customer_id, $request);
    }
    
    public function delete_self_customer($request) {
        $current_user_id = get_current_user_id();
        return $this->delete_customer_data($current_user_id, $request);
    }
    
    public function delete_verified_customer($request) {
        $customer_id = intval($request->get_param('id'));
        return $this->delete_customer_data($customer_id, $request);
    }
    
    public function get_update_args() {
        return array(
            'email' => array(
                'type' => 'string',
                'format' => 'email',
                'validate_callback' => array($this, 'validate_email')
            ),
            'first_name' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field'
            ),
            'last_name' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field'
            ),
            'billing' => array(
                'type' => 'object',
                'properties' => array(
                    'first_name' => array('type' => 'string'),
                    'last_name' => array('type' => 'string'),
                    'company' => array('type' => 'string'),
                    'address_1' => array('type' => 'string'),
                    'address_2' => array('type' => 'string'),
                    'city' => array('type' => 'string'),
                    'state' => array('type' => 'string'),
                    'postcode' => array('type' => 'string'),
                    'country' => array('type' => 'string'),
                    'email' => array('type' => 'string', 'format' => 'email'),
                    'phone' => array('type' => 'string'),
                )
            ),
            'shipping' => array(
                'type' => 'object',
                'properties' => array(
                    'first_name' => array('type' => 'string'),
                    'last_name' => array('type' => 'string'),
                    'company' => array('type' => 'string'),
                    'address_1' => array('type' => 'string'),
                    'address_2' => array('type' => 'string'),
                    'city' => array('type' => 'string'),
                    'state' => array('type' => 'string'),
                    'postcode' => array('type' => 'string'),
                    'country' => array('type' => 'string'),
                )
            ),
            'meta_data' => array(
                'type' => 'array',
                'items' => array(
                    'type' => 'object',
                    'properties' => array(
                        'key' => array('type' => 'string'),
                        'value' => array('type' => 'string')
                    )
                )
            )
        );
    }
    
    public function validate_email($value, $request, $param) {
        if (empty($value)) {
            return true; 
        }
        
        if (!is_email($value)) {
            return new WP_Error('invalid_email', 'Please provide a valid email address.', array('status' => 400));
        }
        
        $current_user_id = get_current_user_id();
        $existing_user = get_user_by('email', $value);
        
        if ($existing_user && $existing_user->ID !== $current_user_id) {
            return new WP_Error('email_exists', 'This email address is already registered.', array('status' => 400));
        }
        
        return true;
    }
    
    private function get_customer_data($user_id) {
        try {
            $customer = new WC_Customer($user_id);
            
            if (!$customer->get_id()) {
                return new WP_Error('customer_not_found', 'Customer not found.', array('status' => 404));
            }
            
            $data = array(
                'id' => $customer->get_id(),
                'date_created' => $customer->get_date_created() ? $customer->get_date_created()->date('c') : null,
                'date_modified' => $customer->get_date_modified() ? $customer->get_date_modified()->date('c') : null,
                'email' => $customer->get_email(),
                'first_name' => $customer->get_first_name(),
                'last_name' => $customer->get_last_name(),
                'role' => $customer->get_role(),
                'username' => $customer->get_username(),
                'billing' => array(
                    'first_name' => $customer->get_billing_first_name(),
                    'last_name' => $customer->get_billing_last_name(),
                    'company' => $customer->get_billing_company(),
                    'address_1' => $customer->get_billing_address_1(),
                    'address_2' => $customer->get_billing_address_2(),
                    'city' => $customer->get_billing_city(),
                    'state' => $customer->get_billing_state(),
                    'postcode' => $customer->get_billing_postcode(),
                    'country' => $customer->get_billing_country(),
                    'email' => $customer->get_billing_email(),
                    'phone' => $customer->get_billing_phone(),
                ),
                'shipping' => array(
                    'first_name' => $customer->get_shipping_first_name(),
                    'last_name' => $customer->get_shipping_last_name(),
                    'company' => $customer->get_shipping_company(),
                    'address_1' => $customer->get_shipping_address_1(),
                    'address_2' => $customer->get_shipping_address_2(),
                    'city' => $customer->get_shipping_city(),
                    'state' => $customer->get_shipping_state(),
                    'postcode' => $customer->get_shipping_postcode(),
                    'country' => $customer->get_shipping_country(),
                ),
                'is_paying_customer' => $customer->get_is_paying_customer(),
                'avatar_url' => get_avatar_url($customer->get_id()),
                'meta_data' => $this->get_formatted_meta_data($customer),
            );
            
            return rest_ensure_response($data);
            
        } catch (Exception $e) {
            return new WP_Error('customer_error', $e->getMessage(), array('status' => 500));
        }
    }
    
    private function update_customer_data($user_id, $request) {
        try {
            $customer = new WC_Customer($user_id);
            
            if (!$customer->get_id()) {
                return new WP_Error('customer_not_found', 'Customer not found.', array('status' => 404));
            }
            
            if ($request->has_param('email')) {
                $customer->set_email($request->get_param('email'));
            }
            
            if ($request->has_param('first_name')) {
                $customer->set_first_name($request->get_param('first_name'));
            }
            
            if ($request->has_param('last_name')) {
                $customer->set_last_name($request->get_param('last_name'));
            }
            
            if ($request->has_param('billing')) {
                $billing = $request->get_param('billing');
                
                if (isset($billing['first_name'])) {
                    $customer->set_billing_first_name(sanitize_text_field($billing['first_name']));
                }
                if (isset($billing['last_name'])) {
                    $customer->set_billing_last_name(sanitize_text_field($billing['last_name']));
                }
                if (isset($billing['company'])) {
                    $customer->set_billing_company(sanitize_text_field($billing['company']));
                }
                if (isset($billing['address_1'])) {
                    $customer->set_billing_address_1(sanitize_text_field($billing['address_1']));
                }
                if (isset($billing['address_2'])) {
                    $customer->set_billing_address_2(sanitize_text_field($billing['address_2']));
                }
                if (isset($billing['city'])) {
                    $customer->set_billing_city(sanitize_text_field($billing['city']));
                }
                if (isset($billing['state'])) {
                    $customer->set_billing_state(sanitize_text_field($billing['state']));
                }
                if (isset($billing['postcode'])) {
                    $customer->set_billing_postcode(sanitize_text_field($billing['postcode']));
                }
                if (isset($billing['country'])) {
                    $customer->set_billing_country(sanitize_text_field($billing['country']));
                }
                if (isset($billing['email']) && is_email($billing['email'])) {
                    $customer->set_billing_email(sanitize_email($billing['email']));
                }
                if (isset($billing['phone'])) {
                    $customer->set_billing_phone(sanitize_text_field($billing['phone']));
                }
            }
            
            if ($request->has_param('shipping')) {
                $shipping = $request->get_param('shipping');
                
                if (isset($shipping['first_name'])) {
                    $customer->set_shipping_first_name(sanitize_text_field($shipping['first_name']));
                }
                if (isset($shipping['last_name'])) {
                    $customer->set_shipping_last_name(sanitize_text_field($shipping['last_name']));
                }
                if (isset($shipping['company'])) {
                    $customer->set_shipping_company(sanitize_text_field($shipping['company']));
                }
                if (isset($shipping['address_1'])) {
                    $customer->set_shipping_address_1(sanitize_text_field($shipping['address_1']));
                }
                if (isset($shipping['address_2'])) {
                    $customer->set_shipping_address_2(sanitize_text_field($shipping['address_2']));
                }
                if (isset($shipping['city'])) {
                    $customer->set_shipping_city(sanitize_text_field($shipping['city']));
                }
                if (isset($shipping['state'])) {
                    $customer->set_shipping_state(sanitize_text_field($shipping['state']));
                }
                if (isset($shipping['postcode'])) {
                    $customer->set_shipping_postcode(sanitize_text_field($shipping['postcode']));
                }
                if (isset($shipping['country'])) {
                    $customer->set_shipping_country(sanitize_text_field($shipping['country']));
                }
            }
            
            if ($request->has_param('meta_data')) {
                $meta_data = $request->get_param('meta_data');
                
                if (is_array($meta_data)) {
                    foreach ($meta_data as $meta) {
                        if (isset($meta['key']) && isset($meta['value'])) {
                            $customer->update_meta_data(
                                sanitize_key($meta['key']), 
                                sanitize_text_field($meta['value'])
                            );
                        }
                    }
                }
            }
            
            $customer->save();
            
            if ($request->has_param('email')) {
                wp_update_user(array(
                    'ID' => $user_id,
                    'user_email' => $request->get_param('email')
                ));
            }
            
            return $this->get_customer_data($user_id);
            
        } catch (Exception $e) {
            return new WP_Error('update_failed', 'Failed to update customer: ' . $e->getMessage(), array('status' => 500));
        }
    }
    
    private function delete_customer_data($user_id, $request) {
        try {
            if ($request->get_param('confirmation') !== 'DELETE_ACCOUNT') {
                return new WP_Error('confirmation_required', 
                    'Account deletion requires confirmation. Set confirmation parameter to "DELETE_ACCOUNT".', 
                    array('status' => 400));
            }
            
            if (!$request->get_param('force')) {
                return new WP_Error('force_required', 
                    'Customer accounts cannot be trashed, only permanently deleted. Set force parameter to true.', 
                    array('status' => 400));
            }
            
            $customer = new WC_Customer($user_id);
            
            if (!$customer->get_id()) {
                return new WP_Error('customer_not_found', 'Customer not found.', array('status' => 404));
            }
            
            $customer_data = array(
                'id' => $customer->get_id(),
                'email' => $customer->get_email(),
                'first_name' => $customer->get_first_name(),
                'last_name' => $customer->get_last_name(),
                'username' => $customer->get_username(),
                'deleted' => true
            );
            
            $orders = wc_get_orders(array(
                'customer_id' => $user_id,
                'limit' => -1,
                'status' => 'any'
            ));
            
            if (!empty($orders)) {
                // Option 1: Prevent deletion if user has orders
                
                return new WP_Error('has_orders', 
                    'Cannot delete customer account with existing orders. Please contact support.', 
                    array('status' => 400));
                
                // Option 2: Anonymize orders instead of preventing deletion
                
                // foreach ($orders as $order) {
                //     $order->set_customer_id(0); // Set to anonymous customer
                //     $order->add_order_note('Customer account deleted - order anonymized');
                //     $order->save();
                // }
            }
            
            $reassign_user_id = $request->get_param('reassign');
            if ($reassign_user_id && user_can($reassign_user_id, 'edit_posts')) {
                global $wpdb;
                $wpdb->update(
                    $wpdb->posts,
                    array('post_author' => $reassign_user_id),
                    array('post_author' => $user_id)
                );
            }
            
            do_action('wc_customer_self_delete_before', $user_id, $customer_data);
            
            require_once(ABSPATH . 'wp-admin/includes/user.php');
            
            $deleted = wp_delete_user($user_id, $reassign_user_id);
            
            if (!$deleted) {
                return new WP_Error('deletion_failed', 'Failed to delete customer account.', array('status' => 500));
            }
            
            do_action('wc_customer_self_delete_after', $user_id, $customer_data);
            
            if (function_exists('wc_get_logger')) {
                $logger = wc_get_logger();
                $logger->info('Customer self-deleted account', array(
                    'source' => 'wc-customer-self-access',
                    'user_id' => $user_id,
                    'email' => $customer_data['email']
                ));
            }
            
            return rest_ensure_response(array(
                'deleted' => true,
                'previous' => $customer_data,
                'message' => 'Customer account has been permanently deleted.'
            ));
            
        } catch (Exception $e) {
            return new WP_Error('deletion_failed', 'Failed to delete customer: ' . $e->getMessage(), array('status' => 500));
        }
    }
    
    private function get_formatted_meta_data($customer) {
        $meta_data = array();
        foreach ($customer->get_meta_data() as $meta) {
            $meta_data[] = array(
                'id' => $meta->id,
                'key' => $meta->key,
                'value' => $meta->value,
            );
        }
        return $meta_data;
    }
}

new WC_Customer_Self_Access();