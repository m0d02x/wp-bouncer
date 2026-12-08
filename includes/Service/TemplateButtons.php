<?php

namespace Bouncer\WooCommerce\WhatsApp\Service;

/**
 * Resolves dynamic URL button mappings into the `buttonVariables` payload for
 * Cloud API templates.
 *
 * Mappings are `[ button_index => placeholder ]`, where the index is the button's
 * zero-based position in the template, as the Bouncer API expects.
 */
final class TemplateButtons {
    /**
     * @param array    $mappings Stored `[ index => placeholder ]` for one template.
     * @param callable $resolver fn( string $placeholder ): string
     *
     * @return array<string,string> `[ "0" => "order123" ]`; buttons that resolve to '' are omitted.
     */
    public static function resolve( array $mappings, callable $resolver ): array {
        $values = [];

        foreach ( $mappings as $index => $placeholder ) {
            $placeholder = trim( (string) $placeholder );

            if ( ! is_numeric( $index ) || '' === $placeholder ) {
                continue;
            }

            $value = trim( (string) $resolver( $placeholder ) );

            // Resolvers echo unknown placeholders back; a literal "{...}" must never reach a customer's link.
            if ( '' !== $value && $value !== $placeholder ) {
                $values[ (string) (int) $index ] = $value;
            }
        }

        return $values;
    }
}
