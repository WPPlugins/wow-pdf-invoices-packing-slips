<?php // phpcs:ignore

/**
 * Document verification and token management.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents;

use WC_Order;
use WC_Order_Refund;
use WINV\Includes\DB;
use WINV\Includes\Documents\Abstracts\Document;
use WINV\Includes\Utils\OrderHelper;
use WINV\Includes\Utils\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * DocumentVerification class.
 */
final class DocumentVerification {
	const REWRITE_VERSION_OPTION = 'winv_rewrite_ver';
	const DEFAULT_ACTION         = 'd';

	/**
	 * Compact document type codes used in public URLs.
	 *
	 * @return array<string, string>
	 */
	private static function get_document_type_codes() {
		return array(
			'inv' => 'i',
			'cn'  => 'c',
			'ps'  => 'p',
			'pl'  => 'l',
			'dn'  => 'n',
			'sl'  => 's',
		);
	}

	/**
	 * Register verification rewrite hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action(
			'init',
			function () {
				self::add_rewrite_rules();
				self::maybe_flush_rewrite_rules();
			}
		);

		add_filter(
			'query_vars',
			function ( $vars ) {
				$vars[] = 'winv_data';
				return $vars;
			}
		);

		add_action(
			'template_redirect',
			array( __CLASS__, 'handle_request' )
		);
	}

	/**
	 * Handle incoming public document verification requests.
	 *
	 * @return void
	 */
	public static function handle_request() {
		$data = get_query_var( 'winv_data' );

		if ( ! $data ) {
			return;
		}

		$data = self::parse_request_data( $data );

		$order_id = absint( $data['o'] ?? 0 );
		$doc_type = sanitize_key( $data['d'] ?? '' );
		$token    = trim( (string) ( $data['t'] ?? '' ) );
		$action   = sanitize_key( $data['a'] ?? '' );

		if ( empty( $order_id ) || empty( $doc_type ) || empty( $token ) || ! in_array( $action, array( 'd', 'p', 'v' ), true ) ) {
			wp_die(
				esc_html__( 'Invalid data.', 'wow-pdf-invoices-packing-slips' ),
				esc_html__( 'Verification Failed', 'wow-pdf-invoices-packing-slips' ),
				array( 'response' => 400 )
			);
		}

		if ( ! self::verify_document_token( $order_id, $doc_type, $token ) ) {
			wp_die(
				esc_html__( 'The document verification link is invalid or has expired.', 'wow-pdf-invoices-packing-slips' ),
				esc_html__( 'Verification Failed', 'wow-pdf-invoices-packing-slips' ),
				array( 'response' => 403 )
			);
		}

		if ( in_array( $action, array( 'd', 'p' ), true ) ) {
			$result = DocumentService::render_document_for_order( $order_id, $doc_type );

			if ( ! $result || '' === $result['bytes'] ) {
				wp_die(
					esc_html__( 'The document could not be generated.', 'wow-pdf-invoices-packing-slips' ),
					'd' === $action
						? esc_html__( 'Download Failed', 'wow-pdf-invoices-packing-slips' )
						: esc_html__( 'Print Failed', 'wow-pdf-invoices-packing-slips' ),
					array( 'response' => 500 )
				);
			}

			DocumentService::stream_download(
				$result['bytes'],
				$result['filename'],
				$result['mime'] ?? 'application/pdf',
				'p' === $action
			);
		} elseif ( 'v' === $action ) {
			$order = OrderHelper::get_order( $order_id );

			if ( ! $order ) {
				wp_die(
					esc_html__( 'Order not found.', 'wow-pdf-invoices-packing-slips' ),
					esc_html__( 'Verification Failed', 'wow-pdf-invoices-packing-slips' ),
					array( 'response' => 404 )
				);
			}

			$document = DocumentService::instantiate_document( $order, $doc_type );

			if ( ! $document ) {
				wp_die(
					esc_html__( 'The document could not be verified.', 'wow-pdf-invoices-packing-slips' ),
					esc_html__( 'Verification Failed', 'wow-pdf-invoices-packing-slips' ),
					array( 'response' => 404 )
				);
			}

			self::render_verification_page( $order, $document, $doc_type, $order_id );
		}

		exit;
	}

