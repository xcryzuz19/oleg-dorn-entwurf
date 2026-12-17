<?php
/**
 * Oleg Dorn – Website selbst bearbeiten
 *
 * Texte und Fotos werden direkt auf der Website geändert („Seite bearbeiten“ in der oberen Leiste).
 * Beim Theme-Bau bekommt jedes Textelement den Schlüssel data-t="STELLE~TEXT" und jedes Foto data-foto="PLATZ":
 *   STELLE gilt nur für genau diese Stelle, TEXT für alle Stellen mit genau diesem Inhalt.
 * Geänderte Texte stehen in der Option od_texte, ausgetauschte Fotos (Mediathek-IDs) in od_fotos.
 * Beides wird beim Ausliefern eingesetzt (auch für Google sichtbar) und übersteht Theme-Updates und neue Seiteninhalte.
 */
defined('ABSPATH') || exit;

/* ---------- Gespeicherte Texte ---------- */
function od_texte() {
	$t = get_option('od_texte', []);
	return is_array($t) ? $t : [];
}
/* Eine Fassung: Text (h), neue Absätze dahinter (n), ausgeblendet (aus). null = Original */
function od_fassung($v) {
	if ($v === null || $v === false) return null;
	if (is_string($v)) return ['h' => $v, 'n' => [], 'aus' => false];
	if (!is_array($v)) return null;
	return ['h' => isset($v['h']) ? (string) $v['h'] : '', 'n' => array_values(array_filter(isset($v['n']) ? (array) $v['n'] : [], 'is_string')), 'aus' => !empty($v['aus'])];
}
function od_eintrag($f) {
	return ['h' => $f['h']] + ($f['n'] ? ['n' => $f['n']] : []) + ($f['aus'] ? ['aus' => true] : []);
}
function od_tnorm($h) {
	return trim(preg_replace('/[ \t\n\r\f]+/', ' ', str_replace(["\u{00AD}", '&shy;'], '', (string) $h)), " \t\n\r\f");
}
/* Welche Schlüssel es gibt, wie oft ein Text vorkommt und in welchem Bereich er steht (erzeugt beim Theme-Bau) */
function od_texte_info() {
	static $i = null;
	if ($i === null) {
		$f = __DIR__ . '/inc/texte.json';
		$i = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
		$i += ['g' => [], 'gall' => [], 'keys' => [], 'wo' => []];
	}
	return $i;
}
/* Alle Kennungen, die es auf der Website gibt (Stellen und Texte) */
function od_texte_bekannt() {
	static $b = null;
	if ($b !== null) return $b;
	$i = od_texte_info();
	$b = array_flip($i['gall']);
	foreach ($i['keys'] as $ks) foreach ((array) $ks as $pk) $b[$pk] = 1;
	return $b;
}
function od_darf_bearbeiten() {
	return is_user_logged_in() && current_user_can('edit_pages');
}
function od_bearbeiten_aktiv() {
	static $a = null;
	if ($a === null) {
		$a = !is_admin() && od_darf_bearbeiten()
			&& (isset($_GET['od-bearbeiten']) ? $_GET['od-bearbeiten'] !== '0' : !empty($_COOKIE['od_bearbeiten']));
	}
	return $a;
}
function od_bearbeiten_url($anker = '') {
	return add_query_arg('od-bearbeiten', '1', home_url('/')) . ($anker ? '#' . $anker : '');
}
function od_ist_startseite_post($id) {
	return (int) $id > 0 && (int) $id === (int) get_option('page_on_front') && get_option('show_on_front') === 'page';
}

/* ---------- Bearbeiten-Modus ein/aus, Zwischenspeicher ---------- */
add_action('template_redirect', function () {
	if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) return;
	if (isset($_GET['od-bearbeiten'])) {
		if (od_darf_bearbeiten()) {
			// gilt bis zum Schließen des Browsers, dann saubere Adresse (ein Anker wie #impressum bleibt erhalten)
			$an = $_GET['od-bearbeiten'] !== '0';
			setcookie('od_bearbeiten', $an ? '1' : '', ['expires' => $an ? 0 : time() - 3600, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN, 'secure' => is_ssl(), 'httponly' => false, 'samesite' => 'Lax']);
			nocache_headers();
			wp_safe_redirect(remove_query_arg('od-bearbeiten'));
			exit;
		}
		if (!is_user_logged_in() && $_GET['od-bearbeiten'] !== '0') {   // erst anmelden, danach direkt in den Bearbeiten-Modus
			nocache_headers();
			wp_safe_redirect(wp_login_url(od_bearbeiten_url()));
			exit;
		}
	}
	if (od_bearbeiten_aktiv()) {
		if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
		nocache_headers();
		return;
	}
	// Gespeicherte Änderungen sollen sofort sichtbar sein: Seiten nicht ungeprüft aus einem Zwischenspeicher liefern
	// (Bilder, Schriften und Skripte werden weiterhin lange zwischengespeichert).
	if (!headers_sent()) {
		header('Cache-Control: ' . (is_user_logged_in() ? 'private, ' : '') . 'no-cache, max-age=0');
		header('Expires: ' . gmdate('D, d M Y H:i:s', time() - 60) . ' GMT');
	}
}, 5);

