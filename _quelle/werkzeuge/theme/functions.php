<?php
/**
 * Oleg Dorn – Theme-Funktionen
 * Der Inhalt der Startseite steht als HTML-Block in der WordPress-Seite „Startseite“.
 * Gestaltung, Schriften, Bilder und Skripte liefert das Theme selbst (keine externen Dienste).
 */
defined('ABSPATH') || exit;
define('OD_VERSION', '{{VERSION}}');
define('OD_TITEL', '{{TITEL}}');
define('OD_BESCHREIBUNG', '{{BESCHREIBUNG}}');
define('OD_REPO_RAW', 'https://raw.githubusercontent.com/xcryzuz19/oleg-dorn-entwurf/');

add_action('after_setup_theme', function () {
	add_theme_support('title-tag');
	add_theme_support('html5', ['search-form', 'gallery', 'caption', 'style', 'script']);
});

/* Aufräumen im Kopfbereich */
remove_action('wp_head', 'print_emoji_detection_script', 7);
remove_action('wp_print_styles', 'print_emoji_styles');
remove_action('wp_head', 'wp_generator');
remove_action('wp_head', 'rsd_link');
remove_action('wp_head', 'wlwmanifest_link');
remove_action('wp_head', 'wp_shortlink_wp_head');
remove_action('wp_head', 'feed_links', 2);
remove_action('wp_head', 'feed_links_extra', 3);
add_filter('comments_open', '__return_false');
add_filter('pings_open', '__return_false');

/* Inhalt der Startseite: HTML-Block der als Startseite gewählten Seite,
   mit den auf der Website geänderten Texten und Fotos (siehe bearbeiten.php) */
function od_startinhalt() {
	static $h = false;
	if ($h !== false) return $h;
	$h = null;
	if (!is_front_page() || !is_page()) return $h;
	$c = get_post_field('post_content', get_queried_object_id());
	if ($c && strpos(ltrim($c), '<!-- wp:html -->') === 0) {
		$h = preg_replace(['/^\s*<!-- wp:html -->\s*/', '/\s*<!-- \/wp:html -->\s*$/'], '', $c);
		$h = od_fotos_einsetzen(od_texte_einsetzen($h));
	}
	return $h;
}

/* Seitentitel */
add_filter('pre_get_document_title', function ($t) {
	return od_startinhalt() !== null ? OD_TITEL : $t;
});

/* Beschreibung, Vorschau für WhatsApp & Co., Icon, Hero-Bild vorladen */
add_action('wp_head', function () {
	$a = get_template_directory_uri() . '/assets/';
	echo '<link rel="icon" href="' . esc_url($a . 'logo/varianten/icon-dunkel.svg') . '" type="image/svg+xml">' . "\n";
	echo '<link rel="preload" href="' . esc_url($a . 'fonts/mona-sans-latin.woff2') . '" as="font" type="font/woff2" crossorigin>' . "\n";
	echo '<meta name="theme-color" content="#000000">' . "\n";
	if (od_startinhalt() === null) return;
	$url = home_url('/');
	echo '<meta name="description" content="' . esc_attr(OD_BESCHREIBUNG) . '">' . "\n";
	echo '<meta property="og:type" content="website">' . "\n";
	echo '<meta property="og:locale" content="de_DE">' . "\n";
	echo '<meta property="og:site_name" content="Oleg Dorn">' . "\n";
	echo '<meta property="og:url" content="' . esc_url($url) . '">' . "\n";
	echo '<meta property="og:title" content="' . esc_attr(OD_TITEL) . '">' . "\n";
	echo '<meta property="og:description" content="' . esc_attr(OD_BESCHREIBUNG) . '">' . "\n";
	echo '<meta property="og:image" content="' . esc_url($a . 'og-image.jpg') . '"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:image:alt" content="Oleg Dorn: Gebaut, wie geplant.">' . "\n";
	echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
	$ld = @file_get_contents(__DIR__ . '/inc/ld.json');
	if ($ld) echo '<script type="application/ld+json">' . $ld . '</script>' . "\n";
	$hero = od_foto_eigen('hero');   // ausgetauschtes Startbild statt des mitgelieferten vorladen
	if ($hero) echo '<link rel="preload" as="image" href="' . esc_url($hero['src']) . '"' . ($hero['srcset'] ? ' imagesrcset="' . esc_attr($hero['srcset']) . '" imagesizes="100vw"' : '') . ' fetchpriority="high">' . "\n";
	else {{PRELOAD}}
}, 1);

