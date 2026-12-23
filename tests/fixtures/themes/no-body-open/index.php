<?php
/**
 * Lab theme: prints wp_head() and wp_footer() but not wp_body_open().
 *
 * @package Performant\HeaderFooterCode
 */

?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>" />
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php
while ( have_posts() ) {
	the_post();
	echo '<h1>' . esc_html( get_the_title() ) . '</h1>';
	the_content();
}
wp_footer();
?>
</body>
</html>