/* ---------- Ausliefern: geänderte Texte und Fotos einsetzen ---------- */
$GLOBALS['od_texte_orig'] = [];
function od_texte_einsetzen($html) {
	$t = od_texte();
	$edit = od_bearbeiten_aktiv();
	if ((!$t && !$edit) || strpos($html, ' data-t="') === false) return $html;
	if (!preg_match_all('/<([a-z][a-z0-9]*) data-t="([0-9a-f]{10})~([0-9a-f]{10})"/', $html, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) return $html;
	$orig = [];
	for ($i = count($m) - 1; $i >= 0; $i--) {   // von hinten, damit die Positionen stimmen
		$tag = $m[$i][1][0];
		$p = $m[$i][2][0];
		$g = $m[$i][3][0];
		$k = isset($t[$p]) ? $p : (isset($t[$g]) ? $g : '');
		if ($k === '') continue;
		$r = od_element_bereich($html, $tag, $m[$i][0][1]);
		if (!$r) continue;
		if ($edit) $orig[$p . '~' . $g] = ['k' => $k === $p ? 'p' : 'g', 'o' => substr($html, $r[0], $r[1] - $r[0])];
		$f = od_fassung($t[$k]);
		$a = $m[$i][0][1];
		$auf = substr($html, $a, $r[0] - $a);   // öffnendes Tag
		if ($f['aus'] && !$edit) { $html = substr_replace($html, '', $a, $r[2] - $a); continue; }   // ausgeblendet
		if ($f['aus']) $auf = preg_replace('/^(<[a-z0-9]+ data-t="[^"]*")/', '$1 data-aus="1"', $auf);
		// neue Absätze bzw. Listenpunkte direkt dahinter, gleiche Gestaltung wie das Original
		$cls = preg_match('/\sclass="([^"]*)"/', $auf, $c) ? ' class="' . $c[1] . '"' : '';
		$dazu = '';
		foreach ($f['n'] as $x) $dazu .= '<' . $tag . $cls . ($edit ? ' data-tn="' . $p . '~' . $g . '"' . ($f['aus'] ? ' data-aus="1"' : '') : '') . '>' . $x . '</' . $tag . '>';
		$html = substr_replace($html, $auf . $f['h'] . '</' . $tag . '>' . $dazu, $a, $r[2] - $a);
	}
	if ($edit) $GLOBALS['od_texte_orig'] = $orig;
	return $html;
}
/* Innenbereich [Anfang, Ende, Ende des schließenden Tags] des Elements, dessen Start-Tag bei $pos beginnt */
function od_element_bereich($html, $tag, $pos) {
	$n = strlen($html);
	$q = '';
	for ($i = $pos + 1 + strlen($tag); $i < $n; $i++) {
		$c = $html[$i];
		if ($q !== '') { if ($c === $q) $q = ''; }
		elseif ($c === '"' || $c === "'") $q = $c;
		elseif ($c === '>') break;
	}
	if ($i >= $n) return null;
	$start = $i + 1;
	$depth = 1;
	$off = $start;
	$re = '/<(\/?)' . preg_quote($tag, '/') . '(?=[\s>\/])[^>]*>/i';
	while (preg_match($re, $html, $mm, PREG_OFFSET_CAPTURE, $off)) {
		if ($mm[1][0] === '/') {
			if (--$depth === 0) return [$start, $mm[0][1], $mm[0][1] + strlen($mm[0][0])];
		} elseif (substr($mm[0][0], -2) !== '/>') {
			$depth++;
		}
		$off = $mm[0][1] + strlen($mm[0][0]);
	}
	return null;
}

/* Fotoplätze (welches Foto wo erscheint) stehen in inc/fotos.json, ausgetauschte Fotos als Mediathek-IDs in od_fotos */
function od_fotos_plaetze() {
	static $s = null;
	if ($s === null) {
		$f = __DIR__ . '/inc/fotos.json';
		$s = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
	}
	return $s;
}
function od_fotos_ids() {
	$ids = get_option('od_fotos', []);
	return is_array($ids) ? $ids : [];
}
/* Alternativtext eines Mediathek-Bildes (wenn keiner eingetragen ist: Bildunterschrift, sonst leer) */
function od_foto_alt($id) {
	$alt = trim((string) get_post_meta($id, '_wp_attachment_image_alt', true));
	if ($alt === '') $alt = trim(wp_strip_all_tags((string) get_post_field('post_excerpt', $id)));
	return $alt;
}
function od_foto_daten($id) {
	static $c = [];
	$id = (int) $id;
	if (array_key_exists($id, $c)) return $c[$id];
	if (!$id || !wp_attachment_is_image($id)) return $c[$id] = null;
	$voll = wp_get_attachment_image_src($id, 'full');
	if (!$voll) return $c[$id] = null;
	$gross = wp_get_attachment_image_src($id, 'large');
	$srcset = wp_get_attachment_image_srcset($id, 'full');
	return $c[$id] = ['src' => $gross ? $gross[0] : $voll[0], 'srcset' => $srcset ? $srcset : '', 'w' => (int) $voll[1], 'h' => (int) $voll[2], 'alt' => od_foto_alt($id)];
}
/* Ausgetauschtes Foto eines Platzes (oder null) */
function od_foto_eigen($platz) {
	$ids = od_fotos_ids();
	return empty($ids[$platz]) ? null : od_foto_daten($ids[$platz]);
}
function od_attr_setzen($tag, $name, $wert) {
	$neu = ' ' . $name . '="' . esc_attr((string) $wert) . '"';
	if (preg_match('/\s' . $name . '="[^"]*"/', $tag, $m)) return str_replace($m[0], $neu, $tag);
	return '<img' . $neu . substr($tag, 4);
}
function od_fotos_einsetzen($html) {
	$ids = od_fotos_ids();
	if (!$ids || strpos($html, ' data-foto="') === false) return $html;
	return preg_replace_callback('/<img\b[^>]*\sdata-foto="([a-z0-9-]+)"[^>]*>/', function ($m) use ($ids) {
		$b = empty($ids[$m[1]]) ? null : od_foto_daten($ids[$m[1]]);
		if (!$b) return $m[0];
		$tag = $m[0];
		foreach (['src' => $b['src'], 'srcset' => $b['srcset'], 'width' => $b['w'], 'height' => $b['h'], 'alt' => $b['alt']] as $k => $v) $tag = od_attr_setzen($tag, $k, $v);
		return $tag;
	}, $html);
}

/* ---------- Bearbeiten-Modus im Browser ---------- */
add_action('wp_enqueue_scripts', function () {
	if (!od_bearbeiten_aktiv() || od_startinhalt() === null) return;
	wp_enqueue_media();
	$u = get_template_directory_uri() . '/assets/';
	wp_enqueue_style('od-editor', $u . 'editor.css', [], OD_VERSION);
	wp_enqueue_script('od-editor', $u . 'editor.js', ['oleg-dorn'], OD_VERSION, true);
	wp_add_inline_script('od-editor', 'window.ODE=' . wp_json_encode(od_editor_daten(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';', 'before');
}, 30);
add_action('wp_footer', function () {
	if (!od_bearbeiten_aktiv() || od_startinhalt() === null) return;
	$o = $GLOBALS['od_texte_orig'];
	echo '<script type="application/json" id="ode-orig">' . wp_json_encode($o ? $o : new stdClass(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
}, 1);
function od_editor_daten() {
	$ids = od_fotos_ids();
	$fotos = [];
	foreach (od_fotos_plaetze() as $s => $x) {
		$fotos[$s] = ['l' => $x['label'], 'h' => $x['hint'], 'eigen' => !empty($ids[$s]), 'o' => $x['src'], 'os' => $x['srcset'], 'w' => $x['w'], 'hh' => $x['h']];
	}
	return [
		'rest' => rest_url('oleg/v1/bearbeiten'),
		'nonce' => wp_create_nonce('wp_rest'),
		'route' => 'start',
		'g' => od_texte_info()['g'],
		'fotos' => $fotos,
		'ende' => add_query_arg('od-bearbeiten', '0', home_url('/')),
		'uebersicht' => admin_url('admin.php?page=od-texte'),
		'ziele' => od_link_ziele(),
	];
}
/* Abschnitte der Seite für „Link einfügen“ */
function od_link_ziele() {
	return [
		['t' => 'Startbereich', 'u' => '#start'], ['t' => 'Leistungen', 'u' => '#leistungen'], ['t' => 'Ablauf', 'u' => '#ablauf'],
		['t' => 'Bereiche', 'u' => '#bereiche'], ['t' => 'Über mich', 'u' => '#person'], ['t' => 'Bauschäden', 'u' => '#schaden'],
		['t' => 'Region', 'u' => '#region'], ['t' => 'Kontakt', 'u' => '#kontakt'], ['t' => 'Impressum', 'u' => '#impressum'], ['t' => 'Datenschutzerklärung', 'u' => '#datenschutz'],
	];
}

/* ---------- Speichern ---------- */
add_action('rest_api_init', function () {
	register_rest_route('oleg/v1', '/bearbeiten', [
		'methods' => 'POST',
		'permission_callback' => function () { return current_user_can('edit_pages'); },
		'callback' => 'od_bearbeiten_speichern',
	]);
	register_rest_route('oleg/v1', '/texte', [
		'methods' => 'GET',
		'permission_callback' => function () { return current_user_can('edit_pages'); },
		'callback' => function () {
			return ['texte' => od_texte(), 'verlauf' => get_option('od_texte_verlauf', []), 'fotos' => od_fotos_ids()];
		},
	]);
});
function od_texte_erlaubt() {
	$c = ['class' => true];
	$svg = ['class' => true, 'viewbox' => true, 'aria-hidden' => true, 'focusable' => true, 'width' => true, 'height' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true];
	$form = ['d' => true, 'cx' => true, 'cy' => true, 'r' => true, 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'class' => true, 'transform' => true];
	return [
		'a' => ['href' => true, 'target' => true, 'rel' => true, 'class' => true, 'aria-label' => true, 'data-*' => true],
		'b' => $c, 'strong' => $c, 'em' => $c, 'i' => $c, 'small' => $c, 'sup' => [], 'sub' => [], 'br' => [],
		'span' => ['class' => true, 'aria-hidden' => true], 'abbr' => ['title' => true], 'time' => ['datetime' => true],
		'svg' => $svg, 'use' => ['href' => true, 'xlink:href' => true], 'path' => $form, 'circle' => $form, 'rect' => $form, 'g' => $form,
	];
}
function od_texte_leer($h) {
	return trim(html_entity_decode(wp_strip_all_tags((string) $h), ENT_QUOTES, 'UTF-8'), " \t\n\r\0\x0B\u{00A0}") === '';
}
function od_texte_sauber($h) {
	$h = str_replace(["\u{00AD}", '&shy;', "\u{200B}"], '', (string) $h);
	$h = preg_replace('/<\/?(div|p)\b[^>]*>/i', ' ', $h);
	$h = wp_kses($h, od_texte_erlaubt());
	return trim(preg_replace('/(\s*<br\s*\/?>\s*)+$/i', '', $h));
}
function od_bearbeiten_speichern(WP_REST_Request $req) {
	$d = $req->get_json_params();
	if (!is_array($d)) $d = [];
	$route = 'start';
	$t = od_texte();
	$log = get_option('od_texte_verlauf', []);
	if (!is_array($log)) $log = [];
	$u = wp_get_current_user();
	$wer = ($u && $u->exists()) ? ($u->display_name ?: $u->user_login) : '';
	$jetzt = time();

	// erst alles prüfen, dann speichern (nichts halb übernehmen)
	$bekannt = od_texte_bekannt();
	$aend = [];
	foreach ((isset($d['texte']) && is_array($d['texte'])) ? $d['texte'] : [] as $e) {
		if (!is_array($e) || !isset($e['k']) || !preg_match('/^[0-9a-f]{10}$/', (string) $e['k'])) continue;
		$k = $e['k'];
		if ($bekannt && !isset($bekannt[$k]) && !isset($t[$k])) continue;   // gibt es auf der Website nicht
		$o = isset($t[$k]['o']) ? $t[$k]['o'] : od_texte_sauber(isset($e['o']) ? $e['o'] : '');
		$neu = null;
		if (isset($e['h']) && $e['h'] !== null) {
			$h = od_texte_sauber($e['h']);
			if (od_texte_leer($h)) return new WP_Error('od_leer', 'Ein Text darf nicht ganz leer sein. Bitte schreiben Sie etwas hinein oder stellen Sie das Original wieder her.', ['status' => 400]);
			if (strlen($h) > 12000) return new WP_Error('od_lang', 'Ein Text ist zu lang (höchstens etwa 10.000 Zeichen).', ['status' => 400]);
			$nn = [];
			foreach ((isset($e['n']) && is_array($e['n'])) ? array_slice($e['n'], 0, 30) : [] as $x) {
				if (!is_string($x)) continue;
				$x = od_texte_sauber($x);
				if (od_texte_leer($x)) continue;
				if (strlen($x) > 12000) return new WP_Error('od_lang', 'Ein Absatz ist zu lang (höchstens etwa 10.000 Zeichen).', ['status' => 400]);
				$nn[] = $x;
			}
			$neu = ['h' => $h, 'n' => $nn, 'aus' => !empty($e['aus'])];
			if (od_tnorm($h) === od_tnorm($o) && !$nn && !$neu['aus']) $neu = null;   // wieder wie im Original
		}
		$aend[$k] = [$neu, $o];
	}
	$fotos = (isset($d['fotos']) && is_array($d['fotos'])) ? $d['fotos'] : [];
	$plaetze = od_fotos_plaetze();
	$ids = od_fotos_ids();
	$fneu = [];
	foreach ($fotos as $s => $id) {
		$s = sanitize_key($s);
		if (!isset($plaetze[$s])) continue;
		$id = absint($id);
		if ($id && !wp_attachment_is_image($id)) return new WP_Error('od_foto', 'Das gewählte Foto ist keine Bilddatei.', ['status' => 400]);
		$fneu[$s] = $id;
	}

	$n = 0;
	foreach ($aend as $k => list($neu, $o)) {
		$alt = isset($t[$k]) ? od_fassung($t[$k]) : null;
		if ($neu == $alt) continue;
		if ($neu === null) unset($t[$k]);
		else $t[$k] = od_eintrag($neu) + ['o' => $o, 'r' => $route, 'z' => $jetzt, 'u' => $wer];
		$log[] = ['z' => $jetzt, 'u' => $wer, 'k' => $k, 'r' => $route, 'alt' => $alt, 'neu' => $neu, 'o' => $o];
		$n++;
	}
	foreach ($fneu as $s => $id) {
		$alt = isset($ids[$s]) ? (int) $ids[$s] : 0;
		if ($id === $alt) continue;
		if ($id) $ids[$s] = $id; else unset($ids[$s]);
		$log[] = ['z' => $jetzt, 'u' => $wer, 'foto' => $s, 'r' => $route, 'alt' => $alt, 'neu' => $id];
		$n++;
	}
	if ($n) {
		update_option('od_texte', $t, true);
		update_option('od_fotos', $ids, true);
		update_option('od_texte_verlauf', array_slice($log, -300), false);
		od_cache_leeren();
	}
	return ['ok' => true, 'geaendert' => $n];
}
function od_cache_leeren() {
	if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache();
	do_action('od_cache_leeren');
}

/* ---------- Obere Leiste: „Seite bearbeiten“ statt des WordPress-Editors, Menü „Website“ ---------- */
add_action('admin_bar_menu', function ($bar) {
	if (is_admin() || !od_darf_bearbeiten() || od_startinhalt() === null) return;
	$bar->remove_node('edit');
	$an = od_bearbeiten_aktiv();
	$bar->add_node([
		'id' => 'od-bearbeiten',
		'title' => '<span class="ab-icon dashicons dashicons-' . ($an ? 'yes' : 'edit') . '" style="top:2px"></span><span class="ab-label">' . ($an ? 'Bearbeiten beenden' : 'Seite bearbeiten') . '</span>',
		'href' => add_query_arg('od-bearbeiten', $an ? '0' : '1', home_url('/')),
		'meta' => ['title' => $an ? 'Bearbeiten-Modus beenden' : 'Texte und Fotos direkt auf der Seite ändern'],
	]);
}, 82);
add_action('admin_bar_menu', function ($bar) {
	if (!od_darf_bearbeiten()) return;
	$bar->add_node(['id' => 'od-website', 'title' => '<span class="ab-icon dashicons dashicons-admin-site-alt3" style="top:2px"></span><span class="ab-label">Website</span>',
		'href' => admin_url('admin.php?page=od-website'), 'meta' => ['title' => 'Texte und Fotos der Website ändern']]);
	$bar->add_node(['parent' => 'od-website', 'id' => 'od-website-start', 'title' => 'Seite bearbeiten', 'href' => od_bearbeiten_url()]);
	$bar->add_node(['parent' => 'od-website', 'id' => 'od-website-fotos', 'title' => 'Fotos austauschen', 'href' => admin_url('admin.php?page=od-fotos')]);
	$bar->add_node(['parent' => 'od-website', 'id' => 'od-website-texte', 'title' => 'Geänderte Texte', 'href' => admin_url('admin.php?page=od-texte')]);
}, 83);

/* „Bearbeiten“ bei der Startseite (Seitenliste, Block-Editor) führt zum Bearbeiten-Modus auf der Website.
   Für Fachleute bleibt der Quelltext über &od-html=1 erreichbar. */
add_filter('get_edit_post_link', function ($link, $id) {
	if (!is_admin() || wp_doing_ajax() || isset($_GET['od-html']) || !od_ist_startseite_post($id)) return $link;
	return od_bearbeiten_url();
}, 10, 2);
add_action('load-post.php', function () {
	if (isset($_GET['od-html']) || !isset($_GET['post']) || (isset($_GET['action']) && $_GET['action'] !== 'edit') || $_SERVER['REQUEST_METHOD'] !== 'GET') return;
	$id = (int) $_GET['post'];
	if (!od_ist_startseite_post($id) || !current_user_can('edit_post', $id)) return;
	wp_safe_redirect(od_bearbeiten_url());
	exit;
});
add_action('enqueue_block_editor_assets', function () {
	$post = get_post();
	if (!$post || !od_ist_startseite_post($post->ID)) return;
	wp_register_script('od-quelltext', false, ['wp-data', 'wp-notices', 'wp-dom-ready'], OD_VERSION, true);
	wp_enqueue_script('od-quelltext');
	wp_add_inline_script('od-quelltext', 'wp.domReady(function(){wp.data.dispatch("core/notices").createWarningNotice(' . wp_json_encode('Dies ist der Quelltext der Startseite. Änderungen hier werden beim nächsten Website-Update überschrieben. Texte und Fotos ändern Sie dauerhaft direkt auf der Website.') . ',{isDismissible:false,actions:[{label:"Direkt auf der Website bearbeiten",url:' . wp_json_encode(od_bearbeiten_url()) . '}]});});');
});

/* ---------- Menü „Website“ im Dashboard ---------- */
add_action('admin_menu', function () {
	add_menu_page('Website bearbeiten', 'Website', 'edit_pages', 'od-website', 'od_website_seite', 'dashicons-edit-page', 3);
	add_submenu_page('od-website', 'Website bearbeiten', 'Seite bearbeiten', 'edit_pages', 'od-website', 'od_website_seite');
	add_submenu_page('od-website', 'Fotos der Website', 'Fotos', 'edit_pages', 'od-fotos', 'od_fotos_seite');
	add_submenu_page('od-website', 'Geänderte Texte', 'Geänderte Texte', 'edit_pages', 'od-texte', 'od_texte_seite');
});
add_action('admin_enqueue_scripts', function () {
	if (isset($_GET['page']) && $_GET['page'] === 'od-fotos') wp_enqueue_media();
});
function od_admin_stil() {
	?>
	<style>
		.od-wb { max-width: 1100px; }
		.od-wb td .button { white-space: nowrap; }
		.od-wb .od-lead { font-size: 15px; max-width: 760px; }
		.od-steps { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin: 18px 0 26px; padding: 0; list-style: none; counter-reset: s; }
		.od-steps li { background: #fff; border: 1px solid #dcdcde; border-radius: 6px; padding: 14px 16px 14px 52px; position: relative; margin: 0; font-size: 14px; }
		.od-steps li::before { counter-increment: s; content: counter(s); position: absolute; left: 14px; top: 13px; width: 26px; height: 26px; border-radius: 50%; background: #ffc20e; color: #000; font-weight: 700; display: grid; place-items: center; }
		.od-steps b { display: block; margin-bottom: 2px; }
		.od-start { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin: 0 0 8px; }
		.od-box { background: #fff; border-left: 4px solid #ffc20e; padding: 12px 16px; margin: 26px 0 0; max-width: 820px; }
		.od-box ul { list-style: disc; padding-left: 18px; }
		.od-tab td { vertical-align: top; } .od-tab .od-alt { color: #646970; }
		.od-tab .od-weg { color: #996800; font-weight: 600; }
	</style>
	<?php
}
function od_website_seite() {
	if (!current_user_can('edit_pages')) return;
	$n = count(od_texte());
	$f = count(array_intersect_key(od_fotos_ids(), od_fotos_plaetze()));
	od_admin_stil();
	?>
	<div class="wrap od-wb">
		<h1>Website bearbeiten</h1>
		<p class="od-lead">Texte und Fotos ändern Sie direkt auf der Website, so wie Besucher sie sehen. Was Sie speichern, ist sofort online.</p>
		<ol class="od-steps">
			<li><b>Seite öffnen</b>Unten auf „Seite bearbeiten“ klicken, oder auf der Website oben in der schwarzen Leiste.</li>
			<li><b>Ändern</b>Auf einen Text klicken und tippen. Bei einem Foto auf „Foto austauschen“ klicken.</li>
			<li><b>Speichern</b>Unten in der dunklen Leiste auf „Speichern“ klicken. Fertig.</li>
		</ol>
		<p class="od-start">
			<a class="button button-primary button-hero" href="<?php echo esc_url(od_bearbeiten_url()); ?>">Seite bearbeiten</a>
			<a class="button button-hero" href="<?php echo esc_url(od_bearbeiten_url('impressum')); ?>">Impressum bearbeiten</a>
			<a class="button button-hero" href="<?php echo esc_url(od_bearbeiten_url('datenschutz')); ?>">Datenschutzerklärung bearbeiten</a>
		</p>
		<div class="od-box">
			<p><b>Fotos:</b> <?php echo $f ? (int) $f . ' Foto' . ($f === 1 ? '' : 's') . ' ausgetauscht' : 'alle im Original'; ?>. Alle Fotos auf einen Blick: <a href="<?php echo esc_url(admin_url('admin.php?page=od-fotos')); ?>">Website → Fotos</a>.
			<b>Geänderte Texte:</b> <?php echo $n ? (int) $n . ' Text' . ($n === 1 ? '' : 'e') . ' geändert' : 'noch keine'; ?>. Übersicht und Original wiederherstellen unter <a href="<?php echo esc_url(admin_url('admin.php?page=od-texte')); ?>">Website → Geänderte Texte</a>.</p>
			<p><b>Diese Inhalte lassen sich hier nicht ändern:</b></p>
			<ul>
				<li>Telefonnummer und E-Mail-Adresse (stehen auch in Links und bei Google),</li>
				<li>Kontaktformular und Menü oben,</li>
				<li>Seitentitel und Beschreibung für Google.</li>
			</ul>
		</div>
	</div>
	<?php
}
/* Wo steht ein Text? */
function od_text_wo($k) {
	$info = od_texte_info();
	if (isset($info['wo'][$k])) return esc_html($info['wo'][$k]);
	$n = isset($info['g'][$k]) ? (int) $info['g'][$k][0] : 0;
	return 'Überall, wo dieser Text steht' . ($n > 1 ? ' (' . $n . ' Stellen)' : '');
}
function od_texte_seite() {
	if (!current_user_can('edit_pages')) return;
	$t = od_texte();
	$log = get_option('od_texte_verlauf', []);
	if (!is_array($log)) $log = [];
	$meldung = '';
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['od_aktion'])) {
		check_admin_referer('od_texte');
		$u = wp_get_current_user();
		$wer = $u->display_name ?: $u->user_login;
		$k = isset($_POST['od_k']) ? sanitize_key(wp_unslash($_POST['od_k'])) : '';
		if ($_POST['od_aktion'] === 'original' && isset($t[$k])) {
			$log[] = ['z' => time(), 'u' => $wer, 'k' => $k, 'r' => $t[$k]['r'], 'alt' => od_fassung($t[$k]), 'neu' => null, 'o' => $t[$k]['o']];
			unset($t[$k]);
			$meldung = 'Das Original ist wiederhergestellt und online.';
		} elseif ($_POST['od_aktion'] === 'fassung' && isset($_POST['od_i'], $log[(int) $_POST['od_i']])) {
			$e = $log[(int) $_POST['od_i']];
			if (!empty($e['k'])) {
				$k = $e['k'];
				$alt = isset($t[$k]) ? od_fassung($t[$k]) : null;
				$f = od_fassung($e['alt']);
				if ($f === null) unset($t[$k]);
				else $t[$k] = od_eintrag($f) + ['o' => $e['o'], 'r' => $e['r'], 'z' => time(), 'u' => $wer];
				$log[] = ['z' => time(), 'u' => $wer, 'k' => $k, 'r' => $e['r'], 'alt' => $alt, 'neu' => $f, 'o' => $e['o']];
				$meldung = 'Die frühere Fassung ist wiederhergestellt und online.';
			}
		}
		if ($meldung) {
			update_option('od_texte', $t, true);
			update_option('od_texte_verlauf', array_slice($log, -300), false);
			od_cache_leeren();
		}
	}
	$bekannt = od_texte_bekannt();
	$kurz = function ($h, $w = 40) { return esc_html(wp_trim_words(html_entity_decode(wp_strip_all_tags(str_replace(["\u{00AD}", '<br>'], ['', ' '], (string) $h)), ENT_QUOTES, 'UTF-8'), $w, ' …')); };
	$zeige = function ($v) use ($kurz) {
		$f = od_fassung($v);
		if ($f === null) return '';
		$s = ($f['aus'] ? '<i class="od-weg">Ausgeblendet:</i> ' : '') . $kurz($f['h']);
		foreach ($f['n'] as $x) $s .= '<br><span class="description">+ neuer Absatz:</span> ' . $kurz($x, 25);
		return $s;
	};
	$plaetze = od_fotos_plaetze();
	od_admin_stil();
	?>
	<div class="wrap od-wb">
		<h1>Geänderte Texte</h1>
		<?php if ($meldung) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($meldung) . '</p></div>'; ?>
		<p class="od-lead">Hier sehen Sie alle Texte, die auf der Website geändert wurden. Mit „Original wiederherstellen“ gilt wieder der ursprüngliche Text.</p>
		<?php if (!$t): ?>
			<p><i>Bisher wurden keine Texte geändert.</i></p>
		<?php else: ?>
			<table class="widefat striped od-tab">
				<thead><tr><th style="width:18%">Wo</th><th>Vorher</th><th>Jetzt</th><th style="width:14%">Geändert</th><th style="width:150px"></th></tr></thead>
				<tbody>
				<?php uasort($t, function ($a, $b) { return $b['z'] - $a['z']; });
				foreach ($t as $k => $e): ?>
					<tr>
						<td><?php echo od_text_wo($k); ?><?php if ($bekannt && !isset($bekannt[$k])) echo '<br><span class="od-weg">Wird nicht mehr angezeigt: Der ursprüngliche Text steht so nicht mehr auf der Seite.</span>'; ?></td>
						<td class="od-alt"><?php echo $kurz($e['o']); ?></td>
						<td><?php echo $zeige($e); ?></td>
						<td><?php echo esc_html(wp_date('d.m.Y, H:i', $e['z'])); ?><?php if ($e['u']) echo '<br>' . esc_html($e['u']); ?></td>
						<td><form method="post"><?php wp_nonce_field('od_texte'); ?><input type="hidden" name="od_aktion" value="original"><input type="hidden" name="od_k" value="<?php echo esc_attr($k); ?>">
							<button class="button" onclick="return confirm('Den ursprünglichen Text wiederherstellen?')">Original wiederherstellen</button></form></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php if ($log): ?>
			<h2 style="margin-top:32px">Verlauf</h2>
			<p>Die letzten Änderungen, neueste zuerst. „Vorherige Fassung“ macht genau diese Änderung rückgängig.</p>
			<table class="widefat striped od-tab">
				<thead><tr><th style="width:14%">Wann</th><th style="width:18%">Wo</th><th>Vorher</th><th>Nachher</th><th style="width:150px"></th></tr></thead>
				<tbody>
				<?php for ($i = count($log) - 1, $z = 0; $i >= 0 && $z < 60; $i--, $z++):
					$e = $log[$i]; ?>
					<tr>
						<td><?php echo esc_html(wp_date('d.m.Y, H:i', $e['z'])); ?><?php if (!empty($e['u'])) echo '<br>' . esc_html($e['u']); ?></td>
						<?php if (!empty($e['foto'])): ?>
							<td>Foto</td>
							<td colspan="2">Foto <?php echo $e['neu'] ? 'ausgetauscht' : 'auf das Original zurückgesetzt'; ?>: <?php echo esc_html(isset($plaetze[$e['foto']]) ? $plaetze[$e['foto']]['label'] : $e['foto']); ?></td>
							<td><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=od-fotos')); ?>">Zu den Fotos</a></td>
						<?php else: ?>
							<td><?php echo od_text_wo($e['k']); ?></td>
							<td class="od-alt"><?php echo $e['alt'] === null ? '<i>Original:</i> ' . $kurz($e['o']) : $zeige($e['alt']); ?></td>
							<td><?php echo $e['neu'] === null ? '<i>Original wiederhergestellt</i>' : $zeige($e['neu']); ?></td>
							<td><form method="post"><?php wp_nonce_field('od_texte'); ?><input type="hidden" name="od_aktion" value="fassung"><input type="hidden" name="od_i" value="<?php echo (int) $i; ?>">
								<button class="button" onclick="return confirm('Die Fassung vor dieser Änderung wiederherstellen?')">Vorherige Fassung</button></form></td>
						<?php endif; ?>
					</tr>
				<?php endfor; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}
function od_fotos_seite() {
	if (!current_user_can('edit_pages')) return;
	$plaetze = od_fotos_plaetze();
	$gespeichert = false;
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['od_fotos'])) {
		check_admin_referer('od_fotos');
		$alt = od_fotos_ids();
		$neu = array_intersect_key($alt, $plaetze);
		$log = get_option('od_texte_verlauf', []);
		if (!is_array($log)) $log = [];
		$u = wp_get_current_user();
		foreach ((array) wp_unslash($_POST['od_fotos']) as $k => $id) {
			$k = sanitize_key($k);
			if (!isset($plaetze[$k])) continue;
			$id = absint($id);
			if ($id && wp_attachment_is_image($id)) $neu[$k] = $id; else { unset($neu[$k]); $id = 0; }
			$vorher = isset($alt[$k]) ? (int) $alt[$k] : 0;
			if ($id !== $vorher) $log[] = ['z' => time(), 'u' => $u->display_name ?: $u->user_login, 'foto' => $k, 'r' => 'start', 'alt' => $vorher, 'neu' => $id];
		}
		update_option('od_fotos', $neu, true);
		update_option('od_texte_verlauf', array_slice($log, -300), false);
		od_cache_leeren();
		$gespeichert = true;
	}
	$ids = od_fotos_ids();
	?>
	<div class="wrap od-fotos">
		<h1>Fotos der Website</h1>
		<?php if ($gespeichert) echo '<div class="notice notice-success is-dismissible"><p>Gespeichert. Die Fotos sind jetzt online.</p></div>'; ?>
		<p class="od-intro">Klicken Sie bei einem Foto auf <b>Foto ersetzen</b>, wählen Sie ein Bild aus der Mediathek oder laden Sie ein neues hoch, und speichern Sie danach. <b>Original</b> stellt das ursprüngliche Foto wieder her.<br>Tragen Sie in der Mediathek beim Bild einen <b>Alternativtext</b> ein (was auf dem Foto zu sehen ist). Das hilft blinden Besuchern und bei Google.<br>Einfacher geht es oft direkt auf der Website: <a href="<?php echo esc_url(od_bearbeiten_url()); ?>">Seite bearbeiten</a>, dann am Foto auf „Foto austauschen“.</p>
		<form method="post">
			<?php wp_nonce_field('od_fotos'); ?>
			<div class="od-grid">
			<?php foreach ($plaetze as $k => $s):
				$id = isset($ids[$k]) ? (int) $ids[$k] : 0;
				$neu = $id ? wp_get_attachment_image_url($id, 'medium_large') : '';
				$orig = home_url($s['src']);
				?>
				<div class="od-card<?php echo $id ? ' is-eigen' : ''; ?>" data-orig="<?php echo esc_url($orig); ?>">
					<div class="od-thumb"><img src="<?php echo esc_url($neu ?: $orig); ?>" alt=""></div>
					<div class="od-body">
						<b><?php echo esc_html($s['label']); ?></b>
						<?php if ($s['hint']) echo '<span class="od-hint">' . esc_html($s['hint']) . '</span>'; ?>
						<span class="od-status"><?php echo $id ? 'Eigenes Foto' : 'Original'; ?></span>
						<input type="hidden" name="od_fotos[<?php echo esc_attr($k); ?>]" value="<?php echo $id ?: ''; ?>">
						<div class="od-btns">
							<button type="button" class="button button-primary od-pick" data-titel="<?php echo esc_attr($s['label']); ?>">Foto ersetzen</button>
							<button type="button" class="button od-reset"<?php echo $id ? '' : ' disabled'; ?>>Original</button>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
			</div>
			<p class="od-save"><button type="submit" class="button button-primary button-hero">Änderungen speichern</button> <span class="od-dirty" hidden>Noch nicht gespeichert</span></p>
		</form>
	</div>
	<style>
		.od-fotos .od-intro { max-width: 760px; font-size: 14px; }
		.od-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 18px; margin-top: 16px; }
		.od-card { background: #fff; border: 1px solid #dcdcde; border-radius: 6px; overflow: hidden; display: flex; flex-direction: column; }
		.od-card.is-eigen { border-color: #2271b1; box-shadow: 0 0 0 1px #2271b1; }
		.od-card.is-dirty { border-color: #dba617; box-shadow: 0 0 0 1px #dba617; }
		.od-thumb { aspect-ratio: 4 / 3; background: #1d1d1f; position: relative; overflow: hidden; }
		.od-thumb img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: contain; display: block; }
		.od-body { padding: 12px 14px 14px; display: grid; gap: 6px; flex: 1; align-content: start; }
		.od-body b { font-size: 14px; }
		.od-hint { color: #646970; font-size: 12px; }
		.od-status { font-size: 12px; font-weight: 600; color: #2271b1; }
		.od-btns { display: flex; gap: 8px; margin-top: 6px; }
		.od-save { position: sticky; bottom: 0; background: #f0f0f1; padding: 14px 0; margin: 18px 0 0; display: flex; align-items: center; gap: 12px; }
		.od-dirty { color: #996800; font-weight: 600; }
	</style>
	<script>
	(function () {
		var dirty = document.querySelector('.od-dirty');
		function mark(card, id, url, eigen) {
			card.querySelector('input').value = id;
			card.querySelector('.od-thumb img').src = url;
			card.querySelector('.od-status').textContent = eigen ? 'Eigenes Foto (noch speichern)' : 'Original (noch speichern)';
			card.querySelector('.od-reset').disabled = !eigen;
			card.classList.add('is-dirty'); dirty.hidden = false;
		}
		document.querySelectorAll('.od-card').forEach(function (card) {
			card.querySelector('.od-pick').addEventListener('click', function () {
				var frame = wp.media({ title: 'Foto wählen: ' + this.dataset.titel, button: { text: 'Dieses Foto verwenden' }, library: { type: 'image' }, multiple: false });
				frame.on('open', function () { try { frame.content.mode('browse'); } catch (e) {} });
				frame.on('select', function () {
					var a = frame.state().get('selection').first().toJSON();
					var url = (a.sizes && (a.sizes.medium_large || a.sizes.large || a.sizes.medium) || a).url;
					mark(card, a.id, url, true);
				});
				frame.open();
			});
			card.querySelector('.od-reset').addEventListener('click', function () { mark(card, '', card.dataset.orig, false); });
		});
		window.addEventListener('beforeunload', function (e) { if (!dirty.hidden && !document.querySelector('form').dataset.sending) { e.preventDefault(); e.returnValue = ''; } });
		document.querySelector('.od-fotos form').addEventListener('submit', function () { this.dataset.sending = '1'; });
	})();
	</script>
	<?php
}
