<?php
/**
 * ITCRY WOOPAY - Easypay WeChat Gateway
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class ITCRY_WOOPAY_Gateway_Easypay_WX extends ITCRY_WOOPAY_Abstract_Gateway {

    /**
     * 构造函数
     */
    public function __construct() {
        $this->id                 = 'itcry_woo_pay_easypay_wx';
        $this->gateway_type       = 'easypay';
        $this->icon               = ITCRY_WOOPAY_URL . 'assets/logo/wx-logo.jpg';
        $this->method_title       = __( '易支付 - 微信支付', 'itcry-woo-pay' );
        $this->method_description = __( '使用易支付聚合接口进行微信支付付款。', 'itcry-woo-pay' );

        parent::__construct();

    }

    /**
     * 实现父类中定义的抽象方法，用于生成支付URL
     *
     * @param WC_Order $order
     * @return string
     */
    protected function generate_payment_url( $order ) {
        $options = get_option( 'itcry_woo_pay_easypay_settings', array() );

        $api_url  = isset( $options['easypay_api_url'] ) ? $options['easypay_api_url'] : '';
        $pid      = isset( $options['easypay_id'] ) ? $options['easypay_id'] : '';
        $key      = isset( $options['easypay_key'] ) ? $options['easypay_key'] : '';

        if ( empty( $api_url ) || 'https' !== wp_parse_url( $api_url, PHP_URL_SCHEME ) || empty( $pid ) || empty( $key ) ) {
            $order->add_order_note( __( '易支付设置不完整，无法发起支付。', 'itcry-woo-pay' ) );
            return '';
        }

        $product_name = $this->get_payment_product_name( $order, 'easypay' );
        $type = 'wxpay';
        // 此处type如果删除不传数值 就会跳转到收银台L
        // 不向Easypay发送最终URL，而是发送一个自定义API端点URL。
        $return_url = WC()->api_request_url( 'itcry_woo_pay_easypay_return' );

        $params = array(
            'pid'          => (string) $pid,
            'type'         => $type,
            'out_trade_no' => $order->get_id(),
            'notify_url'   => WC()->api_request_url('itcry_woo_pay_easypay_notify'),
            'return_url'   => $return_url,
            'name'         => $product_name,
            'money'        => wc_format_decimal( $order->get_total(), 2 ),
            'sign_type'    => 'MD5'
        );

        $params['sign'] = $this->generate_easypay_sign( $params, $key );

        $pay_url = rtrim( $api_url, '/' ) . '/submit.php?' . http_build_query( $params );

        $order->add_order_note( sprintf( __( '用户选择了 %s 发起支付。', 'itcry-woo-pay' ), $this->method_title ) );

        return $pay_url;
    }

    private function generate_easypay_sign( $params, $key ) {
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

        return md5( $prestr . $key );
    }
}
