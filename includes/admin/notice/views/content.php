<?php
/**
 * Text and button notice.
 *
 * @package WINV\Notice
 *
 * @var \WINV\Includes\Admin\Notice\Content_Notice $notice
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="winv-content-notice-wrapper notice data_collection_notice"
style="border-left: 3px solid <?php echo esc_attr( $notice->get( 'border_color' ) ); ?>;"
>
	<?php
	if ( $notice->get( 'is_discount_logo' ) ) {
		?>
		<div class="winv-content-notice-discout-icon"> <img src="<?php echo esc_url( $notice->get( 'icon' ) ); ?>"/>  </div>
		<?php
	} else {
		?>
		<div class="winv-content-notice-icon"> <img src="<?php echo esc_url( $notice->get( 'icon' ) ); ?>"/>  </div>
		<?php
	}
	?>

	<div class="winv-notice-content-wrapper">
		<div class="">
			<strong><?php echo esc_html( $notice->get( 'content_heading' ) ); ?> </strong>
		<?php echo $notice->get_subheading_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from wp_kses_post() and esc_html() in Content_Notice. ?>
		</div>
		<div class="winv-content-notice-buttons">
	<?php if ( $notice->get( 'is_discount_logo' ) ) : ?>
				<a class="winv-content-discount_btn" href="<?php echo esc_url( $notice->get_url() ); ?>" target="_blank">
					<?php echo esc_html( $notice->get( 'button_text' ) ); ?>
				</a>
			<?php else : ?>
				<a class="winv-content-notice-btn button button-primary" href="<?php echo esc_url( $notice->get_url() ); ?>" target="_blank" style="background-color: <?php echo ! empty( $notice->get( 'background_color' ) ) ? esc_attr( $notice->get( 'background_color' ) ) : '#86a62c'; ?>;">
				<?php echo esc_html( $notice->get( 'button_text' ) ); ?>

				</a>
			<?php endif; ?>
		</div>
	</div>
	<a href="<?php echo esc_url( $notice->get_dismiss_url() ); ?>" class="winv-content-notice-close"><span class="winv-content-notice-close-icon dashicons dashicons-dismiss"> </span></a>
</div>
