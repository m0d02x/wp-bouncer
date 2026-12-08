<?php

namespace Bouncer\WooCommerce\WhatsApp\Service;

use Bouncer\WooCommerce\WhatsApp\Settings\Settings;
use WC_Order;

class MessageSender {
    private Settings $settings;
    private PlaceholderResolver $resolver;
    private ApiClient $api_client;
    private LoggerInterface $logger;

    public function __construct(
        Settings $settings,
        PlaceholderResolver $resolver,
        ApiClient $api_client,
        LoggerInterface $logger
    ) {
        $this->settings  = $settings;
        $this->resolver  = $resolver;
        $this->api_client = $api_client;
        $this->logger    = $logger;
    }

    public function register(): void {
        add_action( 'woocommerce_order_status_changed', [ $this, 'maybe_send_message' ], 10, 4 );
    }

    public function maybe_send_message( int $order_id, string $old_status, string $new_status, $order ): void { // phpcs:ignore Squiz.Commenting.FunctionComment.InvalidNoReturn
        $instance_type = (string) $this->settings->get( 'instance_type', 'bouncer' );

        if ( 'cloud-api' === $instance_type ) {
            $this->send_cloud_template( $order_id, $new_status, $order );
        } else {
            $this->send_bouncer_text( $order_id, $new_status, $order );
        }
    }

    private function send_bouncer_text( int $order_id, string $new_status, $order ): void {
        $selected_statuses = (array) $this->settings->get( 'trigger_statuses', [] );
        $status_key        = 'wc-' . $new_status;

        if ( empty( $selected_statuses ) || ! in_array( $status_key, $selected_statuses, true ) ) {
            return;
        }

        if ( ! $order instanceof WC_Order ) {
            $order = wc_get_order( $order_id );
        }

        if ( ! $order ) {
            return;
        }

        $api_key = $this->settings->get( 'api_key', '' );
        if ( empty( $api_key ) ) {
            $order->add_order_note( __( 'Bouncer WhatsApp message skipped: API key not configured.', 'wc-bouncer-whatsapp' ) );
            return;
        }

        $phone = $this->normalize_phone( $order->get_billing_phone() );
        if ( empty( $phone ) ) {
            $order->add_order_note( __( 'Bouncer WhatsApp message skipped: customer phone number missing.', 'wc-bouncer-whatsapp' ) );
            return;
        }

        $templates = (array) $this->settings->get( 'status_templates', [] );
        $template  = $templates[ $status_key ] ?? '';

        if ( '' === trim( $template ) ) {
            $template = (string) $this->settings->get( 'message_template', '' );
        }

        if ( '' === trim( $template ) ) {
            $order->add_order_note( __( 'Bouncer WhatsApp message skipped: message template is empty.', 'wc-bouncer-whatsapp' ) );
            return;
        }

        $message = trim( $this->resolver->resolve( $template, $order ) );

        if ( '' === $message ) {
            $order->add_order_note( __( 'Bouncer WhatsApp message skipped: resolved message is empty.', 'wc-bouncer-whatsapp' ) );
            return;
        }

        $instance = (string) $this->settings->get( 'instance_id', '' );

        $response = $this->api_client->send_text( $phone, $message, $instance );

        $status        = $response['success'] ? 'success' : 'failed';
        $response_code = (int) ( $response['response_code'] ?? 0 );
        $response_body = (string) ( $response['response_body'] ?? '' );

        $this->logger->record( $order->get_id(), $phone, $message, $status, $response_code, $response_body );

        if ( $response['success'] ) {
            $order->add_order_note( sprintf( /* translators: %s: phone number */ __( 'Bouncer WhatsApp message sent to %s.', 'wc-bouncer-whatsapp' ), $phone ) );
            $this->maybe_set_conversation_state( $phone, $instance );
        } else {
            $order->add_order_note( sprintf( /* translators: 1: phone, 2: response code */ __( 'Bouncer WhatsApp message failed to %1$s (HTTP %2$s).', 'wc-bouncer-whatsapp' ), $phone, $response_code ?: 'n/a' ) );
        }
    }

    /**
     * Optionally move the conversation out of bot handling after a notification send.
     */
    private function maybe_set_conversation_state( string $phone, string $instance ): void {
        $state = (string) $this->settings->get( 'post_send_conversation_state', '' );

        if ( '' === $state ) {
            return;
        }

        $response = $this->api_client->set_conversation_state( $phone, $state, $instance );

        if ( ! $response['success'] ) {
            $this->logger->record( 0, $phone, sprintf( 'Conversation state update to "%s" failed.', $state ), 'failed', (int) ( $response['response_code'] ?? 0 ), (string) ( $response['response_body'] ?? '' ) );
        }
    }

