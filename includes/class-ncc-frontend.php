<?php
/**
 * Front-end: Google Consent Mode default, asset enqueue, banner markup.
 *
 * @package NiminiCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the consent UI and wires up the client runtime.
 */
class NCC_Frontend {

	/**
	 * Hook registration.
	 */
	public function register() {
		if ( ! NCC_Settings::get( 'enabled' ) ) {
			return;
		}
		// Consent Mode must be set before any Google tag runs. Negative priority so
		// it prints ahead of tags other plugins add to wp_head (GTM, Site Kit, ...).
		add_action( 'wp_head', array( $this, 'consent_mode_default' ), -1000 );
		add_action( 'wp_head', array( $this, 'analytics_tags' ), -999 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_footer', array( $this, 'render_banner' ) );
	}

	/**
	 * Emit Google Consent Mode v2 defaults (all denied until the visitor chooses),
	 * then immediately apply a returning visitor's stored choice so tags that load
	 * later in <head> already see the right state on every page view. When a
	 * Clarity project is configured, the same stored choice is queued for Clarity
	 * (Consent API v2) before its script loads.
	 */
	public function consent_mode_default() {
		$gcm     = NCC_Settings::get( 'google_consent_mode' ) || '' !== NCC_Settings::get( 'ga_id' );
		$clarity = '' !== NCC_Settings::get( 'clarity_id' );
		if ( ! $gcm && ! $clarity ) {
			return;
		}
		$version = (int) NCC_Settings::get( 'consent_version' );
		?>
<script id="ncc-consent-mode-default">
(function(){
	var gcm = <?php echo $gcm ? 'true' : 'false'; ?>, clarity = <?php echo $clarity ? 'true' : 'false'; ?>;
	var k = null;
	try {
		var m = document.cookie.match(/(?:^|; )ncc_consent=([^;]*)/);
		var c = m ? JSON.parse(decodeURIComponent(m[1])) : null;
		if (c && parseInt(c.v, 10) === <?php echo (int) $version; ?>) { k = c.categories || {}; }
	} catch (e) {}
	var g = function (on) { return on ? 'granted' : 'denied'; };
	if (gcm) {
		window.dataLayer = window.dataLayer || [];
		window.gtag = window.gtag || function(){ window.dataLayer.push(arguments); };
		gtag('consent','default',{
			ad_storage:'denied',
			ad_user_data:'denied',
			ad_personalization:'denied',
			analytics_storage:'denied',
			functionality_storage:'denied',
			personalization_storage:'denied',
			security_storage:'granted',
			wait_for_update:500
		});
		gtag('set','ads_data_redaction',true);
		if (k) {
			gtag('consent','update',{
				ad_storage: g(k.marketing),
				ad_user_data: g(k.marketing),
				ad_personalization: g(k.marketing),
				analytics_storage: g(k.analytics),
				functionality_storage: g(k.functional),
				personalization_storage: g(k.functional),
				security_storage: 'granted'
			});
		}
	}
	if (clarity) {
		window.clarity = window.clarity || function(){ (window.clarity.q = window.clarity.q || []).push(arguments); };
		window.clarity('consentv2', { ad_Storage: g(k && k.marketing), analytics_Storage: g(k && k.analytics) });
	}
})();
</script>
		<?php
	}

	/**
	 * Print the GA4 and Microsoft Clarity tags when their IDs are configured.
	 * "strict" mode prints them inert (type="text/plain", released by the banner
	 * script after Analytics consent); "consent_mode" loads them right away and
	 * relies on the consent signals above, so they run cookieless until consent.
	 */
	public function analytics_tags() {
		$ga_id      = (string) NCC_Settings::get( 'ga_id' );
		$clarity_id = (string) NCC_Settings::get( 'clarity_id' );
		if ( '' === $ga_id && '' === $clarity_id ) {
			return;
		}

		// IDs are format-validated on save; escape again on output regardless.
		$hold = 'strict' === NCC_Settings::get( 'analytics_load_mode' )
			? ' type="text/plain" data-ncc-category="analytics"'
			: '';

		if ( '' !== $ga_id ) {
			printf(
				'<script async src="%1$s"%2$s></script>' . "\n",
				esc_url( 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $ga_id ) ),
				$hold // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed literal.
			);
			printf(
				'<script%1$s>window.dataLayer=window.dataLayer||[];window.gtag=window.gtag||function(){dataLayer.push(arguments);};gtag(\'js\',new Date());gtag(\'config\',%2$s);</script>' . "\n",
				$hold, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed literal.
				wp_json_encode( $ga_id )
			);
		}

		if ( '' !== $clarity_id ) {
			printf(
				'<script%1$s>(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,"clarity","script",%2$s);</script>' . "\n",
				$hold, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed literal.
				wp_json_encode( $clarity_id )
			);
		}
	}

