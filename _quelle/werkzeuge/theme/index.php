<?php
/* Alle übrigen Adressen (z. B. weitere Seiten oder „nicht gefunden“) im schlichten Layout */
get_header(); ?>
<div class="od-seite">
	<header class="od-kopf"><a href="<?php echo esc_url(home_url('/')); ?>"><img src="<?php echo esc_url(get_template_directory_uri() . '/assets/logo/varianten/quer-akzent.svg'); ?>" alt="Oleg Dorn" width="300" height="70"></a></header>
	<main class="od-inhalt">
	<?php if (is_404()) : ?>
		<h1>Seite nicht gefunden.</h1>
		<p>Diese Adresse gibt es nicht. <a href="<?php echo esc_url(home_url('/')); ?>">Zur Startseite</a></p>
	<?php elseif (have_posts()) : while (have_posts()) : the_post(); ?>
		<article><h1><?php the_title(); ?></h1><?php the_content(); ?></article>
	<?php endwhile; else : ?>
		<h1>Hier ist noch nichts.</h1>
		<p><a href="<?php echo esc_url(home_url('/')); ?>">Zur Startseite</a></p>
	<?php endif; ?>
	</main>
	<footer class="od-fuss"><span>© <?php echo esc_html(wp_date('Y')); ?> Oleg Dorn</span><nav><a href="<?php echo esc_url(home_url('/#impressum')); ?>">Impressum</a><a href="<?php echo esc_url(home_url('/#datenschutz')); ?>">Datenschutz</a></nav></footer>
</div>
<?php get_footer();
