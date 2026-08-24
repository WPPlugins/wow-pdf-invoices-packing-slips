<?php // phpcs:ignore
/**
 * Checkout VAT/tax field.
 *
 * @package WINV\Includes\Frontend
 */

namespace WINV\Includes\Frontend;

use WINV\Includes\DB;
use WINV\Includes\Utils\Flags;
use WC_Abstract_Order;
use WC_Customer;
use WC_Order;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Runtime support for the invoice builder checkout VAT/tax field.
 */
class CheckoutField {

	private const FIELD_ID        = 'winv/checkout-field';
	private const CLASSIC_FIELD   = 'winv_checkout_field';
	private const ORDER_META_KEY  = '_winv_checkout_field';
	private const USER_META_KEY   = 'winv_checkout_field';
	private const SHADOW_META_KEY = '_wc_other/winv/checkout-field';

	/**
	 * Setup hooks.
	 */
	public function __construct() {
		if ( Flags::is_free_user() || ! $this->is_enabled() ) {
			return;
		}

		add_action( 'woocommerce_edit_account_form', array( $this, 'display_my_account_field' ), 20 );
		add_action( 'woocommerce_save_account_details_errors', array( $this, 'validate_my_account_field' ), 20, 2 );
		add_action( 'woocommerce_save_account_details', array( $this, 'save_my_account_field' ), 20, 1 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'display_admin_order_field' ), 10, 1 );