	/**
	 * Enqueue front-end styles and the runtime, and hand it its config.
	 */
	public function enqueue() {
		wp_enqueue_style(
			'ncc-banner',
			NCC_URL . 'assets/css/ncc-banner.css',
			array(),
			NCC_VERSION
		);

		wp_enqueue_script(
			'ncc-banner',
			NCC_URL . 'assets/js/ncc-banner.js',
			array(),
			NCC_VERSION,
			true
		);

		wp_add_inline_style( 'ncc-banner', $this->inline_css_vars() );

		$log_enabled = (bool) NCC_Settings::get( 'log_consent' );

		wp_localize_script(
			'ncc-banner',
			'nccConfig',
			array(
				'version'      => (int) NCC_Settings::get( 'consent_version' ),
				'expiryDays'   => (int) NCC_Settings::get( 'consent_expiry_days' ),
				'rejectOnClose'=> (bool) NCC_Settings::get( 'reject_on_close' ),
				'consentMode'  => (bool) NCC_Settings::get( 'google_consent_mode' ) || '' !== NCC_Settings::get( 'ga_id' ),
				'clarity'      => '' !== NCC_Settings::get( 'clarity_id' ),
				'cleanCookies' => (bool) NCC_Settings::get( 'clean_cookies_on_reject' ),
				'cookieName'   => 'ncc_consent',
				'categories'   => $this->active_categories(),
				'log'          => $log_enabled,
				'restUrl'      => $log_enabled ? esc_url_raw( rest_url( NCC_Rest::NAMESPACE . '/consent' ) ) : '',
			)
		);
	}

	/**
	 * The category keys that are actually active (necessary + enabled ones).
	 *
	 * @return array<int,string>
	 */
	private function active_categories() {
		$active = array( 'necessary' );
		foreach ( NCC_Settings::categories() as $cat ) {
			if ( NCC_Settings::get( 'cat_' . $cat . '_enabled' ) ) {
				$active[] = $cat;
			}
		}
		return $active;
	}

	/**
	 * Inline CSS custom properties from the appearance settings.
	 *
	 * @return string
	 */
	private function inline_css_vars() {
		$bg       = NCC_Settings::get( 'color_bg' );
		$text     = NCC_Settings::get( 'color_text' );
		$accent   = NCC_Settings::get( 'color_accent' );
		$atext    = NCC_Settings::get( 'color_accent_text' );
		$defaults = NCC_Settings::defaults();

		// Dark theme swaps only colours the admin left at the light defaults.
		if ( 'dark' === NCC_Settings::get( 'theme' ) ) {
			if ( strtolower( $bg ) === strtolower( $defaults['color_bg'] ) ) {
				$bg = '#1f2430';
			}
			if ( strtolower( $text ) === strtolower( $defaults['color_text'] ) ) {
				$text = '#f2f4f8';
			}
		}

		// Optionally override with colours detected from the theme.
		if ( NCC_Settings::get( 'auto_colors' ) ) {
			$theme  = NCC_Settings::theme_colors();
			$bg     = $theme['color_bg'] ? $theme['color_bg'] : $bg;
			$text   = $theme['color_text'] ? $theme['color_text'] : $text;
			$accent = $theme['color_accent'] ? $theme['color_accent'] : $accent;
			$atext  = $theme['color_accent_text'] ? $theme['color_accent_text'] : $atext;
		}

		$cookie = NCC_Settings::get( 'icon_cookie_color' );
		$chip   = NCC_Settings::get( 'icon_chip_color' );

		return sprintf(
			':root{--ncc-bg:%s;--ncc-text:%s;--ncc-accent:%s;--ncc-accent-text:%s;--ncc-cookie:%s;--ncc-chip:%s;}',
			esc_html( $bg ),
			esc_html( $text ),
			esc_html( $accent ),
			esc_html( $atext ),
			esc_html( $cookie ),
			esc_html( $chip )
		);
	}

