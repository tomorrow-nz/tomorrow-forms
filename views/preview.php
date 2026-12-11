<?php

use Tomorrow\Forms\Preview\Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tomorrow_forms_chrome = Page::hasChrome();

if ( $tomorrow_forms_chrome ) {
	get_header();
} else {
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
	<?php
	wp_body_open();
}
?>
<div class="tomorrow-form-preview">
	<?php echo Page::form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
<?php
if ( $tomorrow_forms_chrome ) {
	get_footer();
} else {
	wp_footer();
	?>
</body>
</html>
	<?php
}
