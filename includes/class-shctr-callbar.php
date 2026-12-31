<?php
/**
 * Front-end sticky call bar.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHCTR_Callbar {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 20 );
	}

	/**
	 * Shared base CSS. Values come from CSS variables so the admin preview can
	 * reuse it and update live.
	 */
	public static function base_css() {
		return '#shctr-bar{display:none;position:fixed;left:0;right:0;bottom:0;z-index:var(--shctr-z);background:var(--shctr-strip);padding:var(--shctr-sp-t) var(--shctr-sp-s) calc(var(--shctr-sp-b) + env(safe-area-inset-bottom));box-sizing:border-box;margin:0}'
			. '#shctr-bar a.shctr-bar__btn,#shctr-bar a.shctr-bar__btn:hover,#shctr-bar a.shctr-bar__btn:focus,#shctr-bar a.shctr-bar__btn:visited{display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;box-sizing:border-box;width:100%;background:var(--shctr-btn);color:var(--shctr-txt);text-decoration:none;border-radius:var(--shctr-r);padding:var(--shctr-pv) var(--shctr-ph);font-family:var(--shctr-font);line-height:1.15;border:var(--shctr-bw) solid var(--shctr-bc);letter-spacing:var(--shctr-ls);text-transform:var(--shctr-tt);box-shadow:var(--shctr-shadow);margin:0}'
			. '#shctr-bar .shctr-bar__l1{display:block;font-size:var(--shctr-s1);font-weight:var(--shctr-w1);color:inherit;line-height:1.15}'
			. '#shctr-bar .shctr-bar__l2{display:block;font-size:var(--shctr-s2);font-weight:var(--shctr-w2);color:inherit;line-height:1.15;margin-top:var(--shctr-gap)}'
			. '#shctr-bar.shctr-bar--fade a.shctr-bar__btn:active{opacity:.85}';
	}

	/**
	 * CSS variable values for a settings array.
	 */
	public static function vars( $s ) {
		$strip = ! empty( $s['strip_transparent'] ) ? 'transparent' : $s['strip_bg'];
		$font  = ( 'inherit' === $s['font_family'] || '' === $s['font_family'] ) ? 'inherit' : $s['font_family'];
		return array(
			'--shctr-z'      => (int) $s['z_index'],
			'--shctr-strip'  => $strip,
			'--shctr-sp-t'   => (int) $s['strip_pad_top'] . 'px',
			'--shctr-sp-b'   => (int) $s['strip_pad_bottom'] . 'px',
			'--shctr-sp-s'   => (int) $s['strip_pad_side'] . 'px',
			'--shctr-btn'    => $s['btn_bg'],
			'--shctr-txt'    => $s['btn_text'],
			'--shctr-r'      => (int) $s['btn_radius'] . 'px',
			'--shctr-pv'     => (int) $s['btn_pad_v'] . 'px',
			'--shctr-ph'     => (int) $s['btn_pad_h'] . 'px',
			'--shctr-bw'     => (int) $s['btn_border_width'] . 'px',
			'--shctr-bc'     => $s['btn_border_color'],
			'--shctr-shadow' => ! empty( $s['btn_shadow'] ) ? '0 2px 8px rgba(0,0,0,.25)' : 'none',
			'--shctr-font'   => $font,
			'--shctr-s1'     => (int) $s['line1_size'] . 'px',
			'--shctr-w1'     => (int) $s['line1_weight'],
			'--shctr-s2'     => (int) $s['line2_size'] . 'px',
			'--shctr-w2'     => (int) $s['line2_weight'],
			'--shctr-ls'     => (float) $s['letter_spacing'] . 'px',
			'--shctr-gap'    => (int) $s['line_gap'] . 'px',
			'--shctr-tt'     => 'uppercase' === $s['text_transform'] ? 'uppercase' : 'none',
		);
	}

	public static function vars_style( $s ) {
		$parts = array();
		foreach ( self::vars( $s ) as $k => $v ) {
			$parts[] = $k . ':' . $v;
		}
		return implode( ';', $parts );
	}

	/**
	 * Estimated bar height, used to pad the bottom of the page so the footer
	 * is never hidden behind the bar.
	 */
	public static function estimated_height( $s ) {
		$h  = (int) $s['strip_pad_top'] + (int) $s['strip_pad_bottom'];
		$h += 2 * (int) $s['btn_pad_v'] + 2 * (int) $s['btn_border_width'];
		$h += ceil( 1.15 * (int) $s['line1_size'] );
		if ( '' !== trim( (string) $s['line2'] ) ) {
			$h += ceil( 1.15 * (int) $s['line2_size'] ) + (int) $s['line_gap'];
		}
		return (int) $h + 6;
	}

	public static function should_render( $s ) {
		if ( empty( $s['callbar_enabled'] ) || '' === SHCTR_Settings::dial_number( $s ) ) {
			return false;
		}
		if ( is_admin() || wp_doing_ajax() ) {
			return false;
		}
		if ( ! empty( $s['exclude_pages'] ) && is_singular() ) {
			$ids = array_map( 'intval', explode( ',', $s['exclude_pages'] ) );
			if ( in_array( (int) get_queried_object_id(), $ids, true ) ) {
				return false;
			}
		}
		return (bool) apply_filters( 'shctr_show_callbar', true, $s );
	}

	public static function markup( $s, $preview = false ) {
		$dial  = SHCTR_Settings::dial_number( $s );
		$aria  = '' !== trim( (string) $s['aria_label'] ) ? $s['aria_label'] : sprintf( /* translators: %s: phone number */ __( 'Call %s', 'silverhawk-click-tracker' ), '' !== $s['line2'] ? $s['line2'] : $dial );
		$class = 'shctr-bar' . ( 'fade' === $s['tap_effect'] ? ' shctr-bar--fade' : '' );
		$html  = '<div id="' . ( $preview ? 'shctr-bar-preview' : 'shctr-bar' ) . '" class="' . esc_attr( $class ) . '" style="' . esc_attr( self::vars_style( $s ) ) . '">';
		$html .= '<a class="shctr-bar__btn" href="tel:' . esc_attr( $dial ) . '" aria-label="' . esc_attr( $aria ) . '" data-silverhawk-track="1" data-silverhawk-label="' . esc_attr( $s['bar_label'] ) . '">';
		$html .= '<span class="shctr-bar__l1">' . esc_html( $s['line1'] ) . '</span>';
		$has_l2 = '' !== trim( (string) $s['line2'] );
		if ( $has_l2 || $preview ) {
			$html .= '<span class="shctr-bar__l2"' . ( $has_l2 ? '' : ' style="display:none"' ) . '>' . esc_html( $s['line2'] ) . '</span>';
		}
		$html .= '</a></div>';
		return $html;
	}

	/**
	 * Add the bar's CSS to the page head.
	 */
	public static function styles() {
		$s = SHCTR_Settings::get();
		if ( ! self::should_render( $s ) ) {
			return;
		}
		$h   = self::estimated_height( $s );
		$css  = self::base_css();
		$show = '#shctr-bar{display:block}body{padding-bottom:calc(' . $h . 'px + env(safe-area-inset-bottom)) !important}';
		if ( 'mobile' === $s['show_on'] ) {
			$css .= '@media (max-width:' . (int) $s['breakpoint'] . 'px){' . $show . '}';
		} else {
			$css .= $show;
		}
		wp_register_style( 'shctr-bar', false, array(), SHCTR_VERSION );
		wp_enqueue_style( 'shctr-bar' );
		wp_add_inline_style( 'shctr-bar', $css );
	}

	public static function render() {
		$s = SHCTR_Settings::get();
		if ( ! self::should_render( $s ) ) {
			return;
		}
		echo self::markup( $s ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in markup().
	}
}
