<?php
/** Standalone handoff for private WowInvoice files. */

defined( 'ABSPATH' ) || exit;
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php echo esc_attr( $charset ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( $heading ); ?> | WowInvoice</title>
	<style>
		:root {
			color-scheme: light;
			--canvas: #f1f4fb;
			--surface: #fff;
			--ink: #151d35;
			--muted: #515e75;
			--border: #dce3ef;
			--brand: #3858e9;
			--brand-hover: #2b45c5;
			--brand-tint: #edf1ff;
		}
		* { box-sizing: border-box; }
		body {
			min-block-size: 100vh;
			min-block-size: 100svh;
			margin: 0;
			display: grid;
			place-items: center;
			padding: clamp(1rem, 5vw, 3rem);
			background: var(--canvas);
			color: var(--ink);
			font: 1rem/1.55 system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
		}
		.handoff { inline-size: min(100%, 32rem); min-inline-size: 0; }
		.brand {
			display: flex;
			align-items: center;
			gap: .625rem;
			margin-block-end: 1rem;
			font-size: 1.25rem;
			font-weight: 750;
			letter-spacing: -.025em;
		}
		.card {
			padding: clamp(1.25rem, 5vw, 2rem);
			border: 1px solid var(--border);
			border-radius: 1rem;
			background: var(--surface);
			box-shadow: 0 12px 32px rgb(21 29 53 / 6%);
		}
		.context, .badge, .file, .action, .note { display: flex; align-items: center; }
		.context { gap: .75rem; margin-block-end: 1.25rem; }
		.context-icon {
			display: grid;
			flex: none;
			place-items: center;
			inline-size: 3rem;
			block-size: 3rem;
			border-radius: .75rem;
			background: var(--brand-tint);
			color: var(--brand-hover);
		}
		.badge { gap: .375rem; color: var(--muted); font-size: .8125rem; font-weight: 650; }
		svg { display: block; flex: none; }
		h1 { margin: 0; font-size: clamp(1.625rem, 4vw, 2rem); line-height: 1.15; letter-spacing: -.035em; }
		.message { margin: .75rem 0 0; color: var(--muted); }
		.file {
			gap: .875rem;
			margin-block-start: 1.5rem;
			padding: .875rem 1rem;
			border: 1px solid var(--border);
			border-radius: .625rem;
			background: #f8faff;
		}
		.file > svg { color: var(--brand-hover); }
		.file-details { min-inline-size: 0; }
		.file-name { display: block; overflow-wrap: anywhere; font-size: .9375rem; font-weight: 650; }
		.file-type { display: block; color: var(--muted); font-size: .8125rem; }
		.action {
			justify-content: center;
			gap: .5rem;
			min-block-size: 3rem;
			margin-block-start: 1.5rem;
			padding: .625rem 1rem;
			border: 1px solid transparent;
			border-radius: .625rem;
			background: var(--brand);
			color: #fff;
			font-weight: 650;
			text-align: center;
			text-decoration: none;
		}
		.file + .action { margin-block-start: 1rem; }
		.action:hover { background: var(--brand-hover); }
		.action:focus-visible { outline: 2px solid var(--brand-hover); outline-offset: 3px; }
		[dir="rtl"] .arrow { transform: scaleX(-1); }
		.note { justify-content: center; gap: .5rem; margin: 1rem 0 0; color: var(--muted); font-size: .8125rem; }
		@media (forced-colors: active) {
			.action { border-color: LinkText; color: LinkText; }
			.action:focus-visible { outline-color: Highlight; }
		}
	</style>
</head>
<body>
	<main class="handoff" aria-labelledby="handoff-title">
		<div class="brand">
			<svg width="32" height="32" viewBox="0 0 84 84" aria-hidden="true" focusable="false">
				<circle cx="42" cy="42" r="42" fill="#3858e9"/>
				<path fill="#fff" d="M26.6 59.325 21 65.1V24.15c0-2.9 2.35-5.25 5.25-5.25H54.6v46.2L49 59.325 43.4 65.1l-5.6-5.775-5.6 5.775zM56.7 24.15a3.15 3.15 0 1 1 6.3 0V46.2h-6.3z"/>
				<path stroke="#3858e9" stroke-linecap="round" stroke-width="3.15" d="M29.4 32.55h16.8M29.4 39.9h16.8M29.4 47.25h16.8"/>
			</svg>
			<span>WowInvoice</span>
		</div>
		<div class="card">
			<div class="context">
				<span class="context-icon">
					<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
						<path d="M12 22s7-3.2 7-9V5l-7-3-7 3v8c0 5.8 7 9 7 9Z"/>
						<path d="M9.5 12l1.7 1.7 3.3-3.4"/>
					</svg>
				</span>
				<span class="badge"><?php esc_html_e( 'Private file access', 'wow-pdf-invoices-packing-slips' ); ?></span>
			</div>
			<h1 id="handoff-title"><?php echo esc_html( $heading ); ?></h1>
			<p class="message"><?php echo esc_html( $message ); ?></p>
			<?php if ( $file ) : ?>
				<div class="file">
					<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
						<path d="M13 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-9Z"/>
						<path d="M13 3v7h7M8 14h8m-8 3h5"/>
					</svg>
					<div class="file-details">
						<bdi class="file-name"><?php echo esc_html( $file['name'] ); ?></bdi>
						<span class="file-type"><?php echo esc_html( $file['type'] ); ?></span>
					</div>
				</div>
			<?php endif; ?>
			<?php if ( $action ) : ?>
				<a class="action" href="<?php echo esc_url( $action['url'] ); ?>">
					<?php echo esc_html( $action['label'] ); ?>
					<svg class="arrow" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
						<path d="M5 12h14m-6-6 6 6-6 6"/>
					</svg>
				</a>
			<?php endif; ?>
		</div>
		<?php if ( $file ) : ?>
			<p class="note">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
					<circle cx="12" cy="12" r="9"/>
					<path d="M12 7v5l3 2"/>
				</svg>
				<span><?php esc_html_e( 'Request a new link if this one expires.', 'wow-pdf-invoices-packing-slips' ); ?></span>
			</p>
		<?php endif; ?>
	</main>
</body>
</html>
