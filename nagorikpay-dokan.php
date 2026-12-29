<?php
/**
 * Plugin Name: NagorikPay for Dokan / WooCommerce
 * Plugin URI: https://nagorikpay.com
 * Description: Accept bKash, Nagad, Rocket, Upay and bank payments in WooCommerce and Dokan multivendor stores via NagorikPay.
 * Version: 1.0.0
 * Author: NagorikPay
 * Author URI: https://nagorikpay.com
 * Text Domain: nagorikpay-dokan
 * Requires PHP: 7.2
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('plugins_loaded', function () {
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }

    class WC_NagorikPay_Dokan_Gateway extends WC_Payment_Gateway
    {
        const CREATE_URL = 'https://secure-pay.nagorikpay.com/api/payment/create';
        const VERIFY_URL = 'https://api.nagorikpay.com/api/transaction/verify';

        public function __construct()
        {
            $this->id                 = 'nagorikpay';
            $this->icon               = 'https://raw.githubusercontent.com/nagorikpay/nagorikpay/main/assets/logo.png';
            $this->has_fields         = false;
            $this->method_title       = __('NagorikPay', 'nagorikpay-dokan');
            $this->method_description = __('Accept bKash, Nagad, Rocket, Upay and bank payments via NagorikPay. Works with Dokan multivendor stores: vendor commissions are calculated by Dokan once the order is paid.', 'nagorikpay-dokan');
            $this->supports           = array('products');

            $this->init_form_fields();
            $this->init_settings();

            $this->title       = $this->get_option('title');
            $this->description = $this->get_option('description');
            $this->enabled     = $this->get_option('enabled');

            add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
            add_action('woocommerce_api_' . strtolower(get_class($this)), array($this, 'handle_webhook'));
        }

        public function init_form_fields()
        {
            $this->form_fields = array(
                'enabled' => array(
                    'title'   => __('Enable/Disable', 'nagorikpay-dokan'),
                    'label'   => __('Enable NagorikPay', 'nagorikpay-dokan'),
                    'type'    => 'checkbox',
                    'default' => 'no',
                ),
                'title' => array(
                    'title'       => __('Title', 'nagorikpay-dokan'),
                    'type'        => 'text',
                    'description' => __('Gateway name shown to customers at checkout.', 'nagorikpay-dokan'),
                    'default'     => __('NagorikPay (bKash, Nagad, Rocket, Upay, Bank)', 'nagorikpay-dokan'),
                    'desc_tip'    => true,
                ),
                'description' => array(
                    'title'   => __('Description', 'nagorikpay-dokan'),
                    'type'    => 'textarea',
                    'default' => __('Pay securely with bKash, Nagad, Rocket, Upay or bank via NagorikPay.', 'nagorikpay-dokan'),
                ),
                'api_key' => array(
                    'title'       => __('API Key', 'nagorikpay-dokan'),
                    'type'        => 'password',
                    'description' => __('Your NagorikPay brand API key.', 'nagorikpay-dokan'),
                    'default'     => '',
                    'desc_tip'    => true,
                ),
                'webhook_secret' => array(
                    'title'       => __('Webhook Secret', 'nagorikpay-dokan'),
                    'type'        => 'password',
                    'description' => __('Webhook signing secret from NagorikPay. Leave empty to sign with the API key.', 'nagorikpay-dokan'),
                    'default'     => '',
                    'desc_tip'    => true,
                ),
                'currency_rate' => array(
                    'title'       => __('Currency Rate to BDT', 'nagorikpay-dokan'),
                    'type'        => 'number',
                    'description' => __('Conversion rate used when the order currency is not BDT (e.g. 110 for USD).', 'nagorikpay-dokan'),
                    'default'     => '110',
                    'desc_tip'    => true,
                ),
            );
        }

        public function process_payment($order_id)
        {
            $order = wc_get_order($order_id);
            if (!$order) {
                wc_add_notice(__('Order not found.', 'nagorikpay-dokan'), 'error');
                return array('result' => 'failure');
            }

            $amount_bdt = $this->amount_bdt($order);

            $result = $this->api_post(self::CREATE_URL, array(
                'cus_name'    => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
                'cus_email'   => $order->get_billing_email(),
                'amount'      => round($amount_bdt, 2),
                'success_url' => $this->get_return_url($order),
                'cancel_url'  => wc_get_checkout_url(),
                'webhook_url' => add_query_arg('wc-api', get_class($this), home_url('/')),
                'metadata'    => array(
                    'order_id'   => $order->get_id(),
                    'amount_bdt' => round($amount_bdt, 2),
                ),
            ));

            if (empty($result['payment_url'])) {
                wc_add_notice(__('NagorikPay payment could not be created. Please try again.', 'nagorikpay-dokan'), 'error');
                return array('result' => 'failure');
            }

            $order->update_status('pending', __('Customer redirected to NagorikPay to complete payment.', 'nagorikpay-dokan'));
            WC()->cart->empty_cart();

            return array(
                'result'   => 'success',
                'redirect' => $result['payment_url'],
            );
        }

        /**
         * Webhook handler: /?wc-api=WC_NagorikPay_Dokan_Gateway
         *
         * The order is only marked paid after (1) the HMAC signature checks
         * out, (2) the transaction is verified server-to-server, and (3) the
         * metadata order reference and paid BDT amount match. Already-paid
         * orders are never processed twice. Once payment_complete() runs,
         * Dokan calculates vendor commissions as usual.
         */
        public function handle_webhook()
        {
            $raw_body = file_get_contents('php://input');

            $secret = $this->get_option('webhook_secret');
            if (!$secret) {
                $secret = $this->get_option('api_key');
            }

            $timestamp = isset($_SERVER['HTTP_X_NAGORIKPAY_TIMESTAMP']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_X_NAGORIKPAY_TIMESTAMP'])) : '';
            $signature = isset($_SERVER['HTTP_X_NAGORIKPAY_SIGNATURE']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_X_NAGORIKPAY_SIGNATURE'])) : '';

            if (!$secret || $timestamp === '' || $signature === '' || abs(time() - (int)$timestamp) > 300) {
                status_header(401);
                exit('Invalid signature');
            }

            $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $raw_body, $secret);
            if (!hash_equals($expected, $signature)) {
                status_header(401);
                exit('Invalid signature');
            }

            $transaction_id = isset($_POST['transactionId']) ? sanitize_text_field(wp_unslash($_POST['transactionId'])) : '';
            if ($transaction_id === '') {
                status_header(422);
                exit('Missing transactionId');
            }

            $verify = $this->api_post(self::VERIFY_URL, array('transaction_id' => $transaction_id));
            $data   = isset($verify['data']) && is_array($verify['data']) ? $verify['data'] : array();

            if (($verify['status'] ?? '') !== 'success' || strtolower($data['status'] ?? '') !== 'completed') {
                status_header(200);
                exit('Payment not completed');
            }

            $metadata = array();
            if (isset($data['metadata'])) {
                $metadata = is_array($data['metadata']) ? $data['metadata'] : (array)json_decode($data['metadata'], true);
            }

            $order_id     = isset($metadata['order_id']) ? (int)$metadata['order_id'] : 0;
            $expected_bdt = isset($metadata['amount_bdt']) ? (float)$metadata['amount_bdt'] : 0;
            $paid_bdt     = isset($data['amount']) ? (float)$data['amount'] : 0;

            if ($order_id <= 0 || $expected_bdt <= 0 || $paid_bdt + 0.01 < $expected_bdt) {
                status_header(200);
                exit('Order or amount mismatch');
            }

            $order = wc_get_order($order_id);
            if (!$order) {
                status_header(404);
                exit('Order not found');
            }

            // Idempotent: do not double-process a paid order.
            if ($order->is_paid()) {
                status_header(200);
                exit('Already processed');
            }

            $order->add_order_note(sprintf(
                __('NagorikPay payment completed. Transaction ID: %s, Method: %s, Amount: BDT %s', 'nagorikpay-dokan'),
                $transaction_id,
                $data['payment_method'] ?? 'nagorikpay',
                number_format($paid_bdt, 2)
            ));
            $order->payment_complete($transaction_id);

            status_header(200);
            exit('OK');
        }

        private function amount_bdt($order)
        {
            $total = (float)$order->get_total();
            if (strtoupper($order->get_currency()) === 'BDT') {
                return $total;
            }
            $rate = (float)$this->get_option('currency_rate', 0);
            return $rate > 0 ? $total * $rate : $total;
        }

        private function api_post($url, $payload)
        {
            $response = wp_remote_post($url, array(
                'timeout' => 30,
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'API-KEY'      => $this->get_option('api_key'),
                ),
                'body' => wp_json_encode($payload),
            ));

            if (is_wp_error($response)) {
                return array();
            }

            $decoded = json_decode(wp_remote_retrieve_body($response), true);
            return is_array($decoded) ? $decoded : array();
        }
    }

    add_filter('woocommerce_payment_gateways', function ($gateways) {
        $gateways[] = 'WC_NagorikPay_Dokan_Gateway';
        return $gateways;
    });
});
