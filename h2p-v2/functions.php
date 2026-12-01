<?php
/**
 * How2Peptide v2 theme.
 * Serves the How2Peptide app on clean URLs. Each known route outputs a pre-built
 * HTML snapshot (for search engines and no-JS visitors); assets/app.js then makes it interactive.
 * Content lives in assets/app.js + prerender/*.html and is regenerated from the prototype.
 */
if (!defined('ABSPATH')) exit;
define('H2P2_VER', '2.1.3');

add_action('after_setup_theme', function () {
  add_theme_support('title-tag');
  add_theme_support('html5', ['search-form','gallery','caption','style','script']);
});
add_filter('wp_sitemaps_enabled', '__return_false');

function h2p2_routes() {
  static $r = null;
  if ($r === null) { $r = json_decode(file_get_contents(get_stylesheet_directory() . '/routes.json'), true) ?: []; }
  return $r;
}
function h2p2_key_from_path($path) {
  $p = trim($path, '/');
  if ($p === '') return 'home';
  $a = explode('/', $p);
  if ($a[0] === 'peptides') return isset($a[1]) && $a[1] !== '' ? $a[1] : 'peptides';
  if ($a[0] === 'news') return isset($a[1]) && $a[1] !== '' ? 'news/' . $a[1] : 'news';
  return $a[0];
}
function h2p2_current() { global $h2p2_route; return $h2p2_route; }

