<?php
/**
 * Plugin Name: H2P Deploy
 * Description: Keeps the How2Peptide theme (h2p-v2) in sync with its public GitHub repository. Checks hourly, deploys new builds, health-checks the site and rolls back automatically if it breaks.
 * Version: 1.0.1
 * Author: How2Peptide
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) exit;

define('H2PD_VER', '1.0.1');
define('H2PD_OPT', 'h2pd_settings');
define('H2PD_STATE', 'h2pd_state');
define('H2PD_THEME', 'h2p-v2');          // theme folder that gets replaced
define('H2PD_HOOK', 'h2pd_hourly_check');

/* ---------------- settings & state ---------------- */
function h2pd_settings() {
  return wp_parse_args(get_option(H2PD_OPT, []), ['repo' => '', 'branch' => 'main', 'dir' => 'h2p-v2', 'auto' => 1]);
}
function h2pd_state() {
  return wp_parse_args(get_option(H2PD_STATE, []), ['build' => '', 'commit' => '', 'deployed_at' => 0, 'last_check' => 0, 'last_msg' => '', 'log' => []]);
}
function h2pd_save_state($s) { update_option(H2PD_STATE, $s, false); }
function h2pd_log($msg, $ok = true) {
  $s = h2pd_state();
  array_unshift($s['log'], ['t' => time(), 'ok' => $ok, 'm' => $msg]);
  $s['log'] = array_slice($s['log'], 0, 25);
  $s['last_msg'] = $msg;
  h2pd_save_state($s);
}

/* ---------------- cron ---------------- */
register_activation_hook(__FILE__, function () {
  if (!wp_next_scheduled(H2PD_HOOK)) wp_schedule_event(time() + 300, 'hourly', H2PD_HOOK);
});
register_deactivation_hook(__FILE__, function () { wp_clear_scheduled_hook(H2PD_HOOK); });
add_action(H2PD_HOOK, function () {
  $o = h2pd_settings();
  if (!$o['auto'] || !$o['repo']) return;
  h2pd_check_and_deploy(false);
});

