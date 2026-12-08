<?php

namespace Bouncer\WooCommerce\WhatsApp\Service;

use Bouncer\WooCommerce\WhatsApp\Settings\Settings;

class ApiClient {
    private Settings $settings;
    private string $base_url;

    public function __construct( Settings $settings, string $base_url = 'https://api.bouncer.my/api/v1' ) {
        $this->settings = $settings;

        if ( defined( 'BOUNCER_API_URL' ) ) {
            $base_url = BOUNCER_API_URL;
        }

        $this->base_url = rtrim( $base_url, '/' );
    }

    /**
     * Get the base URL (for debugging).
     */
    public function get_base_url(): string {
        return $this->base_url;
    }

    /**
     * Send WhatsApp text message through Bouncer API.
     */
    public function send_text( string $number, string $message, ?string $instance = null ): array {
        $endpoint = $this->base_url . '/message/sendText';
        $payload  = [
            'number' => $number,
            'text'   => $message,
        ];

        if ( ! empty( $instance ) ) {
            $payload['instance'] = $instance;
        }

        $headers = $this->build_headers();

        $response = wp_remote_post(
            $endpoint,
            [
                'headers' => $headers,
                'body'    => wp_json_encode( $payload ),
                'timeout' => 15,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return [
                'success'        => false,
                'response_code'  => 0,
                'response_body'  => $response->get_error_message(),
                'raw'            => $response,
            ];
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );

        return [
            'success'        => $code >= 200 && $code < 300,
            'response_code'  => $code,
            'response_body'  => $body,
            'raw'            => $response,
        ];
    }

    /**
     * Send WhatsApp Cloud API template message.
     */
    public function send_cloud_template( string $phone_number, string $template_name, array $variables = [], ?string $instance = null, string $language = 'en', ?string $header_media_url = null, array $button_variables = [] ): array {
        $endpoint = $this->base_url . '/cloud/sendTemplate';

        $payload = [
            'phoneNumber'  => $phone_number,
            'templateName' => $template_name,
            'language'     => $language,
            'variables'    => (object) $variables,
        ];

        if ( ! empty( $instance ) ) {
            $payload['instanceId'] = $instance;
        }

        if ( ! empty( $header_media_url ) ) {
            $payload['headerMediaUrl'] = $header_media_url;
        }

        if ( ! empty( $button_variables ) ) {
            $payload['buttonVariables'] = (object) $button_variables;
        }

        $headers = $this->build_headers();

        $response = wp_remote_post(
            $endpoint,
            [
                'headers' => $headers,
                'body'    => wp_json_encode( $payload ),
                'timeout' => 15,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return [
                'success'        => false,
                'response_code'  => 0,
                'response_body'  => $response->get_error_message(),
                'raw'            => $response,
            ];
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );

        return [
            'success'        => $code >= 200 && $code < 300,
            'response_code'  => $code,
            'response_body'  => $body,
            'raw'            => $response,
        ];
    }

    /**
     * Update the conversation state for a phone number (bot-to-human handover).
     */
    public function set_conversation_state( string $phone_number, string $state, ?string $instance = null ): array {
        $endpoint = $this->base_url . '/conversations/state';

        $payload = [
            'phoneNumber' => $phone_number,
            'state'       => $state,
        ];

        if ( ! empty( $instance ) ) {
            $payload['instanceId'] = $instance;
        }

        $response = wp_remote_post(
            $endpoint,
            [
                'headers' => $this->build_headers(),
                'body'    => wp_json_encode( $payload ),
                'timeout' => 15,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return [
                'success'        => false,
                'response_code'  => 0,
                'response_body'  => $response->get_error_message(),
                'raw'            => $response,
            ];
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );

        return [
            'success'        => $code >= 200 && $code < 300,
            'response_code'  => $code,
            'response_body'  => $body,
            'raw'            => $response,
        ];
    }


    /**
     * Fetch all instances for the authenticated organization.
     */
    public function get_instances( ?string $api_key = null ): array {
        $endpoint = $this->base_url . '/instances/';

        $headers = [
            'Content-Type' => 'application/json',
        ];

        $key = $api_key ?? $this->settings->get( 'api_key' );
        if ( $key ) {
            $headers['X-API-Key'] = $key;
        }

        $started_at = microtime( true );
        $response   = wp_remote_get(
            $endpoint,
            [
                'headers' => $headers,
                'timeout' => 10,
            ]
        );
        $duration_ms = (int) round( ( microtime( true ) - $started_at ) * 1000 );

        if ( is_wp_error( $response ) ) {
            return [
                'success'        => false,
                'response_code'  => 0,
                'response_body'  => $response->get_error_message(),
                'error_code'     => $response->get_error_code(),
                'duration_ms'    => $duration_ms,
                'raw'            => $response,
                'data'           => null,
            ];
        }

        $code       = wp_remote_retrieve_response_code( $response );
        $body       = wp_remote_retrieve_body( $response );
        $data       = json_decode( $body, true );
        $json_error = JSON_ERROR_NONE === json_last_error() ? '' : json_last_error_msg();

        return [
            'success'        => $code >= 200 && $code < 300 && '' === $json_error && is_array( $data ),
            'response_code'  => $code,
            'response_body'  => $body,
            'error_code'     => '' !== $json_error ? 'invalid_json' : '',
            'json_error'     => $json_error,
            'duration_ms'    => $duration_ms,
            'raw'            => $response,
            'data'           => $data,
        ];
    }

    /**
     * Fetch Cloud API templates for a specific instance.
     */
    public function get_cloud_templates( string $instance_id, ?string $api_key = null ): array {
        $endpoint = $this->base_url . '/cloud/templates?' . http_build_query( [
            'instanceId' => $instance_id,
        ] );

        $headers = [
            'Content-Type' => 'application/json',
        ];

        $key = $api_key ?? $this->settings->get( 'api_key' );
        if ( $key ) {
            $headers['X-API-Key'] = $key;
        }

        $response = wp_remote_get(
            $endpoint,
            [
                'headers' => $headers,
                'timeout' => 15,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return [
                'success'        => false,
                'response_code'  => 0,
                'response_body'  => $response->get_error_message(),
                'raw'            => $response,
                'data'           => null,
            ];
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        return [
            'success'        => $code >= 200 && $code < 300,
            'response_code'  => $code,
            'response_body'  => $body,
            'raw'            => $response,
            'data'           => $data,
        ];
    }

    /**
     * Fetch a single Cloud API template by ID.
     */
    public function get_cloud_template( string $template_id, string $instance_id, ?string $api_key = null ): array {
        $endpoint = $this->base_url . '/cloud/templates/' . rawurlencode( $template_id ) . '?' . http_build_query( [
            'instanceId' => $instance_id,
        ] );

        $headers = [
            'Content-Type' => 'application/json',
        ];

        $key = $api_key ?? $this->settings->get( 'api_key' );
        if ( $key ) {
            $headers['X-API-Key'] = $key;
        }

        $response = wp_remote_get(
            $endpoint,
            [
                'headers' => $headers,
                'timeout' => 15,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return [
                'success'        => false,
                'response_code'  => 0,
                'response_body'  => $response->get_error_message(),
                'raw'            => $response,
                'data'           => null,
            ];
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        return [
            'success'        => $code >= 200 && $code < 300,
            'response_code'  => $code,
            'response_body'  => $body,
            'raw'            => $response,
            'data'           => $data,
        ];
    }

	public function get_instance_status( string $instance_id ): array {
		if ( '' === $instance_id ) {
			return [
				'success'        => false,
				'response_code'  => 0,
				'response_body'  => __( 'Instance ID is not configured.', 'wc-bouncer-whatsapp' ),
				'raw'            => null,
				'data'           => null,
			];
		}

		$endpoint = $this->base_url . '/instances/' . rawurlencode( $instance_id );

		$response = wp_remote_get(
			$endpoint,
			[
				'headers' => $this->build_headers(),
				'timeout' => 10,
			]
		);

		if ( is_wp_error( $response ) ) {
			return [
				'success'        => false,
				'response_code'  => 0,
				'response_body'  => $response->get_error_message(),
				'raw'            => $response,
				'data'           => null,
			];
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		return [
			'success'        => $code >= 200 && $code < 300,
			'response_code'  => $code,
			'response_body'  => $body,
			'raw'            => $response,
			'data'           => $data,
		];
	}

	public function get_shop_country_code( string $store_url, string $consumer_key, string $consumer_secret ): ?string {
		$cache_key = 'bouncer_wc_country_' . md5( $store_url );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return $cached ?: null;
		}

		$endpoint = rtrim( $store_url, '/' ) . '/wp-json/wc/v3/settings/general';

		$response = wp_remote_get(
			$endpoint,
			[
				'headers' => [
					'Authorization' => 'Basic ' . base64_encode( $consumer_key . ':' . $consumer_secret ),
				],
				'timeout' => 10,
			]
		);

		if ( is_wp_error( $response ) ) {
			set_transient( $cache_key, '', HOUR_IN_SECONDS );
			return null;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			set_transient( $cache_key, '', HOUR_IN_SECONDS );
			return null;
		}

		$body     = wp_remote_retrieve_body( $response );
		$settings = json_decode( $body, true );

		if ( ! is_array( $settings ) ) {
			set_transient( $cache_key, '', HOUR_IN_SECONDS );
			return null;
		}

		$country_code = null;
		foreach ( $settings as $setting ) {
			if ( isset( $setting['id'] ) && 'woocommerce_default_country' === $setting['id'] ) {
				$value        = $setting['value'] ?? '';
				$country_code = explode( ':', $value )[0];
				break;
			}
		}

		set_transient( $cache_key, $country_code ?: '', HOUR_IN_SECONDS );

		return $country_code ?: null;
	}

	public function connect_to_woocommerce(
		string $store_url,
		string $consumer_key,
		string $consumer_secret,
		array $enabled_events = [],
		?string $instance_id = null
	): array {
		$endpoint = $this->base_url . '/woocommerce/connect';

		$payload = [
			'storeUrl'       => $store_url,
			'consumerKey'    => $consumer_key,
			'consumerSecret' => $consumer_secret,
		];

		if ( ! empty( $enabled_events ) ) {
			$payload['enabledEvents'] = $enabled_events;
		}

		if ( ! empty( $instance_id ) ) {
			$payload['instanceId'] = $instance_id;
		}

		$headers = $this->build_headers();

		$response = wp_remote_post(
			$endpoint,
			[
				'headers' => $headers,
				'body'    => wp_json_encode( $payload ),
				'timeout' => 15,
			]
		);

		if ( is_wp_error( $response ) ) {
			return [
				'success'        => false,
				'response_code'  => 0,
				'response_body'  => $response->get_error_message(),
				'raw'            => $response,
				'data'           => null,
			];
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		return [
			'success'        => $code >= 200 && $code < 300,
			'response_code'  => $code,
			'response_body'  => $body,
			'raw'            => $response,
			'data'           => $data,
		];
	}

	public function disconnect_woocommerce( string $integration_id ): array {
		$endpoint = $this->base_url . '/woocommerce/connect/' . rawurlencode( $integration_id );

		$response = wp_remote_request(
			$endpoint,
			[
				'method'  => 'DELETE',
				'headers' => $this->build_headers(),
				'timeout' => 10,
			]
		);

		if ( is_wp_error( $response ) ) {
			return [
				'success'       => false,
				'response_code' => 0,
				'response_body' => $response->get_error_message(),
			];
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		return [
			'success'       => $code >= 200 && $code < 300,
			'response_code' => $code,
			'response_body' => $body,
		];
	}

	private function build_headers(): array {
        $headers = [
            'Content-Type' => 'application/json',
        ];

        $api_key = $this->settings->get( 'api_key' );
        if ( $api_key ) {
            $headers['X-API-Key'] = $api_key;
        }

        return $headers;
    }
}
