<?php
function apply_bundle_discount_logic() {
    // 1. 设置参数
    $coupon_code     = 'bundle20off';
    $target_category = 'free-match-bundle';
    $min_quantity    = 2;

    // 确保购物车存在且非空
    if ( ! WC()->cart || WC()->cart->is_empty() ) {
        return;
    }

    $category_count = 0;

    // 2. 遍历购物车，统计目标分类下的产品总数
    foreach ( WC()->cart->get_cart() as $cart_item ) {
        $product_id = $cart_item['product_id'];
        if ( has_term( $target_category, 'product_cat', $product_id ) ) {
            $category_count += $cart_item['quantity'];
        }
    }

    // 3. 逻辑判断：如果满足数量则应用，不满足则移除
    $has_coupon = WC()->cart->has_discount( $coupon_code );

    if ( $category_count >= $min_quantity ) {
        if ( ! $has_coupon ) {
            WC()->cart->apply_coupon( $coupon_code );
            wc_print_notice( '已自动为您应用 Bundle 分类满 2 件 8 折优惠！', 'notice' );
        }
    } else {
        if ( $has_coupon ) {
            WC()->cart->remove_coupon( $coupon_code );
            wc_print_notice( '未满足 Bundle 分类满 2 件条件，折扣已移除。', 'notice' );
        }
    }
}