	/**
	 * Render the public document verification page.
	 *
	 * @param \WC_Order|\WC_Order_Refund $order Order instance.
	 * @param Document                   $document Document instance.
	 * @param string                     $doc_type Document type.
	 * @param int                        $order_id Order ID.
	 * @return void
	 */
	private static function render_verification_page( $order, $document, $doc_type, $order_id ) {
		$doc_type      = sanitize_key( $doc_type );
		$order_id      = absint( $order_id );
		$definition    = DocumentRegistry::get_definition( $doc_type );
		$doc_settings  = DB::get_instance()->get_data()[ $doc_type ] ?? array();
		$store_data    = DB::get_instance()->get_store_data();
		$identity      = OrderHelper::get_identity_data( $order, $doc_type );
		$totals        = OrderHelper::get_totals_data( $order );
		$download_url  = self::get_document_secure_url( $order_id, $doc_type, 'd' );
		$doc_label     = $definition['label'];
		$store_name    = trim( (string) ( $store_data['storeName'] ?? '' ) );
		$logo_url      = Utils::get_store_logo_url();
		$customer_name = OrderHelper::get_verification_customer_name( $order );
		$payment_text  = OrderHelper::get_verification_payment_text( $order );
		$page_title    = sprintf(
			/* translators: %s: document label. */
			__( 'Verified %s', 'wow-pdf-invoices-packing-slips' ),
			$doc_label
		);

		$meta_rows = array(
			array(
				'label' => __( 'Order No', 'wow-pdf-invoices-packing-slips' ),
				'value' => '#' . (string) ( $identity['order_number'] ?? $order_id ),
			),
		);

		if ( ! empty( $identity['invoice_number'] ) ) {
			$meta_rows[] = array(
				'label' => self::get_primary_document_label( $doc_type, $doc_settings, $doc_label ),
				'value' => (string) ( $identity['invoice_number'] ),
			);
		}

		if ( ! empty( $identity['invoice_date'] ) ) {
			$meta_rows[] = array(
				'label' => self::get_document_date_label( $doc_type, $doc_settings ),
				'value' => (string) ( $identity['invoice_date'] ?? '' ),
			);
		}

		if ( ! empty( $store_data['storeTaxLabel'] ) && ! empty( $store_data['storeTaxId'] ) ) {
			$meta_rows[] = array(
				'label' => (string) $store_data['storeTaxLabel'],
				'value' => (string) $store_data['storeTaxId'],
			);
		}

		$summary_rows = array(
			array(
				'label' => __( 'Customer Name', 'wow-pdf-invoices-packing-slips' ),
				'value' => $customer_name,
			),
			array(
				'label' => __( 'Payment', 'wow-pdf-invoices-packing-slips' ),
				'value' => $payment_text,
			),
		);

		// Credit notes show the credited amount, not the order's own
		// subtotal/tax/total — same case-classified reconciliation used by
		// the PDF (CreditNoteCaseBuilder), not the order-wide totals.
		// See docs/credit-note-case-rendering-plan.md.
		$credit_note_totals = 'cn' === $doc_type ? self::get_credit_note_verification_totals( $order ) : null;

		if ( null !== $credit_note_totals ) {
			$summary_rows = array_merge( $summary_rows, $credit_note_totals );
		} else {
			$summary_rows[] = array(
				'label' => __( 'Subtotal', 'wow-pdf-invoices-packing-slips' ),
				'value' => OrderHelper::format_money( (float) $totals['subtotal'], $order, true ),
			);
			$summary_rows[] = array(
				'label' => __( 'Total Tax', 'wow-pdf-invoices-packing-slips' ),
				'value' => OrderHelper::get_verification_tax_display( $order, $totals ),
			);
			$summary_rows[] = array(
				'label' => __( 'Total', 'wow-pdf-invoices-packing-slips' ),
				'value' => OrderHelper::format_money( (float) $totals['total'], $order, true ),
			);
		}

		nocache_headers();
		status_header( 200 );

		?>
			<!doctype html>
			<html <?php language_attributes(); ?>>
			<head>
				<meta charset="<?php bloginfo( 'charset' ); ?>">
				<meta name="viewport" content="width=device-width, initial-scale=1">
				<title><?php echo esc_html( $page_title ); ?></title>
				<style>
					:root {
						color-scheme: light;
						--winv-page-bg: #ececec;
						--winv-card-bg: #ffffff;
						--winv-card-border: #d7d7d7;
						--winv-row-border: #d8d8d8;
						--winv-text: #222222;
						--winv-text-soft: #6a6a6a;
						--winv-button: #1f1f1f;
						--winv-button-hover: #111111;
						--winv-shadow: 0 18px 48px rgba(0, 0, 0, 0.08);
						--winv-radius: 18px;
					}

					* {
						box-sizing: border-box;
					}

					html,
					body {
						margin: 0;
						padding: 0;
						min-height: 100vh;
						min-height: 100dvh;
					}

					body {
						font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
						background:
							radial-gradient(circle at top, rgba(255,255,255,0.95), rgba(236,236,236,0.92) 42%, rgba(225,225,225,1) 100%);
						color: var(--winv-text);
						display: flex;
						align-items: center;
						justify-content: center;
					}

					a {
						color: inherit;
					}

					.winv-verification {
						width: min(100%, 860px);
						margin: 0 auto;
						padding: 12px;
					}

					.winv-verification__card {
						background: var(--winv-card-bg);
						border: 1px solid rgba(255,255,255,0.7);
						border-radius: var(--winv-radius);
						box-shadow: var(--winv-shadow);
						overflow: hidden;
					}

					.winv-verification__header {
						padding: 20px 18px 16px;
						text-align: center;
					}

					.winv-verification__brand {
						display: inline-flex;
						align-items: center;
						justify-content: center;
						gap: 12px;
						max-width: 100%;
					}

					.winv-verification__logo {
						display: block;
						max-width: min(220px, 58vw);
						max-height: 64px;
						width: auto;
						height: auto;
						object-fit: contain;
					}

					.winv-verification__store-name {
						font-size: 1.6rem;
						font-weight: 800;
						letter-spacing: -0.03em;
					}

					.winv-verification__body {
						padding: 0 14px 14px;
					}

					.winv-verification__table {
						width: 100%;
						border-collapse: separate;
						border-spacing: 0;
						margin: 0 0 12px;
						border: 1px solid var(--winv-card-border);
						border-radius: 12px;
						overflow: hidden;
						background: #fafafa;
					}

					.winv-verification__table tr + tr td {
						border-top: 1px solid var(--winv-row-border);
					}

					.winv-verification__table td {
						padding: 12px 14px;
						font-size: 0.95rem;
						line-height: 1.35;
						background: rgba(255,255,255,0.7);
					}

					.winv-verification__table td:first-child {
						width: 42%;
						color: #3d3d3d;
						background: #f3f3f3;
					}

					.winv-verification__table td:last-child {
						font-weight: 500;
						/* text-align: right; */
					}

					.winv-verification__actions {
						padding: 8px 0 4px;
					}

					.winv-verification__button {
						display: inline-flex;
						align-items: center;
						justify-content: center;
						width: 100%;
						min-height: 52px;
						padding: 14px 18px;
						border: 0;
						border-radius: 12px;
						background: var(--winv-button);
						color: #ffffff;
						font-size: 0.98rem;
						font-weight: 700;
						text-decoration: none;
						letter-spacing: 0.01em;
						transition: background 0.18s ease, transform 0.18s ease;
					}

					.winv-verification__button:hover,
					.winv-verification__button:focus-visible {
						background: var(--winv-button-hover);
						transform: translateY(-1px);
					}

					.winv-verification__button:focus-visible {
						outline: 2px solid #000;
						outline-offset: 2px;
					}

					@media (min-width: 768px) {
						.winv-verification {
							padding: 48px 24px 56px;
						}

						.winv-verification__card {
							padding: 10px;
						}

						.winv-verification__header {
							padding-top: 24px;
						}

						.winv-verification__body {
							padding: 0 20px 20px;
						}
					}
				</style>
			</head>
			<body>
				<main class="winv-verification">
					<section class="winv-verification__card">
						<header class="winv-verification__header">
							<div class="winv-verification__brand">
								<?php if ( '' !== $logo_url ) : ?>
									<img class="winv-verification__logo" src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $store_name ? $store_name : $doc_label ); ?>">
								<?php elseif ( '' !== $store_name ) : ?>
									<div class="winv-verification__store-name"><?php echo esc_html( $store_name ); ?></div>
								<?php endif; ?>
							</div>
						</header>

