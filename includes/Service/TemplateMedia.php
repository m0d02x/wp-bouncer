<?php

namespace Bouncer\WooCommerce\WhatsApp\Service;

/**
 * Resolves the configured header media for a Cloud API template into the public URL
 * sent as `headerMediaUrl`.
 *
 * The configured value is either a literal http(s) URL or a single placeholder
 * (e.g. `{meta:_invoice_url}`) that resolves to one.
 */
final class TemplateMedia {
    /**
     * @param string   $configured Stored value for the template.
     * @param callable $resolver   fn( string $placeholder ): string
     *
     * @return string http(s) URL, or '' when nothing usable is configured/resolved.
     */
    public static function resolve( string $configured, callable $resolver ): string {
        $value = trim( $configured );

        if ( '' !== $value && preg_match( '/^\{[^}]+\}$/', $value ) ) {
            $value = trim( (string) $resolver( $value ) );
        }

        if ( '' === $value || ! preg_match( '#^https?://#i', $value ) ) {
            return '';
        }

        return esc_url_raw( $value, [ 'http', 'https' ] );
    }
}
