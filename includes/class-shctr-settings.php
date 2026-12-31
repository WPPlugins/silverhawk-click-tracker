<?php
/**
 * Settings storage, defaults and sanitizing.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHCTR_Settings {

	/**
	 * Default settings. The call bar is off until a phone number is added.
	 */
	public static function defaults() {
		return array(
			// Call bar content.
			'callbar_enabled'     => 0,
			'line1'               => 'Tap to call',
			'line2'               => '',
			'dial_number'         => '',
			'aria_label'          => '',
			'bar_label'           => 'Call Bar',

			// Where it shows.
			'show_on'             => 'mobile', // mobile | all.
			'breakpoint'          => 767,
			'exclude_pages'       => '',
			'z_index'             => 9999,

			// Strip (background behind the button).
			'strip_bg'            => '#111827',
			'strip_transparent'   => 0,
			'strip_pad_top'       => 8,
			'strip_pad_bottom'    => 8,
			'strip_pad_side'      => 12,

			// Button.
			'btn_bg'              => '#1D4ED8',
			'btn_text'            => '#FFFFFF',
			'btn_radius'          => 10,
			'btn_pad_v'           => 13,
			'btn_pad_h'           => 16,
			'btn_border_width'    => 0,
			'btn_border_color'    => '#FFFFFF',
			'btn_shadow'          => 0,
			'tap_effect'          => 'fade', // fade | none.

			// Text.
			'font_family'         => 'inherit',
			'line1_size'          => 20,
			'line1_weight'        => 800,
			'line2_size'          => 15,
			'line2_weight'        => 600,
			'letter_spacing'      => 0.3,
			'line_gap'            => 3,
			'text_transform'      => 'none', // none | uppercase.

			// Tracking.
			'track_tel'           => 1,
			'track_mailto'        => 1,
			'track_sms'           => 1,
			'track_outbound'      => 0,
			'rules'               => array(),
			'track_pageviews'     => 0,
			'exclude_logged_in'   => 1,
			'remember_source'     => 1,
			'endpoint'            => 'rest', // rest | ajax.
			'retention_days'      => 365,
			'delete_on_uninstall' => 1,
		);
	}

	public static function get( $key = null ) {
		$saved    = get_option( SHCTR_OPTION, array() );
		$settings = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		if ( null === $key ) {
			return $settings;
		}
		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * The number the bar dials. Uses the "dial number" field, or falls back to
	 * the digits in line 2. Dialed as typed, so it works in any country.
	 */
	public static function dial_number( $settings = null ) {
		$s   = $settings ? $settings : self::get();
		$raw = trim( (string) $s['dial_number'] );
		if ( '' === $raw ) {
			$raw = (string) $s['line2'];
		}
		$plus   = ( 0 === strpos( ltrim( $raw ), '+' ) );
		$digits = preg_replace( '/\D+/', '', $raw );
		if ( '' === $digits ) {
			return '';
		}
		return ( $plus ? '+' : '' ) . $digits;
	}

	private static function color( $value, $fallback ) {
		$value = trim( (string) $value );
		$hex   = sanitize_hex_color( $value );
		return $hex ? $hex : $fallback;
	}

	private static function num( $value, $min, $max, $fallback, $float = false ) {
		if ( ! is_numeric( $value ) ) {
			return $fallback;
		}
		$n = $float ? (float) $value : (int) $value;
		return max( $min, min( $max, $n ) );
	}

	public static function sanitize( $input ) {
		$d   = self::defaults();
		$old = self::get();
		$in  = is_array( $input ) ? $input : array();
		$out = array();

		$checkboxes = array( 'callbar_enabled', 'strip_transparent', 'btn_shadow', 'track_tel', 'track_mailto', 'track_sms', 'track_outbound', 'track_pageviews', 'exclude_logged_in', 'remember_source', 'delete_on_uninstall' );
		foreach ( $checkboxes as $key ) {
			$out[ $key ] = empty( $in[ $key ] ) ? 0 : 1;
		}

		$out['line1']       = isset( $in['line1'] ) ? sanitize_text_field( $in['line1'] ) : $old['line1'];
		$out['line2']       = isset( $in['line2'] ) ? sanitize_text_field( $in['line2'] ) : $old['line2'];
		$out['dial_number'] = isset( $in['dial_number'] ) ? preg_replace( '/[^0-9+\-\s().]/', '', sanitize_text_field( $in['dial_number'] ) ) : $old['dial_number'];
		$out['aria_label']  = isset( $in['aria_label'] ) ? sanitize_text_field( $in['aria_label'] ) : $old['aria_label'];
		$out['bar_label']   = isset( $in['bar_label'] ) && '' !== trim( $in['bar_label'] ) ? sanitize_text_field( $in['bar_label'] ) : $d['bar_label'];

		$out['show_on']       = ( isset( $in['show_on'] ) && 'all' === $in['show_on'] ) ? 'all' : 'mobile';
		$out['breakpoint']    = self::num( isset( $in['breakpoint'] ) ? $in['breakpoint'] : '', 320, 2000, $d['breakpoint'] );
		$out['exclude_pages'] = isset( $in['exclude_pages'] ) ? implode( ',', array_filter( array_map( 'absint', explode( ',', (string) $in['exclude_pages'] ) ) ) ) : '';
		$out['z_index']       = self::num( isset( $in['z_index'] ) ? $in['z_index'] : '', 1, 2147483647, $d['z_index'] );

		$out['strip_bg']         = self::color( isset( $in['strip_bg'] ) ? $in['strip_bg'] : '', $d['strip_bg'] );
		$out['strip_pad_top']    = self::num( isset( $in['strip_pad_top'] ) ? $in['strip_pad_top'] : '', 0, 60, $d['strip_pad_top'] );
		$out['strip_pad_bottom'] = self::num( isset( $in['strip_pad_bottom'] ) ? $in['strip_pad_bottom'] : '', 0, 60, $d['strip_pad_bottom'] );
		$out['strip_pad_side']   = self::num( isset( $in['strip_pad_side'] ) ? $in['strip_pad_side'] : '', 0, 60, $d['strip_pad_side'] );

		$out['btn_bg']           = self::color( isset( $in['btn_bg'] ) ? $in['btn_bg'] : '', $d['btn_bg'] );
		$out['btn_text']         = self::color( isset( $in['btn_text'] ) ? $in['btn_text'] : '', $d['btn_text'] );
		$out['btn_radius']       = self::num( isset( $in['btn_radius'] ) ? $in['btn_radius'] : '', 0, 60, $d['btn_radius'] );
		$out['btn_pad_v']        = self::num( isset( $in['btn_pad_v'] ) ? $in['btn_pad_v'] : '', 0, 60, $d['btn_pad_v'] );
		$out['btn_pad_h']        = self::num( isset( $in['btn_pad_h'] ) ? $in['btn_pad_h'] : '', 0, 60, $d['btn_pad_h'] );
		$out['btn_border_width'] = self::num( isset( $in['btn_border_width'] ) ? $in['btn_border_width'] : '', 0, 10, $d['btn_border_width'] );
		$out['btn_border_color'] = self::color( isset( $in['btn_border_color'] ) ? $in['btn_border_color'] : '', $d['btn_border_color'] );
		$out['tap_effect']       = ( isset( $in['tap_effect'] ) && 'none' === $in['tap_effect'] ) ? 'none' : 'fade';

		$font = isset( $in['font_family'] ) ? trim( wp_strip_all_tags( $in['font_family'] ) ) : $d['font_family'];
		$font = preg_replace( '/[^a-zA-Z0-9 ,\'"\-]/', '', $font );
		$out['font_family'] = '' === $font ? 'inherit' : $font;

		$weights              = array( 400, 500, 600, 700, 800, 900 );
		$out['line1_size']    = self::num( isset( $in['line1_size'] ) ? $in['line1_size'] : '', 10, 40, $d['line1_size'] );
		$out['line1_weight']  = in_array( (int) ( isset( $in['line1_weight'] ) ? $in['line1_weight'] : 0 ), $weights, true ) ? (int) $in['line1_weight'] : $d['line1_weight'];
		$out['line2_size']    = self::num( isset( $in['line2_size'] ) ? $in['line2_size'] : '', 10, 40, $d['line2_size'] );
		$out['line2_weight']  = in_array( (int) ( isset( $in['line2_weight'] ) ? $in['line2_weight'] : 0 ), $weights, true ) ? (int) $in['line2_weight'] : $d['line2_weight'];
		$out['letter_spacing'] = self::num( isset( $in['letter_spacing'] ) ? $in['letter_spacing'] : '', -2, 5, $d['letter_spacing'], true );
		$out['line_gap']      = self::num( isset( $in['line_gap'] ) ? $in['line_gap'] : '', 0, 30, $d['line_gap'] );
		$out['text_transform'] = ( isset( $in['text_transform'] ) && 'uppercase' === $in['text_transform'] ) ? 'uppercase' : 'none';

		// Custom tracking rules: label + CSS selector.
		$rules = array();
		if ( ! empty( $in['rules'] ) && is_array( $in['rules'] ) ) {
			foreach ( $in['rules'] as $rule ) {
				$selector = isset( $rule['selector'] ) ? trim( wp_strip_all_tags( $rule['selector'] ) ) : '';
				$label    = isset( $rule['label'] ) ? sanitize_text_field( $rule['label'] ) : '';
				if ( '' === $selector ) {
					continue;
				}
				// Only characters valid in CSS selectors; no braces or angle brackets.
				$selector = preg_replace( '/[{}<>;]/', '', $selector );
				$rules[]  = array(
					'label'    => '' === $label ? $selector : $label,
					'selector' => substr( $selector, 0, 300 ),
				);
				if ( count( $rules ) >= 50 ) {
					break;
				}
			}
		}
		$out['rules'] = $rules;

		$out['endpoint'] = ( isset( $in['endpoint'] ) && 'ajax' === $in['endpoint'] ) ? 'ajax' : 'rest';

		$out['retention_days'] = self::num( isset( $in['retention_days'] ) ? $in['retention_days'] : '', 0, 3650, $d['retention_days'] );

		return $out;
	}
}
