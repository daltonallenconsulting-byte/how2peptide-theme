<?php if (!defined('ABSPATH')) exit;
$h2p2_key = h2p2_current();
$h2p2_dir = get_stylesheet_directory();
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<?php wp_head(); ?>
</head>
<body <?php body_class('h2p2'); ?>>
<?php wp_body_open(); ?>
<?php readfile($h2p2_dir . '/header-markup.html'); ?>

<main class="wrap" id="app"><?php
if (is_string($h2p2_key) && strpos($h2p2_key, 'wp:') === 0) {
  echo h2p2_render_post($GLOBALS['h2p2_post']);
} elseif ($h2p2_key !== null) {
  $f = $h2p2_dir . '/prerender/' . str_replace('/', '__', $h2p2_key) . '.html';
  if (is_readable($f)) readfile($f);
} else { ?>
  <div class="prose" style="margin:48px auto;max-width:640px;text-align:center">
    <h1 style="font-size:clamp(2rem,4vw,2.75rem)">Page not found</h1>
    <p>That page doesn't exist or has moved. Try the <a href="<?php echo esc_url(home_url('/peptides/')); ?>">peptide library</a> or go back to the <a href="<?php echo esc_url(home_url('/')); ?>">home page</a>.</p>
  </div>
<?php } ?></main>

<?php readfile($h2p2_dir . '/footer-markup.html'); ?>
<?php wp_footer(); ?>
</body>
</html>
