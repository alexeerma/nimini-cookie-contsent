<?php
/**
 * Admin: settings screen, save handler, consent-log viewer.
 *
 * @package NiminiCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI. All writes go through a nonce + capability gated admin-post handler.
 */
class NCC_Admin {

	const MENU_SLUG   = 'ncc-settings';
	const LOG_SLUG    = 'ncc-log';
	const NONCE_ACTION = 'ncc_save_settings';
	const NONCE_NAME   = 'ncc_settings_nonce';
	const CAPABILITY   = 'manage_options';

	/**
	 * Hook registration.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_ncc_save_settings', array( $this, 'handle_save' ) );
		add_action( 'admin_post_ncc_load_preset', array( $this, 'handle_preset' ) );
		add_action( 'admin_post_ncc_export_log', array( $this, 'handle_export' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . NCC_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Add a Settings shortcut on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url = admin_url( 'admin.php?page=' . self::MENU_SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'nimini-cookie-consent' ) . '</a>' );
		return $links;
	}

	/**
	 * Register admin menu + submenu.
	 */
	public function menu() {
		add_menu_page(
			__( 'Cookie Consent', 'nimini-cookie-consent' ),
			__( 'Cookie Consent', 'nimini-cookie-consent' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_settings' ),
			'dashicons-privacy',
			80
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Settings', 'nimini-cookie-consent' ),
			__( 'Settings', 'nimini-cookie-consent' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_settings' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Consent Log', 'nimini-cookie-consent' ),
			__( 'Consent Log', 'nimini-cookie-consent' ),
			self::CAPABILITY,
			self::LOG_SLUG,
			array( $this, 'render_log' )
		);
	}

	/**
	 * Admin assets (only on our screens).
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function assets( $hook ) {
		if ( false === strpos( $hook, self::MENU_SLUG ) && false === strpos( $hook, self::LOG_SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_enqueue_style( 'ncc-admin', NCC_URL . 'assets/css/ncc-admin.css', array(), NCC_VERSION );
		wp_enqueue_script( 'ncc-admin', NCC_URL . 'assets/js/ncc-admin.js', array( 'jquery', 'wp-color-picker' ), NCC_VERSION, true );
	}

	/**
	 * Handle the settings form submission.
	 */
	public function handle_save() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nimini-cookie-consent' ), 403 );
		}

		check_admin_referer( self::NONCE_ACTION, self::NONCE_NAME );

		// Pass the still-slashed array; NCC_Settings::sanitize() unslashes + sanitizes each field once.
		$raw   = isset( $_POST['ncc'] ) && is_array( $_POST['ncc'] ) ? $_POST['ncc'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$clean = NCC_Settings::sanitize( $raw );

		update_option( NCC_Settings::OPTION_KEY, $clean );

		$args = array(
			'page'    => self::MENU_SLUG,
			'updated' => 'true',
		);
		$invalid = NCC_Settings::invalid_colors();
		if ( $invalid ) {
			$args['ncc_invalid'] = implode( ',', $invalid );
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Handle the "Load preset texts" submission (seeds visitor-facing copy).
	 */
	public function handle_preset() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nimini-cookie-consent' ), 403 );
		}

		check_admin_referer( 'ncc_load_preset', 'ncc_preset_nonce' );

		$lang = isset( $_POST['ncc_preset_lang'] ) ? sanitize_key( wp_unslash( $_POST['ncc_preset_lang'] ) ) : 'en';
		if ( ! in_array( $lang, array( 'en', 'et' ), true ) ) {
			$lang = 'en';
		}

		// Preset values are the plugin's own trusted constants; merge over current.
		$merged = array_merge( NCC_Settings::all(), NCC_Settings::preset( $lang ) );
		update_option( NCC_Settings::OPTION_KEY, $merged );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => self::MENU_SLUG,
					'preset' => $lang,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Stream the consent log as CSV (proof-of-consent export).
	 */
	public function handle_export() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nimini-cookie-consent' ), 403 );
		}