/* Assets */
add_action('wp_enqueue_scripts', function () {
  $u = get_stylesheet_directory_uri();
  wp_enqueue_style('h2p2-font', 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap', [], null);
  wp_enqueue_style('h2p2-app', $u . '/assets/app.css', [], H2P2_VER);
  wp_enqueue_script('h2p2-app', $u . '/assets/app.js', [], H2P2_VER, true);
  $cur = h2p2_current();
  $cfg = ['log' => $u . '/assets/how2peptide-log.pdf', 'notFound' => ($cur === null), 'static' => (is_string($cur) && strpos($cur, 'wp:') === 0), 'posts' => ((is_string($cur) && ($cur === 'news' || strpos($cur, 'news/') === 0 || strpos($cur, 'wp:') === 0)) ? h2p2_wp_posts() : [])];
  if ($cfg['static']) { $cfg['current'] = $GLOBALS['h2p2_post']->post_name; }
  wp_add_inline_script('h2p2-app', 'window.H2P=' . wp_json_encode($cfg) . ';', 'before');
  foreach (['wp-block-library','wp-block-library-theme','global-styles','classic-theme-styles','woocommerce-general','woocommerce-layout','woocommerce-smallscreen','wc-blocks-style'] as $h) { wp_dequeue_style($h); }
}, 100);
remove_action('wp_head', 'print_emoji_detection_script', 7);
remove_action('wp_print_styles', 'print_emoji_styles');

/* Routing: known app routes render the shell with a 200 */
add_action('template_redirect', function () {
  if (is_admin() || is_feed() || is_robots() || (defined('REST_REQUEST') && REST_REQUEST)) return;
  $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
  $path = '/' . ltrim(substr($path, strlen(rtrim(parse_url(home_url('/'), PHP_URL_PATH), '/'))), '/');
  if ($path === '/sitemap.xml') { h2p2_sitemap(); exit; }
  $legacy = ['/shop' => '/', '/cart' => '/', '/checkout' => '/', '/my-account' => '/', '/blog' => '/news/', '/refund_returns' => '/'];
  $trim = rtrim($path, '/');
  if (isset($legacy[$trim])) { wp_safe_redirect(home_url($legacy[$trim]), 301); exit; }
  $key = h2p2_key_from_path($path);
  $pv = h2p2_preview_post();
  if ($pv) {
    global $h2p2_route;
    $GLOBALS['h2p2_post'] = $pv; $h2p2_route = 'wp:' . $pv->ID;
    status_header(200); nocache_headers();
    include get_stylesheet_directory() . '/shell.php';
    exit;
  }
  $routes = h2p2_routes();
  global $h2p2_route, $wp_query;
  if (isset($routes[$key])) {
    $want = $routes[$key]['path'];
    if ($path !== $want && rtrim($path, '/') === rtrim($want, '/')) { wp_safe_redirect(home_url($want), 301); exit; }
    $h2p2_route = $key;
    if ($wp_query) { $wp_query->is_404 = false; }
    status_header(200);
    include get_stylesheet_directory() . '/shell.php';
    exit;
  }
  $wp = h2p2_match_wp_post($key, $path);
  if ($wp) {
    $GLOBALS['h2p2_post'] = $wp; $h2p2_route = 'wp:' . $wp->ID;
    if ($wp_query) { $wp_query->is_404 = false; }
    status_header(200);
    include get_stylesheet_directory() . '/shell.php';
    exit;
  }
  $h2p2_route = null;
  status_header(404);
  include get_stylesheet_directory() . '/shell.php';
  exit;
}, 1);

/* Title + meta */
add_filter('pre_get_document_title', function ($t) {
  $k = h2p2_current(); $r = h2p2_routes();
  if ($k === null) return 'Page not found · How2Peptide';
  if (is_string($k) && strpos($k, 'wp:') === 0) return wp_strip_all_tags(get_the_title($GLOBALS['h2p2_post'])) . ' · How2Peptide';
  if ($k === 'home') return 'How2Peptide · Peptide information, all in one place';
  if (isset($r[$k])) { $h = $r[$k]['h1'] ?: $r[$k]['title']; return $h . ' · How2Peptide'; }
  return $t;
}, 99);
add_action('wp_head', function () {
  $k = h2p2_current(); $r = h2p2_routes();
  if ($k === null) { echo "<meta name=\"robots\" content=\"noindex\">\n"; return; }
  if (is_string($k) && strpos($k, 'wp:') === 0) {
    $p = $GLOBALS['h2p2_post']; $d = h2p2_post_dek($p); $url = home_url('/news/' . $p->post_name . '/');
    if ($p->post_status !== 'publish') { echo "<meta name=\"robots\" content=\"noindex\">\n"; }
    if ($d) printf("<meta name=\"description\" content=\"%s\">\n", esc_attr(wp_html_excerpt($d, 158, '…')));
    printf("<link rel=\"canonical\" href=\"%s\">\n", esc_url($url));
    printf("<meta property=\"og:site_name\" content=\"How2Peptide\">\n<meta property=\"og:type\" content=\"article\">\n<meta property=\"og:title\" content=\"%s\">\n<meta property=\"og:url\" content=\"%s\">\n", esc_attr(wp_get_document_title()), esc_url($url));
    if ($d) printf("<meta property=\"og:description\" content=\"%s\">\n", esc_attr(wp_html_excerpt($d, 200, '…')));
    return;
  }
  $d = $r[$k]['desc'] ?? ''; $url = home_url($r[$k]['path']);
  $title = wp_get_document_title();
  if ($d) printf("<meta name=\"description\" content=\"%s\">\n", esc_attr($d));
  printf("<link rel=\"canonical\" href=\"%s\">\n", esc_url($url));
  printf("<meta property=\"og:site_name\" content=\"How2Peptide\">\n<meta property=\"og:type\" content=\"%s\">\n<meta property=\"og:title\" content=\"%s\">\n<meta property=\"og:url\" content=\"%s\">\n", strpos($k,'news/')===0?'article':'website', esc_attr($title), esc_url($url));
  if ($d) printf("<meta property=\"og:description\" content=\"%s\">\n", esc_attr($d));
}, 1);
remove_action('wp_head', 'rel_canonical');

function h2p2_sitemap() {
  status_header(200); header('Content-Type: application/xml; charset=UTF-8');
  echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
  foreach (h2p2_routes() as $k => $r) { echo '<url><loc>' . esc_url(home_url($r['path'])) . "</loc></url>\n"; }
  foreach (h2p2_wp_posts() as $p) { echo '<url><loc>' . esc_url(home_url('/news/' . $p['slug'] . '/')) . "</loc></url>\n"; }
  echo '</urlset>';
}
add_filter('robots_txt', function ($o) { return $o . "\nSitemap: " . home_url('/sitemap.xml') . "\n"; });


/* ---------- WordPress posts on the News page (v2.1.0) ----------
 * Posts written in Posts > Add New appear on /news/ and at /news/<slug>/ in the same
 * article layout as the built-in articles. Category: News, Explainer or Guide (default News).
 * Summary line = the post's Excerpt. Sources = a heading "References" (or "Sources") followed
 * by a numbered list at the end of the post; [1], [2]… in the text link to them.
 * End a source line with (Study), (Regulator), (FDA label), (Provider) or (Reference) to tag it.
 */
add_action('init', function () {
  if (get_option('h2p2_cats_v1')) return;
  foreach (['News', 'Explainer', 'Guide'] as $c) { if (!term_exists($c, 'category')) wp_insert_term($c, 'category'); }
  update_option('h2p2_cats_v1', 1);
});
add_filter('post_link', function ($url, $post) {
  if ($post->post_type === 'post' && $post->post_status === 'publish' && $post->post_name !== '') return home_url('/news/' . $post->post_name . '/');
  return $url;
}, 10, 2);
function h2p2_post_cat($p) {
  foreach (get_the_category($p->ID) as $t) { if (in_array($t->name, ['News', 'Explainer', 'Guide'], true)) return $t->name; }
  return 'News';
}
function h2p2_post_dek($p) {
  $e = has_excerpt($p) ? $p->post_excerpt : wp_trim_words(strip_shortcodes($p->post_content), 30, '…');
  return trim(wp_strip_all_tags($e));
}
function h2p2_post_read($p) {
  $w = str_word_count(wp_strip_all_tags(strip_shortcodes($p->post_content)));
  return max(1, (int) round($w / 220)) . ' min';
}
function h2p2_wp_posts() {
  static $out = null; if ($out !== null) return $out; $out = [];
  $builtin = array_keys(h2p2_routes());
  foreach (get_posts(['post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 100]) as $p) {
    if (in_array('news/' . $p->post_name, $builtin, true)) continue;
    $out[] = ['slug' => $p->post_name, 'title' => wp_strip_all_tags(get_the_title($p)), 'date' => get_the_date('Y-m-d', $p),
      'cat' => h2p2_post_cat($p), 'dek' => h2p2_post_dek($p), 'read' => h2p2_post_read($p), 'wp' => true];
  }
  return $out;
}
function h2p2_match_wp_post($key, $path) {
  if (strpos($key, 'news/') !== 0) return null;
  $slug = sanitize_title(substr($key, 5)); if ($slug === '') return null;
  $r = get_posts(['name' => $slug, 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 1]);
  if (!$r) return null;
  $want = '/news/' . $r[0]->post_name . '/';
  if ($path !== $want && empty($_GET['preview'])) { wp_safe_redirect(home_url($want), 301); exit; }
  if (!empty($_GET['preview']) && current_user_can('edit_post', $r[0]->ID)) { $a = wp_get_post_autosave($r[0]->ID); if ($a) { $r[0]->post_content = $a->post_content; $r[0]->post_title = $a->post_title; $r[0]->post_excerpt = $a->post_excerpt; } }
  return $r[0];
}
function h2p2_preview_post() {
  if (empty($_GET['preview'])) return null;
  $id = isset($_GET['p']) ? (int) $_GET['p'] : (isset($_GET['preview_id']) ? (int) $_GET['preview_id'] : 0);
  if (!$id || !current_user_can('edit_post', $id)) return null;
  $p = get_post($id); if (!$p || $p->post_type !== 'post') return null;
  $a = wp_get_post_autosave($id); if ($a) { $p->post_content = $a->post_content; $p->post_title = $a->post_title; $p->post_excerpt = $a->post_excerpt; }
  if ($p->post_name === '') $p->post_name = sanitize_title($p->post_title);
  return $p;
}
function h2p2_tier($label) {
  $l = strtolower(trim($label));
  $map = ['study' => ['trial', 'Clinical study'], 'clinical study' => ['trial', 'Clinical study'], 'regulator' => ['reg', 'Regulator'], 'regulatory' => ['reg', 'Regulator'],
    'fda label' => ['label', 'FDA / manufacturer label'], 'label' => ['label', 'FDA / manufacturer label'], 'provider' => ['provider', 'Provider protocol'],
    'reference' => ['ref', 'Reference / summary'], 'ref' => ['ref', 'Reference / summary']];
  return $map[$l] ?? null;
}
function h2p2_render_post($p) {
  $content = apply_filters('the_content', $p->post_content);
  $refs = [];
  if (preg_match_all('~<h[2-4][^>]*>\s*(?:<[^>]+>\s*)*(References|Sources)\s*(?:<[^>]+>\s*)*</h[2-4]>\s*(?:<!--[^>]*-->\s*)*(<(ol|ul)\b[^>]*>(.*?)</\3>)~is', $content, $mm, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
    $m = end($mm);
    preg_match_all('~<li\b[^>]*>(.*?)</li>~is', $m[4][0], $lis);
    $refs = $lis[1];
    $content = substr($content, 0, $m[0][1]) . substr($content, $m[0][1] + strlen($m[0][0]));
  }
  $n = count($refs);
  $content = preg_replace_callback('~\[(\d{1,3})\](?![^<]*>)~', function ($x) use ($n) {
    $i = (int) $x[1]; if ($i < 1 || $i > $n) return $x[0];
    return '<button type="button" class="ref" data-ref="' . $i . '" aria-label="Source ' . $i . '">[' . $i . ']</button>';
  }, $content);
  $items = '';
  foreach ($refs as $i => $li) {
    $tier = null;
    if (preg_match('~\(\s*(Study|Clinical study|Regulator|Regulatory|FDA label|Label|Provider|Reference|Ref)\s*\)\s*\.?\s*$~i', wp_strip_all_tags($li), $t)) {
      $tier = h2p2_tier($t[1]);
      $li = preg_replace('~\(\s*' . preg_quote($t[1], '~') . '\s*\)\s*\.?\s*(</[^>]+>\s*)*$~i', '$1', $li);
    }
    $title = ''; $url = ''; $pub = '';
    if (preg_match('~<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>~is', $li, $a)) {
      $url = $a[1]; $title = trim(wp_strip_all_tags($a[2]));
      $pub = trim(wp_strip_all_tags(str_replace($a[0], ' ', $li)), " \t\n\r\0\x0B.,;:–—-");
    } else { $title = trim(wp_strip_all_tags($li)); }
    $k = $i + 1;
    $items .= '<li id="src-' . $k . '"><span class="n">' . $k . '</span><span>'
      . ($url ? '<a href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html($title) . '</a>' : esc_html($title))
      . ($pub !== '' ? '<span class="pub">' . esc_html($pub) . '</span>' : '') . '</span>'
      . ($tier ? '<span class="src ' . $tier[0] . '">' . esc_html($tier[1]) . '</span>' : '') . '</li>';
  }
  $date = get_the_date('j M Y', $p);
  $cal = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M3 10h18M8 3v4M16 3v4"></path></svg>';
  $link = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"></path><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"></path></svg>';
  $title = esc_html(wp_strip_all_tags(get_the_title($p)));
  $dek = has_excerpt($p) ? esc_html(wp_strip_all_tags($p->post_excerpt)) : '';
  $o = '<div class="crumbrow"><nav class="crumbs" aria-label="Breadcrumb"><a href="' . esc_url(home_url('/')) . '">Home</a><span class="sep">›</span><a href="' . esc_url(home_url('/news/')) . '">News</a><span class="sep">›</span><span aria-current="page">' . $title . '</span></nav></div>';
  $o .= '<article class="narticle"><header class="phead"><div class="eyebrow"><span class="dash" aria-hidden="true"></span>' . esc_html(h2p2_post_cat($p)) . '</div><h1>' . $title . '</h1>'
    . ($dek ? '<p class="lead">' . $dek . '</p>' : '')
    . '<p class="statline">' . $cal . '<span>' . esc_html($date) . '</span><span class="muted">· ' . esc_html(h2p2_post_read($p)) . ' read</span>'
    . ($n ? '<span class="muted">· ' . $n . ' sources</span>' : '') . '</p></header>';
  $o .= '<div class="card raised prose nbody">' . $content
    . '<p class="basis" style="margin-top:18px">How2Peptide reports what sources say. This is not medical advice and not a recommendation to use any product. Talk to a licensed clinician before starting, stopping or changing any medication.</p></div>';
  if ($n) $o .= '<section class="card raised" style="margin-top:18px" id="sec-refs"><div class="sec-h"><span class="ibadge sm">' . $link . '</span><h2>References</h2></div><ol class="srclist">' . $items . '</ol></section>';
  $o .= '<div id="h2p-more"></div></article>';
  return $o;
}

/* ---------- Author privacy (re-implemented in v2.1.2; first built as 2.1.1, never deployed) ----------
 * Logged-out visitors can't list users through the REST API, author archives redirect home,
 * and feeds/oEmbed show "How2Peptide" instead of a user's display name.
 */
add_filter('rest_endpoints', function ($e) {
  if (is_user_logged_in()) return $e;
  foreach (array_keys($e) as $route) { if (strpos($route, '/wp/v2/users') === 0) unset($e[$route]); }
  return $e;
});
add_filter('rest_prepare_post', function ($r) {
  if (!is_user_logged_in()) { $r->remove_link('author'); $d = $r->get_data(); unset($d['author']); $r->set_data($d); }
  return $r;
});
add_action('template_redirect', function () {
  if (is_admin()) return;
  $path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
  if (isset($_GET['author']) || is_author() || preg_match('~/author(/|$)~', $path)) { wp_safe_redirect(home_url('/'), 301); exit; }
}, 0);
add_filter('the_author', function ($a) { return is_feed() ? 'How2Peptide' : $a; });
add_filter('oembed_response_data', function ($d) { $d['author_name'] = 'How2Peptide'; $d['author_url'] = home_url('/'); return $d; });
add_filter('wp_sitemaps_add_provider', function ($p, $name) { return $name === 'users' ? false : $p; }, 10, 2);