/* Gestaltung und Skripte */
add_action('wp_enqueue_scripts', function () {
	$a = get_template_directory_uri() . '/assets/';
	wp_enqueue_style('oleg-dorn', $a . 'site.css', [], OD_VERSION);
	if (od_startinhalt() === null) return;
	wp_enqueue_script('gsap', $a . 'lib/gsap.min.js', [], '3.13.0', true);
	wp_enqueue_script('gsap-scrolltrigger', $a . 'lib/ScrollTrigger.min.js', ['gsap'], '3.13.0', true);
	wp_enqueue_script('lenis', $a . 'lib/lenis.min.js', [], '1.1.13', true);
	wp_enqueue_script('oleg-dorn', $a . 'site.js', ['gsap', 'gsap-scrolltrigger', 'lenis'], OD_VERSION, true);
	$od = ['rest' => rest_url('oleg/v1/anfrage'), 'ts' => time()];
	if (od_bearbeiten_aktiv()) $od['bearbeiten'] = true;   // Seite ruhig darstellen (keine Scroll-Effekte)
	wp_add_inline_script('oleg-dorn', 'window.OD=' . wp_json_encode($od) . ';', 'before');
	foreach (['wp-block-library', 'wp-block-library-theme', 'global-styles', 'classic-theme-styles'] as $h) wp_dequeue_style($h);
}, 20);

/* Kontaktformular: Anfrage per E-Mail (Empfänger unter Einstellungen → Allgemein) */
add_action('rest_api_init', function () {
	register_rest_route('oleg/v1', '/anfrage', [
		'methods' => 'POST',
		'permission_callback' => '__return_true',
		'callback' => 'od_anfrage',
	]);
});
function od_anfrage(WP_REST_Request $req) {
	$p = $req->get_body_params();
	$ok = new WP_REST_Response(['ok' => true], 200);
	if (!empty($p['website'])) return $ok;                                       // Spam-Falle
	$ts = isset($p['ts']) ? (int) $p['ts'] : 0;
	if (!$ts) return new WP_Error('od_alt', 'Bitte laden Sie die Seite neu und senden Sie die Anfrage noch einmal.', ['status' => 400]);
	if (time() - $ts < 3) return $ok;                                            // zu schnell ausgefüllt
	$ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
	$key = 'od_rl_' . substr(hash_hmac('sha256', $ip, wp_salt('nonce')), 0, 32);   // nicht rückrechenbar
	$n = (int) get_transient($key);
	if ($n >= 6) return new WP_Error('od_limit', 'Es wurden in kurzer Zeit zu viele Anfragen gesendet.', ['status' => 429]);

	$name = sanitize_text_field(isset($p['name']) ? $p['name'] : '');
	$email = sanitize_email(isset($p['email']) ? $p['email'] : '');
	$msg = sanitize_textarea_field(isset($p['nachricht']) ? $p['nachricht'] : '');
	$tel = sanitize_text_field(isset($p['telefon']) ? $p['telefon'] : '');
	$art = sanitize_text_field(isset($p['art']) ? $p['art'] : '');
	if (!$name || !is_email($email) || !$msg) return new WP_Error('od_felder', 'Bitte Name, gültige E-Mail und Nachricht angeben.', ['status' => 400]);
	if (empty($p['einwilligung'])) return new WP_Error('od_einwilligung', 'Bitte bestätigen Sie die Einwilligung.', ['status' => 400]);

	$to = get_option('od_mail_to') ?: get_option('admin_email');
	$subject = 'Website-Anfrage' . ($art ? ': ' . $art : '') . ' – ' . $name;
	$body = 'Neue Anfrage über ' . wp_parse_url(home_url(), PHP_URL_HOST) . "\n\n"
		. 'Worum geht es: ' . ($art ?: '–') . "\nName:     $name\nE-Mail:   $email\nTelefon:  " . ($tel ?: '–') . "\n\n"
		. "Nachricht:\n$msg\n\n"
		. "Einwilligung Datenschutz: ja\nGesendet: " . wp_date('d.m.Y H:i') . " Uhr\n";
	$headers = ['Content-Type: text/plain; charset=UTF-8', 'Reply-To: ' . str_replace(['<', '>', '"', ',', "\n", "\r"], '', $name) . ' <' . $email . '>'];
	$sent = wp_mail($to, $subject, $body, $headers);
	set_transient($key, $n + 1, HOUR_IN_SECONDS);
	if (!$sent) return new WP_Error('od_mail', 'Die Anfrage konnte gerade nicht gesendet werden.', ['status' => 500]);
	return $ok;
}

/* Empfänger der Anfragen: Einstellungen → Allgemein */
add_action('init', function () {
	register_setting('general', 'od_mail_to', ['type' => 'string', 'default' => '', 'show_in_rest' => true, 'sanitize_callback' => 'sanitize_email']);
});
add_action('admin_init', function () {
	add_settings_field('od_mail_to', 'Anfragen der Website an', function () {
		echo '<input type="email" name="od_mail_to" value="' . esc_attr(get_option('od_mail_to')) . '" class="regular-text" placeholder="' . esc_attr(get_option('admin_email')) . '">';
		echo '<p class="description">Leer lassen, um die Administrator-E-Mail-Adresse zu verwenden.</p>';
	}, 'general');
});

