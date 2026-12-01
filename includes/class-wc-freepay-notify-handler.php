<?php
/**
 * ITCRY WOOPAY 统一支付回调处理器
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class ITCRY_WOOPAY_Notify_Handler {

    /**
     * 类的唯一实例
     * @var ITCRY_WOOPAY_Notify_Handler
     */
    private static $_instance = null;

    /**
     * 构造函数
     */
    private function __construct() {
        // 添加WooCommerce API端点，用于接收支付网关的异步通知
        add_action( 'woocommerce_api_itcry_woo_pay_codepay_notify', array( $this, 'handle_codepay_notify' ) );
        add_action( 'woocommerce_api_itcry_woo_pay_easypay_notify', array( $this, 'handle_easypay_notify' ) );
        add_action( 'woocommerce_api_itcry_woo_pay_easypay_return', array( $this, 'handle_easypay_return_url_and_redirect' ) );
        
        // 添加操作以处理Codepay网关的清洁重定向
        add_action('woocommerce_api_itcry_woo_pay_codepay_return', array($this, 'handle_codepay_return_url_and_redirect'));
    }

    /**
     * 处理来自Codepay的返回。
     * 将用户重定向到其最终的、干净的URL，以防止404错误。
     * 如果自定义返回URL为空，则将重定向到订单接收页面。
     */
    public function handle_codepay_return_url_and_redirect() {
        $options = get_option( 'itcry_woo_pay_codepay_settings', array() );
        $final_url = '';

        // 如果设置了自定义URL，请使用它。
        if ( ! empty( $options['codepay_return_url'] ) ) {
            $final_url = esc_url_raw( $options['codepay_return_url'] );
        } else {
            $final_url = $this->get_verified_order_received_url();
        }

        // 如果一切都失败了，回到主页。
        if ( empty( $final_url ) ) {
            $final_url = home_url();
        }

        wp_redirect( $final_url );
        exit;
    }

    /**
     * 处理易支付同步返回。订单完成页必须同时提供订单ID和订单密钥，
     * 防止攻击者枚举订单ID并获取带密钥的订单地址。
     */
    public function handle_easypay_return_url_and_redirect() {
        $options   = get_option( 'itcry_woo_pay_easypay_settings', array() );
        $final_url = ! empty( $options['easypay_return_url'] )
            ? esc_url_raw( $options['easypay_return_url'] )
            : $this->get_verified_order_received_url();

        if ( empty( $final_url ) ) {
            $final_url = home_url();
        }

        wp_redirect( $final_url );
        exit;
    }

    /**
     * 获取单例
     * @return ITCRY_WOOPAY_Notify_Handler
     */
    public static function get_instance() {
        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    /**
     * 处理码支付的异步通知
     */
    public function handle_codepay_notify() {
        $options = get_option( 'itcry_woo_pay_codepay_settings', array() );
        $key = isset( $options['codepay_key'] ) ? $options['codepay_key'] : '';

        if ( empty( $key ) ) {
            $this->log_and_die( 'Codepay key is not configured.' );
        }
        
        $params = wp_unslash( $_GET );

        if ( ! $this->are_scalar_params( $params ) ) {
            $this->log_and_die( 'Codepay notify contains invalid parameters.' );
        }
        
        // 验证签名
        if ( ! $this->verify_codepay_sign( $params, $key ) ) {
            $this->log_and_die( 'Codepay sign verification failed.' );
        }

        // 处理业务逻辑
        $order_id = isset( $params['pay_id'] ) ? intval( $params['pay_id'] ) : 0;
        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            $this->log_and_die( 'Order not found for ID: ' . $order_id );
        }

        if ( ! $this->order_uses_gateway( $order, 'itcry_woo_pay_codepay_' ) ) {
            $this->log_and_die( 'Codepay notify does not belong to the order payment method.' );
        }

        if ( isset( $params['id'] ) && (string) $params['id'] !== (string) ( $options['codepay_id'] ?? '' ) ) {
            $this->log_and_die( 'Codepay merchant ID mismatch.' );
        }

        // 检查订单状态，防止重复处理
        if ( $order->is_paid() ) {
            echo 'success';
            exit;
        }

        if ( ! $order->has_status( array( 'pending', 'failed', 'on-hold' ) ) ) {
            $this->log_and_die( 'Codepay order status cannot accept payment.' );
        }
        
        $transaction_id = isset( $params['pay_no'] ) ? sanitize_text_field( $params['pay_no'] ) : '';
        $money_received = isset( $params['money'] ) ? (float) wc_format_decimal( $params['money'] ) : 0;
        $order_total = (float) wc_format_decimal( $order->get_total() );

        if ( empty( $transaction_id ) || abs( $order_total - $money_received ) > 0.01 ) {
             $order->add_order_note( sprintf( '支付确认失败：金额或交易号异常。订单总额: %s, 实际支付: %s。交易号: %s', $order_total, $money_received, $transaction_id ) );
             $this->log_and_die( 'Codepay payment amount or transaction ID is invalid.' );
        }

        $order->add_order_note( sprintf('支付成功！交易号: %s', $transaction_id) );
        $order->payment_complete( $transaction_id );

        if ($this->is_all_virtual($order)) {
            $order->update_status('completed');
        }

        echo 'success';
        exit;
    }

    /**
     * 处理易支付的异步通知
     */
    public function handle_easypay_notify() {
        $options = get_option( 'itcry_woo_pay_easypay_settings', array() );
        $key = isset( $options['easypay_key'] ) ? $options['easypay_key'] : '';
        
        if ( empty( $key ) ) {
            $this->log_and_die( 'Easypay key is not configured.' );
        }

        $params = wp_unslash( $_GET );

        if ( ! $this->are_scalar_params( $params ) ) {
            $this->log_and_die( 'Easypay notify contains invalid parameters.' );
        }
        
        if ( ! $this->verify_easypay_sign( $params, $key ) ) {
            $this->log_and_die( 'Easypay sign verification failed.' );
        }

        if ( ! isset( $params['trade_status'] ) || $params['trade_status'] !== 'TRADE_SUCCESS' ) {
            $this->log_and_die( 'Trade status is not TRADE_SUCCESS.' );
        }

        $order_id = isset( $params['out_trade_no'] ) ? intval( $params['out_trade_no'] ) : 0;
        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            $this->log_and_die( 'Order not found for ID: ' . $order_id );
        }

        if ( ! $this->order_uses_gateway( $order, 'itcry_woo_pay_easypay_' ) ) {
            $this->log_and_die( 'Easypay notify does not belong to the order payment method.' );
        }

        if ( ! isset( $params['pid'] ) || (string) $params['pid'] !== (string) ( $options['easypay_id'] ?? '' ) ) {
            $this->log_and_die( 'Easypay merchant ID mismatch.' );
        }

        if ( $order->is_paid() ) {
            echo 'success';
            exit;
        }

        if ( ! $order->has_status( array( 'pending', 'failed', 'on-hold' ) ) ) {
            $this->log_and_die( 'Easypay order status cannot accept payment.' );
        }

        $transaction_id = isset( $params['trade_no'] ) ? sanitize_text_field( $params['trade_no'] ) : '';
        $money_received = isset( $params['money'] ) ? (float) wc_format_decimal( $params['money'] ) : 0;
        $order_total     = (float) wc_format_decimal( $order->get_total() );

        if ( empty( $transaction_id ) || abs( $order_total - $money_received ) > 0.01 ) {
            $order->add_order_note( sprintf( '支付确认失败：金额或交易号异常。订单总额: %s, 实际支付: %s。交易号: %s', $order_total, $money_received, $transaction_id ) );
            $this->log_and_die( 'Easypay payment amount or transaction ID is invalid.' );
        }
        
        $order->add_order_note( sprintf('支付成功！交易号: %s', $transaction_id) );
        $order->payment_complete( $transaction_id );

        if ($this->is_all_virtual($order)) {
            $order->update_status('completed');
        }

        echo 'success';
        exit;
    }

    private function verify_codepay_sign( $params, $key ) {
        if ( ! isset( $params['sign'] ) ) return false;
        
        $sign = $params['sign'];
        ksort($params);
        reset($params);
        
        $sign_str = '';
        foreach ($params as $k => $v) {
            if ($k == 'sign' || $v === '') continue;
            $sign_str .= $k . '=' . $v . '&';
        }
        $sign_str = rtrim($sign_str, '&');

        return hash_equals( md5( $sign_str . $key ), strtolower( (string) $sign ) );
    }

    private function verify_easypay_sign( $params, $key ) {
        if ( ! isset( $params['sign'] ) ) return false;

        $sign = $params['sign'];
        
        $para_filter = array();
        foreach ($params as $k => $v) {
            if ( $k == "sign" || $k == "sign_type" || $v === "" ) continue;
            $para_filter[$k] = $v;
        }

        ksort($para_filter);
        reset($para_filter);

        $prestr = '';
        foreach ($para_filter as $k => $v) {
            $prestr .= $k . '=' . $v . '&';
        }
        $prestr = rtrim($prestr, '&');
        
        return hash_equals( md5( $prestr . $key ), strtolower( (string) $sign ) );
    }

    private function are_scalar_params( $params ) {
        foreach ( $params as $value ) {
            if ( ! is_scalar( $value ) ) {
                return false;
            }
        }
        return true;
    }

    private function order_uses_gateway( $order, $prefix ) {
        return 0 === strpos( (string) $order->get_payment_method(), $prefix );
    }

    private function get_verified_order_received_url() {
        $session          = WC()->session;
        $session_order_id = $session ? absint( $session->get( 'itcry_woo_pay_return_order_id' ) ) : 0;
        $session_key      = $session ? (string) $session->get( 'itcry_woo_pay_return_order_key' ) : '';
        $order_id         = 0;

        // 兼容两个平台返回的订单号字段，以及上一版本已发起但尚未完成的订单。
        foreach ( array( 'pay_id', 'out_trade_no', 'itcry_order_id' ) as $order_id_field ) {
            if ( isset( $_GET[ $order_id_field ] ) && is_scalar( $_GET[ $order_id_field ] ) ) {
                $order_id = absint( wp_unslash( $_GET[ $order_id_field ] ) );
                if ( $order_id ) {
                    break;
                }
            }
        }

        if ( ! $order_id ) {
            $order_id = $session_order_id;
        }

        $order = $order_id ? wc_get_order( $order_id ) : false;
        if ( ! $order ) {
            return '';
        }

        $legacy_key = isset( $_GET['itcry_order_key'] ) && is_scalar( $_GET['itcry_order_key'] )
            ? wc_clean( wp_unslash( $_GET['itcry_order_key'] ) )
            : '';
        $legacy_key_valid = ! empty( $legacy_key )
            && hash_equals( (string) $order->get_order_key(), (string) $legacy_key );
        $session_valid = $session_order_id === $order_id
            && ! empty( $session_key )
            && hash_equals( (string) $order->get_order_key(), $session_key );
        $signature_valid = $this->has_valid_return_signature( $order );

        if ( ! $legacy_key_valid && ! $session_valid && ! $signature_valid ) {
            return '';
        }

        if ( $session ) {
            $session->__unset( 'itcry_woo_pay_return_order_id' );
            $session->__unset( 'itcry_woo_pay_return_order_key' );
        }

        return $order->get_checkout_order_received_url();
    }

    /**
     * 客户从支付App或另一浏览器返回时可能不携带WooCommerce会话Cookie，
     * 此时使用支付平台返回参数的签名作为安全兜底。
     */
    private function has_valid_return_signature( $order ) {
        $params = wp_unslash( $_GET );
        if ( empty( $params['sign'] ) || ! $this->are_scalar_params( $params ) ) {
            return false;
        }

        if ( isset( $params['out_trade_no'] ) && $this->order_uses_gateway( $order, 'itcry_woo_pay_easypay_' ) ) {
            $options = get_option( 'itcry_woo_pay_easypay_settings', array() );
            $key     = isset( $options['easypay_key'] ) ? $options['easypay_key'] : '';
            $pid_ok  = ! isset( $params['pid'] ) || (string) $params['pid'] === (string) ( $options['easypay_id'] ?? '' );

            return ! empty( $key ) && $pid_ok && $this->verify_easypay_sign( $params, $key );
        }

        if ( isset( $params['pay_id'] ) && $this->order_uses_gateway( $order, 'itcry_woo_pay_codepay_' ) ) {
            $options = get_option( 'itcry_woo_pay_codepay_settings', array() );
            $key     = isset( $options['codepay_key'] ) ? $options['codepay_key'] : '';
            $id_ok   = ! isset( $params['id'] ) || (string) $params['id'] === (string) ( $options['codepay_id'] ?? '' );

            return ! empty( $key ) && $id_ok && $this->verify_codepay_sign( $params, $key );
        }

        return false;
    }

    private function is_all_virtual( $order ) {
        foreach ($order->get_items() as $item) {
            if ( 'line_item' == $item->get_type() ) {
                $product = $item->get_product();
                if ($product && !$product->is_virtual()) {
                    return false;
                }
            }
        }
        return true;
    }

    private function log_and_die( $message ) {
        if ( function_exists( 'wc_get_logger' ) ) {
            wc_get_logger()->warning( $message, array( 'source' => 'itcry-woo-pay' ) );
        }
        wp_die( 'fail', 'Notify Verification', array( 'response' => 403 ) );
    }
}
