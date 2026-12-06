<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor widget: drag "Zivra Booking" onto any page.
 */
class ZB_Elementor_Widget extends \Elementor\Widget_Base {

	public function get_name() {
		return 'zivra_booking';
	}

	public function get_title() {
		return 'Zivra Booking';
	}

	public function get_icon() {
		return 'eicon-calendar';
	}

	public function get_categories() {
		return array( 'general' );
	}

	public function get_keywords() {
		return array( 'booking', 'appointment', 'zivra', 'dentist', 'calendar' );
	}

	protected function register_controls() {
		$services = array( '' => 'Let the patient choose' );
		foreach ( ZB_DB::services() as $s ) {
			$services[ $s->slug ] = $s->name;
		}
		$staff = array( '0' => 'Let the patient choose' );
		foreach ( ZB_DB::staff_list() as $s ) {
			$staff[ (string) $s->id ] = $s->name;
		}
		$this->start_controls_section( 'content', array( 'label' => 'Booking form' ) );
		$this->add_control( 'mode', array(
			'label'   => 'Show',
			'type'    => \Elementor\Controls_Manager::SELECT,
			'default' => 'book',
			'options' => array( 'book' => 'Booking form', 'manage' => 'Manage booking page' ),
		) );
		$this->add_control( 'service', array(
			'label'     => 'Start with treatment',
			'type'      => \Elementor\Controls_Manager::SELECT,
			'default'   => '',
			'options'   => $services,
			'condition' => array( 'mode' => 'book' ),
		) );
		$this->add_control( 'staff', array(
			'label'     => 'Only this doctor',
			'type'      => \Elementor\Controls_Manager::SELECT,
			'default'   => '0',
			'options'   => $staff,
			'condition' => array( 'mode' => 'book' ),
		) );
		$this->add_control( 'note', array(
			'type' => \Elementor\Controls_Manager::RAW_HTML,
			'raw'  => 'Colours, services and hours are set in <b>Bookings → Settings</b>.',
		) );
		$this->end_controls_section();
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		if ( 'manage' === $s['mode'] ) {
			echo do_shortcode( '[zivra_manage]' ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		echo do_shortcode( sprintf( '[zivra_booking service="%s" staff="%d"]', esc_attr( $s['service'] ), (int) $s['staff'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
