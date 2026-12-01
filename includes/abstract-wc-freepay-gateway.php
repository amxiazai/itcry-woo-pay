<?php
/**
 * ITCRY WOOPAY 抽象支付网关类
 *
 * @package ITCRY-WOOPAY/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

abstract class ITCRY_WOOPAY_Abstract_Gateway extends WC_Payment_Gateway {

    /**
     * 网关类型 (codepay 或 easypay)
     * @var string
     */
    protected $gateway_type;

    /**
     * 构造函数
     */
    public function __construct() {
        $this->has_fields = false;
        
        // 初始化后台设置表单字段
        $this->init_form_fields();

        // 加载此网关自身的基础设置 (enabled, title, description)
        $this->init_settings();

        // 定义用户在结账时看到的属性
        $this->title       = $this->get_option( 'title' );
        $this->description = $this->get_option( 'description' );
        
        // 为后台的保存操作添加钩子
        add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
    }

    /**
     * 初始化后台设置的表单字段
     * 这是所有子网关通用的
     */
    public function init_form_fields() {
        $this->form_fields = array(
            'enabled'     => array(
                'title'   => __( 'Enable/Disable', 'woocommerce' ),
                'type'    => 'checkbox',
                'label'   => sprintf( __( '启用 %s', 'itcry-woo-pay' ), $this->method_title ),
                'default' => 'no',
            ),
            'title'       => array(
                'title'       => __( 'Title', 'woocommerce' ),
                'type'        => 'text',
                'description' => __( 'This controls the title which the user sees during checkout.', 'woocommerce' ),
                'default'     => $this->method_title,
                'desc_tip'    => true,
            ),
            'description' => array(
                'title'       => __( 'Description', 'woocommerce' ),
                'type'        => 'textarea',
                'description' => __( 'This controls the description which the user sees during checkout.', 'woocommerce' ),
                'default'     => sprintf( __( '使用 %s 付款。', 'itcry-woo-pay' ), $this->method_title ),
                'desc_tip'    => true,
            ),
        );
    }

    /**
     * 处理支付的核心方法
     *
     * @param int $order_id
     * @return array
     */
    public function process_payment( $order_id ) {
        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            wc_add_notice( __( '无法找到订单，支付失败。', 'itcry-woo-pay' ), 'error' );
            return array( 'result' => 'failure' );
        }

        // 支付平台的return_url通常不能安全携带额外查询参数。
        // 将订单标识保存在当前WooCommerce客户会话中，支付返回时再进行匹配。
        if ( WC()->session ) {
            WC()->session->set( 'itcry_woo_pay_return_order_id', $order->get_id() );
            WC()->session->set( 'itcry_woo_pay_return_order_key', $order->get_order_key() );
        }

        // 调用由子类实现的、用于生成支付URL的抽象方法
        $redirect_url = $this->generate_payment_url( $order );

        if ( empty( $redirect_url ) ) {
            wc_add_notice( __( '生成支付链接失败，请联系网站管理员。', 'itcry-woo-pay' ), 'error' );
            return array( 'result' => 'failure' );
        }
        
        // 清空购物车
        WC()->cart->empty_cart();
        
        // 重定向到支付网关
        return array(
            'result'   => 'success',
            'redirect' => $redirect_url,
        );
    }

    /**
     * 获取提交给支付平台的商品名称。
     * 每个平台可独立选择真实订单商品名或后台配置的固定名称。
     *
     * @param WC_Order $order        WooCommerce订单。
     * @param string   $gateway_type codepay或easypay。
     * @return string
     */
    protected function get_payment_product_name( $order, $gateway_type ) {
        $option_name = 'itcry_woo_pay_' . $gateway_type . '_settings';
        $options     = get_option( $option_name, array() );
        $mode        = isset( $options[ $gateway_type . '_product_name_mode' ] )
            ? $options[ $gateway_type . '_product_name_mode' ]
            : 'real';
        $name        = '';

        if ( 'custom' === $mode ) {
            $name = isset( $options[ $gateway_type . '_custom_product_name' ] )
                ? $options[ $gateway_type . '_custom_product_name' ]
                : '';
        }

        if ( '' === trim( (string) $name ) ) {
            $item_names = array();
            foreach ( $order->get_items() as $item ) {
                if ( 'line_item' === $item->get_type() ) {
                    $item_names[] = $item->get_name();
                }
            }
            $name = implode( ', ', $item_names );
        }

        $name = trim( wp_strip_all_tags( (string) $name ) );
        if ( '' === $name ) {
            $name = sprintf( 'Order #%s', $order->get_order_number() );
        }

        // 40个UTF-8字符可兼容易支付127字节及码支付100字符的常见限制。
        return wc_trim_string( $name, 40, '' );
    }

    /**
     * 生成支付链接 (抽象方法)
     *
     * 这个方法必须由每一个具体的支付网关子类来实现，
     * 因为Codepay和Easypay的链接生成逻辑不同。
     *
     * @param WC_Order $order
     * @return string
     */
    protected abstract function generate_payment_url( $order );
}
