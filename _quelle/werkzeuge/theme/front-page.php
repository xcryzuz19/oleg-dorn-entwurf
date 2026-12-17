<?php
/* Startseite: HTML-Block der Seite „Startseite“ unverändert ausgeben (wird nur von Administratoren gepflegt). */
$od_inhalt = od_startinhalt();
if ($od_inhalt === null) { require __DIR__ . '/index.php'; return; }
get_header();
echo $od_inhalt; // phpcs:ignore WordPress.Security.EscapeOutput
get_footer();
