<?php //phpcs:ignore
/**
 * Plugin Deactivation Handler.
 *
 * @package winv\Deactive
 */

namespace WINV\Includes\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Handles plugin deactivation feedback and reporting.
 */
class Deactive {

	/**
	 * Plugin slug
	 *
	 * @var string
	 */
	private $plugin_slug = 'wow-pdf-invoices-packing-slips';

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $pagenow;

		if ( 'plugins.php' === $pagenow ) {
			add_action( 'admin_footer', array( $this, 'get_source_data_callback' ) );
		}
		add_action( 'wp_ajax_winv_deactive_plugin', array( $this, 'send_plugin_data' ) );
	}

	/**
	 * Send plugin deactivation data to remote server.
	 *
	 * @return void
	 */
	public function send_plugin_data() {
		DurbinClient::send( DurbinClient::DEACTIVATE_ACTION );
		wp_send_json_success();
	}

	/**
	 * Output deactivation modal markup, CSS, and JS.
	 *
	 * @return void
	 */
	public function get_source_data_callback() {
		$this->deactive_container_css();
		$this->deactive_container_js();
		$this->deactive_html_container();
	}

	/**
	 * Get deactivation reasons and field settings.
	 *
	 * @return array[] List of deactivation options.
	 */
	public function get_deactive_settings() {
		return array(
			array(
				'id'    => 'not-working',
				'input' => false,
				'text'  => __( 'The plugin isn’t working properly.', 'wow-pdf-invoices-packing-slips' ),
			),
			array(
				'id'    => 'limited-features',
				'input' => false,
				'text'  => __( 'Limited features on the free version.', 'wow-pdf-invoices-packing-slips' ),
			),
			array(
				'id'          => 'better-plugin',
				'input'       => true,
				'text'        => __( 'I found a better plugin.', 'wow-pdf-invoices-packing-slips' ),
				'placeholder' => __( 'Please share which plugin.', 'wow-pdf-invoices-packing-slips' ),
			),
			array(
				'id'    => 'temporary-deactivation',
				'input' => false,
				'text'  => __( "It's a temporary deactivation.", 'wow-pdf-invoices-packing-slips' ),
			),
			array(
				'id'          => 'other',
				'input'       => true,
				'text'        => __( 'Other.', 'wow-pdf-invoices-packing-slips' ),
				'placeholder' => __( 'Please share the reason.', 'wow-pdf-invoices-packing-slips' ),
			),
		);
	}

	/**
	 * Output HTML for the deactivation modal.
	 *
	 * @return void
	 */
	public function deactive_html_container() {
		?>
		<div class="winv-modal" id="winv-deactive-modal">
			<div class="winv-modal-wrap">
			
				<div class="winv-modal-header">
					<h2><?php esc_html_e( 'Quick Feedback', 'wow-pdf-invoices-packing-slips' ); ?></h2>
					<button class="winv-modal-cancel"><span class="dashicons dashicons-no-alt"></span></button>
				</div>

				<div class="winv-modal-body">
					<h3><?php esc_html_e( 'If you have a moment, please let us know why you are deactivating WowInvoice:', 'wow-pdf-invoices-packing-slips' ); ?></h3>
					<ul class="winv-modal-input">
						<?php foreach ( $this->get_deactive_settings() as $key => $setting ) { ?>
							<li>
								<label>
									<input type="radio" <?php echo 0 == $key ? 'checked="checked"' : ''; ?> id="<?php echo esc_attr( $setting['id'] ); ?>" name="<?php echo esc_attr( $this->plugin_slug ); ?>" value="<?php echo esc_attr( $setting['text'] ); ?>">
									<div class="winv-reason-text"><?php echo esc_html( $setting['text'] ); ?></div>
									<?php if ( isset( $setting['input'] ) && $setting['input'] ) { ?>
										<textarea placeholder="<?php echo esc_attr( $setting['placeholder'] ); ?>" class="winv-reason-input <?php echo $key == 0 ? 'winv-active' : ''; ?> <?php echo esc_html( $setting['id'] ); ?>"></textarea>
									<?php } ?>
								</label>
							</li>
						<?php } ?>
					</ul>
				</div>

				<div class="winv-modal-footer">
					<a class="winv-modal-submit winv-btn winv-btn-primary" href="#"><?php esc_html_e( 'Submit & Deactivate', 'wow-pdf-invoices-packing-slips' ); ?><span class="dashicons dashicons-update rotate"></span></a>
					<a class="winv-modal-deactive" href="#"><?php esc_html_e( 'Skip & Deactivate', 'wow-pdf-invoices-packing-slips' ); ?></a>
				</div>
				
			</div>
		</div>
		<?php
	}

	/**
	 * Output inline CSS for the modal.
	 *
	 * @return void
	 */
	public function deactive_container_css() {
		?>
		<style type="text/css">
			.winv-modal {
				position: fixed;
				z-index: 99999;
				top: 0;
				right: 0;
				bottom: 0;
				left: 0;
				background: rgba(0,0,0,0.5);
				display: none;
				box-sizing: border-box;
				overflow: scroll;
			}
			.winv-modal * {
				box-sizing: border-box;
			}
			.winv-modal.modal-active {
				display: block;
			}
			.winv-modal-wrap {
				max-width: 870px;
				width: 100%;
				position: relative;
				margin: 10% auto;
				background: #fff;
			}
			.winv-reason-input{
				display: none;
			}
			.winv-reason-input.winv-active{
				display: block;
			}
			.rotate{
				animation: rotate 1.5s linear infinite; 
			}
			@keyframes rotate{
				to{ transform: rotate(360deg); }
			}
			.winv-popup-rotate{
				animation: popupRotate 1s linear infinite; 
			}
			@keyframes popupRotate{
				to{ transform: rotate(360deg); }
			}
			#winv-deactive-modal {
				background: rgb(0 0 0 / 85%);
				overflow: hidden;
			}
			#winv-deactive-modal .winv-modal-wrap {
				max-width: 570px;
				border-radius: 5px;
				margin: 5% auto;
				overflow: hidden
			}
			#winv-deactive-modal .winv-modal-header {
				padding: 17px 30px;
				border-bottom: 1px solid #ececec;
				display: flex;
				align-items: center;
				background: #f5f5f5;
			}
			#winv-deactive-modal .winv-modal-header .winv-modal-cancel {
				padding: 0;
				border-radius: 100px;
				border: 1px solid #b9b9b9;
				background: none;
				color: #b9b9b9;
				cursor: pointer;
				transition: 400ms;
			}
			#winv-deactive-modal .winv-modal-header .winv-modal-cancel:focus {
				color: red;
				border: 1px solid red;
				outline: 0;
			}
			#winv-deactive-modal .winv-modal-header .winv-modal-cancel:hover {
				color: red;
				border: 1px solid red;
			}
			#winv-deactive-modal .winv-modal-header h2 {
				margin: 0;
				padding: 0;
				flex: 1;
				line-height: 1;
				font-size: 20px;
				text-transform: uppercase;
				color: #8e8d8d;
			}
			#winv-deactive-modal .winv-modal-body {
				padding: 25px 30px;
			}
			#winv-deactive-modal .winv-modal-body h3{
				padding: 0;
				margin: 0;
				line-height: 1.4;
				font-size: 15px;
			}
			#winv-deactive-modal .winv-modal-body ul {
				margin: 25px 0 10px;
			}
			#winv-deactive-modal .winv-modal-body ul li {
				display: flex;
				margin-bottom: 10px;
				color: #807d7d;
			}
			#winv-deactive-modal .winv-modal-body ul li:last-child {
				margin-bottom: 0;
			}
			#winv-deactive-modal .winv-modal-body ul li label {
				align-items: center;
				width: 100%;
			}
			#winv-deactive-modal .winv-modal-body ul li label input {
				padding: 0 !important;
				margin: 0;
				display: inline-block;
			}
			#winv-deactive-modal .winv-modal-body ul li label textarea {
				margin-top: 8px;
				width: 100% !important;
			}
			#winv-deactive-modal .winv-modal-body ul li label .winv-reason-text {
				margin-left: 8px;
				display: inline-block;
			}
			#winv-deactive-modal .winv-modal-footer {
				padding: 0 30px 30px 30px;
				display: flex;
				align-items: center;
			}
			#winv-deactive-modal .winv-modal-footer .winv-modal-submit {
				display: flex;
				align-items: center;
				padding: 12px 22px;
				border-radius: 3px;
				background: #0062ff;
				color: #fff;
				font-size: 16px;
				font-weight: 600;
				text-decoration: none;
			}
			#winv-deactive-modal .winv-modal-footer .winv-modal-submit span {
				margin-left: 4px;
				display: none;
			}
			#winv-deactive-modal .winv-modal-footer .winv-modal-submit.loading span {
				display: block;
			}
			#winv-deactive-modal .winv-modal-footer .winv-modal-deactive {
				margin-left: auto;
				color: #c5c5c5;
				text-decoration: none;
			}
			.wpxpo-btn-tracking-notice {
				display: flex;
				align-items: center;
				flex-wrap: wrap;
				padding: 5px 0;
			}
			.wpxpo-btn-tracking-notice .wpxpo-btn-tracking {
				margin: 0 5px;
				text-decoration: none;
			}
		</style>
		<?php
	}

	/**
	 * Output inline JavaScript for the modal logic.
	 *
	 * @return void
	 */
	public function deactive_container_js() {
		?>
		<script id="winv-deactive-js" type="text/javascript">
			jQuery( document ).ready( function( $ ) {
				'use strict';

				// Modal Radio Input Click Action
				$('.winv-modal-input input[type=radio]').on( 'change', function(e) {
					$('.winv-reason-input').removeClass('winv-active');
					$('.winv-modal-input').find( '.'+$(this).attr('id') ).addClass('winv-active');
				});

				// Modal Cancel Click Action
				$( document ).on( 'click', '.winv-modal-cancel', function(e) {
					$( '#winv-deactive-modal' ).removeClass( 'modal-active' );
				});
				
				$(document).on('click', function(event) {
					const $popup = $('#winv-deactive-modal');
					const $modalWrap = $popup.find('.winv-modal-wrap');

					if ( !$modalWrap.is(event.target) && $modalWrap.has(event.target).length === 0 && $popup.hasClass('modal-active')) {
						$popup.removeClass('modal-active');
					}
				});

				// Deactivate Button Click Action
				$( document ).on( 'click', '#deactivate-wow-pdf-invoices-packing-slips', function(e) {
					e.preventDefault();
					e.stopPropagation();
					$( '#winv-deactive-modal' ).addClass( 'modal-active' );
					$( '.winv-modal-deactive' ).attr( 'href', $(this).attr('href') );
					$( '.winv-modal-submit' ).attr( 'href', $(this).attr('href') );
				});

				// Submit to Remote Server
				$( document ).on( 'click', '.winv-modal-submit', function(e) {
					e.preventDefault();
					
					$(this).addClass('loading');
					const url = $(this).attr('href')

					$.ajax({
						url: '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>',
						type: 'POST',
						data: { 
							action: 'winv_deactive_plugin',
							cause_id: $('#winv-deactive-modal input[type=radio]:checked').attr('id'),
							cause_title: $('#winv-deactive-modal .winv-modal-input input[type=radio]:checked').val(),
							cause_details: $('#winv-deactive-modal .winv-reason-input.winv-active').val()
						},
						success: function (data) {
							$( '#winv-deactive-modal' ).removeClass( 'modal-active' );
							window.location.href = url;
						},
						error: function(xhr) {
							console.log( 'Error occured. Please try again' + xhr.statusText + xhr.responseText );
						},
					});

				});

			});
		</script>
		<?php
	}
}