	/**
	 * Render the banner + preferences modal markup.
	 * Hidden by default; the runtime decides visibility to survive page caching.
	 */
	public function render_banner() {
		$s        = NCC_Settings::all();
		$t        = NCC_Settings::display_text(); // Visitor text, localized in auto mode.
		$position = 'ncc-pos-' . $s['position'];
		$layout   = 'ncc-layout-' . $s['layout'];
		$theme    = 'ncc-theme-' . $s['theme'];

		$policy_links = '';
		$parts        = array();
		foreach ( array( 'cookie', 'privacy' ) as $which ) {
			$link = NCC_Settings::policy_link( $which );
			if ( $link ) {
				$parts[] = sprintf(
					'<a class="ncc-policy-link" href="%s" rel="noopener">%s</a>',
					esc_url( $link['url'] ),
					esc_html( $link['label'] )
				);
			}
		}
		if ( $parts ) {
			$policy_links = ' <span class="ncc-policy-links">' . implode( ' · ', $parts ) . '</span>';
		}
		?>
<div id="ncc-root" class="ncc-root <?php echo esc_attr( "$theme" ); ?>" hidden>

	<div id="ncc-banner" class="ncc-banner <?php echo esc_attr( "$position $layout" ); ?>" role="dialog" aria-modal="false" aria-labelledby="ncc-title" aria-describedby="ncc-desc" hidden>
		<div class="ncc-banner__body">
			<h2 id="ncc-title" class="ncc-banner__title"><?php echo esc_html( $t['title'] ); ?></h2>
			<div id="ncc-desc" class="ncc-banner__message">
				<?php echo wp_kses( $t['message'], NCC_Settings::allowed_message_html() ); ?><?php echo wp_kses_post( $policy_links ); ?>
			</div>
		</div>
		<div class="ncc-banner__actions">
			<button type="button" class="ncc-btn ncc-btn--ghost" data-ncc-action="preferences"><?php echo esc_html( $t['btn_preferences'] ); ?></button>
			<button type="button" class="ncc-btn ncc-btn--ghost" data-ncc-action="reject"><?php echo esc_html( $t['btn_reject'] ); ?></button>
			<button type="button" class="ncc-btn ncc-btn--primary" data-ncc-action="accept"><?php echo esc_html( $t['btn_accept'] ); ?></button>
		</div>
	</div>

	<div id="ncc-modal" class="ncc-modal" role="dialog" aria-modal="true" aria-labelledby="ncc-modal-title" hidden>
		<div class="ncc-modal__overlay" data-ncc-action="close-modal"></div>
		<div class="ncc-modal__dialog" role="document">
			<div class="ncc-modal__header">
				<h2 id="ncc-modal-title" class="ncc-modal__title"><?php echo esc_html( $t['btn_preferences'] ); ?></h2>
				<button type="button" class="ncc-modal__close" data-ncc-action="close-modal" aria-label="<?php esc_attr_e( 'Close', 'nimini-cookie-consent' ); ?>">&times;</button>
			</div>
			<div class="ncc-modal__content">

				<?php $this->render_category_row( 'necessary', $t['cat_necessary_title'], $t['cat_necessary_desc'], true, true ); ?>

				<?php
				foreach ( NCC_Settings::categories() as $cat ) {
					if ( ! $s[ 'cat_' . $cat . '_enabled' ] ) {
						continue;
					}
					$this->render_category_row(
						$cat,
						$t[ 'cat_' . $cat . '_title' ],
						$t[ 'cat_' . $cat . '_desc' ],
						false,
						false
					);
				}
				?>

			</div>
			<div class="ncc-modal__footer">
				<button type="button" class="ncc-btn ncc-btn--ghost" data-ncc-action="reject"><?php echo esc_html( $t['btn_reject'] ); ?></button>
				<button type="button" class="ncc-btn ncc-btn--ghost" data-ncc-action="accept"><?php echo esc_html( $t['btn_accept'] ); ?></button>
				<button type="button" class="ncc-btn ncc-btn--primary" data-ncc-action="save"><?php echo esc_html( $t['btn_save'] ); ?></button>
			</div>
		</div>
	</div>

	<?php if ( $s['show_revisit'] ) : ?>
	<button type="button" id="ncc-revisit" class="ncc-revisit ncc-revisit--<?php echo esc_attr( $s['revisit_position'] ); ?>" aria-label="<?php esc_attr_e( 'Cookie preferences', 'nimini-cookie-consent' ); ?>" title="<?php esc_attr_e( 'Cookie preferences', 'nimini-cookie-consent' ); ?>" data-ncc-action="preferences" hidden>
		<svg class="ncc-revisit__icon" width="30" height="30" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
			<!-- Cookie body (colour editable via the "Cookie icon" picker) -->
			<circle cx="16" cy="16" r="12" fill="var(--ncc-cookie, #D9A05A)"/>
			<!-- Soft inner shading for a baked look -->
			<circle cx="16" cy="16" r="12" fill="var(--ncc-chip, #5C3A1E)" fill-opacity="0.12"/>
			<!-- Bite taken out of the top-right, filled with the badge background -->
			<circle cx="27" cy="7" r="6.5" fill="var(--ncc-bg, #ffffff)"/>
			<!-- Chocolate chips (colour editable via the "Cookie chips" picker) -->
			<circle cx="11" cy="12" r="2" fill="var(--ncc-chip, #5C3A1E)"/>
			<circle cx="17.5" cy="20" r="2.3" fill="var(--ncc-chip, #5C3A1E)"/>
			<circle cx="10.5" cy="20.5" r="1.6" fill="var(--ncc-chip, #5C3A1E)"/>
			<circle cx="20.5" cy="13.5" r="1.5" fill="var(--ncc-chip, #5C3A1E)"/>
			<circle cx="22.5" cy="20.5" r="1.3" fill="var(--ncc-chip, #5C3A1E)"/>
			<circle cx="15" cy="10" r="1.1" fill="var(--ncc-chip, #5C3A1E)"/>
			<!-- A couple of lighter crumbs -->
			<circle cx="14" cy="16" r="0.9" fill="var(--ncc-chip, #5C3A1E)" fill-opacity="0.6"/>
			<circle cx="19" cy="16.5" r="0.8" fill="var(--ncc-chip, #5C3A1E)" fill-opacity="0.6"/>
		</svg>
	</button>
	<?php endif; ?>

</div>
		<?php
	}

	/**
	 * Render a single category toggle row.
	 *
	 * @param string $key      Category key.
	 * @param string $title    Title.
	 * @param string $desc     Description.
	 * @param bool   $locked   Always-on (necessary).
	 * @param bool   $checked  Default checked state.
	 */
	private function render_category_row( $key, $title, $desc, $locked, $checked ) {
		$input_id = 'ncc-cat-' . sanitize_html_class( $key );
		?>
		<div class="ncc-cat">
			<div class="ncc-cat__head">
				<label class="ncc-cat__label" for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html( $title ); ?></label>
				<span class="ncc-switch">
					<input
						type="checkbox"
						id="<?php echo esc_attr( $input_id ); ?>"
						class="ncc-switch__input"
						data-ncc-category="<?php echo esc_attr( $key ); ?>"
						<?php checked( $checked ); ?>
						<?php disabled( $locked ); ?>
					/>
					<span class="ncc-switch__track" aria-hidden="true"></span>
				</span>
			</div>
			<p class="ncc-cat__desc"><?php echo esc_html( $desc ); ?></p>
		</div>
		<?php
	}
}