						<div class="winv-verification__body">
							<table class="winv-verification__table" aria-label="<?php echo esc_attr__( 'Document details', 'wow-pdf-invoices-packing-slips' ); ?>">
								<tbody>
									<?php foreach ( $meta_rows as $row ) : ?>
										<tr>
											<td><?php echo esc_html( (string) $row['label'] ); ?></td>
											<td><?php echo esc_html( (string) $row['value'] ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>

							<table class="winv-verification__table" aria-label="<?php echo esc_attr__( 'Order summary', 'wow-pdf-invoices-packing-slips' ); ?>">
								<tbody>
									<?php foreach ( $summary_rows as $row ) : ?>
										<tr>
											<td><?php echo esc_html( (string) $row['label'] ); ?></td>
											<td><?php echo esc_html( (string) $row['value'] ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>

							<?php if ( $download_url ) : ?>
								<div class="winv-verification__actions">
									<a class="winv-verification__button" href="<?php echo esc_url( $download_url ); ?>"><?php esc_html_e( 'Download PDF', 'wow-pdf-invoices-packing-slips' ); ?></a>
								</div>
							<?php endif; ?>
						</div>
					</section>
				</main>
			</body>
			</html>
		<?php
	}

	/**
	 * Build credit-note summary rows (Net/Tax/Adjustment/TOTAL CREDIT)
	 * aggregated across all refunds on the order, matching the PDF's
	 * case-classified totals instead of the order's own subtotal/tax/total.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance (always the parent
	 *                                        WC_Order here — see OrderHelper::get_order()).
	 * @return array<int, array{label: string, value: string}>|null Null when there is no refund to summarize.
	 */
	private static function get_credit_note_verification_totals( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return null;
		}

		$case_data = CreditNoteCaseBuilder::build_for_order( $order );

		return $case_data ? $case_data['totals'] : null;
	}