    private function send_cloud_template( int $order_id, string $new_status, $order ): void {
        $cloud_config      = (array) $this->settings->get( 'cloud_template_config', [] );
        $status_template_map = $cloud_config['status_template_map'] ?? [];
        $template_variables  = $cloud_config['template_variables'] ?? [];
        $status_key        = 'wc-' . $new_status;

        // Check if this status has a template mapped
        $template_name = $status_template_map[ $status_key ] ?? '';
        if ( empty( $template_name ) ) {
            return;
        }

        if ( ! $order instanceof WC_Order ) {
            $order = wc_get_order( $order_id );
        }

        if ( ! $order ) {
            return;
        }

        $api_key = $this->settings->get( 'api_key', '' );
        if ( empty( $api_key ) ) {
            $order->add_order_note( __( 'Bouncer WhatsApp template skipped: API key not configured.', 'wc-bouncer-whatsapp' ) );
            return;
        }

        $phone = $this->normalize_phone( $order->get_billing_phone() );
        if ( empty( $phone ) ) {
            $order->add_order_note( __( 'Bouncer WhatsApp template skipped: customer phone number missing.', 'wc-bouncer-whatsapp' ) );
            return;
        }

        $instance = (string) $this->settings->get( 'instance_id', '' );

        // Build variables from mappings
        $variables     = [];
        $var_mappings  = $template_variables[ $template_name ] ?? [];
        foreach ( $var_mappings as $index => $placeholder ) {
            if ( ! empty( $placeholder ) ) {
                $resolved                   = $this->resolver->resolve_placeholder( $placeholder, $order );
                $variables[ (string) $index ] = $resolved;
            }
        }

        $language = $cloud_config['template_languages'][ $template_name ] ?? '';

        if ( '' === $language ) {
            $language = $this->recover_cloud_template_language( $template_name, $instance );
        }

        if ( '' === $language ) {
            $order->add_order_note( sprintf( __( 'Bouncer WhatsApp template "%s" skipped: template language could not be determined.', 'wc-bouncer-whatsapp' ), $template_name ) );
            $this->logger->record( $order->get_id(), $phone, sprintf( 'Template: %s', $template_name ), 'failed', 0, 'Template language could not be determined.' );
            return;
        }

        $header_media_url = TemplateMedia::resolve(
            (string) ( $cloud_config['template_media'][ $template_name ] ?? '' ),
            function ( string $placeholder ) use ( $order ): string {
                return $this->resolver->resolve_placeholder( $placeholder, $order );
            }
        );

        $button_variables = TemplateButtons::resolve(
            (array) ( $cloud_config['template_buttons'][ $template_name ] ?? [] ),
            function ( string $placeholder ) use ( $order ): string {
                return $this->resolver->resolve_placeholder( $placeholder, $order );
            }
        );

        $response = $this->api_client->send_cloud_template( $phone, $template_name, $variables, $instance, $language, $header_media_url, $button_variables );

        $status        = $response['success'] ? 'success' : 'failed';
        $response_code = (int) ( $response['response_code'] ?? 0 );
        $response_body = (string) ( $response['response_body'] ?? '' );

        $log_message = sprintf( 'Template: %s', $template_name );
        $this->logger->record( $order->get_id(), $phone, $log_message, $status, $response_code, $response_body );

        if ( $response['success'] ) {
            $order->add_order_note( sprintf( /* translators: 1: template name, 2: phone number */ __( 'Bouncer WhatsApp template "%1$s" sent to %2$s.', 'wc-bouncer-whatsapp' ), $template_name, $phone ) );
            $this->maybe_set_conversation_state( $phone, $instance );
        } else {
            $order->add_order_note( sprintf( /* translators: 1: template name, 2: phone, 3: response code */ __( 'Bouncer WhatsApp template "%1$s" failed to %2$s (HTTP %3$s).', 'wc-bouncer-whatsapp' ), $template_name, $phone, $response_code ?: 'n/a' ) );
        }
    }

    private function normalize_phone( string $phone ): string {
        $digits = preg_replace( '/[^0-9+]/', '', $phone );

        if ( ! $digits ) {
            return '';
        }

        if ( strpos( $digits, '+' ) !== 0 && strpos( $digits, '00' ) === 0 ) {
            $digits = '+' . substr( $digits, 2 );
        }

        return $digits;
    }

    private function recover_cloud_template_language( string $template_name, string $instance ): string {
        if ( '' === $template_name || '' === $instance ) {
            return '';
        }

        $response = $this->api_client->get_cloud_templates( $instance );
        if ( ! $response['success'] ) {
            return '';
        }

        $data      = $response['data'];
        $templates = $data['templates'] ?? $data;
        if ( ! is_array( $templates ) ) {
            return '';
        }

        foreach ( $templates as $template ) {
            $candidate_name = isset( $template['name'] ) ? (string) $template['name'] : '';
            $language       = isset( $template['language'] ) ? (string) $template['language'] : '';

            if ( $template_name !== $candidate_name || '' === $language ) {
                continue;
            }

            $settings     = $this->settings->get_all();
            $cloud_config = $settings['cloud_template_config'] ?? [];

            if ( ! isset( $cloud_config['template_languages'] ) || ! is_array( $cloud_config['template_languages'] ) ) {
                $cloud_config['template_languages'] = [];
            }

            $cloud_config['template_languages'][ $template_name ] = $language;
            $settings['cloud_template_config']                    = $cloud_config;
            $this->settings->update( $settings );

            return $language;
        }

        return '';
    }
}
