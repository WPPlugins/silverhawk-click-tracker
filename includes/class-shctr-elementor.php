<?php
/**
 * Elementor integration: adds a "SilverHawk Click Tracker" panel to the
 * Advanced tab of every widget and container. Turn it on, give it a label,
 * and clicks on that button or link are counted.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHCTR_Elementor {

	public static function init() {
		add_action( 'elementor/element/common/_section_style/after_section_end', array( __CLASS__, 'add_controls' ), 10, 2 );
		add_action( 'elementor/element/container/section_layout/after_section_end', array( __CLASS__, 'add_controls' ), 10, 2 );
		add_action( 'elementor/frontend/widget/before_render', array( __CLASS__, 'before_render' ) );
		add_action( 'elementor/frontend/container/before_render', array( __CLASS__, 'before_render' ) );
	}

	public static function add_controls( $element, $args ) {
		if ( ! class_exists( '\Elementor\Controls_Manager' ) ) {
			return;
		}
		$element->start_controls_section(
			'shctr_section',
			array(
				'label' => __( 'SilverHawk Click Tracker', 'silverhawk-click-tracker' ),
				'tab'   => \Elementor\Controls_Manager::TAB_ADVANCED,
			)
		);
		$element->add_control(
			'shctr_track',
			array(
				'label'        => __( 'Track clicks', 'silverhawk-click-tracker' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'silverhawk-click-tracker' ),
				'label_off'    => __( 'No', 'silverhawk-click-tracker' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);
		$element->add_control(
			'shctr_label',
			array(
				'label'       => __( 'Report label', 'silverhawk-click-tracker' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => __( 'e.g. Hero Call Button', 'silverhawk-click-tracker' ),
				'description' => __( 'The name this button shows under in Click Tracker reports. Leave blank to use the button text.', 'silverhawk-click-tracker' ),
				'condition'   => array( 'shctr_track' => 'yes' ),
			)
		);
		$element->end_controls_section();
	}

	public static function before_render( $element ) {
		$settings = $element->get_settings_for_display();
		if ( empty( $settings['shctr_track'] ) || 'yes' !== $settings['shctr_track'] ) {
			return;
		}
		$element->add_render_attribute( '_wrapper', 'data-silverhawk-track', '1' );
		$label = isset( $settings['shctr_label'] ) ? trim( (string) $settings['shctr_label'] ) : '';
		if ( '' !== $label ) {
			$element->add_render_attribute( '_wrapper', 'data-silverhawk-label', sanitize_text_field( $label ) );
		}
	}
}