	/**
	 * Resolve the primary document number label.
	 *
	 * @param string $doc_type Document type.
	 * @param array  $doc_settings Document settings.
	 * @param string $doc_label Document label.
	 * @return string
	 */
	private static function get_primary_document_label( $doc_type, array $doc_settings, $doc_label ) {
		$doc_type = sanitize_key( $doc_type );

		if ( 'cn' === $doc_type ) {
			return trim( (string) ( $doc_settings['creditNoteNoLabel'] ?? __( 'Credit Note No', 'wow-pdf-invoices-packing-slips' ) ) );
		}

		if ( 'inv' === $doc_type ) {
			return trim( (string) ( $doc_settings['invoiceNumberLabel'] ?? __( 'Invoice No', 'wow-pdf-invoices-packing-slips' ) ) );
		}

		return sprintf(
			/* translators: %s: document label. */
			__( '%s No', 'wow-pdf-invoices-packing-slips' ),
			$doc_label
		);
	}

	/**
	 * Resolve the document date label.
	 *
	 * @param string $doc_type Document type.
	 * @param array  $doc_settings Document settings.
	 * @return string
	 */
	private static function get_document_date_label( $doc_type, array $doc_settings ) {
		$doc_type = sanitize_key( $doc_type );

		if ( 'cn' === $doc_type ) {
			return trim( (string) ( $doc_settings['creditNoteDateLabel'] ?? __( 'Credit Note Date', 'wow-pdf-invoices-packing-slips' ) ) );
		}

		if ( 'inv' === $doc_type ) {
			return trim( (string) ( $doc_settings['invoiceDateLabel'] ?? __( 'Invoice Date', 'wow-pdf-invoices-packing-slips' ) ) );
		}

		return __( 'Document Date', 'wow-pdf-invoices-packing-slips' );
	}

	/**
	 * Build a signed public document download URL for QR codes.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $doc_type Document type.
	 * @param string $action Action type.
	 * @return string|null
	 */
	public static function get_document_secure_url( $order_id, $doc_type, $action = 'd' ) {
		$order_id = absint( $order_id );
		$doc_type = sanitize_key( $doc_type );
		$action   = sanitize_key( $action );

		if ( ! $order_id || ! DocumentService::is_valid_document_type( $doc_type ) || ! in_array( $action, array( 'd', 'p', 'v' ), true ) ) {
			return null;
		}

		$token = self::create_document_token( $order_id, $doc_type );
		$code  = self::get_document_type_code( $doc_type );

		if ( '' === $token || '' === $code ) {
			return null;
		}

		$parts = array(
			base_convert( (string) $order_id, 10, 36 ),
			$code,
		);

		if ( self::DEFAULT_ACTION !== $action ) {
			$parts[] = $action;
		}

		$parts[] = $token;

		return home_url( '/i/' ) . implode( '.', $parts );
	}

