<?php
/**
 * Elementor widget: button that opens the accessibility panel.
 *
 * @package RM\A11yToolkit
 */

namespace RM\A11yToolkit\Elementor;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Typography;
use Elementor\Icons_Manager;
use Elementor\Widget_Base;
use RM\A11yToolkit\Shortcodes;

defined( 'ABSPATH' ) || exit;

/**
 * "Accessibility button" widget.
 */
class A11yButtonWidget extends Widget_Base {

	/**
	 * Name.
	 */
	public function get_name() {
		return 'rm-a11y-button';
	}

	/**
	 * Title.
	 */
	public function get_title() {
		return __( 'Accessibility button', 'rm-accessibility-toolkit' );
	}

	/**
	 * Icon.
	 */
	public function get_icon() {
		return 'eicon-accessibility';
	}

	/**
	 * Categories.
	 */
	public function get_categories() {
		return array( 'general' );
	}

	/**
	 * Keywords.
	 */
	public function get_keywords() {
		return array( 'accessibility', 'accessibilità', 'a11y', 'wcag' );
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Button', 'rm-accessibility-toolkit' ) ) );
		$this->add_control(
			'text',
			array(
				'label'   => __( 'Text', 'rm-accessibility-toolkit' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( 'Accessibility', 'rm-accessibility-toolkit' ),
			)
		);
		$this->add_control(
			'icon',
			array(
				'label'       => __( 'Icon', 'rm-accessibility-toolkit' ),
				'type'        => Controls_Manager::ICONS,
				'skin'        => 'inline',
				'label_block' => false,
			)
		);
		$this->add_responsive_control(
			'align',
			array(
				'label'     => __( 'Alignment', 'rm-accessibility-toolkit' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => __( 'Left', 'rm-accessibility-toolkit' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => __( 'Center', 'rm-accessibility-toolkit' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => __( 'Right', 'rm-accessibility-toolkit' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors' => array( '{{WRAPPER}} .elementor-widget-container, {{WRAPPER}}' => 'text-align: {{VALUE}};' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'style',
			array(
				'label' => __( 'Button', 'rm-accessibility-toolkit' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'typography',
				'selector' => '{{WRAPPER}} .rm-open-a11y',
			)
		);
		$this->start_controls_tabs( 'colors' );
		foreach ( array(
			'normal' => array( __( 'Normal', 'rm-accessibility-toolkit' ), '' ),
			'hover'  => array( __( 'Hover', 'rm-accessibility-toolkit' ), ':hover, {{WRAPPER}} .rm-open-a11y:focus-visible' ),
		) as $state => $info ) {
			$this->start_controls_tab( 'colors_' . $state, array( 'label' => $info[0] ) );
			$this->add_control(
				'color_' . $state,
				array(
					'label'     => __( 'Text color', 'rm-accessibility-toolkit' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .rm-open-a11y' . $info[1] => 'color: {{VALUE}};' ),
				)
			);
			$this->add_control(
				'background_' . $state,
				array(
					'label'     => __( 'Background', 'rm-accessibility-toolkit' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .rm-open-a11y' . $info[1] => 'background-color: {{VALUE}};' ),
				)
			);
			$this->end_controls_tab();
		}
		$this->end_controls_tabs();
		$this->add_responsive_control(
			'padding',
			array(
				'label'      => __( 'Padding', 'rm-accessibility-toolkit' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'separator'  => 'before',
				'selectors'  => array( '{{WRAPPER}} .rm-open-a11y' => 'display: inline-block; padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'border',
				'selector' => '{{WRAPPER}} .rm-open-a11y',
			)
		);
		$this->add_control(
			'radius',
			array(
				'label'      => __( 'Border radius', 'rm-accessibility-toolkit' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .rm-open-a11y' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Output (the editor preview prints the same link; it has no action there).
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$icon     = '';
		if ( ! empty( $settings['icon']['value'] ) ) {
			ob_start();
			Icons_Manager::render_icon( $settings['icon'], array( 'aria-hidden' => 'true' ) );
			$icon = '<span class="rm-a11y-button-icon" aria-hidden="true">' . ob_get_clean() . '</span> ';
		}
		echo Shortcodes::link( (string) $settings['text'], '', $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- link text escaped in Shortcodes::link(); icon markup from Elementor.
	}
}
