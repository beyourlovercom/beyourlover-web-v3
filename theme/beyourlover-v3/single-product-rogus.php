<?php
declare(strict_types=1);
defined('ABSPATH') || exit;
wp_enqueue_style("byl-rugos-sf036c", get_theme_file_uri("/assets/css/rugos-sf036c.css"), [], filemtime(get_theme_file_path("/assets/css/rugos-sf036c.css")));
wp_enqueue_script("byl-rugos-sf036c", get_theme_file_uri("/assets/js/rugos-sf036c.js"), [], filemtime(get_theme_file_path("/assets/js/rugos-sf036c.js")), true);
if ((int) get_queried_object_id() !== 40396) {
    wc_get_template("single-product.php");
    return;
}
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo("charset"); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class("byl-rugos-landing"); ?>>
<?php wp_body_open(); ?>
<a class="byl-skip-link" href="#main">Skip to content</a>
<?php

while (have_posts()) : the_post();
    global $product;
    if (!$product instanceof WC_Product) { $product = wc_get_product(get_the_ID()); }
    if (!$product instanceof WC_Product) { continue; }
    $gallery = byl_v3_product_gallery($product);
    $primary = byl_v3_product_primary_category($product);
    $display_name = byl_v3_product_display_name($product);
    $subtitle = byl_v3_product_subtitle($product);
    $attributes = byl_v3_product_attributes_html($product);
    $lead = byl_v3_product_lead($product);
    $availability = byl_v3_product_availability_label($product);
?>
<main id="main" class="byl-product-page byl-rugos-landing-main" data-product-id="<?php echo (int)$product->get_id(); ?>">
  <?php get_template_part("template-parts/product/rugos-sf036c"); ?>
  <div class="byl-product-shell rugos-commerce-shell">
    <?php woocommerce_output_all_notices(); ?>
    <section id="rugos-purchase" data-rugos-module="14" class="byl-product-hero" aria-labelledby="byl-product-title">
      <div class="byl-product-gallery" data-byl-product-gallery>
        <?php if ($gallery): $first = $gallery[0]; ?>
          <div class="byl-product-main-media">
            <?php if ($product->is_on_sale()): ?><span class="byl-product-sale-badge">Sale</span><?php endif; ?>            <img class="byl-product-main-image" src="<?php echo esc_url((string)$first['url']); ?>" data-full-src="<?php echo esc_url((string)$first['full_url']); ?>" alt="<?php echo esc_attr((string)($first['alt'] ?: $display_name)); ?>" loading="lazy" decoding="async"<?php if (!empty($first['width']) && !empty($first['height'])): ?> width="<?php echo (int)$first['width']; ?>" height="<?php echo (int)$first['height']; ?>"<?php endif; ?>>
          </div>
          <?php if (count($gallery) > 1): ?>
          <div class="byl-product-thumbs" role="list" aria-label="Product images">
            <?php foreach ($gallery as $index => $item): ?>
              <button type="button" class="byl-product-thumb<?php echo $index === 0 ? ' is-active' : ''; ?>" data-byl-product-thumb data-src="<?php echo esc_url((string)$item['url']); ?>" data-full-src="<?php echo esc_url((string)$item['full_url']); ?>" data-alt="<?php echo esc_attr((string)($item['alt'] ?: $display_name)); ?>" aria-pressed="<?php echo $index === 0 ? 'true' : 'false'; ?>">
                <img src="<?php echo esc_url((string)$item['thumb_url']); ?>" alt="" loading="lazy" decoding="async">
              </button>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        <?php else: ?>
          <div class="byl-product-main-media is-empty"><span>Product image unavailable</span></div>
        <?php endif; ?>
      </div>

      <div class="byl-product-summary">
        <div class="byl-product-eyebrow"><?php echo esc_html($primary instanceof WP_Term ? $primary->name : ($product->get_sku() ?: 'BeYourLover')); ?></div>
        <h1 id="byl-product-title"><?php echo esc_html($display_name); ?></h1>
        <?php if ($subtitle !== ''): ?><p class="byl-product-subtitle"><?php echo esc_html($subtitle); ?></p><?php endif; ?>
        <div class="byl-product-summary-row">
          <?php echo byl_v3_product_rating($product); ?>
          <?php if ($product->get_sku()): ?><span class="byl-product-sku">SKU <?php echo esc_html($product->get_sku()); ?></span><?php endif; ?>
        </div>
        <div class="byl-product-price"><?php echo wp_kses_post($product->get_price_html()); ?></div>        <?php if ($lead !== ''): ?><p class="byl-product-lead"><?php echo esc_html($lead); ?></p><?php endif; ?>
        <div class="byl-product-availability<?php echo $product->is_in_stock() ? ' is-in-stock' : ' is-out'; ?>">
          <span aria-hidden="true"></span><?php echo esc_html($availability); ?>
        </div>

        <div class="byl-product-buybox">
          <?php woocommerce_template_single_add_to_cart(); ?>
          <p class="rugos-cart-link"><a href="<?php echo esc_url(wc_get_cart_url()); ?>">View cart</a></p>
        </div>

        <dl class="byl-product-facts">
          <div><dt>Availability</dt><dd><?php echo esc_html($availability); ?></dd></div>
          <?php if ($product->get_sku()): ?><div><dt>SKU</dt><dd><?php echo esc_html($product->get_sku()); ?></dd></div><?php endif; ?>
          <?php if ($primary instanceof WP_Term): ?><div><dt>Category</dt><dd><a href="<?php echo esc_url((string)get_term_link($primary)); ?>"><?php echo esc_html($primary->name); ?></a></dd></div><?php endif; ?>
        </dl>
        <?php if ($attributes !== ""): ?><div class="byl-product-attributes-native"><?php echo $attributes; ?></div><?php endif; ?>
      </div>
    </section>

    <?php if (shortcode_exists('cusrev_all_reviews')): ?>
    <section id="reviews" data-rugos-module="15" class="byl-product-reviews byl-product-reviews-cusrev" aria-labelledby="byl-product-reviews-title">
      <div class="byl-product-section-heading"><span>Reviews</span><h2 id="byl-product-reviews-title">What customers say</h2></div>
      <div class="byl-product-review-native">
        <?php echo do_shortcode('[cusrev_all_reviews products="current" product_reviews="true" shop_reviews="false" show_summary_bar="true" show_media="true" show_products="false" show_more="5" avatars="initials" add_review="true" schema_markup="false"]'); ?>
      </div>
    </section>
    <?php else: ?>
    <section id="reviews" data-rugos-module="15" class="byl-product-reviews" aria-labelledby="byl-product-reviews-title">
      <div class="byl-product-section-heading"><span>Reviews</span><h2 id="byl-product-reviews-title">What customers say</h2></div>
      <div class="byl-product-review-native"><?php if (comments_open() || $product->get_review_count() > 0) { comments_template(); } else { echo esc_html__("Reviews are currently unavailable.", "beyourlover-v3"); } ?></div>
    </section>
    <?php endif; ?>
  </div>
</main>
<?php
endwhile;
get_footer();