		check_admin_referer( 'ncc_export_log', 'ncc_export_nonce' );

		$filename = 'consent-log-' . gmdate( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM so Excel reads non-ASCII correctly.
		fputcsv( $out, array( 'id', 'created_at_utc', 'consent_id', 'action', 'categories', 'consent_version', 'ip_hash', 'user_agent', 'url' ) );

		$after = 0;
		do {
			$rows = NCC_Consent_Log::batch_after( $after, 1000 );
			foreach ( $rows as $row ) {
				fputcsv(
					$out,
					array_map(
						array( __CLASS__, 'csv_safe' ),
						array( $row->id, $row->created_at, $row->consent_id, $row->action, $row->categories, $row->consent_version, $row->ip_hash, $row->user_agent, $row->url )
					)
				);
				$after = (int) $row->id;
			}
		} while ( count( $rows ) === 1000 );

		fclose( $out );
		exit;
	}

	/**
	 * Neutralise spreadsheet formula injection: user agent and URL come from the
	 * visitor, so a value starting with = + - @ would otherwise run as a formula.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function csv_safe( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}
		return $value;
	}

	/**
	 * Render the settings screen.
	 */
	public function render_settings() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$s = NCC_Settings::all();

		if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'nimini-cookie-consent' ) . '</p></div>';
		}
		if ( isset( $_GET['ncc_invalid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$labels = array(
				'color_bg'          => __( 'Background', 'nimini-cookie-consent' ),
				'color_text'        => __( 'Text', 'nimini-cookie-consent' ),
				'color_accent'      => __( 'Accent (primary button)', 'nimini-cookie-consent' ),
				'color_accent_text' => __( 'Accent text', 'nimini-cookie-consent' ),
				'icon_cookie_color' => __( 'Cookie icon — body', 'nimini-cookie-consent' ),
				'icon_chip_color'   => __( 'Cookie icon — chips', 'nimini-cookie-consent' ),
			);
			$keys  = array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_GET['ncc_invalid'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$names = array();
			foreach ( $keys as $key ) {
				if ( isset( $labels[ $key ] ) ) {
					$names[] = $labels[ $key ];
				}
			}
			if ( $names ) {
				echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html(
					sprintf(
						/* translators: %s: comma-separated field names */
						__( 'These colours were not valid hex values (use #rrggbb) and were left unchanged: %s', 'nimini-cookie-consent' ),
						implode( ', ', $names )
					)
				) . '</p></div>';
			}
		}
		if ( isset( $_GET['preset'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Preset texts loaded. Review and save if you want further changes.', 'nimini-cookie-consent' ) . '</p></div>';
		}
		?>
		<div class="wrap ncc-admin">
			<h1><?php esc_html_e( 'Cookie Consent', 'nimini-cookie-consent' ); ?></h1>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ncc-preset-form">
				<input type="hidden" name="action" value="ncc_load_preset" />
				<?php wp_nonce_field( 'ncc_load_preset', 'ncc_preset_nonce' ); ?>
				<label for="ncc-preset-lang"><strong><?php esc_html_e( 'Load preset texts:', 'nimini-cookie-consent' ); ?></strong></label>
				<select id="ncc-preset-lang" name="ncc_preset_lang">
					<option value="et"><?php esc_html_e( 'Estonian (Eesti)', 'nimini-cookie-consent' ); ?></option>
					<option value="en"><?php esc_html_e( 'English', 'nimini-cookie-consent' ); ?></option>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Load preset', 'nimini-cookie-consent' ); ?></button>
				<span class="description"><?php esc_html_e( 'Overwrites the content & category texts below. Page selections and colours are kept. Save other changes first, unsaved edits are lost.', 'nimini-cookie-consent' ); ?></span>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ncc_save_settings" />
				<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME ); ?>

				<h2 class="title"><?php esc_html_e( 'General', 'nimini-cookie-consent' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->checkbox_row( 'enabled', __( 'Enable banner', 'nimini-cookie-consent' ), $s['enabled'] );
					$this->select_row(
						'lang_mode',
						__( 'Language', 'nimini-cookie-consent' ),
						array(
							'manual' => __( 'Manual — use the texts I set below', 'nimini-cookie-consent' ),
							'auto'   => __( 'Auto — match the website language', 'nimini-cookie-consent' ),
						),
						$s['lang_mode']
					);
					?>
					<tr>
						<th scope="row"></th>
						<td class="description">
							<?php
							printf(
								/* translators: %s: list of language codes */
								esc_html__( 'Auto mode picks the banner language from the site/page locale. Built-in languages: %s. Any other locale falls back to English. Works with WPML/Polylang (switches per page).', 'nimini-cookie-consent' ),
								esc_html( strtoupper( implode( ', ', NCC_Settings::preset_languages() ) ) )
							);
							?>
						</td>
					</tr>
					<?php
					$this->select_row(
						'position',
						__( 'Position', 'nimini-cookie-consent' ),
						array(
							'bottom-left'  => __( 'Left', 'nimini-cookie-consent' ),
							'center'       => __( 'Center', 'nimini-cookie-consent' ),
							'bottom-right' => __( 'Right', 'nimini-cookie-consent' ),
							'bottom'       => __( 'Bottom (full width)', 'nimini-cookie-consent' ),
							'top'          => __( 'Top (full width)', 'nimini-cookie-consent' ),
						),
						$s['position']
					);
					$this->select_row(
						'layout',
						__( 'Layout', 'nimini-cookie-consent' ),
						array(
							'box' => __( 'Box', 'nimini-cookie-consent' ),
							'bar' => __( 'Bar', 'nimini-cookie-consent' ),
						),
						$s['layout']
					);
					$this->select_row(
						'theme',
						__( 'Theme', 'nimini-cookie-consent' ),
						array(
							'light' => __( 'Light', 'nimini-cookie-consent' ),
							'dark'  => __( 'Dark', 'nimini-cookie-consent' ),
						),
						$s['theme']
					);
					$this->checkbox_row( 'show_revisit', __( 'Show floating cookie badge (reopens preferences)', 'nimini-cookie-consent' ), $s['show_revisit'] );
					$this->select_row(
						'revisit_position',
						__( 'Floating badge position', 'nimini-cookie-consent' ),
						array(
							'left'  => __( 'Bottom left', 'nimini-cookie-consent' ),
							'right' => __( 'Bottom right', 'nimini-cookie-consent' ),
						),
						$s['revisit_position']
					);
					$this->number_row( 'consent_expiry_days', __( 'Consent expiry (days)', 'nimini-cookie-consent' ), $s['consent_expiry_days'], 1, 365 );
					$this->checkbox_row( 'reject_on_close', __( 'Treat closing the banner as "reject" (recommended)', 'nimini-cookie-consent' ), $s['reject_on_close'] );
					$this->checkbox_row( 'google_consent_mode', __( 'Enable Google Consent Mode v2', 'nimini-cookie-consent' ), $s['google_consent_mode'] );
					$this->checkbox_row( 'log_consent', __( 'Store server-side proof-of-consent records', 'nimini-cookie-consent' ), $s['log_consent'] );
					?>
				</table>

				<h2 class="title"><?php esc_html_e( 'Content', 'nimini-cookie-consent' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->text_row( 'title', __( 'Title', 'nimini-cookie-consent' ), $s['title'] );
					$this->textarea_row( 'message', __( 'Message (limited HTML allowed)', 'nimini-cookie-consent' ), $s['message'] );
					$this->page_row( 'cookie_policy_page', __( 'Cookie Policy page', 'nimini-cookie-consent' ), $s['cookie_policy_page'] );
					$this->text_row( 'cookie_url', __( 'Cookie Policy URL (used only if no page selected)', 'nimini-cookie-consent' ), $s['cookie_url'], 'url' );
					$this->text_row( 'cookie_label', __( 'Cookie Policy link label', 'nimini-cookie-consent' ), $s['cookie_label'] );
					$this->page_row( 'privacy_policy_page', __( 'Privacy Policy page', 'nimini-cookie-consent' ), $s['privacy_policy_page'] );
					$this->text_row( 'privacy_url', __( 'Privacy Policy URL (used only if no page selected)', 'nimini-cookie-consent' ), $s['privacy_url'], 'url' );
					$this->text_row( 'privacy_label', __( 'Privacy Policy link label', 'nimini-cookie-consent' ), $s['privacy_label'] );
					$this->text_row( 'btn_accept', __( 'Accept button', 'nimini-cookie-consent' ), $s['btn_accept'] );
					$this->text_row( 'btn_reject', __( 'Reject button', 'nimini-cookie-consent' ), $s['btn_reject'] );
					$this->text_row( 'btn_preferences', __( 'Preferences button', 'nimini-cookie-consent' ), $s['btn_preferences'] );
					$this->text_row( 'btn_save', __( 'Save-preferences button', 'nimini-cookie-consent' ), $s['btn_save'] );
					?>
				</table>

				<h2 class="title"><?php esc_html_e( 'Categories', 'nimini-cookie-consent' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->text_row( 'cat_necessary_title', __( 'Necessary — title', 'nimini-cookie-consent' ), $s['cat_necessary_title'] );
					$this->textarea_row( 'cat_necessary_desc', __( 'Necessary — description', 'nimini-cookie-consent' ), $s['cat_necessary_desc'] );

					foreach ( NCC_Settings::categories() as $cat ) {
						$label = ucfirst( $cat );
						$this->checkbox_row( 'cat_' . $cat . '_enabled', sprintf( /* translators: %s: category name */ __( 'Enable %s category', 'nimini-cookie-consent' ), $label ), $s[ 'cat_' . $cat . '_enabled' ] );
						$this->text_row( 'cat_' . $cat . '_title', sprintf( /* translators: %s: category name */ __( '%s — title', 'nimini-cookie-consent' ), $label ), $s[ 'cat_' . $cat . '_title' ] );
						$this->textarea_row( 'cat_' . $cat . '_desc', sprintf( /* translators: %s: category name */ __( '%s — description', 'nimini-cookie-consent' ), $label ), $s[ 'cat_' . $cat . '_desc' ] );
					}
					?>
				</table>

				<h2 class="title"><?php esc_html_e( 'Analytics', 'nimini-cookie-consent' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Let the plugin load Google Analytics 4 and Microsoft Clarity so they always respect the visitor\'s choice. Leave an ID empty if that tool is added some other way (Site Kit, GTM, a theme): consent signals are still sent to it.', 'nimini-cookie-consent' ); ?></p>
				<table class="form-table" role="presentation">
					<?php
					$this->text_row( 'ga_id', __( 'GA4 Measurement ID (G-XXXXXXXXXX)', 'nimini-cookie-consent' ), $s['ga_id'] );
					$this->text_row( 'clarity_id', __( 'Microsoft Clarity project ID', 'nimini-cookie-consent' ), $s['clarity_id'] );
					$this->select_row(
						'analytics_load_mode',
						__( 'Loading', 'nimini-cookie-consent' ),
						array(
							'strict'       => __( 'Strict — load only after Analytics consent (recommended)', 'nimini-cookie-consent' ),
							'consent_mode' => __( 'Consent Mode — load immediately, cookieless until consent', 'nimini-cookie-consent' ),
						),
						$s['analytics_load_mode']
					);
					$this->checkbox_row( 'clean_cookies_on_reject', __( 'Delete analytics / ads cookies when consent is refused or withdrawn', 'nimini-cookie-consent' ), $s['clean_cookies_on_reject'] );
					?>
				</table>

				<h2 class="title"><?php esc_html_e( 'Appearance', 'nimini-cookie-consent' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->checkbox_row( 'auto_colors', __( 'Auto-detect colours from the theme (block themes). Overrides the colours below where the theme provides them.', 'nimini-cookie-consent' ), $s['auto_colors'] );
					$this->color_row( 'color_bg', __( 'Background', 'nimini-cookie-consent' ), $s['color_bg'] );
					$this->color_row( 'color_text', __( 'Text', 'nimini-cookie-consent' ), $s['color_text'] );
					$this->color_row( 'color_accent', __( 'Accent (primary button)', 'nimini-cookie-consent' ), $s['color_accent'] );
					$this->color_row( 'color_accent_text', __( 'Accent text', 'nimini-cookie-consent' ), $s['color_accent_text'] );
					$this->color_row( 'icon_cookie_color', __( 'Cookie icon — body', 'nimini-cookie-consent' ), $s['icon_cookie_color'] );
					$this->color_row( 'icon_chip_color', __( 'Cookie icon — chips', 'nimini-cookie-consent' ), $s['icon_chip_color'] );
					?>
				</table>

				<?php submit_button( __( 'Save changes', 'nimini-cookie-consent' ) ); ?>
			</form>

			<hr />
			<h2><?php esc_html_e( 'Blocking third-party scripts', 'nimini-cookie-consent' ); ?></h2>
			<p><?php esc_html_e( 'To block a script until the visitor consents, change its type and tag it with a category. Example:', 'nimini-cookie-consent' ); ?></p>
			<pre class="ncc-code">&lt;script type="text/plain" data-ncc-category="analytics" src="https://www.googletagmanager.com/gtag/js?id=G-XXXX"&gt;&lt;/script&gt;
&lt;script type="text/plain" data-ncc-category="marketing"&gt;
  /* pixel code here */
&lt;/script&gt;</pre>
			<p><?php esc_html_e( 'Valid categories: functional, analytics, marketing. The script runs only after consent for that category, and immediately when consent already exists.', 'nimini-cookie-consent' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render the consent-log viewer.
	 */
	public function render_log() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$per_page = 50;
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$offset   = ( $paged - 1 ) * $per_page;

		$rows  = NCC_Consent_Log::recent( $per_page, $offset );
		$total = NCC_Consent_Log::count();
		?>
		<div class="wrap ncc-admin">
			<h1><?php esc_html_e( 'Consent Log', 'nimini-cookie-consent' ); ?></h1>

			<?php if ( ! NCC_Settings::get( 'log_consent' ) ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'Server-side logging is currently disabled. Enable it in Settings to start recording consent.', 'nimini-cookie-consent' ); ?></p></div>
			<?php endif; ?>

			<p>
				<?php
				/* translators: %d: number of records */
				printf( esc_html__( 'Total records: %d', 'nimini-cookie-consent' ), (int) $total );
				?>
			</p>

			<?php if ( $total > 0 ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ncc_export_log" />
				<?php wp_nonce_field( 'ncc_export_log', 'ncc_export_nonce' ); ?>
				<?php submit_button( __( 'Export CSV', 'nimini-cookie-consent' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php endif; ?>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date (UTC)', 'nimini-cookie-consent' ); ?></th>
						<th><?php esc_html_e( 'Consent ID', 'nimini-cookie-consent' ); ?></th>
						<th><?php esc_html_e( 'Action', 'nimini-cookie-consent' ); ?></th>
						<th><?php esc_html_e( 'Categories', 'nimini-cookie-consent' ); ?></th>
						<th><?php esc_html_e( 'Ver.', 'nimini-cookie-consent' ); ?></th>
						<th><?php esc_html_e( 'IP (hashed)', 'nimini-cookie-consent' ); ?></th>
						<th><?php esc_html_e( 'URL', 'nimini-cookie-consent' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No records yet.', 'nimini-cookie-consent' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row->created_at ); ?></td>
								<td><code><?php echo esc_html( $row->consent_id ); ?></code></td>
								<td><?php echo esc_html( $row->action ); ?></td>
								<td><?php echo esc_html( $row->categories ); ?></td>
								<td><?php echo esc_html( $row->consent_version ); ?></td>
								<td><code><?php echo esc_html( substr( $row->ip_hash, 0, 12 ) ); ?>…</code></td>
								<td class="ncc-log-url"><?php echo esc_html( $row->url ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php
			$total_pages = (int) ceil( $total / $per_page );
			if ( $total_pages > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">';
				echo wp_kses_post(
					paginate_links(
						array(
							'base'      => add_query_arg( 'paged', '%#%' ),
							'format'    => '',
							'current'   => $paged,
							'total'     => $total_pages,
							'prev_text' => '&laquo;',
							'next_text' => '&raquo;',
						)
					)
				);
				echo '</div></div>';
			}
			?>
		</div>
		<?php
	}

	/* ----- Field renderers (all output escaped) ----- */

	private function text_row( $key, $label, $value, $type = 'text' ) {
		?>
		<tr>
			<th scope="row"><label for="ncc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td><input type="<?php echo esc_attr( $type ); ?>" class="regular-text" id="ncc-<?php echo esc_attr( $key ); ?>" name="ncc[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" /></td>
		</tr>
		<?php
	}

	private function page_row( $key, $label, $value ) {
		?>
		<tr>
			<th scope="row"><label for="ncc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<?php
				wp_dropdown_pages(
					array(
						'name'              => 'ncc[' . $key . ']',
						'id'                => 'ncc-' . $key,
						'selected'          => (int) $value,
						'show_option_none'  => __( '— None —', 'nimini-cookie-consent' ),
						'option_none_value' => 0,
					)
				);
				?>
			</td>
		</tr>
		<?php
	}

	private function textarea_row( $key, $label, $value ) {
		?>
		<tr>
			<th scope="row"><label for="ncc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td><textarea class="large-text" rows="3" id="ncc-<?php echo esc_attr( $key ); ?>" name="ncc[<?php echo esc_attr( $key ); ?>]"><?php echo esc_textarea( $value ); ?></textarea></td>
		</tr>
		<?php
	}

	private function number_row( $key, $label, $value, $min, $max ) {
		?>
		<tr>
			<th scope="row"><label for="ncc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td><input type="number" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" id="ncc-<?php echo esc_attr( $key ); ?>" name="ncc[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" /></td>
		</tr>
		<?php
	}

	private function checkbox_row( $key, $label, $value ) {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="ncc[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $value, 1 ); ?> />
					<?php esc_html_e( 'Enabled', 'nimini-cookie-consent' ); ?>
				</label>
			</td>
		</tr>
		<?php
	}

	private function select_row( $key, $label, $options, $value ) {
		?>
		<tr>
			<th scope="row"><label for="ncc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<select id="ncc-<?php echo esc_attr( $key ); ?>" name="ncc[<?php echo esc_attr( $key ); ?>]">
					<?php foreach ( $options as $opt_val => $opt_label ) : ?>
						<option value="<?php echo esc_attr( $opt_val ); ?>" <?php selected( $value, $opt_val ); ?>><?php echo esc_html( $opt_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<?php
	}

	private function color_row( $key, $label, $value ) {
		?>
		<tr>
			<th scope="row"><label for="ncc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td><input type="text" class="ncc-color-field" id="ncc-<?php echo esc_attr( $key ); ?>" name="ncc[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" data-default-color="<?php echo esc_attr( $value ); ?>" /></td>
		</tr>
		<?php
	}
}