	/**
	 * Create an HMAC signature for a public document download.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $doc_type Document type.
	 * @return string
	 */
	public static function create_document_token( $order_id, $doc_type ) {
		$order_id      = absint( $order_id );
		$doc_type      = sanitize_key( $doc_type );
		$document_hash = self::get_document_hash( $order_id, $doc_type );

		if ( ! $order_id || '' === $document_hash ) {
			return '';
		}

		$token = hash_hmac(
			'md5',
			implode( '_', array( $order_id, $document_hash ) ),
			wp_salt(),
			true
		);

		return self::base64_url_encode( $token );
	}

	/**
	 * Verify an HMAC signature for a public document download.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $doc_type Document type.
	 * @param string $hash Provided hash.
	 * @return bool
	 */
	public static function verify_document_token( $order_id, $doc_type, $hash ) {
		$hash = trim( (string) $hash );

		if ( '' === $hash ) {
			return false;
		}

		$expected_hash = self::create_document_token( $order_id, $doc_type );

		return '' !== $expected_hash && hash_equals( $expected_hash, $hash );
	}

	/**
	 * Resolve the stable document identifier used for signed downloads.
	 *
	 * Uses the persistent document id when available, otherwise falls back to
	 * the document type so non-numbered documents can still be verified.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $doc_type Document type.
	 * @return string
	 */
	public static function get_document_hash( $order_id, $doc_type ) {
		$order_id = absint( $order_id );
		$doc_type = sanitize_key( $doc_type );

		if ( ! $order_id || ! DocumentService::is_valid_document_type( $doc_type ) ) {
			return '';
		}

		$order = OrderHelper::get_order( $order_id );

		if ( ! $order ) {
			return '';
		}

		$document = DocumentService::instantiate_document( $order, $doc_type );

		if ( ! $document ) {
			return '';
		}

		return $document->get_hash();
	}

	/**
	 * Parse compact request payload from the public route.
	 *
	 * @param string $payload Encoded route payload.
	 * @return array<string, string|int>
	 */
	private static function parse_request_data( $payload ) {
		$payload = trim( (string) $payload );
		$parts   = array_values( array_filter( explode( '.', $payload ), 'strlen' ) );

		if ( count( $parts ) < 3 || count( $parts ) > 4 ) {
			return array();
		}

		$order_id = absint( base_convert( strtolower( (string) $parts[0] ), 36, 10 ) );
		$doc_type = self::get_document_type_from_code( $parts[1] );
		$action   = self::DEFAULT_ACTION;
		$token    = '';

		if ( 3 === count( $parts ) ) {
			$token = (string) $parts[2];
		} else {
			$action = sanitize_key( (string) $parts[2] );
			$token  = (string) $parts[3];
		}

		return array(
			'o' => $order_id,
			'd' => $doc_type,
			'a' => $action,
			't' => $token,
		);
	}

	/**
	 * Resolve compact code for a document type.
	 *
	 * @param string $doc_type Document type.
	 * @return string
	 */
	private static function get_document_type_code( $doc_type ) {
		$doc_type = sanitize_key( $doc_type );

		return self::get_document_type_codes()[ $doc_type ] ?? '';
	}

	/**
	 * Resolve document type from a compact code.
	 *
	 * @param string $code Compact document type code.
	 * @return string
	 */
	private static function get_document_type_from_code( $code ) {
		$code = sanitize_key( $code );

		return (string) array_search( $code, self::get_document_type_codes(), true );
	}

	/**
	 * Encode binary data using URL-safe base64 without padding.
	 *
	 * @param string $value Raw binary string.
	 * @return string
	 */
	private static function base64_url_encode( $value ) {
		return rtrim( strtr( base64_encode( (string) $value ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}


	/**
	 * Register token rewrite rules.
	 *
	 * @return void
	 */
	private static function add_rewrite_rules() {
		add_rewrite_rule(
			'^i/([a-zA-Z0-9._-]+)/?$',
			'index.php?winv_data=$matches[1]',
			'top'
		);
	}

	/**
	 * Flush rewrite rules once per rewrite version.
	 *
	 * @return void
	 */
	private static function maybe_flush_rewrite_rules() {
		$stored_version = (string) get_option( self::REWRITE_VERSION_OPTION, '' );

		if ( WINV_REWRITE_VER === $stored_version ) {
			return;
		}

		flush_rewrite_rules( false );
		update_option( self::REWRITE_VERSION_OPTION, WINV_REWRITE_VER, false );
	}
}