		add_action( 'woocommerce_init', array( $this, 'register_block_field' ) );
		add_filter( 'woocommerce_get_default_value_for_' . self::FIELD_ID, array( $this, 'get_block_default_value' ), 10, 3 );
		add_filter( 'woocommerce_sanitize_additional_field', array( $this, 'sanitize_block_field' ), 10, 2 );
		add_action( 'woocommerce_set_additional_field_value', array( $this, 'save_block_field' ), 10, 4 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'cleanup_block_order_meta' ), 10, 1 );

		add_filter( 'woocommerce_checkout_fields', array( $this, 'add_classic_field' ), 10, 1 );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_classic_field' ), 10, 2 );
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_classic_field' ), 10, 2 );
		add_filter( 'woocommerce_checkout_get_value', array( $this, 'set_classic_field_value' ), 10, 2 );
	}

	/**
	 * Register the block checkout field.
	 *
	 * @return void
	 */
	public function register_block_field(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}

		woocommerce_register_additional_checkout_field(
			array(
				'id'                => self::FIELD_ID,
				'label'             => $this->get_label(),
				'location'          => $this->get_block_location(),
				'type'              => 'text',
				'required'          => $this->is_required(),
				'sanitize_callback' => array( $this, 'sanitize_registered_block_value' ),
				'validate_callback' => array( $this, 'validate_block_value' ),
			)
		);
	}

	/**
	 * Sanitize callback used by the Blocks field registry.
	 *
	 * @param mixed $field_value Field value.
	 * @return string
	 */
	public function sanitize_registered_block_value( $field_value ): string {
		return $this->normalize_value( $field_value );
	}

	/**
	 * Sanitize the block field.
	 *
	 * @param mixed  $field_value Field value.
	 * @param string $field_key Field key.
	 * @return mixed
	 */
	public function sanitize_block_field( $field_value, $field_key ) {
		if ( self::FIELD_ID !== $field_key ) {
			return $field_value;
		}

		return $this->normalize_value( $field_value );
	}

	/**
	 * Validate the block field.
	 *
	 * @param WP_Error $errors Error object.
	 * @param string   $field_key Field key.
	 * @param mixed    $field_value Field value.
	 * @return void
	 */
	public function validate_block_field( WP_Error $errors, $field_key, $field_value ): void {
		if ( self::FIELD_ID !== $field_key ) {
			return;
		}

		$this->add_required_error( $errors, $field_value );
	}

	/**
	 * Validate callback used by the Blocks field registry.
	 *
	 * @param mixed $field_value Field value.
	 * @return WP_Error|void
	 */
	public function validate_block_value( $field_value ) {
		$errors = new WP_Error();
		$this->add_required_error( $errors, $field_value );

		return $errors->has_errors() ? $errors : null;
	}

	/**
	 * Save the block checkout field.
	 *
	 * @param string $key Field key.
	 * @param mixed  $value Field value.
	 * @param string $group Field group.
	 * @param object $wc_object WooCommerce data object.
	 * @return void
	 */
	public function save_block_field( string $key, $value, string $group, object $wc_object ): void {
		if ( self::FIELD_ID !== $key ) {
			return;
		}

		$value = $this->normalize_value( $value );

		if ( $wc_object instanceof WC_Abstract_Order ) {
			$this->save_order_value( $wc_object, $value );
			$customer_id = $wc_object instanceof WC_Order ? (int) $wc_object->get_customer_id() : 0;
			$this->save_customer_value( $customer_id, $value );
			return;
		}

		if ( $wc_object instanceof WC_Customer ) {
			$this->save_customer_value( (int) $wc_object->get_id(), $value );
		}
	}

	/**
	 * Remove WooCommerce Blocks shadow meta from orders.
	 *
	 * @param WC_Abstract_Order $order Order.
	 * @return void
	 */
	public function cleanup_block_order_meta( WC_Abstract_Order $order ): void {
		$order->delete_meta_data( self::SHADOW_META_KEY );
		$order->save_meta_data();
	}

	/**
	 * Add the field to the classic checkout order section.
	 *
	 * @param mixed $fields Checkout fields.
	 * @return array
	 */
	public function add_classic_field( $fields ): array {
		$fields = is_array( $fields ) ? $fields : array();

		if ( ! isset( $fields['order'] ) || ! is_array( $fields['order'] ) ) {
			$fields['order'] = array();
		}

		$fields['order'][ self::CLASSIC_FIELD ] = array(
			'type'         => 'text',
			'label'        => $this->get_label(),
			'required'     => $this->is_required(),
			'class'        => array( 'form-row-wide' ),
			'priority'     => 30,
			'autocomplete' => 'off',
		);

		return $fields;
	}

	/**
	 * Prefill the classic checkout field.
	 *
	 * @param mixed  $value Current value.
	 * @param string $input Field input id.
	 * @return mixed
	 */
	public function set_classic_field_value( $value, string $input ) {
		if ( self::CLASSIC_FIELD !== $input || ! is_user_logged_in() ) {
			return $value;
		}

		return $this->get_default_customer_value( get_current_user_id() );
	}

	/**
	 * Validate classic checkout submission.
	 *
	 * @param mixed    $data Posted checkout data.
	 * @param WP_Error $errors Error object.
	 * @return void
	 */
	public function validate_classic_field( $data, $errors ): void {
		if ( ! $errors instanceof WP_Error ) {
			return;
		}

		$value = is_array( $data ) ? ( $data[ self::CLASSIC_FIELD ] ?? '' ) : '';
		$this->add_required_error( $errors, $value );
	}

	/**
	 * Save the classic checkout field.
	 *
	 * @param int   $order_id Order id.
	 * @param array $data Checkout data.
	 * @return void
	 */
	public function save_classic_field( int $order_id, array $data ): void {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$value = $this->normalize_value( $data[ self::CLASSIC_FIELD ] ?? '' );

		$this->save_order_value( $order, $value );
		$this->save_customer_value( (int) $order->get_customer_id(), $value );
	}

	/**
	 * Render the My Account field.
	 *
	 * @return void
	 */
	public function display_my_account_field(): void {
		$user_id = get_current_user_id();

		woocommerce_form_field(
			self::CLASSIC_FIELD,
			array(
				'type'         => 'text',
				'label'        => $this->get_label(),
				'required'     => $this->is_required(),
				'class'        => array( 'form-row-wide' ),
				'autocomplete' => 'off',
			),
			$this->get_default_customer_value( $user_id )
		);
	}

	/**
	 * Validate the My Account field.
	 *
	 * @param WP_Error $errors Error object.
	 * @param mixed    $user User object.
	 * @return WP_Error
	 */
	public function validate_my_account_field( WP_Error $errors, $user ): WP_Error {
		$value = isset( $_POST[ self::CLASSIC_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::CLASSIC_FIELD ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		$this->add_required_error( $errors, $value );

		return $errors;
	}

	/**
	 * Save the My Account field.
	 *
	 * @param int $user_id User id.
	 * @return void
	 */
	public function save_my_account_field( int $user_id ): void {
		$value = isset( $_POST[ self::CLASSIC_FIELD ] ) ? $this->normalize_value( wp_unslash( $_POST[ self::CLASSIC_FIELD ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in normalize_value().

		$this->save_customer_value( $user_id, $value );
	}

	/**
	 * Display the saved value in the order admin billing details.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public function display_admin_order_field( WC_Order $order ): void {
		$value = $this->normalize_value( $order->get_meta( self::ORDER_META_KEY, true ) );

		if ( '' === $value ) {
			return;
		}

		printf(
			'<p><strong>%1$s:</strong> %2$s</p>',
			esc_html( $this->get_label() ),
			esc_html( $value )
		);
	}

	/**
	 * Get a default block checkout value.
	 *
	 * @param mixed  $value Default value.
	 * @param string $group Field group.
	 * @param object $wc_object WooCommerce data object.
	 * @return mixed
	 */
	public function get_block_default_value( $value, string $group, object $wc_object ) {
		if ( $wc_object instanceof WC_Customer ) {
			return $this->get_default_customer_value( (int) $wc_object->get_id() );
		}

		if ( is_user_logged_in() ) {
			return $this->get_default_customer_value( get_current_user_id() );
		}

		return $value;
	}

	/**
	 * Check whether the field is enabled.
	 *
	 * @return bool
	 */
	private function is_enabled(): bool {
		$settings = $this->get_settings();
		return ! empty( $settings['enableVat'] ) && ( $settings['vatSource'] ?? '' ) === 'wow-pdf-invoices-packing-slips';
	}

	/**
	 * Check whether the field is required.
	 *
	 * @return bool
	 */
	private function is_required(): bool {
		$settings = $this->get_settings();
		return ! empty( $settings['checkoutFieldRequired'] );
	}

	/**
	 * Get the field label.
	 *
	 * @return string
	 */
	private function get_label(): string {
		$settings = $this->get_settings();
		$label    = isset( $settings['checkoutFieldLabel'] ) ? $this->normalize_value( $settings['checkoutFieldLabel'] ) : '';

		return '' !== $label ? $label : __( 'VAT / Tax ID', 'wow-pdf-invoices-packing-slips' );
	}

	/**
	 * Normalize a submitted field value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private function normalize_value( $value ): string {
		return trim( sanitize_text_field( (string) $value ) );
	}

	/**
	 * Get the saved customer value.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	private function get_default_customer_value( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return '';
		}

		return $this->normalize_value( get_user_meta( $user_id, self::USER_META_KEY, true ) );
	}

	/**
	 * Get the block checkout field location.
	 *
	 * @return string
	 */
	private function get_block_location(): string {
		return 'order';
	}

	/**
	 * Get normalized invoice settings.
	 *
	 * @return array
	 */
	private function get_settings(): array {
		$settings = DB::get_instance()->get_data( 'inv' );

		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Add a required-field validation error when needed.
	 *
	 * @param WP_Error $errors Error object.
	 * @param mixed    $value Field value.
	 * @return void
	 */
	private function add_required_error( WP_Error $errors, $value ): void {
		if ( ! $this->is_required() || '' !== $this->normalize_value( $value ) ) {
			return;
		}

		$errors->add(
			'winv_checkout_field_required',
			sprintf(
				/* translators: %s: Checkout VAT/tax field label. */
				__( 'Please enter %s.', 'wow-pdf-invoices-packing-slips' ),
				$this->get_label()
			)
		);
	}

	/**
	 * Save or delete the canonical order meta.
	 *
	 * @param WC_Abstract_Order $order Order.
	 * @param string            $value Value.
	 * @return void
	 */
	private function save_order_value( WC_Abstract_Order $order, string $value ): void {
		if ( '' === $value ) {
			$order->delete_meta_data( self::ORDER_META_KEY );
		} else {
			$order->update_meta_data( self::ORDER_META_KEY, $value );
		}

		$order->save_meta_data();
	}

	/**
	 * Save or delete the canonical customer meta.
	 *
	 * @param int    $user_id User id.
	 * @param string $value Value.
	 * @return void
	 */
	private function save_customer_value( int $user_id, string $value ): void {
		if ( $user_id <= 0 ) {
			return;
		}

		if ( '' === $value ) {
			delete_user_meta( $user_id, self::USER_META_KEY );
			return;
		}

		update_user_meta( $user_id, self::USER_META_KEY, $value );
	}
}
