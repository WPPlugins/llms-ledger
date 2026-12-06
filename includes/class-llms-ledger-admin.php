<?php
/**
 * Settings > llms.txt: the guided setup, the simple dashboard and the technical settings.
 *
 * @package LLMsLedger
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens for the plugin.
 */
class LLMs_Ledger_Admin {

	const PAGE     = 'llms-ledger';
	const REDIRECT = 'llms_ledger_activation_redirect';

	/**
	 * Transient holding the last check of who serves llms.txt.
	 */
	const SERVED_BY = 'llms_ledger_served_by';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_llms_ledger_setup', array( __CLASS__, 'handle_setup' ) );
		add_action( 'admin_post_llms_ledger_view', array( __CLASS__, 'handle_view' ) );
		add_action( 'wp_ajax_llms_ledger_preview', array( __CLASS__, 'ajax_preview' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LLMS_LEDGER_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'update_option_' . LLMs_Ledger_Settings::OPTION, array( __CLASS__, 'forget_served_by' ) );
	}

	/**
	 * Sends the person who activated the plugin to the setup screen, once. Skipped for bulk and network activations.
	 */
	public static function maybe_redirect() {
		if ( ! get_transient( self::REDIRECT ) ) {
			return;
		}
		delete_transient( self::REDIRECT );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks whether this was a bulk activation.
		if ( isset( $_GET['activate-multi'] ) || is_network_admin() || wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Adds Settings > llms.txt.
	 */
	public static function menu() {
		add_options_page(
			__( 'llms.txt by LLMs Ledger', 'llms-ledger' ),
			__( 'llms.txt', 'llms-ledger' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Registers the option with its sanitizer.
	 */
	public static function register() {
		register_setting(
			self::PAGE,
			LLMs_Ledger_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'LLMs_Ledger_Settings', 'sanitize' ),
				'default'           => LLMs_Ledger_Settings::defaults(),
			)
		);
	}

	/**
	 * Styles and script, on this plugin's screen only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		$base = plugin_dir_url( LLMS_LEDGER_FILE ) . 'assets/';
		wp_enqueue_style( 'llms-ledger-admin', $base . 'admin.css', array(), LLMS_LEDGER_VERSION );
		wp_enqueue_script( 'llms-ledger-admin', $base . 'admin.js', array(), LLMS_LEDGER_VERSION, true );
		wp_localize_script(
			'llms-ledger-admin',
			'llmsLedger',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'building' => __( 'Building your file…', 'llms-ledger' ),
				'failed'   => __( 'The preview didn\'t load. You can still publish and look at the file afterwards.', 'llms-ledger' ),
				'needText' => __( 'Please write a sentence about your business first.', 'llms-ledger' ),
				'copied'   => __( 'Copied', 'llms-ledger' ),
			)
		);
	}

	/**
	 * Links on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$s     = LLMs_Ledger_Settings::get();
		$label = empty( $s['setup_done'] ) ? __( 'Set up', 'llms-ledger' ) : __( 'Settings', 'llms-ledger' );
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html( $label ) . '</a>' );
		return $links;
	}

	/**
	 * This screen's address.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * An llmsledger.com address with UTM tags, so visits from the plugin can be told apart.
	 *
	 * @param string $path    Path on llmsledger.com.
	 * @param string $content Where in the plugin the link is.
	 * @param array  $args    Extra query arguments.
	 * @return string
	 */
	public static function site_link( $path, $content, $args = array() ) {
		return add_query_arg(
			array_merge(
				$args,
				array(
					'utm_source'   => 'wp-plugin',
					'utm_medium'   => 'plugin',
					'utm_campaign' => 'llms-ledger-plugin',
					'utm_content'  => $content,
				)
			),
			'https://llmsledger.com' . $path
		);
	}

	/**
	 * The validator address for this site's file.
	 *
	 * @param string $content Where in the plugin the link is.
	 * @return string
	 */
	public static function validator_link( $content ) {
		return self::site_link( '/validator', $content, array( 'url' => rawurlencode( LLMs_Ledger_Server::url() ) ) );
	}

	/**
	 * Problems that would stop the generated file from being served.
	 *
	 * @return string[]
	 */
	public static function warnings() {
		$warnings = array();
		$served_by = self::served_by();
		if ( 'other' === $served_by ) {
			$warnings[] = __( 'Something else is answering at your llms.txt address, so visitors don\'t get the file this plugin builds. Usually that\'s an llms.txt file left in your site\'s main folder (ask whoever manages your hosting to delete or rename it, for example to llms.txt.bak) or another llms.txt plugin (deactivate it).', 'llms-ledger' );
		} elseif ( 'missing' === $served_by ) {
			$warnings[] = '' === (string) get_option( 'permalink_structure' )
				? __( 'Your llms.txt address shows "not found": with Plain permalinks, many web servers don\'t pass it to WordPress. In Settings > Permalinks, choose any option other than Plain and save.', 'llms-ledger' )
				: __( 'Your llms.txt address shows "not found", so your web server isn\'t passing it to WordPress. Ask whoever manages your hosting to let /llms.txt through to WordPress (it\'s a plain text address, like robots.txt).', 'llms-ledger' );
		}
		if ( ! get_option( 'blog_public' ) ) {
			$warnings[] = __( 'Your site asks search engines not to index it (Settings > Reading). Your llms.txt is still published, but AI tools that respect that setting may not visit.', 'llms-ledger' );
		}
		return $warnings;
	}

	/**
	 * Who answers at the public llms.txt address: "plugin" (this plugin), "other" (a static file, another plugin or a
	 * server rule), "missing" (not found: the web server never hands the address to WordPress) or "unknown" (the site
	 * couldn't reach itself, for example behind a firewall). Asks the real public address, so it works however
	 * WordPress is installed (subfolder, separate core directory, custom web root). Runs only on this plugin's settings
	 * screen and the answer is kept for an hour (cleared when the settings are saved).
	 *
	 * @return string
	 */
	public static function served_by() {
		$settings = LLMs_Ledger_Settings::get();
		if ( empty( $settings['enabled'] ) ) {
			return 'unknown';
		}
		$cached = get_transient( self::SERVED_BY );
		if ( false !== $cached ) {
			return $cached;
		}
		$response = wp_remote_get(
			add_query_arg( 'llms_ledger_check', time(), LLMs_Ledger_Server::url() ),
			array(
				'timeout'     => 5,
				'redirection' => 3,
				// Same as WordPress core's own loopback requests: local certificates are often self-signed.
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
			)
		);
		$result = 'unknown';
		if ( ! is_wp_error( $response ) ) {
			if ( '' !== (string) wp_remote_retrieve_header( $response, LLMs_Ledger_Server::MARKER_HEADER ) ) {
				$result = 'plugin';
			} elseif ( 200 === (int) wp_remote_retrieve_response_code( $response ) && '' !== trim( (string) wp_remote_retrieve_body( $response ) ) ) {
				$result = 'other';
			} elseif ( 404 === (int) wp_remote_retrieve_response_code( $response ) ) {
				$result = 'missing';
			}
		}
		set_transient( self::SERVED_BY, $result, 'unknown' === $result ? 10 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS );
		return $result;
	}

	/**
	 * Forgets the last check of who serves the file (after the settings change).
	 */
	public static function forget_served_by() {
		delete_transient( self::SERVED_BY );
	}

	/**
	 * Reads the guided setup's fields from a request.
	 *
	 * @param array $s Current settings, used for anything not posted.
	 * @return array Settings with the posted answers applied (not yet sanitized).
	 */
	private static function posted_answers( $s ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- callers verify the nonce first.
		$s['summary']     = isset( $_POST['summary'] ) ? sanitize_text_field( wp_unslash( $_POST['summary'] ) ) : $s['summary'];
		$s['details']     = isset( $_POST['details'] ) ? sanitize_textarea_field( wp_unslash( $_POST['details'] ) ) : $s['details'];
		if ( isset( $_POST['sources'] ) && is_array( $_POST['sources'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- LLMs_Ledger_Sources::sanitize() checks every key and value.
			$s['sources'] = LLMs_Ledger_Sources::sanitize( wp_unslash( $_POST['sources'] ) );
			// When every item of a custom type is ticked, list them all, so new ones are added by themselves.
			$all = LLMs_Ledger_Sources::all();
			foreach ( $s['sources'] as $key => $cfg ) {
				if ( 'page' !== $key && 'pick' === $cfg['mode'] && isset( $all[ $key ] ) && $cfg['ids'] ) {
					$choices = wp_list_pluck( LLMs_Ledger_Sources::choices( $all[ $key ] ), 'ID' );
					if ( ! array_diff( array_map( 'intval', $choices ), $cfg['ids'] ) ) {
						$s['sources'][ $key ]['mode'] = 'all';
					}
				}
			}
		}
		// phpcs:enable
		$s['mode']    = 'auto';
		$s['enabled'] = true;
		return $s;
	}

	/**
	 * Saves the guided setup.
	 */
	public static function handle_setup() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'llms-ledger' ) );
		}
		check_admin_referer( 'llms_ledger_setup' );
		$s          = LLMs_Ledger_Settings::get();
		$experience = isset( $_POST['experience'] ) ? sanitize_key( wp_unslash( $_POST['experience'] ) ) : 'simple';

		if ( 'technical' === $experience ) {
			$s['experience'] = 'technical';
			$s['setup_done'] = true;
			update_option( LLMs_Ledger_Settings::OPTION, $s );
			wp_safe_redirect( self::url() );
			exit;
		}

		$s               = self::posted_answers( $s );
		$s['experience'] = 'simple';
		$s['setup_done'] = true;
		update_option( LLMs_Ledger_Settings::OPTION, $s );
		LLMs_Ledger_Generator::flush_cache();
		wp_safe_redirect( self::url( array( 'published' => 1 ) ) );
		exit;
	}

	/**
	 * Switches between the simple and technical views.
	 */
	public static function handle_view() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'llms-ledger' ) );
		}
		check_admin_referer( 'llms_ledger_view' );
		$s               = LLMs_Ledger_Settings::get();
		$to              = isset( $_GET['to'] ) ? sanitize_key( wp_unslash( $_GET['to'] ) ) : 'simple';
		$s['experience'] = 'technical' === $to ? 'technical' : 'simple';
		update_option( LLMs_Ledger_Settings::OPTION, $s );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Preview for the guided setup's last step.
	 */
	public static function ajax_preview() {
		check_ajax_referer( 'llms_ledger_setup' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$text = LLMs_Ledger_Generator::build( self::posted_answers( LLMs_Ledger_Settings::get() ) );
		wp_send_json_success(
			array(
				'text'   => $text,
				'checks' => LLMs_Ledger_Generator::checks( $text ),
			)
		);
	}

	/**
	 * The screen: guided setup first, then the simple or technical view.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = LLMs_Ledger_Settings::get();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses which screen to show.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';

		echo '<div class="wrap llmsl">';
		echo '<h1 class="screen-reader-text">' . esc_html__( 'llms.txt by LLMs Ledger', 'llms-ledger' ) . '</h1>';
		self::header( $s );
		if ( 'setup' === $view || empty( $s['setup_done'] ) ) {
			self::render_wizard( $s );
		} elseif ( 'technical' === $s['experience'] ) {
			self::render_technical( $s );
		} else {
			self::render_simple( $s );
		}
		self::footer();
		echo '</div>';
	}

	/**
	 * Branded header with the file's status.
	 *
	 * @param array $s Settings.
	 */
	private static function header( $s ) {
		$live = ! empty( $s['enabled'] ) && ! empty( $s['setup_done'] );
		?>
		<div class="llmsl-header">
			<img class="llmsl-logo" src="<?php echo esc_url( plugin_dir_url( LLMS_LEDGER_FILE ) . 'assets/logo-white.svg' ); ?>" alt="<?php esc_attr_e( 'LLMs Ledger', 'llms-ledger' ); ?>" width="186" height="32">
			<span class="llmsl-header-title"><?php esc_html_e( 'llms.txt for WordPress', 'llms-ledger' ); ?></span>
			<?php if ( $live ) : ?>
				<span class="llmsl-pill llmsl-pill-live"><?php esc_html_e( 'Live', 'llms-ledger' ); ?></span>
			<?php elseif ( ! empty( $s['setup_done'] ) ) : ?>
				<span class="llmsl-pill llmsl-pill-off"><?php esc_html_e( 'Off', 'llms-ledger' ); ?></span>
			<?php else : ?>
				<span class="llmsl-pill llmsl-pill-off"><?php esc_html_e( 'Not set up yet', 'llms-ledger' ); ?></span>
			<?php endif; ?>
		</div>
		<?php
		foreach ( self::warnings() as $warning ) {
			echo '<div class="llmsl-alert">' . esc_html( $warning ) . '</div>';
		}
	}

	/**
	 * Branded footer.
	 */
	private static function footer() {
		?>
		<p class="llmsl-footer">
			<?php esc_html_e( 'llms.txt by LLMs Ledger', 'llms-ledger' ); ?>
			&middot; <a href="<?php echo esc_url( self::site_link( '/validator', 'footer' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Free validator', 'llms-ledger' ); ?></a>
			&middot; <a href="<?php echo esc_url( self::site_link( '/llms-txt-examples', 'footer' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Real examples', 'llms-ledger' ); ?></a>
			&middot; <a href="<?php echo esc_url( self::site_link( '/what-is-llms-txt', 'footer' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'What is llms.txt?', 'llms-ledger' ); ?></a>
			<br><?php esc_html_e( 'This plugin doesn\'t collect or send any data. Links open llmsledger.com only when you click them.', 'llms-ledger' ); ?>
		</p>
		<?php
	}

	/**
	 * The guided setup.
	 *
	 * @param array $s Settings.
	 */
	private static function render_wizard( $s ) {
		$summary   = '' !== $s['summary'] ? $s['summary'] : wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
		$details   = $s['details'];
		$prefilled = '';
		if ( '' === trim( $details ) ) {
			$business = LLMs_Ledger_Business::find();
			if ( $business['lines'] ) {
				$details   = implode( "\n", $business['lines'] );
				$prefilled = $business['source'];
			}
		}
		$sources   = array_filter(
			LLMs_Ledger_Sources::all(),
			function ( $source ) {
				return $source['count'] > 0 || ! empty( $source['items'] );
			}
		);
		$steps     = array(
			__( 'Get started', 'llms-ledger' ),
			__( 'Your business', 'llms-ledger' ),
			__( 'Key pages', 'llms-ledger' ),
			__( 'Extra details', 'llms-ledger' ),
			__( 'Review', 'llms-ledger' ),
		);
		?>
		<form class="llmsl-wizard" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-step="1">
			<input type="hidden" name="action" value="llms_ledger_setup">
			<?php wp_nonce_field( 'llms_ledger_setup' ); ?>

			<ol class="llmsl-progress" aria-label="<?php esc_attr_e( 'Setup steps', 'llms-ledger' ); ?>">
				<?php foreach ( $steps as $i => $label ) : ?>
					<li data-for="<?php echo esc_attr( $i + 1 ); ?>"><span class="llmsl-dot"><?php echo esc_html( $i + 1 ); ?></span><span class="llmsl-step-label"><?php echo esc_html( $label ); ?></span></li>
				<?php endforeach; ?>
			</ol>

			<section class="llmsl-card llmsl-step" data-step="1">
				<h2><?php esc_html_e( 'Let\'s help AI assistants understand your website', 'llms-ledger' ); ?></h2>
				<p class="llmsl-lead"><?php esc_html_e( 'ChatGPT, Claude, Perplexity and other AI tools read a small file called llms.txt to learn what a website is about. We\'ll make yours in about two minutes. How would you like to do it?', 'llms-ledger' ); ?></p>
				<div class="llmsl-choices">
					<label class="llmsl-choice">
						<input type="radio" name="experience" value="simple" <?php checked( 'technical' !== $s['experience'] ); ?>>
						<span class="llmsl-choice-body">
							<span class="llmsl-choice-title"><?php esc_html_e( 'Guide me through it', 'llms-ledger' ); ?></span>
							<span class="llmsl-choice-tag"><?php esc_html_e( 'Recommended', 'llms-ledger' ); ?></span>
							<span class="llmsl-choice-text"><?php esc_html_e( 'Answer three quick questions in plain English. No technical knowledge needed.', 'llms-ledger' ); ?></span>
						</span>
					</label>
					<label class="llmsl-choice">
						<input type="radio" name="experience" value="technical" <?php checked( 'technical', $s['experience'] ); ?>>
						<span class="llmsl-choice-body">
							<span class="llmsl-choice-title"><?php esc_html_e( 'I\'m technical', 'llms-ledger' ); ?></span>
							<span class="llmsl-choice-text"><?php esc_html_e( 'Go straight to every setting: write the Markdown yourself, choose sections, turn on or off the describedby link, and use the developer filter.', 'llms-ledger' ); ?></span>
						</span>
					</label>
				</div>
				<div class="llmsl-actions">
					<button type="button" class="llmsl-btn llmsl-btn-primary" data-go="choose"><?php esc_html_e( 'Continue', 'llms-ledger' ); ?></button>
				</div>
			</section>

			<section class="llmsl-card llmsl-step" data-step="2">
				<p class="llmsl-kicker"><?php esc_html_e( 'Question 1 of 3', 'llms-ledger' ); ?></p>
				<h2><label for="llmsl-summary"><?php esc_html_e( 'In one sentence, what does your business do?', 'llms-ledger' ); ?></label></h2>
				<p class="llmsl-lead"><?php esc_html_e( 'Say what you offer, who it\'s for and where. This is the first thing an AI assistant reads about you.', 'llms-ledger' ); ?></p>
				<input type="text" class="llmsl-input" id="llmsl-summary" name="summary" maxlength="300" value="<?php echo esc_attr( $summary ); ?>" placeholder="<?php esc_attr_e( 'Family-run bakery in Dublin, Ohio, making sourdough, cakes and custom wedding orders', 'llms-ledger' ); ?>">
				<p class="llmsl-error" hidden></p>
				<div class="llmsl-examples">
					<strong><?php esc_html_e( 'Good examples', 'llms-ledger' ); ?></strong>
					<ul>
						<li><?php esc_html_e( 'Licensed plumbers serving Columbus, Ohio, for repairs, water heaters and remodels.', 'llms-ledger' ); ?></li>
						<li><?php esc_html_e( 'Online shop selling handmade leather wallets and bags, shipping across the US.', 'llms-ledger' ); ?></li>
						<li><?php esc_html_e( 'Physical therapy clinic in Austin for sports injuries and post-surgery recovery.', 'llms-ledger' ); ?></li>
					</ul>
				</div>
				<div class="llmsl-actions">
					<button type="button" class="llmsl-btn" data-go="back"><?php esc_html_e( 'Back', 'llms-ledger' ); ?></button>
					<button type="button" class="llmsl-btn llmsl-btn-primary" data-go="next"><?php esc_html_e( 'Next', 'llms-ledger' ); ?></button>
				</div>
			</section>

			<section class="llmsl-card llmsl-step" data-step="3">
				<p class="llmsl-kicker"><?php esc_html_e( 'Question 2 of 3', 'llms-ledger' ); ?></p>
				<h2><?php esc_html_e( 'Which pages should AI assistants know about?', 'llms-ledger' ); ?></h2>
				<p class="llmsl-lead"><?php esc_html_e( 'Pick what a new customer needs most, like your services, prices, about and contact pages. We\'ve ticked some to start. Untick anything that isn\'t useful.', 'llms-ledger' ); ?></p>
				<?php if ( $sources ) : ?>
					<?php foreach ( $sources as $source ) : ?>
						<?php self::wizard_source( $source, $s ); ?>
					<?php endforeach; ?>
				<?php else : ?>
					<p class="llmsl-empty"><?php esc_html_e( 'Your site doesn\'t have any published pages yet. That\'s fine: your file will still have your business name and summary, and pages are added automatically when you publish them.', 'llms-ledger' ); ?></p>
				<?php endif; ?>
				<div class="llmsl-actions">
					<button type="button" class="llmsl-btn" data-go="back"><?php esc_html_e( 'Back', 'llms-ledger' ); ?></button>
					<button type="button" class="llmsl-btn llmsl-btn-primary" data-go="next"><?php esc_html_e( 'Next', 'llms-ledger' ); ?></button>
				</div>
			</section>

			<section class="llmsl-card llmsl-step" data-step="4">
				<p class="llmsl-kicker"><?php esc_html_e( 'Question 3 of 3', 'llms-ledger' ); ?></p>
				<h2><label for="llmsl-details"><?php esc_html_e( 'Anything else a customer should know?', 'llms-ledger' ); ?></label> <span class="llmsl-optional"><?php esc_html_e( 'Optional', 'llms-ledger' ); ?></span></h2>
				<p class="llmsl-lead"><?php esc_html_e( 'A few short facts help AI assistants answer questions about you correctly.', 'llms-ledger' ); ?></p>
				<textarea class="llmsl-input" id="llmsl-details" name="details" rows="4" placeholder="<?php esc_attr_e( "For example:\nOpen Tuesday to Sunday, 7am to 3pm.\nWe deliver within 20 miles of Dublin, Ohio.\nCall (614) 555-0100 or email hello@example.com.", 'llms-ledger' ); ?>"><?php echo esc_textarea( $details ); ?></textarea>
				<?php if ( '' !== $prefilled ) : ?>
					<p class="llmsl-note">
						<?php
						/* translators: %s: SEO plugin name, such as Rank Math. */
						printf( esc_html__( 'We filled this in from your %s settings. Check it\'s right, and add anything else a customer should know.', 'llms-ledger' ), esc_html( $prefilled ) );
						?>
					</p>
				<?php endif; ?>
				<p class="llmsl-hint"><?php esc_html_e( 'Ideas: opening hours, the area you serve, how to book or order, how to contact you.', 'llms-ledger' ); ?></p>
				<div class="llmsl-actions">
					<button type="button" class="llmsl-btn" data-go="back"><?php esc_html_e( 'Back', 'llms-ledger' ); ?></button>
					<button type="button" class="llmsl-btn llmsl-btn-primary" data-go="next"><?php esc_html_e( 'See my file', 'llms-ledger' ); ?></button>
				</div>
			</section>

			<section class="llmsl-card llmsl-step" data-step="5">
				<h2><?php esc_html_e( 'Here\'s what AI assistants will read', 'llms-ledger' ); ?></h2>
				<p class="llmsl-lead"><?php esc_html_e( 'Take a quick look. You can change your answers any time, and the file updates by itself when you add or edit pages.', 'llms-ledger' ); ?></p>
				<div class="llmsl-review">
					<ul class="llmsl-checks" aria-live="polite"></ul>
					<div class="llmsl-file">
						<div class="llmsl-file-bar"><span></span><span></span><span></span><code><?php echo esc_html( preg_replace( '#^https?://#', '', LLMs_Ledger_Server::url() ) ); ?></code></div>
						<pre class="llmsl-preview" tabindex="0"><?php esc_html_e( 'Building your file…', 'llms-ledger' ); ?></pre>
					</div>
				</div>
				<div class="llmsl-actions">
					<button type="button" class="llmsl-btn" data-go="back"><?php esc_html_e( 'Back', 'llms-ledger' ); ?></button>
					<button type="submit" class="llmsl-btn llmsl-btn-primary llmsl-btn-big"><?php esc_html_e( 'Publish my llms.txt', 'llms-ledger' ); ?></button>
				</div>
			</section>
		</form>
		<?php
	}

	/**
	 * One content type in the guided setup: tick boxes for short lists, a simple choice for long ones.
	 *
	 * @param array $source Source.
	 * @param array $s      Settings.
	 */
	private static function wizard_source( array $source, array $s ) {
		$key   = $source['key'];
		$name  = 'sources[' . $key . ']';
		$cfg   = LLMs_Ledger_Sources::config( $source, $s );
		$ticks = $source['post_type'] && 'post' !== $key && ( 'page' === $key || $source['count'] <= 30 );
		?>
		<fieldset class="llmsl-group">
			<legend>
				<?php echo esc_html( $source['label'] ); ?>
				<?php if ( $source['count'] ) : ?>
					<span class="llmsl-count"><?php echo esc_html( number_format_i18n( $source['count'] ) ); ?></span>
				<?php endif; ?>
			</legend>
			<?php if ( $ticks ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[mode]" value="pick">
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[heading]" value="<?php echo esc_attr( $cfg['heading'] ); ?>">
				<?php if ( 'page' !== $key ) : ?>
					<p class="llmsl-hint llmsl-hint-top">
						<?php
						/* translators: %s: content type name such as "services". */
						printf( esc_html__( 'Leave them all ticked and any new %s you publish are added automatically.', 'llms-ledger' ), esc_html( strtolower( $source['label'] ) ) );
						?>
					</p>
				<?php endif; ?>
				<div class="llmsl-pages">
					<?php
					$ticked = LLMs_Ledger_Sources::ticked( $source, $s );
					foreach ( LLMs_Ledger_Sources::choices( $source ) as $item ) :
						$note = LLMs_Ledger_Generator::note( $item );
						?>
						<label class="llmsl-page">
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[ids][]" value="<?php echo esc_attr( $item->ID ); ?>" <?php checked( in_array( $item->ID, $ticked, true ) ); ?>>
							<span>
								<span class="llmsl-page-title"><?php echo esc_html( $item->post_parent ? '— ' . get_the_title( $item ) : get_the_title( $item ) ); ?></span>
								<?php if ( '' !== $note ) : ?>
									<span class="llmsl-page-note"><?php echo esc_html( $note ); ?></span>
								<?php endif; ?>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<?php
				$mode  = in_array( $cfg['mode'], array( 'latest', 'all', 'off' ), true ) ? $cfg['mode'] : 'latest';
				$count = (int) $cfg['count'];
				?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[heading]" value="<?php echo esc_attr( $cfg['heading'] ); ?>">
				<div class="llmsl-options">
					<label>
						<input type="radio" name="<?php echo esc_attr( $name ); ?>[mode]" value="latest" <?php checked( 'latest', $mode ); ?>>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: 1: number input, 2: content type name such as "blog posts". */
								esc_html__( 'List my newest %1$s %2$s', 'llms-ledger' ),
								'<input type="number" class="llmsl-num" min="1" max="' . esc_attr( LLMs_Ledger_Sources::MAX_ITEMS ) . '" name="' . esc_attr( $name ) . '[count]" value="' . esc_attr( $count ) . '" aria-label="' . esc_attr__( 'How many', 'llms-ledger' ) . '">',
								esc_html( strtolower( $source['label'] ) )
							),
							self::input_kses()
						);
						?>
						<span class="llmsl-hint-inline"><?php esc_html_e( '(updates by itself)', 'llms-ledger' ); ?></span>
					</label>
					<?php if ( $source['count'] <= LLMs_Ledger_Sources::MAX_ITEMS ) : ?>
						<label>
							<input type="radio" name="<?php echo esc_attr( $name ); ?>[mode]" value="all" <?php checked( 'all', $mode ); ?>>
							<?php
							/* translators: %s: content type name. */
							printf( esc_html__( 'List all my %s', 'llms-ledger' ), esc_html( strtolower( $source['label'] ) ) );
							?>
						</label>
					<?php endif; ?>
					<label>
						<input type="radio" name="<?php echo esc_attr( $name ); ?>[mode]" value="off" <?php checked( 'off', $mode ); ?>>
						<?php
						/* translators: %s: content type name. */
						printf( esc_html__( 'Don\'t list %s', 'llms-ledger' ), esc_html( strtolower( $source['label'] ) ) );
						?>
					</label>
				</div>
			<?php endif; ?>
		</fieldset>
		<?php
	}

	/**
	 * Allowed HTML for sentences with a number box in them.
	 *
	 * @return array
	 */
	private static function input_kses() {
		return array(
			'input' => array(
				'type'       => true,
				'class'      => true,
				'min'        => true,
				'max'        => true,
				'name'       => true,
				'value'      => true,
				'aria-label' => true,
			),
		);
	}

	/**
	 * One content type in the technical settings.
	 *
	 * @param array $source Source.
	 * @param array $s      Settings.
	 */
	private static function technical_source( array $source, array $s ) {
		$opt  = LLMs_Ledger_Settings::OPTION;
		$key  = $source['key'];
		$name = $opt . '[sources][' . $key . ']';
		$cfg  = LLMs_Ledger_Sources::config( $source, $s );
		$id   = 'llmsl-src-' . $key;
		?>
		<div class="llmsl-source">
			<div class="llmsl-source-head">
				<strong><?php echo esc_html( $source['label'] ); ?></strong>
				<code><?php echo esc_html( $key ); ?></code>
				<span class="llmsl-count"><?php echo esc_html( number_format_i18n( $source['count'] ) ); ?></span>
			</div>
			<div class="llmsl-source-fields">
				<label for="<?php echo esc_attr( $id ); ?>-mode"><?php esc_html_e( 'List', 'llms-ledger' ); ?></label>
				<select id="<?php echo esc_attr( $id ); ?>-mode" name="<?php echo esc_attr( $name ); ?>[mode]">
					<?php foreach ( LLMs_Ledger_Sources::modes( $source ) as $mode => $label ) : ?>
						<option value="<?php echo esc_attr( $mode ); ?>" <?php selected( $cfg['mode'], $mode ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="<?php echo esc_attr( $id ); ?>-count"><?php esc_html_e( 'Newest', 'llms-ledger' ); ?></label>
				<input type="number" class="small-text" id="<?php echo esc_attr( $id ); ?>-count" min="1" max="<?php echo esc_attr( LLMs_Ledger_Sources::MAX_ITEMS ); ?>" name="<?php echo esc_attr( $name ); ?>[count]" value="<?php echo esc_attr( $cfg['count'] ); ?>">
				<label for="<?php echo esc_attr( $id ); ?>-heading"><?php esc_html_e( 'Heading', 'llms-ledger' ); ?></label>
				<input type="text" class="regular-text" id="<?php echo esc_attr( $id ); ?>-heading" name="<?php echo esc_attr( $name ); ?>[heading]" value="<?php echo esc_attr( $cfg['heading'] ); ?>" placeholder="<?php echo esc_attr( $source['heading'] ); ?>">
			</div>
			<?php
			$choices = LLMs_Ledger_Sources::choices( $source );
			if ( $choices ) :
				$ids = array_map( 'intval', (array) $cfg['ids'] );
				?>
				<details class="llmsl-pick"<?php echo 'pick' === $cfg['mode'] ? ' open' : ''; ?>>
					<summary><?php esc_html_e( 'Items for "Only the ones I tick"', 'llms-ledger' ); ?></summary>
					<div class="llmsl-scroll">
						<?php foreach ( $choices as $item ) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[ids][]" value="<?php echo esc_attr( $item->ID ); ?>" <?php checked( in_array( $item->ID, $ids, true ) ); ?>> <?php echo esc_html( $item->post_parent ? '— ' . get_the_title( $item ) : get_the_title( $item ) ); ?></label>
						<?php endforeach; ?>
					</div>
				</details>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Dashboard for people who chose the guided setup.
	 *
	 * @param array $s Settings.
	 */
	private static function render_simple( $s ) {
		$url  = LLMs_Ledger_Server::url();
		$text = LLMs_Ledger_Generator::build( $s );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message after the redirect.
		$published = isset( $_GET['published'] );
		?>
		<?php if ( $published ) : ?>
			<div class="llmsl-card llmsl-success">
				<h2><?php esc_html_e( 'You\'re all set. Your llms.txt is live!', 'llms-ledger' ); ?></h2>
				<p><?php esc_html_e( 'AI assistants can now find a clear summary of your business. There\'s nothing else you need to do: when you publish or edit pages, the file updates by itself.', 'llms-ledger' ); ?></p>
			</div>
		<?php endif; ?>

		<div class="llmsl-grid">
			<div class="llmsl-card">
				<h2><?php esc_html_e( 'Your llms.txt', 'llms-ledger' ); ?></h2>
				<?php if ( ! empty( $s['enabled'] ) ) : ?>
					<p class="llmsl-url"><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?></a></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Your llms.txt is turned off. Switch to the technical view to turn it back on.', 'llms-ledger' ); ?></p>
				<?php endif; ?>
				<div class="llmsl-actions llmsl-actions-left">
					<a class="llmsl-btn llmsl-btn-primary" href="<?php echo esc_url( self::validator_link( 'dashboard' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Check my score', 'llms-ledger' ); ?></a>
					<a class="llmsl-btn" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View my file', 'llms-ledger' ); ?></a>
					<a class="llmsl-btn" href="<?php echo esc_url( self::url( array( 'view' => 'setup' ) ) ); ?>"><?php esc_html_e( 'Change my answers', 'llms-ledger' ); ?></a>
				</div>
				<p class="llmsl-hint"><?php esc_html_e( '"Check my score" opens the free LLMs Ledger validator, which grades your file out of 100 and explains any fixes in plain English.', 'llms-ledger' ); ?></p>

				<h3><?php esc_html_e( 'Quick check', 'llms-ledger' ); ?></h3>
				<?php self::checks_list( $text ); ?>

				<h3><?php esc_html_e( 'It keeps itself up to date', 'llms-ledger' ); ?></h3>
				<p><?php esc_html_e( 'When you publish, edit or delete pages and posts, your file is rebuilt automatically. Come back here only if you want to change your answers.', 'llms-ledger' ); ?></p>

				<p class="llmsl-promo">
					<strong><?php esc_html_e( 'Want to know if it ever stops working?', 'llms-ledger' ); ?></strong>
					<?php esc_html_e( 'LLMs Ledger can check your llms.txt every night and email you if it breaks, for example after a hosting or theme change.', 'llms-ledger' ); ?>
					<a href="<?php echo esc_url( self::site_link( '/pricing', 'dashboard-monitoring' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See monitoring plans', 'llms-ledger' ); ?></a>
				</p>
				<?php self::addons_box(); ?>
			</div>

			<div class="llmsl-card">
				<h2><?php esc_html_e( 'What AI assistants will read', 'llms-ledger' ); ?></h2>
				<?php self::file_box( $text ); ?>
			</div>
		</div>

		<?php
		/**
		 * Fires below the simple dashboard's cards. Add-ons use it to show their status.
		 *
		 * @param array $s Plugin settings.
		 */
		do_action( 'llms_ledger_admin_cards', $s );
		?>

		<p class="llmsl-switch">
			<?php esc_html_e( 'Want full control?', 'llms-ledger' ); ?>
			<a href="<?php echo esc_url( self::view_link( 'technical' ) ); ?>"><?php esc_html_e( 'Switch to the technical view', 'llms-ledger' ); ?></a>
		</p>
		<?php
	}

	/**
	 * Full settings for technical users.
	 *
	 * @param array $s Settings.
	 */
	private static function render_technical( $s ) {
		$opt       = LLMs_Ledger_Settings::OPTION;
		$url       = LLMs_Ledger_Server::url();
		$text      = LLMs_Ledger_Generator::build( $s );
		?>
		<div class="llmsl-grid llmsl-grid-wide">
			<form class="llmsl-card" method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<h2><?php esc_html_e( 'Settings', 'llms-ledger' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Publish', 'llms-ledger' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[enabled]" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?>> <?php esc_html_e( 'Serve the file at /llms.txt', 'llms-ledger' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Source', 'llms-ledger' ); ?></th>
						<td>
							<fieldset>
								<label><input type="radio" name="<?php echo esc_attr( $opt ); ?>[mode]" value="auto" <?php checked( 'auto', $s['mode'] ); ?>> <?php esc_html_e( 'Generate from the fields below', 'llms-ledger' ); ?></label><br>
								<label><input type="radio" name="<?php echo esc_attr( $opt ); ?>[mode]" value="custom" <?php checked( 'custom', $s['mode'] ); ?>> <?php esc_html_e( 'Serve my own Markdown (the "Custom file" box)', 'llms-ledger' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="llms-ledger-summary"><?php esc_html_e( 'Summary (blockquote)', 'llms-ledger' ); ?></label></th>
						<td>
							<input type="text" class="large-text" id="llms-ledger-summary" name="<?php echo esc_attr( $opt ); ?>[summary]" value="<?php echo esc_attr( $s['summary'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'description' ) ); ?>">
							<p class="description"><?php esc_html_e( 'The "> " line under the title. Empty uses the site tagline.', 'llms-ledger' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="llms-ledger-details"><?php esc_html_e( 'Details', 'llms-ledger' ); ?></label></th>
						<td>
							<textarea class="large-text" rows="3" id="llms-ledger-details" name="<?php echo esc_attr( $opt ); ?>[details]"><?php echo esc_textarea( $s['details'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Markdown between the summary and the first section. "#" and "##" headings become "###".', 'llms-ledger' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Sections', 'llms-ledger' ); ?></th>
						<td>
							<?php foreach ( LLMs_Ledger_Sources::all() as $source ) : ?>
								<?php self::technical_source( $source, $s ); ?>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'One "##" section per content type, including custom post types. Notes come from Yoast, Rank Math or AIOSEO meta descriptions, then excerpts. Add-ons can add sources with the llms_ledger_sources filter.', 'llms-ledger' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Extras', 'llms-ledger' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[include_more]" value="1" <?php checked( ! empty( $s['include_more'] ) ); ?>> <?php esc_html_e( '"More" section: privacy policy and XML sitemap', 'llms-ledger' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[describedby]" value="1" <?php checked( ! empty( $s['describedby'] ) ); ?>> <?php esc_html_e( '<link rel="describedby"> to the file on every page (llms.txt v2)', 'llms-ledger' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="llms-ledger-custom"><?php esc_html_e( 'Custom file', 'llms-ledger' ); ?></label></th>
						<td>
							<textarea class="large-text code" rows="8" id="llms-ledger-custom" name="<?php echo esc_attr( $opt ); ?>[custom]" placeholder="# <?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"><?php echo esc_textarea( $s['custom'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Served as is when "Serve my own Markdown" is selected. Tip: copy the generated file from the right and edit it.', 'llms-ledger' ); ?></p>
						</td>
					</tr>
				</table>
				<p><button type="submit" class="llmsl-btn llmsl-btn-primary"><?php esc_html_e( 'Save changes', 'llms-ledger' ); ?></button></p>
			</form>

			<div class="llmsl-side">
				<div class="llmsl-card">
					<h2><?php esc_html_e( 'Current file', 'llms-ledger' ); ?></h2>
					<?php if ( ! empty( $s['enabled'] ) ) : ?>
						<p class="llmsl-url"><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?></a></p>
					<?php endif; ?>
					<?php self::checks_list( $text ); ?>
					<?php self::file_box( $text ); ?>
					<div class="llmsl-actions llmsl-actions-left">
						<a class="llmsl-btn llmsl-btn-primary" href="<?php echo esc_url( self::validator_link( 'technical' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Validate on LLMs Ledger', 'llms-ledger' ); ?></a>
					</div>
				</div>
				<?php self::addons_box( true ); ?>
				<div class="llmsl-card">
					<h2><?php esc_html_e( 'For developers', 'llms-ledger' ); ?></h2>
					<p><?php esc_html_e( 'Change the generated lines before they\'re joined:', 'llms-ledger' ); ?></p>
					<pre class="llmsl-code">add_filter( 'llms_ledger_lines', function ( $lines, $settings ) {
	$lines[] = '';
	$lines[] = '## Docs';
	$lines[] = '- [API](https://example.com/api.md)';
	return $lines;
}, 10, 2 );</pre>
					<p class="llmsl-hint"><?php esc_html_e( 'The file is cached for an hour and rebuilt when posts, pages, the site title, tagline, permalinks or these settings change. It follows the llms.txt proposal v2.1.', 'llms-ledger' ); ?></p>
				</div>
			</div>
		</div>

		<?php
		/** This action is documented in includes/class-llms-ledger-admin.php */
		do_action( 'llms_ledger_admin_cards', $s );
		?>

		<p class="llmsl-switch">
			<a href="<?php echo esc_url( self::url( array( 'view' => 'setup' ) ) ); ?>"><?php esc_html_e( 'Run the guided setup', 'llms-ledger' ); ?></a>
			&middot;
			<a href="<?php echo esc_url( self::view_link( 'simple' ) ); ?>"><?php esc_html_e( 'Switch to the simple view', 'llms-ledger' ); ?></a>
		</p>
		<?php
	}

	/**
	 * Plugins that LLMs Ledger add-ons will cover, active on this site.
	 *
	 * @return string[] Display names.
	 */
	private static function addon_matches() {
		$active = (array) get_option( 'active_plugins', array() );
		$map    = array(
			'woocommerce/'                               => 'WooCommerce',
			'the-events-calendar/'                       => 'The Events Calendar',
			'events-manager/'                            => 'Events Manager',
			'ameliabooking/'                             => 'Amelia',
			'bookly-responsive-appointment-booking-tool/' => 'Bookly',
			'latepoint/'                                 => 'LatePoint',
			'simply-schedule-appointments/'              => 'Simply Schedule Appointments',
			'easy-digital-downloads/'                    => 'Easy Digital Downloads',
			'surecart/'                                  => 'SureCart',
			'wp-job-manager/'                            => 'WP Job Manager',
			'tutor/'                                     => 'Tutor LMS',
			'lifterlms/'                                 => 'LifterLMS',
			'give/'                                      => 'GiveWP',
			'betterdocs/'                                => 'BetterDocs',
		);
		$found = array();
		foreach ( $active as $plugin ) {
			foreach ( $map as $prefix => $name ) {
				if ( 0 === strpos( (string) $plugin, $prefix ) ) {
					$found[] = $name;
				}
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * A short note about add-ons, shown only when the site runs a plugin they'll cover.
	 *
	 * @param bool $card Wrap it in a card (technical view).
	 */
	private static function addons_box( $card = false ) {
		$matches = self::addon_matches();
		if ( ! $matches || defined( 'LLMS_LEDGER_ADDONS_VERSION' ) ) {
			return;
		}
		$names = implode( ', ', $matches );
		echo '<div class="' . esc_attr( $card ? 'llmsl-card llmsl-addons' : 'llmsl-addons' ) . '">';
		echo '<h3>' . esc_html__( 'Add-ons for your site', 'llms-ledger' ) . '</h3>';
		echo '<p>';
		echo wp_kses(
			sprintf(
				/* translators: %s: plugin names, such as WooCommerce. */
				esc_html__( 'You use %s. LLMs Ledger add-ons will list what those plugins hold, like products with prices, upcoming events or bookable services, in your llms.txt. They\'re included with every LLMs Ledger paid plan.', 'llms-ledger' ),
				'<strong>' . esc_html( $names ) . '</strong>'
			),
			array( 'strong' => array() )
		);
		echo ' <a href="' . esc_url( self::site_link( '/pricing', 'addons' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See plans', 'llms-ledger' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * Link that switches views.
	 *
	 * @param string $to 'simple' or 'technical'.
	 * @return string
	 */
	private static function view_link( $to ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'llms_ledger_view',
					'to'     => $to,
				),
				admin_url( 'admin-post.php' )
			),
			'llms_ledger_view'
		);
	}

	/**
	 * The quick checks as a list.
	 *
	 * @param string $text File text.
	 */
	private static function checks_list( $text ) {
		echo '<ul class="llmsl-checks">';
		foreach ( LLMs_Ledger_Generator::checks( $text ) as $check ) {
			echo '<li class="' . ( $check['ok'] ? 'is-ok' : 'is-bad' ) . '">' . esc_html( $check['label'] ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * The file in a window-style box with a copy button.
	 *
	 * @param string $text File text.
	 */
	private static function file_box( $text ) {
		?>
		<div class="llmsl-file">
			<div class="llmsl-file-bar"><span></span><span></span><span></span><code><?php echo esc_html( preg_replace( '#^https?://#', '', LLMs_Ledger_Server::url() ) ); ?></code><button type="button" class="llmsl-copy"><?php esc_html_e( 'Copy', 'llms-ledger' ); ?></button></div>
			<pre class="llmsl-preview" tabindex="0"><?php echo esc_html( $text ); ?></pre>
		</div>
		<?php
	}
}
