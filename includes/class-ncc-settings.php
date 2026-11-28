<?php
/**
 * Settings storage, defaults and sanitization.
 *
 * @package NiminiCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central settings model. One option row, one sanitizer, one defaults map.
 */
class NCC_Settings {

	const OPTION_KEY = 'ncc_settings';

	/**
	 * Colour fields rejected during the last sanitize() call.
	 *
	 * @var array<int,string>
	 */
	private static $invalid_colors = array();

	/**
	 * Colour fields rejected during the last sanitize() call (for an admin notice).
	 *
	 * @return array<int,string>
	 */
	public static function invalid_colors() {
		return self::$invalid_colors;
	}

	/**
	 * Normalize user colour input to #rrggbb / #rgb, or '' if unusable.
	 * Accepts a missing "#" and strips an alpha channel (#rrggbbaa).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function normalize_hex( $value ) {
		$value = strtolower( trim( (string) $value ) );
		if ( '' === $value ) {
			return '';
		}
		if ( '#' !== $value[0] ) {
			$value = '#' . $value;
		}
		if ( 9 === strlen( $value ) ) {
			$value = substr( $value, 0, 7 );
		}
		$hex = sanitize_hex_color( $value );
		return $hex ? $hex : '';
	}

	/**
	 * Non-necessary categories the UI exposes. "necessary" is implicit and always on.
	 *
	 * @return array<int,string>
	 */
	public static function categories() {
		return array( 'functional', 'analytics', 'marketing' );
	}

