<?php
/* Vorübergehende Fehlersuche: zeigt, was ein angemeldeter Administrator beim Aufruf der Website sieht.
   Nur für Administratoren über die Schnittstelle erreichbar; die dafür erzeugte Sitzung wird sofort wieder gelöscht. */
if (!defined('ABSPATH')) exit;

add_action('rest_api_init', function () {
	register_rest_route('oleg/v1', '/pruefen', [
		'methods' => 'GET',
		'permission_callback' => function () { return current_user_can('manage_options'); },
		'callback' => 'od_pruefen',
	]);
});
function od_pruefen(WP_REST_Request $req) {
	$uid = get_current_user_id();
	$ablauf = time() + 600;
	$tokens = WP_Session_Tokens::get_instance($uid);
	$tok = $tokens->create($ablauf);
	$basis = [
		new WP_Http_Cookie(['name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie($uid, $ablauf, 'logged_in', $tok)]),
		new WP_Http_Cookie(['name' => SECURE_AUTH_COOKIE, 'value' => wp_generate_auth_cookie($uid, $ablauf, 'secure_auth', $tok)]),
		new WP_Http_Cookie(['name' => AUTH_COOKIE, 'value' => wp_generate_auth_cookie($uid, $ablauf, 'auth', $tok)]),
	];
	$einzel = (string) $req->get_param('url');
	$ziele = $einzel !== '' ? [[$einzel, (bool) $req->get_param('bearbeiten')]] : [
		['/', false], ['/', true], ['/?od-bearbeiten=1', false], ['/?od-bearbeiten=0', true], ['/bearbeiten/', false],
		['/wp-admin/', false], ['/wp-admin/admin.php?page=od-website', false], ['/wp-admin/admin.php?page=od-fotos', false],
		['/wp-admin/admin.php?page=od-texte', false], ['/wp-admin/edit.php?post_type=page', false],
		['/wp-admin/post.php?post=7&action=edit', false], ['/wp-admin/themes.php', false], ['/wp-admin/plugins.php', false],
	];
	$aus = [];
	foreach ($ziele as $z) {
		$c = $basis;
		if ($z[1]) $c[] = new WP_Http_Cookie(['name' => 'od_bearbeiten', 'value' => '1']);
		$t0 = microtime(true);
		$r = wp_remote_get(home_url($z[0]), ['cookies' => $c, 'redirection' => 0, 'timeout' => 30, 'sslverify' => false, 'headers' => ['Cache-Control' => 'no-cache']]);
		$e = ['url' => $z[0], 'bearbeiten_cookie' => $z[1], 'ms' => (int) ((microtime(true) - $t0) * 1000)];
		if (is_wp_error($r)) { $e['fehler'] = $r->get_error_message(); $aus[] = $e; continue; }
		$b = wp_remote_retrieve_body($r);
		$e['code'] = wp_remote_retrieve_response_code($r);
		$e['location'] = wp_remote_retrieve_header($r, 'location');
		$e['bytes'] = strlen($b);
		$e['title'] = preg_match('~<title[^>]*>(.*?)</title>~s', $b, $m) ? trim(wp_strip_all_tags($m[1])) : '';
		$e['adminbar'] = strpos($b, 'id="wpadminbar"') !== false;
		$e['editor'] = strpos($b, 'editor.js') !== false;
		$treffer = [];
		if (preg_match_all('~(kritischer Fehler|critical error|Fatal error|Parse error|Warning</b>|Warning:|Notice:|Deprecated:|Uncaught)[^\n<]{0,300}~i', $b, $mm)) $treffer = array_slice(array_unique($mm[0]), 0, 8);
		$e['treffer'] = $treffer;
		$e['ende'] = substr(preg_replace('~\s+~', ' ', $b), -200);
		if ($einzel !== '') $e['html'] = $b;
		$aus[] = $e;
	}
	$tokens->destroy($tok);
	$err = error_get_last();
	return ['user' => wp_get_current_user()->user_login, 'php' => PHP_VERSION, 'wp' => get_bloginfo('version'), 'theme' => OD_VERSION, 'letzter_php_fehler' => $err, 'ergebnisse' => $aus,
		'pausiert' => get_option(($GLOBALS['wpdb']->get_blog_prefix()) . 'paused_extensions'), 'wiederherstellung' => (bool) get_option('recovery_keys')];
}