/* ---------------- GitHub ---------------- */
function h2pd_repo_ok($repo) { return (bool) preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~', $repo); }
/** deploy.json at the repo root: {"build":"2.1.4-20261201-1830","version":"2.1.4","commit_note":"..."} */
/** Latest commit SHA on the branch (GitHub API, no token). Falls back to the branch name if the API is unavailable. */
function h2pd_remote_sha() {
  $o = h2pd_settings();
  $r = wp_remote_get('https://api.github.com/repos/' . $o['repo'] . '/commits/' . rawurlencode($o['branch']), ['timeout' => 20, 'headers' => ['Accept' => 'application/vnd.github.sha', 'User-Agent' => 'H2P-Deploy']]);
  if (!is_wp_error($r) && wp_remote_retrieve_response_code($r) === 200) {
    $sha = trim(wp_remote_retrieve_body($r));
    if (preg_match('~^[0-9a-f]{40}$~', $sha)) return $sha;
  }
  return '';
}
function h2pd_remote_manifest() {
  $o = h2pd_settings();
  if (!h2pd_repo_ok($o['repo'])) return new WP_Error('h2pd', 'Repository is not set (owner/name).');
  $sha = h2pd_remote_sha();
  $ref = $sha ?: rawurlencode($o['branch']);
  $url = 'https://raw.githubusercontent.com/' . $o['repo'] . '/' . $ref . '/deploy.json';
  $r = wp_remote_get($url, ['timeout' => 20, 'headers' => ['Cache-Control' => 'no-cache']]);
  if (is_wp_error($r)) return $r;
  if (wp_remote_retrieve_response_code($r) !== 200) return new WP_Error('h2pd', 'Could not read deploy.json (HTTP ' . wp_remote_retrieve_response_code($r) . ').');
  $j = json_decode(wp_remote_retrieve_body($r), true);
  if (!is_array($j) || empty($j['build'])) return new WP_Error('h2pd', 'deploy.json has no "build" value.');
  $j['_sha'] = $sha;
  return $j;
}

/* ---------------- deploy ---------------- */
function h2pd_check_and_deploy($force) {
  $s = h2pd_state(); $s['last_check'] = time(); h2pd_save_state($s);
  $m = h2pd_remote_manifest();
  if (is_wp_error($m)) { h2pd_log('Check failed: ' . $m->get_error_message(), false); return $m; }
  if (!$force && $m['build'] === $s['build']) { $s = h2pd_state(); $s['last_msg'] = 'Up to date (' . $s['build'] . ').'; h2pd_save_state($s); return true; }
  return h2pd_deploy($m);
}

function h2pd_rrmdir($dir) {
  if (!is_dir($dir)) return;
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
  foreach ($it as $f) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
  @rmdir($dir);
}

function h2pd_deploy($m) {
  if (get_transient('h2pd_lock')) return new WP_Error('h2pd', 'A deploy is already running.');
  set_transient('h2pd_lock', 1, 10 * MINUTE_IN_SECONDS);
  try {
    $o = h2pd_settings();
    require_once ABSPATH . 'wp-admin/includes/file.php';
    if (!WP_Filesystem()) throw new Exception('WordPress could not get direct file access.');
    $zipurl = !empty($m['_sha']) ? 'https://codeload.github.com/' . $o['repo'] . '/zip/' . $m['_sha']
                                 : 'https://codeload.github.com/' . $o['repo'] . '/zip/refs/heads/' . rawurlencode($o['branch']);
    $tmp = download_url($zipurl, 120);
    if (is_wp_error($tmp)) throw new Exception('Download failed: ' . $tmp->get_error_message());
    $work = WP_CONTENT_DIR . '/upgrade/h2pd-' . wp_generate_password(8, false);
    wp_mkdir_p($work);
    $u = unzip_file($tmp, $work); @unlink($tmp);
    if (is_wp_error($u)) { h2pd_rrmdir($work); throw new Exception('Unzip failed: ' . $u->get_error_message()); }
    $tops = glob($work . '/*', GLOB_ONLYDIR);
    $src = $tops ? $tops[0] . '/' . trim($o['dir'], '/') : '';
    // validate the build before touching the live theme
    $need = ['style.css', 'functions.php', 'shell.php', 'index.php', 'routes.json', 'assets/app.js', 'assets/app.css', 'header-markup.html', 'footer-markup.html'];
    foreach ($need as $f) { if (!$src || !is_file($src . '/' . $f)) { h2pd_rrmdir($work); throw new Exception('Build is missing ' . $f . '; nothing was changed.'); } }
    if (strpos((string) file_get_contents($src . '/style.css'), 'Theme Name: H2P 2') === false) { h2pd_rrmdir($work); throw new Exception('style.css is not the H2P 2 theme; nothing was changed.'); }
    if (!is_array(json_decode((string) file_get_contents($src . '/routes.json'), true))) { h2pd_rrmdir($work); throw new Exception('routes.json is not valid; nothing was changed.'); }

    $live = get_theme_root() . '/' . H2PD_THEME;
    $backup = WP_CONTENT_DIR . '/h2pd-backup';
    h2pd_rrmdir($backup);
    if (is_dir($live) && !@rename($live, $backup)) { h2pd_rrmdir($work); throw new Exception('Could not move the current theme aside; nothing was changed.'); }
    if (!@rename($src, $live)) {
      if (is_dir($backup)) @rename($backup, $live);
      h2pd_rrmdir($work); throw new Exception('Could not move the new build into place; the previous theme was restored.');
    }
    h2pd_rrmdir($work);
    h2pd_purge_caches();

    // health check: home + one peptide page must return 200 and contain the app shell
    $bad = h2pd_health();
    if ($bad) {
      h2pd_rrmdir($live); @rename($backup, $live); h2pd_purge_caches();
      throw new Exception('Health check failed (' . $bad . '); rolled back to the previous theme.');
    }
    $s = h2pd_state();
    $s['prev_build'] = $s['build'];
    $s['build'] = $m['build']; $s['commit'] = $m['_sha'] ?? ''; $s['deployed_at'] = time();
    h2pd_save_state($s);
    h2pd_log('Deployed ' . $m['build'] . (!empty($m['note']) ? ' — ' . $m['note'] : '') . '.', true);
    delete_transient('h2pd_lock');
    return true;
  } catch (Exception $e) {
    delete_transient('h2pd_lock');
    h2pd_log($e->getMessage(), false);
    return new WP_Error('h2pd', $e->getMessage());
  }
}

function h2pd_health() {
  $routes = json_decode((string) @file_get_contents(get_theme_root() . '/' . H2PD_THEME . '/routes.json'), true) ?: [];
  $paths = ['/'];
  foreach ($routes as $k => $r) { if (strpos($r['path'], '/peptides/') === 0 && $k !== 'peptides') { $paths[] = $r['path']; break; } }
  foreach ($paths as $p) {
    $r = wp_remote_get(home_url($p) . '?h2pd=' . time(), ['timeout' => 25, 'redirection' => 2, 'headers' => ['Cache-Control' => 'no-cache']]);
    if (is_wp_error($r)) { h2pd_log('Note: the server could not load its own pages to double-check the deploy (' . $r->get_error_message() . '). The deploy was kept; check the site.', false); return ''; }
    $code = wp_remote_retrieve_response_code($r);
    $body = wp_remote_retrieve_body($r);
    if ($code !== 200 || strpos($body, 'id="app"') === false || strpos($body, 'h2p-v2/assets/app.js') === false) return $p . ' returned ' . $code;
  }
  return '';
}

function h2pd_purge_caches() {
  if (function_exists('sg_cachepress_purge_cache')) { sg_cachepress_purge_cache(); }
  if (function_exists('wp_cache_flush')) { wp_cache_flush(); }
  if (function_exists('opcache_reset')) { @opcache_reset(); }
}

function h2pd_rollback() {
  $live = get_theme_root() . '/' . H2PD_THEME; $backup = WP_CONTENT_DIR . '/h2pd-backup';
  if (!is_dir($backup)) return new WP_Error('h2pd', 'There is no previous version to roll back to.');
  $tmp = WP_CONTENT_DIR . '/h2pd-swap';
  h2pd_rrmdir($tmp);
  if (!@rename($live, $tmp) || !@rename($backup, $live) || !@rename($tmp, $backup)) return new WP_Error('h2pd', 'Rollback could not swap folders.');
  h2pd_purge_caches();
  $s = h2pd_state(); $cur = $s['build']; $s['build'] = $s['prev_build'] ?? ''; $s['prev_build'] = $cur; $s['deployed_at'] = time(); h2pd_save_state($s);
  h2pd_log('Rolled back to ' . ($s['build'] ?: 'the previous version') . '. Automatic deploys will reinstall the GitHub version at the next hourly check unless you turn them off.', true);
  return true;
}

/* ---------------- admin page: Tools → H2P Deploy ---------------- */
add_action('admin_menu', function () {
  add_management_page('H2P Deploy', 'H2P Deploy', 'manage_options', 'h2p-deploy', 'h2pd_page');
});
add_action('admin_post_h2pd', function () {
  if (!current_user_can('manage_options')) wp_die('Not allowed.');
  check_admin_referer('h2pd');
  $do = sanitize_key($_POST['do'] ?? '');
  if ($do === 'save') {
    $repo = trim(sanitize_text_field(wp_unslash($_POST['repo'] ?? '')));
    $repo = preg_replace('~^https?://github\.com/~i', '', rtrim($repo, '/'));
    update_option(H2PD_OPT, ['repo' => $repo, 'branch' => sanitize_text_field(wp_unslash($_POST['branch'] ?? 'main')) ?: 'main',
      'dir' => sanitize_text_field(wp_unslash($_POST['dir'] ?? 'h2p-v2')) ?: 'h2p-v2', 'auto' => empty($_POST['auto']) ? 0 : 1]);
    h2pd_log('Settings saved.', true);
  } elseif ($do === 'deploy') { h2pd_check_and_deploy(!empty($_POST['force'])); }
  elseif ($do === 'rollback') { $r = h2pd_rollback(); if (is_wp_error($r)) h2pd_log($r->get_error_message(), false); }
  wp_safe_redirect(admin_url('tools.php?page=h2p-deploy')); exit;
});

function h2pd_page() {
  $o = h2pd_settings(); $s = h2pd_state(); $next = wp_next_scheduled(H2PD_HOOK);
  $f = fn($t) => $t ? esc_html(wp_date('j M Y, g:i a', $t)) : '—';
  $theme = wp_get_theme(H2PD_THEME);
  ?>
  <div class="wrap">
    <h1>H2P Deploy</h1>
    <p>Keeps the <strong>H2P 2</strong> theme in sync with GitHub. New builds are checked hourly, validated, installed, health-checked and rolled back automatically if the site doesn't load.</p>
    <table class="widefat striped" style="max-width:820px">
      <tr><th style="width:220px">Live theme version</th><td><?php echo esc_html($theme->get('Version') ?: '—'); ?></td></tr>
      <tr><th>Deployed build</th><td><?php echo esc_html($s['build'] ?: 'none yet (installed manually)'); ?><?php if (!empty($s['commit'])) echo ' <code>' . esc_html(substr($s['commit'], 0, 7)) . '</code>'; ?> <span style="color:#666">· <?php echo $f($s['deployed_at']); ?></span></td></tr>
      <tr><th>Last check</th><td><?php echo $f($s['last_check']); ?> — <?php echo esc_html($s['last_msg']); ?></td></tr>
      <tr><th>Next automatic check</th><td><?php echo $o['auto'] && $o['repo'] ? $f($next) : 'Off'; ?></td></tr>
      <tr><th>Rollback available</th><td><?php echo is_dir(WP_CONTENT_DIR . '/h2pd-backup') ? 'Yes (' . esc_html(!empty($s['prev_build']) ? $s['prev_build'] : 'the version installed before the last deploy') . ')' : 'No'; ?></td></tr>
    </table>

    <h2>Actions</h2>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;margin-right:8px">
      <?php wp_nonce_field('h2pd'); ?><input type="hidden" name="action" value="h2pd"><input type="hidden" name="do" value="deploy">
      <button class="button button-primary" <?php disabled(!$o['repo']); ?>>Check for update now</button>
    </form>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;margin-right:8px">
      <?php wp_nonce_field('h2pd'); ?><input type="hidden" name="action" value="h2pd"><input type="hidden" name="do" value="deploy"><input type="hidden" name="force" value="1">
      <button class="button" <?php disabled(!$o['repo']); ?>>Reinstall latest build</button>
    </form>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block" onsubmit="return confirm('Roll back to the previous theme version?');">
      <?php wp_nonce_field('h2pd'); ?><input type="hidden" name="action" value="h2pd"><input type="hidden" name="do" value="rollback">
      <button class="button" <?php disabled(!is_dir(WP_CONTENT_DIR . '/h2pd-backup')); ?>>Roll back</button>
    </form>

    <h2>Settings</h2>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('h2pd'); ?><input type="hidden" name="action" value="h2pd"><input type="hidden" name="do" value="save">
      <table class="form-table" role="presentation" style="max-width:820px">
        <tr><th><label for="h2pd-repo">GitHub repository</label></th><td><input id="h2pd-repo" name="repo" class="regular-text" placeholder="owner/how2peptide-theme" value="<?php echo esc_attr($o['repo']); ?>"><p class="description">Public repository, as owner/name. No token needed.</p></td></tr>
        <tr><th><label for="h2pd-branch">Branch</label></th><td><input id="h2pd-branch" name="branch" class="regular-text" value="<?php echo esc_attr($o['branch']); ?>"></td></tr>
        <tr><th><label for="h2pd-dir">Theme folder in the repo</label></th><td><input id="h2pd-dir" name="dir" class="regular-text" value="<?php echo esc_attr($o['dir']); ?>"></td></tr>
        <tr><th>Automatic deploys</th><td><label><input type="checkbox" name="auto" value="1" <?php checked($o['auto']); ?>> Check GitHub every hour and install new builds</label></td></tr>
      </table>
      <?php submit_button('Save settings'); ?>
    </form>

    <h2>History</h2>
    <table class="widefat striped" style="max-width:820px"><thead><tr><th style="width:170px">When</th><th>What happened</th></tr></thead><tbody>
      <?php if (!$s['log']) echo '<tr><td colspan="2">Nothing yet.</td></tr>';
      foreach ($s['log'] as $l) printf('<tr><td>%s</td><td style="color:%s">%s</td></tr>', $f($l['t']), $l['ok'] ? 'inherit' : '#b32d2e', esc_html($l['m'])); ?>
    </tbody></table>
  </div>
  <?php
}
