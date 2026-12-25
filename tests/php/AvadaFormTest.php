<?php
/**
 * Avada form definitions for the report.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Source\Avada\AvadaForm;
use PHPUnit\Framework\TestCase;

final class AvadaFormTest extends TestCase {

	public function test_fields_recipients_and_messages(): void {
		$options    = base64_encode( (string) wp_json_encode( array( array( 1, 'Beginners', '' ), array( 0, 'Advanced', '' ) ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Avada's format.
		$content    = '[fusion_builder_row][fusion_builder_column type="1_1"]'
			. '[fusion_form_text label="Your Name" name="your_name" required="yes" /]'
			. '[fusion_form_email label="Email" name="" required="no" /]'
			. '[fusion_form_select label="Class" name="class" required="no" options="' . $options . '" /]'
			. '[fusion_form_submit color="default"]Send[/fusion_form_submit]'
			. '[fusion_form_notice success="Thank you." error="Error." /]'
			. '[/fusion_builder_column][/fusion_builder_row]';
		$settings   = array(
			'notifications' => (string) wp_json_encode(
				array(
					array(
						'email'         => 'shop@example.test',
						'email_subject' => 'New message',
					),
				)
			),
		);
		$definition = AvadaForm::from( 'Contact', $content, $settings );

		$this->assertSame( 'Contact', $definition['name'] );
		$this->assertSame( array( 'text', 'email', 'select' ), array_column( $definition['fields'], 'type' ), 'submit and notice are no fields' );
		$this->assertSame( array( 'your_name', 'Your Name', true ), array( $definition['fields'][0]['id'], $definition['fields'][0]['label'], $definition['fields'][0]['required'] ) );
		$this->assertSame( "Beginners\nAdvanced", $definition['fields'][2]['options'] );
		$this->assertSame( 'shop@example.test', $definition['email_to'] );
		$this->assertSame( 'New message', $definition['email_subject'] );
		$this->assertSame( 'Thank you.', $definition['success_message'] );
	}

	public function test_no_form_post_no_definition(): void {
		$this->assertSame( array(), AvadaForm::definition( 0 ) );
	}
}
