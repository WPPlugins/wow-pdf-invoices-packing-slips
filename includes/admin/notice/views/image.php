<?php
/**
 * Image banner notice.
 *
 * @package WINV\Notice
 *
 * @var \WINV\Includes\Admin\Notice\Image_Notice $notice
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="winv-notice-wrapper winv-image-notice-wrapper notice wc-install winv-free-notice">
	<div class="wc-install-body winv-image-banner">
		<a class="wc-dismiss-notice winv-content-notice-close" href="<?php echo esc_url( $notice->get_dismiss_url() ); ?>"><span class="winv-content-notice-close-icon dashicons dashicons-dismiss" style="color: <?php echo esc_attr( $notice->get( 'close_color' ) ); ?>;"> </span></a>
		<a class="winv-btn-image" target="_blank" href="<?php echo esc_url( $notice->get_url() ); ?>">
			<img loading="lazy" src="<?php echo esc_url( $notice->get( 'banner_src' ) ); ?>" alt="Discount Banner"/>
		</a>
	</div>
</div>