	/**
	 * Default settings map. Every readable key must exist here.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			// Behaviour.
			'enabled'                 => 1,
			'lang_mode'               => 'manual',   // manual|auto (auto = match site locale).
			'position'                => 'bottom',   // bottom|top|bottom-left|bottom-right.
			'layout'                  => 'box',      // box|bar.
			'theme'                   => 'light',    // light|dark.
			'show_revisit'            => 1,
			'revisit_position'        => 'right', // left|right.
			'consent_expiry_days'     => 180,
			'consent_version'         => 1,
			'reject_on_close'         => 1,          // Treat dismissing as reject (never as accept).
			'google_consent_mode'     => 1,
			'log_consent'             => 1,          // Server-side proof-of-consent records.

			// Analytics integrations (loaded by the plugin, consent-aware).
			'ga_id'                   => '',         // GA4 Measurement ID, e.g. G-XXXXXXXXXX.
			'clarity_id'              => '',         // Microsoft Clarity project ID.
			'analytics_load_mode'     => 'strict',   // strict = load after consent | consent_mode = load always, cookieless until consent.
			'clean_cookies_on_reject' => 1,          // Delete known analytics/ads cookies when consent is refused or withdrawn.

			// Content.
			'title'                   => __( 'We value your privacy', 'nimini-cookie-consent' ),
			'message'                 => __( 'We use cookies to enhance your browsing experience, serve personalised content and analyse our traffic. By clicking "Accept all" you consent to our use of cookies.', 'nimini-cookie-consent' ),
			'privacy_policy_page'     => 0,
			'privacy_url'             => '',
			'privacy_label'           => __( 'Privacy Policy', 'nimini-cookie-consent' ),
			'cookie_policy_page'      => 0,
			'cookie_url'              => '',
			'cookie_label'            => __( 'Cookie Policy', 'nimini-cookie-consent' ),
			'btn_accept'              => __( 'Accept all', 'nimini-cookie-consent' ),
			'btn_reject'              => __( 'Reject all', 'nimini-cookie-consent' ),
			'btn_preferences'         => __( 'Preferences', 'nimini-cookie-consent' ),
			'btn_save'                => __( 'Save preferences', 'nimini-cookie-consent' ),

			// Categories: necessary (always on).
			'cat_necessary_title'     => __( 'Strictly necessary', 'nimini-cookie-consent' ),
			'cat_necessary_desc'      => __( 'These cookies are required for the website to function and cannot be switched off.', 'nimini-cookie-consent' ),

			'cat_functional_enabled'  => 1,
			'cat_functional_title'    => __( 'Functional', 'nimini-cookie-consent' ),
			'cat_functional_desc'     => __( 'Enable enhanced functionality and personalisation, such as remembering your preferences.', 'nimini-cookie-consent' ),

			'cat_analytics_enabled'   => 1,
			'cat_analytics_title'     => __( 'Analytics', 'nimini-cookie-consent' ),
			'cat_analytics_desc'      => __( 'Help us understand how visitors interact with the website by collecting information anonymously.', 'nimini-cookie-consent' ),

			'cat_marketing_enabled'   => 1,
			'cat_marketing_title'     => __( 'Marketing', 'nimini-cookie-consent' ),
			'cat_marketing_desc'      => __( 'Used to track visitors across websites to display relevant advertising.', 'nimini-cookie-consent' ),

			// Appearance.
			'auto_colors'             => 0,
			'color_bg'                => '#ffffff',
			'color_text'              => '#1a1a1a',
			'color_accent'            => '#2563eb',
			'color_accent_text'       => '#ffffff',

			// Floating cookie badge icon.
			'icon_cookie_color'       => '#D9A05A',
			'icon_chip_color'         => '#5C3A1E',
		);
	}

	/**
	 * Read the full, defaults-merged settings map.
	 *
	 * @return array<string,mixed>
	 */
	public static function all() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return wp_parse_args( $stored, self::defaults() );
	}

	/**
	 * Read a single setting with schema fallback.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Sanitize a raw $_POST payload into a safe settings map.
	 * Unknown keys are dropped; every known key is coerced by type.
	 *
	 * @param array $raw Raw input.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $raw ) {
		$defaults = self::defaults();
		$clean    = array();

		$booleans = array(
			'enabled',
			'show_revisit',
			'reject_on_close',
			'google_consent_mode',
			'log_consent',
			'auto_colors',
			'clean_cookies_on_reject',
			'cat_functional_enabled',
			'cat_analytics_enabled',
			'cat_marketing_enabled',
		);

		$plain_text = array(
			'title',
			'privacy_label',
			'cookie_label',
			'btn_accept',
			'btn_reject',
			'btn_preferences',
			'btn_save',
			'cat_necessary_title',
			'cat_functional_title',
			'cat_analytics_title',
			'cat_marketing_title',
		);

		$textareas = array(
			'cat_necessary_desc',
			'cat_functional_desc',
			'cat_analytics_desc',
			'cat_marketing_desc',
		);

		$colors = array(
			'color_bg',
			'color_text',
			'color_accent',
			'color_accent_text',
			'icon_cookie_color',
			'icon_chip_color',
		);

		foreach ( $booleans as $key ) {
			$clean[ $key ] = empty( $raw[ $key ] ) ? 0 : 1;
		}

		foreach ( $plain_text as $key ) {
			$clean[ $key ] = isset( $raw[ $key ] ) ? sanitize_text_field( wp_unslash( $raw[ $key ] ) ) : $defaults[ $key ];
		}

		foreach ( $textareas as $key ) {
			$clean[ $key ] = isset( $raw[ $key ] ) ? sanitize_textarea_field( wp_unslash( $raw[ $key ] ) ) : $defaults[ $key ];
		}

		// Invalid input keeps the previously saved colour (never silently resets
		// to the default) and is reported back to the admin.
		$previous_colors      = self::all();
		self::$invalid_colors = array();
		foreach ( $colors as $key ) {
			$submitted = isset( $raw[ $key ] ) ? trim( (string) wp_unslash( $raw[ $key ] ) ) : '';
			$val       = self::normalize_hex( $submitted );
			if ( $val ) {
				$clean[ $key ] = $val;
				continue;
			}
			if ( '' !== $submitted ) {
				self::$invalid_colors[] = $key;
			}
			$fallback      = self::normalize_hex( $previous_colors[ $key ] );
			$clean[ $key ] = $fallback ? $fallback : $defaults[ $key ];
		}

		// Message allows a limited safe HTML subset (links, basic formatting).
		$clean['message'] = isset( $raw['message'] )
			? wp_kses( wp_unslash( $raw['message'] ), self::allowed_message_html() )
			: $defaults['message'];

		// Enumerated selects.
		$clean['position'] = self::enum( $raw, 'position', array( 'bottom', 'top', 'bottom-left', 'bottom-right', 'center' ), $defaults['position'] );
		$clean['layout']   = self::enum( $raw, 'layout', array( 'box', 'bar' ), $defaults['layout'] );
		$clean['revisit_position'] = self::enum( $raw, 'revisit_position', array( 'left', 'right' ), $defaults['revisit_position'] );
		$clean['theme']    = self::enum( $raw, 'theme', array( 'light', 'dark' ), $defaults['theme'] );
		$clean['lang_mode'] = self::enum( $raw, 'lang_mode', array( 'manual', 'auto' ), $defaults['lang_mode'] );
		$clean['analytics_load_mode'] = self::enum( $raw, 'analytics_load_mode', array( 'strict', 'consent_mode' ), $defaults['analytics_load_mode'] );

		// Tracking IDs are printed into <script>, so only strict formats are kept.
		$ga_id          = isset( $raw['ga_id'] ) ? strtoupper( trim( sanitize_text_field( wp_unslash( $raw['ga_id'] ) ) ) ) : '';
		$clean['ga_id'] = preg_match( '/^G-[A-Z0-9]{4,20}$/', $ga_id ) ? $ga_id : '';

		$clarity_id          = isset( $raw['clarity_id'] ) ? strtolower( trim( sanitize_text_field( wp_unslash( $raw['clarity_id'] ) ) ) ) : '';
		$clean['clarity_id'] = preg_match( '/^[a-z0-9]{6,20}$/', $clarity_id ) ? $clarity_id : '';

		// Integers.
		$clean['consent_expiry_days'] = isset( $raw['consent_expiry_days'] )
			? min( 365, max( 1, absint( $raw['consent_expiry_days'] ) ) )
			: $defaults['consent_expiry_days'];

		// Policy page pickers (0 = not set) and optional custom URL fallbacks.
		$clean['privacy_policy_page'] = isset( $raw['privacy_policy_page'] ) ? absint( $raw['privacy_policy_page'] ) : 0;
		$clean['cookie_policy_page']  = isset( $raw['cookie_policy_page'] ) ? absint( $raw['cookie_policy_page'] ) : 0;

		$clean['privacy_url'] = isset( $raw['privacy_url'] )
			? esc_url_raw( wp_unslash( $raw['privacy_url'] ) )
			: $defaults['privacy_url'];
		$clean['cookie_url'] = isset( $raw['cookie_url'] )
			? esc_url_raw( wp_unslash( $raw['cookie_url'] ) )
			: $defaults['cookie_url'];

		// consent_version is managed by the plugin: bump automatically when
		// visible consent-affecting content changes so returning visitors re-consent.
		$previous = self::all();
		$clean['consent_version'] = absint( $previous['consent_version'] );
		if ( self::consent_material_changed( $previous, $clean ) ) {
			$clean['consent_version']++;
		}
		if ( $clean['consent_version'] < 1 ) {
			$clean['consent_version'] = 1;
		}

		return $clean;
	}

	/**
	 * Allowed HTML for the banner message field.
	 *
	 * @return array
	 */
	public static function allowed_message_html() {
		return array(
			'a'      => array(
				'href'   => array(),
				'title'  => array(),
				'target' => array(),
				'rel'    => array(),
			),
			'strong' => array(),
			'em'     => array(),
			'br'     => array(),
			'span'   => array(),
		);
	}

	/**
	 * Resolve a policy link to [ url, label ] or null if not configured.
	 * A selected page wins; otherwise the optional custom URL is used.
	 *
	 * @param string $which 'privacy' or 'cookie'.
	 * @return array{url:string,label:string}|null
	 */
	public static function policy_link( $which ) {
		$all  = self::all();
		$text = self::display_text(); // Respects auto-language mode for labels.
		if ( 'privacy' === $which ) {
			$page  = (int) $all['privacy_policy_page'];
			$url   = $all['privacy_url'];
			$label = $text['privacy_label'];
		} elseif ( 'cookie' === $which ) {
			$page  = (int) $all['cookie_policy_page'];
			$url   = $all['cookie_url'];
			$label = $text['cookie_label'];
		} else {
			return null;
		}

		$resolved = '';
		if ( $page > 0 ) {
			$permalink = get_permalink( $page );
			if ( $permalink && 'publish' === get_post_status( $page ) ) {
				$resolved = $permalink;
			}
		}
		if ( '' === $resolved && ! empty( $url ) ) {
			$resolved = $url;
		}

		if ( '' === $resolved ) {
			return null;
		}
		return array(
			'url'   => $resolved,
			'label' => $label,
		);
	}

	/**
	 * Best-effort colours pulled from the active theme (block themes / theme.json).
	 * Returns hex values keyed like the appearance settings; empty string where
	 * the theme provides no usable value (caller falls back to manual settings).
	 *
	 * @return array<string,string>
	 */
	public static function theme_colors() {
		$out = array(
			'color_bg'          => '',
			'color_text'        => '',
			'color_accent'      => '',
			'color_accent_text' => '',
		);

		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return $out;
		}
		// Classic themes only expose WordPress core's default palette, which says
		// nothing about the theme's real colours; fall back to the manual pickers.
		if ( function_exists( 'wp_theme_has_theme_json' ) && ! wp_theme_has_theme_json() ) {
			return $out;
		}

		// Build a slug => hex map from the merged colour palette.
		$map     = array();
		$palette = wp_get_global_settings( array( 'color', 'palette' ) );
		if ( is_array( $palette ) ) {
			$groups = array();
			// Theme and user-customised palettes only; core's 'default' palette is generic.
			foreach ( array( 'theme', 'custom' ) as $origin ) {
				if ( ! empty( $palette[ $origin ] ) && is_array( $palette[ $origin ] ) ) {
					$groups[] = $palette[ $origin ];
				}
			}
			if ( isset( $palette[0] ) ) { // Flat list fallback.
				$groups[] = $palette;
			}
			foreach ( $groups as $group ) {
				foreach ( $group as $color ) {
					if ( isset( $color['slug'], $color['color'] ) && ! isset( $map[ $color['slug'] ] ) ) {
						$hex = sanitize_hex_color( $color['color'] );
						if ( $hex ) {
							$map[ $color['slug'] ] = $hex;
						}
					}
				}
			}
		}

		$styles = function_exists( 'wp_get_global_styles' ) ? wp_get_global_styles() : array();

		$bg          = self::resolve_style_color( $styles['color']['background'] ?? '', $map );
		$text        = self::resolve_style_color( $styles['color']['text'] ?? '', $map );
		$accent      = self::resolve_style_color( $styles['elements']['button']['color']['background'] ?? '', $map );
		$accent_text = self::resolve_style_color( $styles['elements']['button']['color']['text'] ?? '', $map );

		// Fall back to conventional palette slug names.
		if ( ! $bg ) {
			$bg = self::first_slug( $map, array( 'background', 'base', 'base-2', 'white' ) );
		}
		if ( ! $text ) {
			$text = self::first_slug( $map, array( 'foreground', 'contrast', 'text', 'dark' ) );
		}
		if ( ! $accent ) {
			$accent = self::first_slug( $map, array( 'primary', 'accent', 'accent-1', 'contrast' ) );
		}
		if ( ! $accent_text ) {
			$accent_text = self::first_slug( $map, array( 'background', 'base', 'white' ) );
		}

		$out['color_bg']          = $bg;
		$out['color_text']        = $text;
		$out['color_accent']      = $accent;
		$out['color_accent_text'] = $accent_text;

		return $out;
	}

	/**
	 * Resolve a theme.json colour value (hex or a preset reference) to a hex string.
	 *
	 * @param mixed $value Raw value.
	 * @param array $map   slug => hex map.
	 * @return string
	 */
	private static function resolve_style_color( $value, $map ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return '';
		}
		$value = trim( $value );
		if ( isset( $value[0] ) && '#' === $value[0] ) {
			$hex = sanitize_hex_color( $value );
			return $hex ? $hex : '';
		}
		if ( preg_match( '/var:preset\|color\|([a-z0-9\-]+)/i', $value, $m ) && isset( $map[ $m[1] ] ) ) {
			return $map[ $m[1] ];
		}
		if ( preg_match( '/var\(\s*--wp--preset--color--([a-z0-9\-]+)\s*\)/i', $value, $m ) && isset( $map[ $m[1] ] ) ) {
			return $map[ $m[1] ];
		}
		return '';
	}

	/**
	 * Return the first slug present in the map, or ''.
	 *
	 * @param array $map   slug => hex.
	 * @param array $slugs Candidate slugs, in priority order.
	 * @return string
	 */
	private static function first_slug( $map, $slugs ) {
		foreach ( $slugs as $slug ) {
			if ( isset( $map[ $slug ] ) ) {
				return $map[ $slug ];
			}
		}
		return '';
	}

	/**
	 * Languages we ship built-in presets for (used by auto-language mode).
	 *
	 * @return array<int,string>
	 */
	public static function preset_languages() {
		return array( 'en', 'et', 'ru', 'fi', 'lv', 'lt', 'de' );
	}

	/**
	 * The two-letter language code for the current request, mapped to a shipped
	 * preset. Uses determine_locale() so WPML/Polylang per-page language wins.
	 *
	 * @return string
	 */
	public static function current_lang() {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$code   = strtolower( substr( (string) $locale, 0, 2 ) );
		return in_array( $code, self::preset_languages(), true ) ? $code : 'en';
	}

	/**
	 * Resolve the visitor-facing strings for the current request.
	 * In "auto" language mode these come from the built-in preset that matches
	 * the site locale; otherwise from the admin's saved settings.
	 *
	 * @return array<string,string>
	 */
	public static function display_text() {
		$s    = self::all();
		$keys = array(
			'title',
			'message',
			'btn_accept',
			'btn_reject',
			'btn_preferences',
			'btn_save',
			'privacy_label',
			'cookie_label',
			'cat_necessary_title',
			'cat_necessary_desc',
			'cat_functional_title',
			'cat_functional_desc',
			'cat_analytics_title',
			'cat_analytics_desc',
			'cat_marketing_title',
			'cat_marketing_desc',
		);

		$out = array();
		foreach ( $keys as $key ) {
			$out[ $key ] = isset( $s[ $key ] ) ? $s[ $key ] : '';
		}

		if ( 'auto' === $s['lang_mode'] ) {
			$preset = self::preset( self::current_lang() );
			foreach ( $keys as $key ) {
				if ( isset( $preset[ $key ] ) && '' !== $preset[ $key ] ) {
					$out[ $key ] = $preset[ $key ];
				}
			}
		}

		return $out;
	}

	/**
	 * Language presets for the visitor-facing text. Used by the "Load preset"
	 * action so agencies can seed a site in one click, then fine-tune.
	 *
	 * @param string $lang 'en' or 'et'.
	 * @return array<string,string>
	 */
	public static function preset( $lang ) {
		$presets = array(
			'en' => array(
				'title'                => 'We value your privacy',
				'message'              => 'We use cookies to enhance your browsing experience, serve personalised content and analyse our traffic. By clicking "Accept all" you consent to our use of cookies.',
				'privacy_label'        => 'Privacy Policy',
				'cookie_label'         => 'Cookie Policy',
				'btn_accept'           => 'Accept all',
				'btn_reject'           => 'Reject all',
				'btn_preferences'      => 'Preferences',
				'btn_save'             => 'Save preferences',
				'cat_necessary_title'  => 'Strictly necessary',
				'cat_necessary_desc'   => 'These cookies are required for the website to function and cannot be switched off.',
				'cat_functional_title' => 'Functional',
				'cat_functional_desc'  => 'Enable enhanced functionality and personalisation, such as remembering your preferences.',
				'cat_analytics_title'  => 'Analytics',
				'cat_analytics_desc'   => 'Help us understand how visitors interact with the website by collecting information anonymously.',
				'cat_marketing_title'  => 'Marketing',
				'cat_marketing_desc'   => 'Used to track visitors across websites to display relevant advertising.',
			),
			'et' => array(
				'title'                => 'Me hoolime teie privaatsusest',
				'message'              => 'Kasutame küpsiseid, et parandada teie sirvimiskogemust, pakkuda isikupärastatud sisu ja analüüsida liiklust. Klõpsates „Nõustu kõigiga“ annate nõusoleku küpsiste kasutamiseks.',
				'privacy_label'        => 'Privaatsuspoliitika',
				'cookie_label'         => 'Küpsiste poliitika',
				'btn_accept'           => 'Nõustu kõigiga',
				'btn_reject'           => 'Keeldu kõigist',
				'btn_preferences'      => 'Eelistused',
				'btn_save'             => 'Salvesta eelistused',
				'cat_necessary_title'  => 'Rangelt vajalikud',
				'cat_necessary_desc'   => 'Need küpsised on veebisaidi toimimiseks hädavajalikud ja neid ei saa välja lülitada.',
				'cat_functional_title' => 'Funktsionaalsed',
				'cat_functional_desc'  => 'Võimaldavad täiustatud funktsionaalsust ja isikupärastamist, näiteks teie eelistuste meeldejätmist.',
				'cat_analytics_title'  => 'Analüütika',
				'cat_analytics_desc'   => 'Aitavad mõista, kuidas külastajad veebisaiti kasutavad, kogudes teavet anonüümselt.',
				'cat_marketing_title'  => 'Turundus',
				'cat_marketing_desc'   => 'Kasutatakse külastajate jälgimiseks eri veebisaitidel, et kuvada asjakohast reklaami.',
			),
			'ru' => array(
				'title'                => 'Мы ценим вашу конфиденциальность',
				'message'              => 'Мы используем файлы cookie, чтобы улучшить ваш опыт просмотра, предоставлять персонализированный контент и анализировать трафик. Нажимая «Принять все», вы соглашаетесь на использование файлов cookie.',
				'privacy_label'        => 'Политика конфиденциальности',
				'cookie_label'         => 'Политика использования cookie',
				'btn_accept'           => 'Принять все',
				'btn_reject'           => 'Отклонить все',
				'btn_preferences'      => 'Настройки',
				'btn_save'             => 'Сохранить настройки',
				'cat_necessary_title'  => 'Строго необходимые',
				'cat_necessary_desc'   => 'Эти файлы cookie необходимы для работы сайта и не могут быть отключены.',
				'cat_functional_title' => 'Функциональные',
				'cat_functional_desc'  => 'Обеспечивают расширенную функциональность и персонализацию, например запоминание ваших предпочтений.',
				'cat_analytics_title'  => 'Аналитика',
				'cat_analytics_desc'   => 'Помогают понять, как посетители взаимодействуют с сайтом, собирая информацию анонимно.',
				'cat_marketing_title'  => 'Маркетинг',
				'cat_marketing_desc'   => 'Используются для отслеживания посетителей на разных сайтах для показа релевантной рекламы.',
			),
			'fi' => array(
				'title'                => 'Arvostamme yksityisyyttäsi',
				'message'              => 'Käytämme evästeitä parantaaksemme selauskokemustasi, tarjotaksemme personoitua sisältöä ja analysoidaksemme liikennettä. Klikkaamalla ”Hyväksy kaikki” hyväksyt evästeiden käytön.',
				'privacy_label'        => 'Tietosuojakäytäntö',
				'cookie_label'         => 'Evästekäytäntö',
				'btn_accept'           => 'Hyväksy kaikki',
				'btn_reject'           => 'Hylkää kaikki',
				'btn_preferences'      => 'Asetukset',
				'btn_save'             => 'Tallenna asetukset',
				'cat_necessary_title'  => 'Ehdottoman välttämättömät',
				'cat_necessary_desc'   => 'Nämä evästeet ovat välttämättömiä sivuston toiminnalle, eikä niitä voi poistaa käytöstä.',
				'cat_functional_title' => 'Toiminnalliset',
				'cat_functional_desc'  => 'Mahdollistavat parannetun toiminnallisuuden ja personoinnin, kuten asetustesi muistamisen.',
				'cat_analytics_title'  => 'Analytiikka',
				'cat_analytics_desc'   => 'Auttavat ymmärtämään, miten kävijät käyttävät sivustoa, keräämällä tietoa anonyymisti.',
				'cat_marketing_title'  => 'Markkinointi',
				'cat_marketing_desc'   => 'Käytetään kävijöiden seuraamiseen eri sivustoilla merkityksellisen mainonnan näyttämiseksi.',
			),
			'lv' => array(
				'title'                => 'Mēs novērtējam jūsu privātumu',
				'message'              => 'Mēs izmantojam sīkfailus, lai uzlabotu jūsu pārlūkošanas pieredzi, piedāvātu personalizētu saturu un analizētu datplūsmu. Noklikšķinot uz “Piekrist visiem”, jūs piekrītat sīkfailu izmantošanai.',
				'privacy_label'        => 'Privātuma politika',
				'cookie_label'         => 'Sīkfailu politika',
				'btn_accept'           => 'Piekrist visiem',
				'btn_reject'           => 'Noraidīt visus',
				'btn_preferences'      => 'Iestatījumi',
				'btn_save'             => 'Saglabāt iestatījumus',
				'cat_necessary_title'  => 'Obligāti nepieciešamie',
				'cat_necessary_desc'   => 'Šie sīkfaili ir nepieciešami vietnes darbībai, un tos nevar atspējot.',
				'cat_functional_title' => 'Funkcionālie',
				'cat_functional_desc'  => 'Nodrošina uzlabotu funkcionalitāti un personalizāciju, piemēram, jūsu preferenču iegaumēšanu.',
				'cat_analytics_title'  => 'Analītika',
				'cat_analytics_desc'   => 'Palīdz saprast, kā apmeklētāji mijiedarbojas ar vietni, anonīmi apkopojot informāciju.',
				'cat_marketing_title'  => 'Mārketings',
				'cat_marketing_desc'   => 'Tiek izmantoti, lai izsekotu apmeklētājus dažādās vietnēs un rādītu atbilstošas reklāmas.',
			),
			'lt' => array(
				'title'                => 'Mes vertiname jūsų privatumą',
				'message'              => 'Naudojame slapukus, kad pagerintume jūsų naršymo patirtį, teiktume suasmenintą turinį ir analizuotume srautą. Spustelėdami „Priimti visus“, sutinkate su slapukų naudojimu.',
				'privacy_label'        => 'Privatumo politika',
				'cookie_label'         => 'Slapukų politika',
				'btn_accept'           => 'Priimti visus',
				'btn_reject'           => 'Atmesti visus',
				'btn_preferences'      => 'Nustatymai',
				'btn_save'             => 'Išsaugoti nustatymus',
				'cat_necessary_title'  => 'Būtinieji',
				'cat_necessary_desc'   => 'Šie slapukai būtini svetainės veikimui ir negali būti išjungti.',
				'cat_functional_title' => 'Funkciniai',
				'cat_functional_desc'  => 'Įgalina išplėstines funkcijas ir suasmeninimą, pavyzdžiui, jūsų nustatymų įsiminimą.',
				'cat_analytics_title'  => 'Analitika',
				'cat_analytics_desc'   => 'Padeda suprasti, kaip lankytojai naudojasi svetaine, anonimiškai renkant informaciją.',
				'cat_marketing_title'  => 'Rinkodara',
				'cat_marketing_desc'   => 'Naudojami lankytojams sekti įvairiose svetainėse siekiant rodyti aktualią reklamą.',
			),
			'de' => array(
				'title'                => 'Wir schätzen Ihre Privatsphäre',
				'message'              => 'Wir verwenden Cookies, um Ihr Surferlebnis zu verbessern, personalisierte Inhalte bereitzustellen und unseren Datenverkehr zu analysieren. Indem Sie auf „Alle akzeptieren“ klicken, stimmen Sie der Verwendung von Cookies zu.',
				'privacy_label'        => 'Datenschutzerklärung',
				'cookie_label'         => 'Cookie-Richtlinie',
				'btn_accept'           => 'Alle akzeptieren',
				'btn_reject'           => 'Alle ablehnen',
				'btn_preferences'      => 'Einstellungen',
				'btn_save'             => 'Einstellungen speichern',
				'cat_necessary_title'  => 'Unbedingt erforderlich',
				'cat_necessary_desc'   => 'Diese Cookies sind für den Betrieb der Website erforderlich und können nicht deaktiviert werden.',
				'cat_functional_title' => 'Funktional',
				'cat_functional_desc'  => 'Ermöglichen erweiterte Funktionen und Personalisierung, etwa das Speichern Ihrer Präferenzen.',
				'cat_analytics_title'  => 'Analyse',
				'cat_analytics_desc'   => 'Helfen zu verstehen, wie Besucher mit der Website interagieren, indem Informationen anonym gesammelt werden.',
				'cat_marketing_title'  => 'Marketing',
				'cat_marketing_desc'   => 'Werden verwendet, um Besucher über Websites hinweg zu verfolgen und relevante Werbung anzuzeigen.',
			),
		);

		return isset( $presets[ $lang ] ) ? $presets[ $lang ] : $presets['en'];
	}

	/**
	 * Validate a value against an allow-list of options.
	 *
	 * @param array  $raw     Raw input.
	 * @param string $key     Key.
	 * @param array  $allowed Allowed values.
	 * @param string $default Fallback.
	 * @return string
	 */
	private static function enum( $raw, $key, $allowed, $default ) {
		if ( isset( $raw[ $key ] ) ) {
			$val = sanitize_key( wp_unslash( $raw[ $key ] ) );
			if ( in_array( $val, $allowed, true ) ) {
				return $val;
			}
		}
		return $default;
	}

	/**
	 * Did anything that changes the meaning of consent change? If so we bump the
	 * consent version to re-prompt visitors (categories toggled on/off).
	 *
	 * @param array $old Old settings.
	 * @param array $new New (clean) settings.
	 * @return bool
	 */
	private static function consent_material_changed( $old, $new ) {
		$watch = array( 'cat_functional_enabled', 'cat_analytics_enabled', 'cat_marketing_enabled' );
		foreach ( $watch as $key ) {
			if ( (int) $old[ $key ] !== (int) $new[ $key ] ) {
				return true;
			}
		}
		return false;
	}
}
