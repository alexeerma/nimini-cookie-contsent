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
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_footer', array( $this, 'render_banner' ) );
	}

	/**
	 * Emit Google Consent Mode v2 defaults (all denied until the visitor chooses),
	 * then immediately apply a returning visitor's stored choice so tags that load
	 * later in <head> already see the right state on every page view.
	 */
	public function consent_mode_default() {
		if ( ! NCC_Settings::get( 'google_consent_mode' ) ) {
			return;
		}
		$version = (int) NCC_Settings::get( 'consent_version' );
		?>
<script id="ncc-consent-mode-default">
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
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
(function(){
	try {
		var m = document.cookie.match(/(?:^|; )ncc_consent=([^;]*)/);
		if (!m) { return; }
		var c = JSON.parse(decodeURIComponent(m[1]));
		if (!c || parseInt(c.v, 10) !== <?php echo (int) $version; ?>) { return; }
		var k = c.categories || {};
		gtag('consent','update',{
			ad_storage: k.marketing ? 'granted' : 'denied',
			ad_user_data: k.marketing ? 'granted' : 'denied',
			ad_personalization: k.marketing ? 'granted' : 'denied',
			analytics_storage: k.analytics ? 'granted' : 'denied',
			functionality_storage: k.functional ? 'granted' : 'denied',
			personalization_storage: k.functional ? 'granted' : 'denied',
			security_storage: 'granted'
		});
	} catch (e) {}
})();
</script>
		<?php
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
				'consentMode'  => (bool) NCC_Settings::get( 'google_consent_mode' ),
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
