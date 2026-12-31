<?php
/**
 * Admin menu and settings screen.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHCTR_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function menu() {
		add_menu_page(
			__( 'Click Tracker', 'silverhawk-click-tracker' ),
			__( 'Click Tracker', 'silverhawk-click-tracker' ),
			'manage_options',
			'shctr-reports',
			array( 'SHCTR_Reports', 'render' ),
			'dashicons-phone',
			58
		);
		add_submenu_page( 'shctr-reports', __( 'Click Reports', 'silverhawk-click-tracker' ), __( 'Reports', 'silverhawk-click-tracker' ), 'manage_options', 'shctr-reports', array( 'SHCTR_Reports', 'render' ) );
		add_submenu_page( 'shctr-reports', __( 'Call Bar & Tracking Settings', 'silverhawk-click-tracker' ), __( 'Settings', 'silverhawk-click-tracker' ), 'manage_options', 'shctr-settings', array( __CLASS__, 'render' ) );
	}

	public static function register() {
		register_setting(
			'shctr',
			SHCTR_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'SHCTR_Settings', 'sanitize' ),
				'default'           => SHCTR_Settings::defaults(),
			)
		);
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				'SilverHawk Click Tracker',
				wp_kses_post( wpautop( __( 'We count clicks on our phone, email and selected buttons and links to improve this website. For each click we record the date, the page, which button was clicked, the general device type (mobile, tablet or desktop) and the general source of the visit (for example Google or a direct visit). We do not use cookies for this, we do not record IP addresses or any information that identifies you, and this information is kept on our own web server and is not shared with anyone. To block fake clicks, we briefly use a scrambled one-way code made from your IP address. It is cleared automatically, usually within a day, and is never saved with a click.', 'silverhawk-click-tracker' ) ) )
			);
		}
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'shctr' ) ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'shctr-admin', SHCTR_URL . 'assets/css/admin.css', array(), SHCTR_VERSION );
		wp_add_inline_style( 'shctr-admin', str_replace( '#shctr-bar', '#shctr-bar-preview', SHCTR_Callbar::base_css() ) . '#shctr-bar-preview{display:block;position:absolute}' );
		wp_enqueue_script( 'shctr-admin', SHCTR_URL . 'assets/js/admin.js', array( 'jquery', 'wp-color-picker' ), SHCTR_VERSION, true );
	}

	/* ---------- Field helpers ---------- */

	private static function name( $key ) {
		return SHCTR_OPTION . '[' . $key . ']';
	}

	private static function text( $s, $key, $args = array() ) {
		$type  = isset( $args['type'] ) ? $args['type'] : 'text';
		$class = isset( $args['class'] ) ? $args['class'] : 'regular-text';
		$extra = '';
		foreach ( array( 'min', 'max', 'step', 'placeholder' ) as $attr ) {
			if ( isset( $args[ $attr ] ) ) {
				$extra .= ' ' . $attr . '="' . esc_attr( $args[ $attr ] ) . '"';
			}
		}
		printf(
			'<input type="%1$s" id="shctr-%2$s" name="%3$s" value="%4$s" class="%5$s" data-shctr="%2$s"%6$s>',
			esc_attr( $type ),
			esc_attr( $key ),
			esc_attr( self::name( $key ) ),
			esc_attr( $s[ $key ] ),
			esc_attr( $class ),
			$extra // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		);
		if ( isset( $args['suffix'] ) ) {
			echo ' <span class="shctr-suffix">' . esc_html( $args['suffix'] ) . '</span>';
		}
		if ( isset( $args['desc'] ) ) {
			echo '<p class="description">' . wp_kses_post( $args['desc'] ) . '</p>';
		}
	}

	private static function number( $s, $key, $min, $max, $suffix = 'px', $step = 1, $desc = '' ) {
		$args = array(
			'type'   => 'number',
			'class'  => 'small-text',
			'min'    => $min,
			'max'    => $max,
			'step'   => $step,
			'suffix' => $suffix,
		);
		if ( $desc ) {
			$args['desc'] = $desc;
		}
		self::text( $s, $key, $args );
	}

	private static function color( $s, $key ) {
		printf(
			'<input type="text" id="shctr-%1$s" name="%2$s" value="%3$s" class="shctr-color" data-shctr="%1$s" data-default-color="%4$s">',
			esc_attr( $key ),
			esc_attr( self::name( $key ) ),
			esc_attr( $s[ $key ] ),
			esc_attr( SHCTR_Settings::defaults()[ $key ] )
		);
	}

	private static function checkbox( $s, $key, $label, $desc = '' ) {
		printf(
			'<label><input type="checkbox" id="shctr-%1$s" name="%2$s" value="1" data-shctr="%1$s" %3$s> %4$s</label>',
			esc_attr( $key ),
			esc_attr( self::name( $key ) ),
			checked( 1, (int) $s[ $key ], false ),
			esc_html( $label )
		);
		if ( $desc ) {
			echo '<p class="description">' . wp_kses_post( $desc ) . '</p>';
		}
	}

	private static function select( $s, $key, $options, $desc = '' ) {
		printf( '<select id="shctr-%1$s" name="%2$s" data-shctr="%1$s">', esc_attr( $key ), esc_attr( self::name( $key ) ) );
		foreach ( $options as $value => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( (string) $s[ $key ], (string) $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		if ( $desc ) {
			echo '<p class="description">' . wp_kses_post( $desc ) . '</p>';
		}
	}

	private static function row( $label, $callback ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
		call_user_func( $callback );
		echo '</td></tr>';
	}

	/* ---------- Settings page ---------- */

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s       = SHCTR_Settings::get();
		$weights = array(
			400 => __( '400 Normal', 'silverhawk-click-tracker' ),
			500 => __( '500 Medium', 'silverhawk-click-tracker' ),
			600 => __( '600 Semi-bold', 'silverhawk-click-tracker' ),
			700 => __( '700 Bold', 'silverhawk-click-tracker' ),
			800 => __( '800 Extra-bold', 'silverhawk-click-tracker' ),
			900 => __( '900 Black', 'silverhawk-click-tracker' ),
		);
		?>
		<div class="wrap shctr-wrap">
			<h1><?php esc_html_e( 'Call Bar & Click Tracking', 'silverhawk-click-tracker' ); ?></h1>
			<?php settings_errors(); ?>

			<h2 class="nav-tab-wrapper shctr-tabs">
				<a href="#callbar" class="nav-tab nav-tab-active" data-tab="callbar"><?php esc_html_e( 'Call Bar', 'silverhawk-click-tracker' ); ?></a>
				<a href="#style" class="nav-tab" data-tab="style"><?php esc_html_e( 'Call Bar Style', 'silverhawk-click-tracker' ); ?></a>
				<a href="#tracking" class="nav-tab" data-tab="tracking"><?php esc_html_e( 'What to Track', 'silverhawk-click-tracker' ); ?></a>
				<a href="#privacy" class="nav-tab" data-tab="privacy"><?php esc_html_e( 'Privacy & Data', 'silverhawk-click-tracker' ); ?></a>
			</h2>

			<form method="post" action="options.php" class="shctr-form">
				<?php settings_fields( 'shctr' ); ?>
				<div class="shctr-layout">
					<div class="shctr-main">

						<!-- Call Bar -->
						<div class="shctr-panel is-active" data-panel="callbar">
							<table class="form-table" role="presentation">
								<?php
								self::row( __( 'Show the call bar', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::checkbox( $s, 'callbar_enabled', __( 'Turn on the sticky call bar', 'silverhawk-click-tracker' ), __( 'The bar only appears once a phone number is set below.', 'silverhawk-click-tracker' ) );
								} );
								self::row( __( 'Line 1 text', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::text( $s, 'line1', array( 'placeholder' => __( 'Tap to call', 'silverhawk-click-tracker' ) ) );
								} );
								self::row( __( 'Line 2 text (phone)', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::text( $s, 'line2', array( 'placeholder' => '(555) 555-5555', 'desc' => __( 'Shown on the second line. Leave blank for a one-line bar.', 'silverhawk-click-tracker' ) ) );
								} );
								self::row( __( 'Number to dial', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::text( $s, 'dial_number', array( 'placeholder' => __( 'Optional', 'silverhawk-click-tracker' ), 'desc' => __( 'Leave blank to dial the number on line 2. Add the country code (for example +1 or +44) if people call you from other countries.', 'silverhawk-click-tracker' ) ) );
									$dial = SHCTR_Settings::dial_number( $s );
									echo '<p class="description">' . esc_html__( 'Currently dials:', 'silverhawk-click-tracker' ) . ' <code>' . ( $dial ? esc_html( 'tel:' . $dial ) : esc_html__( '(no number set)', 'silverhawk-click-tracker' ) ) . '</code></p>';
								} );
								self::row( __( 'Report label', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::text( $s, 'bar_label', array( 'desc' => __( 'How taps on the bar are named in Reports.', 'silverhawk-click-tracker' ) ) );
								} );
								self::row( __( 'Screen reader label', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::text( $s, 'aria_label', array( 'placeholder' => __( 'e.g. Call Example Plumbing at (555) 555-5555', 'silverhawk-click-tracker' ), 'desc' => __( 'Optional. Read aloud by phone screen readers. Defaults to "Call" plus line 2.', 'silverhawk-click-tracker' ) ) );
								} );
								self::row( __( 'Show on', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::select( $s, 'show_on', array( 'mobile' => __( 'Phones only (recommended)', 'silverhawk-click-tracker' ), 'all' => __( 'All screen sizes', 'silverhawk-click-tracker' ) ) );
								} );
								self::row( __( 'Phone screen width', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::number( $s, 'breakpoint', 320, 2000, 'px', 1, __( 'The bar shows on screens this wide or narrower. 767px covers phones.', 'silverhawk-click-tracker' ) );
								} );
								self::row( __( 'Hide on pages', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::text( $s, 'exclude_pages', array( 'placeholder' => '12, 345', 'desc' => __( 'Optional. Page or post IDs, separated by commas.', 'silverhawk-click-tracker' ) ) );
								} );
								self::row( __( 'Stack order (z-index)', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::number( $s, 'z_index', 1, 2147483647, '', 1, __( 'Raise this if a chat widget or popup covers the bar.', 'silverhawk-click-tracker' ) );
								} );
								?>
							</table>
						</div>

						<!-- Style -->
						<div class="shctr-panel" data-panel="style">
							<h3><?php esc_html_e( 'Background strip (behind the button)', 'silverhawk-click-tracker' ); ?></h3>
							<table class="form-table" role="presentation">
								<?php
								self::row( __( 'Strip color', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::color( $s, 'strip_bg' );
									echo '<p>';
									self::checkbox( $s, 'strip_transparent', __( 'No strip (transparent, the button floats)', 'silverhawk-click-tracker' ) );
									echo '</p>';
								} );
								self::row( __( 'Space above button', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::number( $s, 'strip_pad_top', 0, 60 );
								} );
								self::row( __( 'Space below button', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::number( $s, 'strip_pad_bottom', 0, 60, 'px', 1, __( 'iPhones with a home bar automatically get a little extra.', 'silverhawk-click-tracker' ) );
								} );
								self::row( __( 'Space left & right', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::number( $s, 'strip_pad_side', 0, 60 );
								} );
								?>
							</table>

							<h3><?php esc_html_e( 'Button', 'silverhawk-click-tracker' ); ?></h3>
							<table class="form-table" role="presentation">
								<?php
								self::row( __( 'Button color', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::color( $s, 'btn_bg' );
								} );
								self::row( __( 'Text color', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::color( $s, 'btn_text' );
								} );
								self::row( __( 'Corner roundness', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::number( $s, 'btn_radius', 0, 60 );
								} );
								self::row( __( 'Button height (padding top & bottom)', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::number( $s, 'btn_pad_v', 0, 60 );
								} );
								self::row( __( 'Padding left & right', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::number( $s, 'btn_pad_h', 0, 60 );
								} );
								self::row( __( 'Border', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::number( $s, 'btn_border_width', 0, 10 );
									echo ' &nbsp; ';
									self::color( $s, 'btn_border_color' );
								} );
								self::row( __( 'Shadow', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::checkbox( $s, 'btn_shadow', __( 'Add a soft shadow (off = flat design)', 'silverhawk-click-tracker' ) );
								} );
								self::row( __( 'Tap effect', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::select( $s, 'tap_effect', array( 'fade' => __( 'Slight fade when tapped', 'silverhawk-click-tracker' ), 'none' => __( 'None', 'silverhawk-click-tracker' ) ) );
								} );
								?>
							</table>

							<h3><?php esc_html_e( 'Text', 'silverhawk-click-tracker' ); ?></h3>
							<table class="form-table" role="presentation">
								<?php
								self::row( __( 'Font', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::text( $s, 'font_family', array( 'placeholder' => 'inherit', 'desc' => __( 'Type <code>inherit</code> to use the site font, or a font the site already loads, e.g. <code>Poppins, sans-serif</code>.', 'silverhawk-click-tracker' ) ) );
								} );
								self::row( __( 'Line 1 size', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::number( $s, 'line1_size', 10, 40 );
								} );
								self::row( __( 'Line 1 weight', 'silverhawk-click-tracker' ), function () use ( $s, $weights ) {
									self::select( $s, 'line1_weight', $weights );
								} );
								self::row( __( 'Line 2 size', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::number( $s, 'line2_size', 10, 40 );
								} );
								self::row( __( 'Line 2 weight', 'silverhawk-click-tracker' ), function () use ( $s, $weights ) {
									self::select( $s, 'line2_weight', $weights );
								} );
								self::row( __( 'Space between lines', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::number( $s, 'line_gap', 0, 30 );
								} );
								self::row( __( 'Letter spacing', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::number( $s, 'letter_spacing', -2, 5, 'px', 0.1 );
								} );
								self::row( __( 'Capitals', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::select( $s, 'text_transform', array( 'none' => __( 'As typed', 'silverhawk-click-tracker' ), 'uppercase' => __( 'ALL CAPS', 'silverhawk-click-tracker' ) ) );
								} );
								?>
							</table>
						</div>

						<!-- Tracking -->
						<div class="shctr-panel" data-panel="tracking">
							<h3><?php esc_html_e( 'Count these automatically', 'silverhawk-click-tracker' ); ?></h3>
							<table class="form-table" role="presentation">
								<?php
								self::row( __( 'Phone links', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::checkbox( $s, 'track_tel', __( 'Every tel: link on the site (call buttons, header phone, etc.)', 'silverhawk-click-tracker' ) );
								} );
								self::row( __( 'Email links', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::checkbox( $s, 'track_mailto', __( 'Every mailto: link', 'silverhawk-click-tracker' ) );
								} );
								self::row( __( 'Text message links', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::checkbox( $s, 'track_sms', __( 'Every sms: link', 'silverhawk-click-tracker' ) );
								} );
								self::row( __( 'Links to other websites', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::checkbox( $s, 'track_outbound', __( 'Every link that leaves the site (Google reviews, Facebook, etc.)', 'silverhawk-click-tracker' ) );
								} );
								?>
							</table>

							<h3><?php esc_html_e( 'Track specific buttons and links', 'silverhawk-click-tracker' ); ?></h3>
							<div class="shctr-help">
								<p><strong><?php esc_html_e( 'Three ways to track any Elementor button, link or element:', 'silverhawk-click-tracker' ); ?></strong></p>
								<ol>
									<li><?php echo wp_kses_post( __( '<strong>Elementor switch (easiest):</strong> edit the page in Elementor, select the button, open <em>Advanced → SilverHawk Click Tracker</em>, turn on <em>Track clicks</em> and type a report label such as <code>Hero Call Button</code>.', 'silverhawk-click-tracker' ) ); ?></li>
									<li><?php echo wp_kses_post( __( '<strong>CSS class:</strong> in <em>Advanced → CSS Classes</em> add <code>silverhawk-track</code> (uses the button text as the label) or <code>silverhawk-track--hero-call</code> (shows as "Hero Call" in reports). Works in any theme or page builder.', 'silverhawk-click-tracker' ) ); ?></li>
									<li><?php echo wp_kses_post( __( '<strong>Rules below:</strong> give a label and a CSS selector, for example <code>.elementor-element-1a2b3c4 a</code>, <code>#hero-call</code> or <code>.site-header .phone a</code>. Handy for things you can\'t edit, like theme headers.', 'silverhawk-click-tracker' ) ); ?></li>
								</ol>
								<p class="description"><?php echo wp_kses_post( __( 'Tip: an Elementor widget\'s ID appears in the URL bar of the editor and in its <em>Advanced</em> tab. Its selector is <code>.elementor-element-ID</code>.', 'silverhawk-click-tracker' ) ); ?></p>
							</div>

							<table class="widefat shctr-rules" id="shctr-rules">
								<thead><tr><th><?php esc_html_e( 'Report label', 'silverhawk-click-tracker' ); ?></th><th><?php esc_html_e( 'CSS selector', 'silverhawk-click-tracker' ); ?></th><th class="shctr-col-del"></th></tr></thead>
								<tbody>
									<?php
									$rules = (array) $s['rules'];
									if ( empty( $rules ) ) {
										$rules = array( array( 'label' => '', 'selector' => '' ) );
									}
									foreach ( $rules as $i => $rule ) :
										?>
										<tr>
											<td><input type="text" class="widefat" name="<?php echo esc_attr( SHCTR_OPTION . '[rules][' . $i . '][label]' ); ?>" value="<?php echo esc_attr( $rule['label'] ); ?>" placeholder="<?php esc_attr_e( 'Hero Call Button', 'silverhawk-click-tracker' ); ?>"></td>
											<td><input type="text" class="widefat code" name="<?php echo esc_attr( SHCTR_OPTION . '[rules][' . $i . '][selector]' ); ?>" value="<?php echo esc_attr( $rule['selector'] ); ?>" placeholder=".site-header .phone a"></td>
											<td class="shctr-col-del"><button type="button" class="button-link shctr-del-rule" aria-label="<?php esc_attr_e( 'Remove rule', 'silverhawk-click-tracker' ); ?>">&times;</button></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							<p><button type="button" class="button" id="shctr-add-rule"><?php esc_html_e( '+ Add rule', 'silverhawk-click-tracker' ); ?></button></p>

							<h3><?php esc_html_e( 'Page views & options', 'silverhawk-click-tracker' ); ?></h3>
							<table class="form-table" role="presentation">
								<?php
								self::row( __( 'Count page views', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::checkbox( $s, 'track_pageviews', __( 'Also count page views (anonymous, no cookies)', 'silverhawk-click-tracker' ), __( 'Lets Reports show views and phone taps per 100 views for each page. Adds one small database row per page view.', 'silverhawk-click-tracker' ) );
								} );
								self::row( __( 'Ignore logged-in users', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::checkbox( $s, 'exclude_logged_in', __( 'Don\'t count clicks from people logged in to WordPress (you and your team)', 'silverhawk-click-tracker' ) );
								} );
								self::row( __( 'Visit source', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::checkbox( $s, 'remember_source', __( 'Remember where the visit started (Google, Facebook…) for later pages in the same tab', 'silverhawk-click-tracker' ), __( 'Uses sessionStorage, not cookies. It holds only where the visit came from, no ID, and is erased when the tab closes. Some privacy laws treat this like a cookie, so turn it off if yours does. Turn off to keep nothing at all in the browser; clicks on second and later pages will then show as "Internal".', 'silverhawk-click-tracker' ) );
								} );
								self::row( __( 'Connection method', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::select( $s, 'endpoint', array( 'rest' => __( 'REST API (default)', 'silverhawk-click-tracker' ), 'ajax' => __( 'admin-ajax (use if a security plugin blocks the REST API)', 'silverhawk-click-tracker' ) ) );
								} );
								?>
							</table>
						</div>

						<!-- Privacy -->
						<div class="shctr-panel" data-panel="privacy">
							<div class="shctr-help">
								<p><strong><?php esc_html_e( 'What is recorded for each click', 'silverhawk-click-tracker' ); ?></strong>: <?php esc_html_e( 'date and time, page, button label, link type and destination (for example the phone number dialed), device type (mobile, tablet or desktop), and visit source (for example Google, Facebook or Direct).', 'silverhawk-click-tracker' ); ?></p>
								<p><strong><?php esc_html_e( 'Never recorded', 'silverhawk-click-tracker' ); ?></strong>: <?php esc_html_e( 'cookies, IP addresses, browser details, names, or anything that identifies a person. Data stays in this site\'s database and is never sent anywhere else.', 'silverhawk-click-tracker' ); ?></p>
								<p><strong><?php esc_html_e( 'Protection from fake clicks', 'silverhawk-click-tracker' ); ?></strong>: <?php esc_html_e( 'To block fake clicks, each connection can only send a limited number of clicks per minute. This uses a scrambled, one-way code made from the IP address, which is only used for two minutes and is cleared automatically, usually within a day. The IP address itself is never stored, and the code is never saved with a click.', 'silverhawk-click-tracker' ); ?></p>
								<p><strong><?php esc_html_e( 'Suggested privacy policy sentence', 'silverhawk-click-tracker' ); ?></strong>:</p>
								<blockquote><?php esc_html_e( 'We count clicks on our phone links and selected buttons to improve this website. No cookies are used and no personal information is collected.', 'silverhawk-click-tracker' ); ?></blockquote>
								<p class="description"><?php esc_html_e( 'A longer version is also added to Settings → Privacy → Policy Guide.', 'silverhawk-click-tracker' ); ?></p>
							</div>
							<table class="form-table" role="presentation">
								<?php
								self::row( __( 'Keep data for', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::number( $s, 'retention_days', 0, 3650, __( 'days', 'silverhawk-click-tracker' ), 1, __( 'Older records are deleted automatically each day. 0 = keep forever.', 'silverhawk-click-tracker' ) );
								} );
								self::row( __( 'When the plugin is deleted', 'silverhawk-click-tracker' ), function () use ( $s ) {
									self::checkbox( $s, 'delete_on_uninstall', __( 'Remove all click data and settings', 'silverhawk-click-tracker' ) );
								} );
								?>
							</table>
						</div>

						<?php submit_button(); ?>
					</div>

					<div class="shctr-side">
						<div class="shctr-preview-box">
							<p class="shctr-preview-title"><?php esc_html_e( 'Live preview (phone)', 'silverhawk-click-tracker' ); ?></p>
							<div class="shctr-phone">
								<div class="shctr-phone-screen">
									<div class="shctr-phone-header"></div>
									<div class="shctr-phone-line w80"></div>
									<div class="shctr-phone-line w60"></div>
									<div class="shctr-phone-line w70"></div>
									<?php
									$preview_settings          = $s;
									$preview_settings['line2'] = '' !== $s['line2'] ? $s['line2'] : '';
									echo SHCTR_Callbar::markup( $preview_settings, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in markup().
									?>
								</div>
							</div>
							<p class="description"><?php esc_html_e( 'Preview updates as you type. Save to publish.', 'silverhawk-click-tracker' ); ?></p>
						</div>
						<p class="shctr-support"><strong><?php esc_html_e( 'Need help?', 'silverhawk-click-tracker' ); ?></strong> <a href="https://silverhawkdigital.com/plugins/click-tracker/#support" target="_blank" rel="noopener"><?php esc_html_e( 'Get support', 'silverhawk-click-tracker' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'silverhawk-click-tracker' ); ?></span></a></p>
						<p class="description shctr-by"><?php esc_html_e( 'Made by', 'silverhawk-click-tracker' ); ?> <a href="https://silverhawkdigital.com/" target="_blank" rel="noopener">SilverHawk Digital</a></p>
					</div>
				</div>
			</form>
		</div>
		<?php
	}
}