/* Beim ersten Aktivieren: sprechende Adressen und bis zur Freigabe für Suchmaschinen gesperrt */
add_action('after_switch_theme', function () {
	update_option('permalink_structure', '/%postname%/');
	if (!get_option('od_eingerichtet')) {
		update_option('blog_public', 0);
		update_option('od_eingerichtet', 1);
	}
	flush_rewrite_rules();
});

/* Angemeldet mit Admin-Leiste: Navigation darunter */
add_action('wp_head', function () {
	if (is_admin_bar_showing()) echo '<style>body.admin-bar .nav{top:32px}@media (max-width:782px){body.admin-bar .nav{top:46px}}</style>' . "\n";
}, 99);

/* Theme-Aktualisierung aus dem GitHub-Repository (nur für Administratoren, mit Prüfsumme) */
add_action('rest_api_init', function () {
	register_rest_route('oleg/v1', '/update', [
		'methods' => 'POST',
		'permission_callback' => function () { return current_user_can('update_themes') && current_user_can('install_themes'); },
		'callback' => 'od_self_update',
	]);
});
function od_self_update(WP_REST_Request $req) {
	$sha = strtolower((string) $req->get_param('sha256'));
	if (!preg_match('/^[a-f0-9]{64}$/', $sha)) return new WP_Error('od_sha', 'Prüfsumme fehlt.', ['status' => 400]);
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/theme.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	$ref = strtolower((string) $req->get_param('ref'));                       // Commit des Repositorys: umgeht den GitHub-Cache
	if (!preg_match('/^[a-f0-9]{40}$/', $ref)) $ref = 'main';
	$tmp = download_url(OD_REPO_RAW . $ref . '/wp/oleg-dorn.zip', 120);
	if (is_wp_error($tmp)) return $tmp;
	if (!hash_equals($sha, hash_file('sha256', $tmp))) { @unlink($tmp); return new WP_Error('od_sha', 'Prüfsumme stimmt nicht, Update abgebrochen.', ['status' => 409]); }
	$skin = new WP_Ajax_Upgrader_Skin();
	$up = new Theme_Upgrader($skin);
	$res = $up->install($tmp, ['overwrite_package' => true]);
	@unlink($tmp);
	if (is_wp_error($res)) return $res;
	if (!$res) return new WP_Error('od_update', implode(' ', $skin->get_error_messages()) ?: 'Update fehlgeschlagen.', ['status' => 500]);
	wp_clean_themes_cache();
	if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache();
	return ['ok' => true, 'version' => wp_get_theme('oleg-dorn')->get('Version')];
}

/* ---------- Sicherheit und Suchmaschinen ---------- */

/* Kurze Adressen für Impressum und Datenschutz (z. B. für Visitenkarten oder Google), dornoleg.de/bearbeiten zum Bearbeiten */
add_action('template_redirect', function () {
	if (is_author() || isset($_GET['author'])) { wp_safe_redirect(home_url('/'), 301); exit; }   // Benutzernamen nicht verraten
	if (!is_404()) return;
	$pfad = trim((string) wp_parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH), '/');
	$ziele = ['impressum' => 'impressum', 'datenschutz' => 'datenschutz', 'datenschutzerklaerung' => 'datenschutz', 'kontakt' => 'kontakt'];
	if (isset($ziele[$pfad])) { wp_safe_redirect(home_url('/#' . $ziele[$pfad]), 301); exit; }
	if (in_array($pfad, ['bearbeiten', 'website-bearbeiten'], true)) { nocache_headers(); wp_safe_redirect(od_bearbeiten_url()); exit; }
}, 1);

/* Benutzerliste der Schnittstelle nur für Angemeldete */
add_filter('rest_endpoints', function ($e) {
	if (!is_user_logged_in()) unset($e['/wp/v2/users'], $e['/wp/v2/users/(?P<id>[\d]+)']);
	return $e;
});
add_filter('oembed_response_data', function ($d) { unset($d['author_name'], $d['author_url']); return $d; });

/* Sitemap ohne Benutzer (wird nach der Freigabe unter /wp-sitemap.xml ausgegeben) */
add_filter('wp_sitemaps_add_provider', function ($p, $name) { return $name === 'users' ? false : $p; }, 10, 2);

/* Sicherheits-Header für Besucher */
add_action('send_headers', function () {
	if (is_admin()) return;
	header('X-Content-Type-Options: nosniff');
	header('Referrer-Policy: strict-origin-when-cross-origin');
	header('X-Frame-Options: SAMEORIGIN');
	header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
});

/* Website selbst bearbeiten (Texte und Fotos direkt auf der Seite) */
require __DIR__ . '/bearbeiten.php';

/* Vorübergehend: Fehlersuche für angemeldete Administratoren */
require __DIR__ . '/pruefen.php';
