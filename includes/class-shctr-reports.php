<?php
/**
 * Reports screen, CSV export and "clear data".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHCTR_Reports {

	public static function init() {
		add_action( 'admin_post_shctr_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_shctr_clear', array( __CLASS__, 'clear' ) );
	}

	/**
	 * Selected date range as [from, to] in Y-m-d (site time).
	 */
	private static function range() {
		$today = current_time( 'Y-m-d' );
		$range = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '30'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'custom' === $range ) {
			$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$ok   = '/^\d{4}-\d{2}-\d{2}$/';
			if ( preg_match( $ok, $from ) && preg_match( $ok, $to ) ) {
				if ( $from > $to ) {
					list( $from, $to ) = array( $to, $from );
				}
				return array( $from, $to, 'custom' );
			}
			$range = '30';
		}
		if ( 'today' === $range ) {
			return array( $today, $today, 'today' );
		}
		$days = in_array( $range, array( '7', '30', '90', '365' ), true ) ? (int) $range : 30;
		$from = gmdate( 'Y-m-d', strtotime( $today . ' -' . ( $days - 1 ) . ' days' ) );
		return array( $from, $today, (string) $days );
	}

	private static function pct( $part, $whole ) {
		return $whole > 0 ? number_format_i18n( 100 * $part / $whole, 1 ) : '—';
	}

	private static function link_type_name( $t ) {
		$names = array(
			'tel'      => __( 'Phone', 'silverhawk-click-tracker' ),
			'mailto'   => __( 'Email', 'silverhawk-click-tracker' ),
			'sms'      => __( 'Text', 'silverhawk-click-tracker' ),
			'external' => __( 'Other site', 'silverhawk-click-tracker' ),
			'internal' => __( 'Page link', 'silverhawk-click-tracker' ),
			'button'   => __( 'Button', 'silverhawk-click-tracker' ),
			'other'    => __( 'Other', 'silverhawk-click-tracker' ),
		);
		return isset( $names[ $t ] ) ? $names[ $t ] : $t;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		$table = SHCTR_DB::table();
		list( $from, $to, $range ) = self::range();
		$start = $from . ' 00:00:00';
		$end   = $to . ' 23:59:59';
		$s     = SHCTR_Settings::get();

		// Reads this plugin's own table. Not cached, so reports are always up to date.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$totals = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(event_type = 'click') clicks, SUM(event_type = 'click' AND link_type = 'tel') phone, SUM(event_type = 'click' AND link_type IN ('mailto','sms')) msg, SUM(event_type = 'pageview') views FROM %i WHERE created_at BETWEEN %s AND %s", $table, $start, $end ) );

		$total_clicks = $totals ? (int) $totals->clicks : 0;
		$phone_taps   = $totals ? (int) $totals->phone : 0;
		$msg_taps     = $totals ? (int) $totals->msg : 0;
		$views        = $totals ? (int) $totals->views : 0;

		$daily_rows = $wpdb->get_results( $wpdb->prepare( "SELECT DATE(created_at) d, COUNT(*) c, SUM(link_type = 'tel') t FROM %i WHERE event_type = 'click' AND created_at BETWEEN %s AND %s GROUP BY DATE(created_at)", $table, $start, $end ), OBJECT_K );
		$by_label   = $wpdb->get_results( $wpdb->prepare( "SELECT label, link_type, COUNT(*) c FROM %i WHERE event_type = 'click' AND created_at BETWEEN %s AND %s GROUP BY label, link_type ORDER BY c DESC LIMIT 50", $table, $start, $end ) );
		$by_page    = $wpdb->get_results( $wpdb->prepare( "SELECT page_path, SUM(event_type = 'click') c, SUM(event_type = 'click' AND link_type = 'tel') t, SUM(event_type = 'pageview') v FROM %i WHERE created_at BETWEEN %s AND %s GROUP BY page_path ORDER BY c DESC, v DESC LIMIT 50", $table, $start, $end ) );
		$by_source  = $wpdb->get_results( $wpdb->prepare( "SELECT source, COUNT(*) c, SUM(link_type = 'tel') t FROM %i WHERE event_type = 'click' AND created_at BETWEEN %s AND %s GROUP BY source ORDER BY c DESC LIMIT 25", $table, $start, $end ) );
		$by_device  = $wpdb->get_results( $wpdb->prepare( "SELECT device, COUNT(*) c, SUM(link_type = 'tel') t FROM %i WHERE event_type = 'click' AND created_at BETWEEN %s AND %s GROUP BY device ORDER BY c DESC", $table, $start, $end ) );
		$recent     = $wpdb->get_results( $wpdb->prepare( "SELECT created_at, label, link_type, target, page_path, device, source FROM %i WHERE event_type = 'click' AND created_at BETWEEN %s AND %s ORDER BY id DESC LIMIT 50", $table, $start, $end ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		$base = admin_url( 'admin.php?page=shctr-reports' );
		?>
		<div class="wrap shctr-wrap">
			<h1><?php esc_html_e( 'Click Reports', 'silverhawk-click-tracker' ); ?></h1>

			<?php if ( isset( $_GET['cleared'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'All click data was deleted.', 'silverhawk-click-tracker' ); ?></p></div>
			<?php endif; ?>
			<?php if ( empty( $s['callbar_enabled'] ) ) : ?>
				<div class="notice notice-info"><p><?php 
				/* translators: %s: settings page URL */
				echo wp_kses_post( sprintf( __( 'The call bar is off. Turn it on in <a href="%s">Settings</a>. Click tracking works either way.', 'silverhawk-click-tracker' ), esc_url( admin_url( 'admin.php?page=shctr-settings' ) ) ) ); ?></p></div>
			<?php endif; ?>

			<form method="get" class="shctr-filters">
				<input type="hidden" name="page" value="shctr-reports">
				<span class="shctr-range">
					<?php
					$ranges = array(
						'today' => __( 'Today', 'silverhawk-click-tracker' ),
						'7'     => __( '7 days', 'silverhawk-click-tracker' ),
						'30'    => __( '30 days', 'silverhawk-click-tracker' ),
						'90'    => __( '90 days', 'silverhawk-click-tracker' ),
						'365'   => __( '12 months', 'silverhawk-click-tracker' ),
					);
					foreach ( $ranges as $key => $label ) {
						printf( '<a class="button %s" href="%s">%s</a>', $range === (string) $key ? 'button-primary' : '', esc_url( add_query_arg( 'range', $key, $base ) ), esc_html( $label ) );
					}
					?>
				</span>
				<input type="hidden" name="range" value="custom">
				<input type="date" name="from" value="<?php echo esc_attr( $from ); ?>">
				<span>–</span>
				<input type="date" name="to" value="<?php echo esc_attr( $to ); ?>">
				<button class="button"><?php esc_html_e( 'Apply', 'silverhawk-click-tracker' ); ?></button>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'shctr_export', 'from' => $from, 'to' => $to ), admin_url( 'admin-post.php' ) ), 'shctr_export' ) ); ?>"><?php esc_html_e( 'Download CSV', 'silverhawk-click-tracker' ); ?></a>
			</form>

			<p class="description">
				<?php
				/* translators: 1: start date, 2: end date */
				printf( esc_html__( 'Showing %1$s to %2$s.', 'silverhawk-click-tracker' ), esc_html( date_i18n( get_option( 'date_format' ), strtotime( $from ) ) ), esc_html( date_i18n( get_option( 'date_format' ), strtotime( $to ) ) ) );
				?>
			</p>

			<div class="shctr-cards">
				<div class="shctr-card"><div class="num"><?php echo esc_html( number_format_i18n( $phone_taps ) ); ?></div><div class="lbl"><?php esc_html_e( 'Phone taps', 'silverhawk-click-tracker' ); ?></div></div>
				<div class="shctr-card"><div class="num"><?php echo esc_html( number_format_i18n( $total_clicks ) ); ?></div><div class="lbl"><?php esc_html_e( 'All tracked clicks', 'silverhawk-click-tracker' ); ?></div></div>
				<div class="shctr-card"><div class="num"><?php echo esc_html( number_format_i18n( $msg_taps ) ); ?></div><div class="lbl"><?php esc_html_e( 'Email & text taps', 'silverhawk-click-tracker' ); ?></div></div>
				<?php if ( $views || ! empty( $s['track_pageviews'] ) ) : ?>
					<div class="shctr-card"><div class="num"><?php echo esc_html( number_format_i18n( $views ) ); ?></div><div class="lbl"><?php esc_html_e( 'Page views', 'silverhawk-click-tracker' ); ?></div></div>
					<div class="shctr-card"><div class="num"><?php echo esc_html( self::pct( $phone_taps, $views ) ); ?></div><div class="lbl"><?php esc_html_e( 'Phone taps per 100 page views', 'silverhawk-click-tracker' ); ?></div></div>
				<?php endif; ?>
			</div>

			<div class="shctr-box">
				<h2><?php esc_html_e( 'Clicks per day', 'silverhawk-click-tracker' ); ?></h2>
				<?php
				$days  = array();
				$max   = 0;
				$first = max( strtotime( $from ), strtotime( $to ) - 730 * DAY_IN_SECONDS ); // The chart shows two years at most.
				for ( $t = $first; $t <= strtotime( $to ); $t += DAY_IN_SECONDS ) {
					$d      = gmdate( 'Y-m-d', $t );
					$c      = isset( $daily_rows[ $d ] ) ? (int) $daily_rows[ $d ]->c : 0;
					$tel    = isset( $daily_rows[ $d ] ) ? (int) $daily_rows[ $d ]->t : 0;
					$days[] = array( $d, $c, $tel );
					$max    = max( $max, $c );
				}
				if ( 0 === $total_clicks ) {
					echo '<p class="shctr-empty">' . esc_html__( 'No clicks recorded in this period yet.', 'silverhawk-click-tracker' ) . '</p>';
				} else {
					echo '<div class="shctr-chart">';
					foreach ( $days as $day ) {
						$h = $max ? max( 1, round( 100 * $day[1] / $max ) ) : 0;
						/* translators: 1: date, 2: clicks, 3: phone taps */
						$tip = sprintf( __( '%1$s: %2$d clicks (%3$d phone)', 'silverhawk-click-tracker' ), date_i18n( 'M j', strtotime( $day[0] ) ), $day[1], $day[2] );
						printf( '<div class="bar%s" style="height:%s%%" title="%s"></div>', esc_attr( $day[1] ? '' : ' is-zero' ), esc_attr( $day[1] ? $h : 1 ), esc_attr( $tip ) );
					}
					echo '</div><div class="shctr-chart-axis"><span>' . esc_html( date_i18n( 'M j', $first ) ) . '</span><span>' . esc_html( date_i18n( 'M j', strtotime( $to ) ) ) . '</span></div>';
				}
				?>
			</div>

			<div class="shctr-grid2">
				<div class="shctr-box">
					<h2><?php esc_html_e( 'By button / link', 'silverhawk-click-tracker' ); ?></h2>
					<?php self::table_by_label( $by_label, $total_clicks ); ?>
				</div>
				<div class="shctr-box">
					<h2><?php esc_html_e( 'By page', 'silverhawk-click-tracker' ); ?></h2>
					<?php self::table_by_page( $by_page, $views > 0 ); ?>
				</div>
				<div class="shctr-box">
					<h2><?php esc_html_e( 'By visit source', 'silverhawk-click-tracker' ); ?></h2>
					<?php self::table_simple( $by_source, 'source', __( 'Source', 'silverhawk-click-tracker' ), $total_clicks ); ?>
				</div>
				<div class="shctr-box">
					<h2><?php esc_html_e( 'By device', 'silverhawk-click-tracker' ); ?></h2>
					<?php self::table_simple( $by_device, 'device', __( 'Device', 'silverhawk-click-tracker' ), $total_clicks ); ?>
				</div>
			</div>

			<div class="shctr-box" style="margin-top:20px">
				<h2><?php esc_html_e( 'Latest 50 clicks', 'silverhawk-click-tracker' ); ?></h2>
				<?php if ( empty( $recent ) ) : ?>
					<p class="shctr-empty"><?php esc_html_e( 'Nothing yet.', 'silverhawk-click-tracker' ); ?></p>
				<?php else : ?>
					<table class="widefat striped shctr-table">
						<thead><tr><th><?php esc_html_e( 'When', 'silverhawk-click-tracker' ); ?></th><th><?php esc_html_e( 'Button / link', 'silverhawk-click-tracker' ); ?></th><th><?php esc_html_e( 'Type', 'silverhawk-click-tracker' ); ?></th><th><?php esc_html_e( 'Page', 'silverhawk-click-tracker' ); ?></th><th><?php esc_html_e( 'Device', 'silverhawk-click-tracker' ); ?></th><th><?php esc_html_e( 'Source', 'silverhawk-click-tracker' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $recent as $r ) : ?>
							<tr>
								<td><?php echo esc_html( date_i18n( 'M j, g:i a', strtotime( $r->created_at ) ) ); ?></td>
								<td><?php echo esc_html( $r->label ); ?></td>
								<td><?php echo esc_html( self::link_type_name( $r->link_type ) ); ?></td>
								<td><code><?php echo esc_html( $r->page_path ); ?></code></td>
								<td><?php echo esc_html( ucfirst( $r->device ) ); ?></td>
								<td><?php echo esc_html( $r->source ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<div class="shctr-danger">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="shctr-clear-form" data-confirm="<?php esc_attr_e( 'Delete ALL click data? This cannot be undone.', 'silverhawk-click-tracker' ); ?>">
					<input type="hidden" name="action" value="shctr_clear">
					<?php wp_nonce_field( 'shctr_clear' ); ?>
					<button class="button button-link-delete"><?php esc_html_e( 'Delete all click data', 'silverhawk-click-tracker' ); ?></button>
					<span class="description"><?php esc_html_e( 'Settings are kept.', 'silverhawk-click-tracker' ); ?></span>
				</form>
			</div>
		</div>
		<?php
	}

	private static function meter( $c, $total ) {
		$w = $total > 0 ? max( 2, round( 80 * $c / $total ) ) : 0;
		return '<span class="shctr-meter" style="width:' . (int) $w . 'px"></span>';
	}

	private static function table_by_label( $rows, $total ) {
		if ( empty( $rows ) ) {
			echo '<p class="shctr-empty">' . esc_html__( 'Nothing yet.', 'silverhawk-click-tracker' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped shctr-table"><thead><tr><th>' . esc_html__( 'Button / link', 'silverhawk-click-tracker' ) . '</th><th>' . esc_html__( 'Type', 'silverhawk-click-tracker' ) . '</th><th class="n">' . esc_html__( 'Clicks', 'silverhawk-click-tracker' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( $r->label ) . '</td><td>' . esc_html( self::link_type_name( $r->link_type ) ) . '</td><td class="n">' . self::meter( (int) $r->c, $total ) . esc_html( number_format_i18n( (int) $r->c ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- meter() is safe markup.
		}
		echo '</tbody></table>';
	}

	private static function table_by_page( $rows, $has_views ) {
		if ( empty( $rows ) ) {
			echo '<p class="shctr-empty">' . esc_html__( 'Nothing yet.', 'silverhawk-click-tracker' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped shctr-table"><thead><tr><th>' . esc_html__( 'Page', 'silverhawk-click-tracker' ) . '</th><th class="n">' . esc_html__( 'Clicks', 'silverhawk-click-tracker' ) . '</th><th class="n">' . esc_html__( 'Phone', 'silverhawk-click-tracker' ) . '</th>';
		if ( $has_views ) {
			echo '<th class="n">' . esc_html__( 'Views', 'silverhawk-click-tracker' ) . '</th><th class="n">' . esc_html__( 'Taps / 100 views', 'silverhawk-click-tracker' ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td><code>' . esc_html( $r->page_path ) . '</code></td><td class="n">' . esc_html( number_format_i18n( (int) $r->c ) ) . '</td><td class="n">' . esc_html( number_format_i18n( (int) $r->t ) ) . '</td>';
			if ( $has_views ) {
				echo '<td class="n">' . esc_html( number_format_i18n( (int) $r->v ) ) . '</td><td class="n">' . esc_html( self::pct( (int) $r->t, (int) $r->v ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	private static function table_simple( $rows, $field, $heading, $total ) {
		if ( empty( $rows ) ) {
			echo '<p class="shctr-empty">' . esc_html__( 'Nothing yet.', 'silverhawk-click-tracker' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped shctr-table"><thead><tr><th>' . esc_html( $heading ) . '</th><th class="n">' . esc_html__( 'Clicks', 'silverhawk-click-tracker' ) . '</th><th class="n">' . esc_html__( 'Phone', 'silverhawk-click-tracker' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$name = '' !== (string) $r->$field ? ucfirst( $r->$field ) : __( '(unknown)', 'silverhawk-click-tracker' );
			echo '<tr><td>' . esc_html( $name ) . '</td><td class="n">' . self::meter( (int) $r->c, $total ) . esc_html( number_format_i18n( (int) $r->c ) ) . '</td><td class="n">' . esc_html( number_format_i18n( (int) $r->t ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- meter() is safe markup.
		}
		echo '</tbody></table>';
	}

	public static function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'silverhawk-click-tracker' ) );
		}
		check_admin_referer( 'shctr_export' );
		global $wpdb;
		$ok   = '/^\d{4}-\d{2}-\d{2}$/';
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		if ( ! preg_match( $ok, $from ) || ! preg_match( $ok, $to ) ) {
			$to   = current_time( 'Y-m-d' );
			$from = gmdate( 'Y-m-d', strtotime( $to . ' -29 days' ) );
		}
		$table = SHCTR_DB::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT created_at, event_type, label, link_type, target, page_path, device, source, ref_domain FROM %i WHERE created_at BETWEEN %s AND %s ORDER BY id ASC', $table, $from . ' 00:00:00', $to . ' 23:59:59' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$host  = preg_replace( '/[^a-z0-9.\-]/i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="clicks-' . $host . '-' . $from . '-to-' . $to . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streams the download.
		fputcsv( $out, array( 'date_time', 'event', 'label', 'link_type', 'target', 'page', 'device', 'source', 'referring_site' ), ',', '"', '\\' );
		foreach ( $rows as $r ) {
			// Guard against spreadsheet formula injection.
			foreach ( $r as $k => $v ) {
				if ( is_string( $v ) && preg_match( '/^(?:[=@\t\r]|[+\-](?!\d))/', $v ) ) {
					$r[ $k ] = "'" . $v;
				}
			}
			fputcsv( $out, $r, ',', '"', '\\' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	public static function clear() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'silverhawk-click-tracker' ) );
		}
		check_admin_referer( 'shctr_clear' );
		SHCTR_DB::truncate();
		wp_safe_redirect( admin_url( 'admin.php?page=shctr-reports&cleared=1' ) );
		exit;
	}
}
