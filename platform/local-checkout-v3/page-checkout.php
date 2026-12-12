<?php
/** Dedicated Local secure shell; leave order-pay/received and native fallback untouched. */
declare(strict_types=1);
defined('ABSPATH') || exit;
require __DIR__ . '/header-checkout.php';
?>
<main id="main-content" class="byl-content byl-commerce-content">
  <noscript><p><a href="<?php echo esc_url(add_query_arg('byl_native_checkout','1',wc_get_checkout_url())); ?>">Use standard checkout</a></p></noscript>
  <?php while (have_posts()) { the_post(); echo do_shortcode('[woocommerce_checkout]'); } ?>
</main>
<?php require __DIR__ . '/footer-checkout.php'; ?>
