1./www/wwwroot/www_cmlink_uk/wp-content/plugins/itcry-woo-pay-main/includes/gateways 复制里面的任意易支付的一个方法
修改第10行方法class ITCRY_WOOPAY_Gateway_Easypay_ZFB  ZFB改成你新增的方法名 后面的也跟这个方法名一致
修改16行支付方法代码 $this->id                 = 'itcry_woo_pay_easypay_zfb';zfb改成你的方法名，记住必须一致，等下还要用这个方法名去改其他地方 改18行logo logo尺寸172*64
再修改第46行的type类型 这个类型给你易支付支付平台后台的类型保持一致 跟方法名也一致 方法名也用这个
19 20行的文字修改成你自己新加的方法名称


/www/wwwroot/www_cmlink_uk/wp-content/plugins/itcry-woo-pay-main 主文件第107行 注册一下你新加的方法名 （复制 修改下尾部方法名即可）
