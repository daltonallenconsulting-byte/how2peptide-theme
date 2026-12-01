<?php
/* All front-end requests are handled in functions.php (template_redirect). */
if (!defined('ABSPATH')) exit;
$GLOBALS['h2p2_route'] = null;
status_header(404);
include __DIR__ . '/shell.php';
