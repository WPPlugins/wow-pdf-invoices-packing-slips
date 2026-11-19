<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Plugin autoloader requires hyphenated class names.
/** Normal WordPress login and nonce-bound, per-connection authorization. @package WINV */
namespace WINV\Includes\Mcp;
defined( 'ABSPATH' ) || exit;
final class OAuthConsent {
	/**
	 * Handles content security policy.
	 *
	 * @param mixed $redirect Method input.
	 * @return mixed Method result.
	 */
	public static function content_security_policy( $redirect = null ) {
		$destination = '';
		if ( $redirect && OAuthClientRegistry::valid_redirect( $redirect ) ) {
			$parts = wp_parse_url( $redirect );
			$host  = trim( $parts['host'], '[]' );
			if ( filter_var( $host, FILTER_VALIDATE_IP ) || preg_match( '/^[a-z0-9.-]+$/iD', $host ) ) {
				$destination = ' ' . $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
			}
		}
		// Browsers apply form-action to redirects after POST, including native OAuth callbacks.
		return "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; form-action 'self'" . $destination . "; frame-ancestors 'none'; base-uri 'none'";
	}
	/**
	 * Handles failure.
	 *
	 * @param mixed $error Method input.
	 * @return void Method result.
	 */
	private static function failure( $error ) {
		wp_die( esc_html( $error->get_error_message() ), 'OAuth authorization', array( 'response' => $error->get_error_data()['status'] ?? 400 ) ); }
	/**
	 * Handles tls.
	 *
	 * @return void Method result.
	 */
	private static function tls() {
		if ( ! is_ssl() ) {
			self::failure( OAuthStore::error( 'https_required' ) );
		}
		if ( ! Server::readiness()['ready'] || ! OAuthBridge::ready() || 'off' === Access::policy()['mode'] ) {
			self::failure( OAuthStore::error( 'temporarily_unavailable', 503 ) );
		}
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Frame-Options: DENY' );
		header( 'Content-Security-Policy: ' . self::content_security_policy() );
	}
	/**
	 * Handles login.
	 *
	 * @return void Method result.
	 */
	public static function login() {
		self::tls();
		$url = add_query_arg( rawurlencode_deep( wp_unslash( $_GET ) ), set_url_scheme( admin_url( 'admin-post.php' ), 'https' ) );
		wp_safe_redirect( wp_login_url( $url ), 302 );
		exit;
	}
	/**
	 * Handles deny anonymous.
	 *
	 * @return void Method result.
	 */
	public static function deny_anonymous() {
		self::failure( OAuthStore::error( 'access_denied', 401 ) ); }
	/**
	 * Handles authorize.
	 *
	 * @return void Method result.
	 */
	public static function authorize() {
		self::tls();
		if ( ! is_user_logged_in() ) {
			self::login(); }
		if ( true !== OAuthStore::limit( 'authorize-ip:' . ( $_SERVER['REMOTE_ADDR'] ?? 'unknown' ), 30, 60 ) ) {
			self::failure( OAuthStore::error( 'temporarily_unavailable', 429 ) ); }
		$args = wp_unslash( $_GET );
		foreach ( $args as $key => $value ) {
			if ( ! is_string( $value ) || strlen( $value ) > 4096 ) {
				self::failure( OAuthStore::error( 'invalid_request' ) ); }
		}
		if ( 'code' !== ( $args['response_type'] ?? '' ) ) {
			self::failure( OAuthStore::error( 'unsupported_response_type' ) ); }
		$client = OAuthClientRegistry::get( $args['client_id'] ?? '' );
		if ( is_wp_error( $client ) ) {
			self::failure( $client ); }
		$transaction = OAuthStore::begin( $client, $args, get_current_user_id() );
		if ( is_wp_error( $transaction ) ) {
			if ( ! empty( $transaction->get_error_data()['switch_account'] ) ) {
				status_header( 403 );
				self::render( $client, $args );
				exit;
			}
			self::failure( $transaction ); }
		self::render( $client, $args, $transaction );
		exit;
	}
	/**
	 * Render consent or account recovery for a validated authorization request.
	 *
	 * @param array      $client Registered OAuth client.
	 * @param array      $args   Original authorization parameters.
	 * @param array|null $tx     Consent transaction, only for an eligible account.
	 * @return void
	 */
	private static function render( array $client, array $args, ?array $tx = null ) {
		if ( $tx ) {
			// The destination comes from the validated, nonce-bound server transaction.
			header( 'Content-Security-Policy: ' . self::content_security_policy( $tx['data']['redirect_uri'] ) );
		}
		$user            = wp_get_current_user();
		$account         = $user->user_email ?: $user->user_login;
		$account_initial = strtoupper( wp_html_excerpt( $user->display_name ?: $user->user_login, 1, '' ) );
		$client_initials = '';
		foreach ( array_slice( preg_split( '/\s+/', trim( wp_strip_all_tags( $client['name'] ) ) ), 0, 2 ) as $part ) {
			$client_initials .= strtoupper( wp_html_excerpt( $part, 1, '' ) );
		}
		// Restart with the original request, excluding unrelated query parameters.
		$resume_args   = array_intersect_key( $args, array_flip( array( 'response_type', 'client_id', 'redirect_uri', 'resource', 'scope', 'state', 'code_challenge', 'code_challenge_method' ) ) );
		$authorize_url = add_query_arg(
			rawurlencode_deep( array( 'action' => 'winv_mcp_oauth_authorize' ) + $resume_args ),
			set_url_scheme( admin_url( 'admin-post.php' ), 'https' )
		);
		$title         = $tx ? __( 'Authorize MCP connection', 'wow-pdf-invoices-packing-slips' ) : __( 'Use an account with permission', 'wow-pdf-invoices-packing-slips' );
		header( 'Content-Type: text/html; charset=utf-8' );
		?><!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="utf-8">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title><?php echo esc_html( $title ); ?></title>
			<style>
				:root { color-scheme: light; }
				* { box-sizing: border-box; }
				body { margin: 0; min-height: 100vh; padding: 0 20px; background: #e9edf5; color: #172b49; font: 13px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; -webkit-font-smoothing: antialiased; }
				.oauth-shell { width: 100%; max-width: 384px; margin: 22px auto 28px; }
				.brand { display: flex; align-items: center; justify-content: center; gap: 8px; height: 30px; margin-bottom: 18px; }
				.brand img { display: block; }
				.consent-card { padding: 28px; background: #fff; border: 1px solid #d8e0ee; border-radius: 17px; box-shadow: 0 1px 2px #172b4908, 0 10px 28px #172b490a; text-align: center; }
				.connection { display: flex; justify-content: center; align-items: center; gap: 12px; margin-bottom: 20px; }
				.client-icon { display: grid; place-items: center; width: 46px; height: 46px; border: 1px solid #d2ddfa; border-radius: 14px; background: #e7ecfa; color: #2045b0; font-size: 14px; font-weight: 650; }
				.connection img { display: block; }
				.connection-wire { position: relative; width: 66px; border-top: 2px dotted #99a9c5; }
				.connection-lock { position: absolute; top: 0; left: 50%; display: grid; place-items: center; width: 22px; height: 22px; transform: translate(-50%, -50%); border: 1.5px solid #99a9c5; border-radius: 50%; background: #fff; color: #284493; }
				h1 { margin: 0; font-size: 24px; line-height: 1.25; font-weight: 650; letter-spacing: -.65px; }
				.request-copy { margin: 8px 0 0; line-height: 19px; overflow-wrap: anywhere; }
				.request-copy strong { font-weight: 600; }
				.site-name { display: table; max-width: 100%; margin: 0 auto; padding: 0 7px; border: 1px solid #dce3ef; border-radius: 5px; background: #edf1f8; font-size: 12px; font-weight: 600; }
				.account { display: flex; align-items: center; gap: 10px; min-height: 52px; margin: 22px 0 20px; padding: 9px 11px; border: 1px solid #e0e6f2; border-radius: 10px; background: #f5f7fc; text-align: start; }
				.account-avatar { display: grid; flex-shrink: 0; place-items: center; width: 28px; height: 28px; border-radius: 50%; background: #172b49; color: #fff; font-size: 12px; font-weight: 600; }
				.account-details { flex: 1; min-width: 0; line-height: 17px; }
				.account-label { display: block; color: #64748b; font-size: 11px; }
				.account-email { display: block; font-size: 12px; font-weight: 500; overflow-wrap: anywhere; }
				a { color: #24469c; text-underline-offset: 2px; }
				.switch-account { flex-shrink: 0; font-size: 11px; font-weight: 500; }
				.actions { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 9px; }
				button, .switch-action { min-height: 40px; padding: 9px 16px; border: 1px solid #c5d1e8; border-radius: 10px; background: #fff; color: #172b49; font: inherit; font-weight: 600; cursor: pointer; }
				button.primary, .switch-action { border-color: #284394; background: #284394; color: #fff; }
				button.primary:hover, .switch-action:hover { border-color: #203779; background: #203779; }
				.switch-action { display: block; text-decoration: none; }
				.permission-copy { margin: 0 0 16px; }
				button.secondary { min-width: 73px; }
				button.secondary:hover { background: #f0f3fa; }
				a:focus-visible, button:focus-visible { outline: 2px solid #0c54fc; outline-offset: 3px; }
				.return-copy { margin: 12px 0 0; color: #64748b; font-size: 11px; line-height: 16px; overflow-wrap: anywhere; }
				.return-copy a { color: inherit; }
				@media (max-width: 360px) { body { padding: 0 16px; } .consent-card { padding: 24px 20px; } h1 { font-size: 22px; } .account { gap: 8px; padding-inline: 9px; } }
			</style>
		</head>
		<body>
			<div class="oauth-shell">
				<header class="brand">
					<img src="<?php echo esc_url( WINV_URL . 'assets/img/logo-icon.svg' ); ?>" width="30" height="30" alt="">
					<img src="<?php echo esc_url( WINV_URL . 'assets/img/logo-text.svg' ); ?>" width="116" height="19" alt="WowInvoice">
				</header>
				<main class="consent-card" aria-labelledby="consent-title">
					<div class="connection" aria-hidden="true">
						<span class="client-icon"><?php echo esc_html( $client_initials ?: 'M' ); ?></span>
						<span class="connection-wire"><span class="connection-lock"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><rect x="5" y="10" width="14" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg></span></span>
						<img src="<?php echo esc_url( WINV_URL . 'assets/img/logo-icon.svg' ); ?>" width="46" height="46" alt="">
					</div>
					<h1 id="consent-title"><?php echo esc_html( $title ); ?></h1>
					<p class="request-copy">
						<?php
						printf(
							/* translators: %s: OAuth client name. */
							esc_html__( '%s requests access to', 'wow-pdf-invoices-packing-slips' ),
							'<strong>' . esc_html( $client['name'] ) . '</strong>'
						);
						?>
						<span class="site-name"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
					</p>
					<div class="account">
						<span class="account-avatar" aria-hidden="true"><?php echo esc_html( $account_initial ); ?></span>
						<div class="account-details">
							<span class="account-label"><?php esc_html_e( 'Signed in as', 'wow-pdf-invoices-packing-slips' ); ?></span>
							<span class="account-email"><?php echo esc_html( $account ); ?></span>
						</div>
						<?php if ( $tx ) : ?>
							<a class="switch-account" href="<?php echo esc_url( wp_logout_url( $authorize_url ) ); ?>" aria-label="<?php esc_attr_e( 'Sign in with a different account', 'wow-pdf-invoices-packing-slips' ); ?>"><?php esc_html_e( 'Not you?', 'wow-pdf-invoices-packing-slips' ); ?></a>
						<?php endif; ?>
					</div>
					<?php if ( $tx ) : ?>
						<p><?php esc_html_e( 'This connection requests the following permissions. The current AI Tools mode also limits what the app can do.', 'wow-pdf-invoices-packing-slips' ); ?></p>
						<ul>
							<?php
							$scope_labels = array(
								'mcp:read'       => __( 'Read document configuration and saved order document status.', 'wow-pdf-invoices-packing-slips' ),
								'mcp:write'      => __( 'Generate order documents.', 'wow-pdf-invoices-packing-slips' ),
								'mcp:reset'      => __( 'Reset saved document template snapshots.', 'wow-pdf-invoices-packing-slips' ),
								'mcp:configure' => __( 'Review and change document settings.', 'wow-pdf-invoices-packing-slips' ),
								'mcp:private-documents' => __( 'Preview real orders and open retained private PDFs.', 'wow-pdf-invoices-packing-slips' ),
								'mcp:order-activity' => __( 'Record staff-confirmed printing.', 'wow-pdf-invoices-packing-slips' ),
								'mcp:export' => __( 'Review and run private Pro exports.', 'wow-pdf-invoices-packing-slips' ),
								'offline_access' => __( 'Keep the connection active when you are away.', 'wow-pdf-invoices-packing-slips' ),
							);
							foreach ( explode( ' ', $tx['data']['scope'] ) as $scope ) :
								?>
								<li><?php echo esc_html( $scope_labels[ $scope ] ); ?></li>
							<?php endforeach; ?>
						</ul>
						<form method="post" action="<?php echo esc_url( set_url_scheme( admin_url( 'admin-post.php' ), 'https' ) ); ?>">
							<input type="hidden" name="action" value="winv_mcp_oauth_consent">
							<input type="hidden" name="transaction" value="<?php echo esc_attr( $tx['transaction'] ); ?>">
							<?php wp_nonce_field( 'winv_mcp_oauth_consent_' . $tx['transaction'], '_wpnonce', false ); ?>
							<?php foreach ( explode( ' ', $tx['data']['scope'] ) as $scope ) : ?>
								<input type="hidden" name="scopes[]" value="<?php echo esc_attr( $scope ); ?>">
							<?php endforeach; ?>
							<div class="actions">
								<button class="primary" type="submit" name="decision" value="allow"><?php esc_html_e( 'Allow connection', 'wow-pdf-invoices-packing-slips' ); ?></button>
								<button class="secondary" type="submit" name="decision" value="deny"><?php esc_html_e( 'Deny', 'wow-pdf-invoices-packing-slips' ); ?></button>
							</div>
						</form>
						<p class="return-copy">
							<?php
							printf(
								/* translators: %s: OAuth client name. */
								esc_html__( 'You’ll return to %s after you choose.', 'wow-pdf-invoices-packing-slips' ),
								esc_html( $client['name'] )
							);
							printf(
								/* translators: %s: Link to WowInvoice AI Tools. */
								' ' . esc_html__( 'Revoke access anytime in %s.', 'wow-pdf-invoices-packing-slips' ),
								'<a href="' . esc_url( admin_url( 'admin.php?page=winv-dashboard#ai-tools' ) ) . '">' . esc_html__( 'WowInvoice → AI Tools', 'wow-pdf-invoices-packing-slips' ) . '</a>'
							);
							?>
						</p>
					<?php else : ?>
						<p class="permission-copy"><?php esc_html_e( 'This WordPress account cannot connect WowInvoice. Sign in with a site administrator account to continue, or ask your site administrator for help.', 'wow-pdf-invoices-packing-slips' ); ?></p>
						<a class="switch-action" href="<?php echo esc_url( wp_logout_url( $authorize_url ) ); ?>"><?php esc_html_e( 'Sign in with a different account', 'wow-pdf-invoices-packing-slips' ); ?></a>
					<?php endif; ?>
				</main>
			</div>
		</body>
		</html>
		<?php
	}
	/**
	 * Handles submit.
	 *
	 * @return void Method result.
	 */
	public static function submit() {
		self::tls();
		if ( ! is_user_logged_in() ) {
			self::deny_anonymous(); }
		$data = wp_unslash( $_POST );
		if ( ! is_string( $data['transaction'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $data['transaction'] ) || ! is_string( $data['_wpnonce'] ?? null ) || ! is_array( $data['scopes'] ?? array() ) || count( $data['scopes'] ?? array() ) > count( OAuthResources::supported_scopes() ) ) {
			self::failure( OAuthStore::error( 'invalid_request' ) ); }
		foreach ( $data['scopes'] ?? array() as $scope ) {
			if ( ! is_string( $scope ) ) {
				self::failure( OAuthStore::error( 'invalid_scope' ) ); }
		}
		if ( ! in_array( $data['decision'] ?? '', array( 'allow', 'deny' ), true ) ) {
			self::failure( OAuthStore::error( 'invalid_request' ) ); }
		$approved = 'allow' === $data['decision'] ? ( $data['scopes'] ?? array() ) : array();
		if ( 'allow' === $data['decision'] && ! $approved ) {
			self::failure( OAuthStore::error( 'invalid_scope' ) ); }
		$result = OAuthStore::consent( $data['transaction'], $approved, $data['_wpnonce'] );
		if ( is_wp_error( $result ) ) {
			self::failure( $result ); }
		// The redirect is read from the nonce-bound server transaction and validated client registry.
		wp_redirect( self::callback_url( $result ), 302 );
		exit;
	}
	/**
	 * Handles callback url.
	 *
	 * @param array $result Method input.
	 * @return mixed Method result.
	 */
	public static function callback_url( array $result ) {
		$params = array(
			'state' => $result['state'],
			'iss'   => OAuthEndpoints::issuer(),
		);
		$params[ isset( $result['code'] ) ? 'code' : 'error' ] = $result['code'] ?? $result['error'];
		return add_query_arg( rawurlencode_deep( $params ), $result['redirect_uri'] );
	}
}
