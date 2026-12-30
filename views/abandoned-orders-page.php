<?php
/**
 * Abandoned Orders admin page — CartBounty polling is the source of truth.
 *
 * @var array      $config
 * @var array|null $sweep_result
 * @var array|null $test_result
 * @var array|null $cart_send_result
 * @var string     $active_tab
 * @var array      $pipeline
 * @var array      $cartbounty_pipeline
 * @var array      $cartbounty_settings
 * @var bool       $cartbounty_table_exists
 */

use Bouncer\WooCommerce\WhatsApp\Service\AbandonedWebhookDispatcher;

$statuses = [
    'pending' => __( 'Pending payment', 'wc-bouncer-whatsapp' ),
    'on-hold' => __( 'On hold', 'wc-bouncer-whatsapp' ),
    'failed'  => __( 'Failed', 'wc-bouncer-whatsapp' ),
];

$is_enabled = $cartbounty_pipeline['enabled'];

$cb_skip_reasons = [
    'no_template'      => __( 'No message template is set for this step.', 'wc-bouncer-whatsapp' ),
    'invalid_phone'    => __( 'The phone number is missing or invalid.', 'wc-bouncer-whatsapp' ),
    'empty_message'    => __( 'The message is empty.', 'wc-bouncer-whatsapp' ),
    'missing_api_key'  => __( 'Bouncer API key is not configured.', 'wc-bouncer-whatsapp' ),
    'cart_unavailable' => __( 'This cart no longer exists, is empty, or is no longer abandoned.', 'wc-bouncer-whatsapp' ),
    'unsubscribed'     => __( 'This customer has unsubscribed.', 'wc-bouncer-whatsapp' ),
    'invalid_step'     => __( 'Unknown step.', 'wc-bouncer-whatsapp' ),
];
?>
<div class="bouncer-admin-wrap">

    <!-- Page Header -->
    <div class="bouncer-page-header">
        <h1 class="bouncer-page-title">
            <?php esc_html_e( 'Abandoned Orders', 'wc-bouncer-whatsapp' ); ?>
            <?php if ( ! $cartbounty_pipeline['available'] ) : ?>
                <span class="bouncer-status-badge disconnected">
                    <span class="dashicons dashicons-warning"></span>
                    <?php esc_html_e( 'CartBounty not detected', 'wc-bouncer-whatsapp' ); ?>
                </span>
            <?php elseif ( $is_enabled ) : ?>
                <span class="bouncer-status-badge connected">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <?php esc_html_e( 'Active', 'wc-bouncer-whatsapp' ); ?>
                </span>
            <?php else : ?>
                <span class="bouncer-status-badge unknown">
                    <span class="dashicons dashicons-marker"></span>
                    <?php esc_html_e( 'Disabled', 'wc-bouncer-whatsapp' ); ?>
                </span>
            <?php endif; ?>
        </h1>
        <p class="bouncer-page-description">
            <?php esc_html_e( 'Monitors abandoned carts via CartBounty and sends WhatsApp reminders at the configured steps.', 'wc-bouncer-whatsapp' ); ?>
        </p>
    </div>

    <?php if ( ! empty( $_GET['abandoned_saved'] ) ) : ?>
        <div class="bouncer-alert bouncer-alert-success">
            <span class="dashicons dashicons-yes-alt"></span>
            <div class="bouncer-alert-content"><?php esc_html_e( 'Abandoned-order settings saved.', 'wc-bouncer-whatsapp' ); ?></div>
        </div>
    <?php endif; ?>


    <!-- Tabs -->
    <div class="bouncer-tabs">
        <a href="#activity" class="bouncer-tab <?php echo 'activity' === $active_tab ? 'active' : ''; ?>" data-tab="activity">
            <span class="dashicons dashicons-chart-bar"></span>
            <?php esc_html_e( 'Activity', 'wc-bouncer-whatsapp' ); ?>
        </a>
        <a href="#settings" class="bouncer-tab <?php echo 'settings' === $active_tab ? 'active' : ''; ?>" data-tab="settings">
            <span class="dashicons dashicons-admin-generic"></span>
            <?php esc_html_e( 'Settings', 'wc-bouncer-whatsapp' ); ?>
        </a>
        <a href="#sweep" class="bouncer-tab <?php echo 'sweep' === $active_tab ? 'active' : ''; ?>" data-tab="sweep">
            <span class="dashicons dashicons-update"></span>
            <?php esc_html_e( 'Check Now', 'wc-bouncer-whatsapp' ); ?>
        </a>
        <a href="#test" class="bouncer-tab <?php echo 'test' === $active_tab ? 'active' : ''; ?>" data-tab="test">
            <span class="dashicons dashicons-email-alt"></span>
            <?php esc_html_e( 'Send Test Webhook', 'wc-bouncer-whatsapp' ); ?>
        </a>
    </div>

    <!-- Settings Tab -->
    <div id="settings" class="bouncer-tab-content <?php echo 'settings' === $active_tab ? 'active' : ''; ?>">
        <form method="post">
            <?php wp_nonce_field( 'wc_bouncer_abandoned_save' ); ?>
            <input type="hidden" name="wc_bouncer_abandoned_action" value="save" />

            <?php if ( false ) : /* Detection disabled: CartBounty polling is the source of truth. */ ?>
            <div class="bouncer-card">
                <div class="bouncer-card-header">
                    <h3 class="bouncer-card-title">
                        <span class="dashicons dashicons-admin-generic"></span>
                        <?php esc_html_e( 'Detection Settings', 'wc-bouncer-whatsapp' ); ?>
                    </h3>
                </div>
                <div class="bouncer-card-body">
                    <div class="bouncer-form-row">
                        <div class="bouncer-form-group">
                            <label class="bouncer-form-label" for="abandoned_enabled">
                                <?php esc_html_e( 'Enable tracking', 'wc-bouncer-whatsapp' ); ?>
                            </label>
                            <label class="bouncer-inline-row" style="font-size: 13px; color: #374151;">
                                <input type="checkbox" id="abandoned_enabled" name="enabled" value="1" <?php checked( $config['enabled'] ); ?> />
                                <span><?php esc_html_e( 'Check for abandoned orders on the schedule below.', 'wc-bouncer-whatsapp' ); ?></span>
                            </label>
                        </div>

                        <div class="bouncer-form-group">
                            <label class="bouncer-form-label" for="sweep_interval_minutes">
                                <?php esc_html_e( 'Check frequency', 'wc-bouncer-whatsapp' ); ?>
                            </label>
                            <select id="sweep_interval_minutes" name="sweep_interval_minutes" class="bouncer-form-select">
                                <?php foreach ( [ 5, 10, 15 ] as $minutes ) : ?>
                                    <option value="<?php echo esc_attr( $minutes ); ?>" <?php selected( (int) $config['sweep_interval_minutes'], $minutes ); ?>>
                                        <?php
                                        printf(
                                            /* translators: %d: minutes */
                                            esc_html( _n( 'Every %d minute', 'Every %d minutes', $minutes, 'wc-bouncer-whatsapp' ) ),
                                            $minutes
                                        );
                                        ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="bouncer-form-description">
                                <?php if ( $next_scheduled ) :
                                    /* translators: %s: next check time */
                                    printf(
                                        esc_html__( 'Next check: %s', 'wc-bouncer-whatsapp' ),
                                        esc_html( wp_date( 'M j, H:i', $next_scheduled ) )
                                    );
                                else :
                                    esc_html_e( 'Not yet scheduled.', 'wc-bouncer-whatsapp' );
                                endif; ?>
                            </p>
                        </div>
                    </div>

                    <div class="bouncer-divider"></div>

                    <div class="bouncer-section-title"><?php esc_html_e( 'Tracked statuses', 'wc-bouncer-whatsapp' ); ?></div>

                    <table class="bouncer-table" style="margin-bottom: 12px;">
                        <thead>
                            <tr>
                                <th style="width: 220px;"><?php esc_html_e( 'Status', 'wc-bouncer-whatsapp' ); ?></th>
                                <th><?php esc_html_e( 'Threshold (minutes)', 'wc-bouncer-whatsapp' ); ?></th>
                                <th style="width: 240px;"><?php esc_html_e( 'Bouncer event', 'wc-bouncer-whatsapp' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $statuses as $status => $label ) :
                                $track_key     = 'track_' . str_replace( '-', '_', $status );
                                $threshold_key = 'threshold_' . str_replace( '-', '_', $status );
                                ?>
                                <tr>
                                    <td>
                                        <label class="bouncer-inline-row" style="font-weight: 500; color: #111827;">
                                            <input type="checkbox" name="<?php echo esc_attr( $track_key ); ?>" value="1" <?php checked( ! empty( $config[ $track_key ] ) ); ?> />
                                            <span><?php echo esc_html( $label ); ?></span>
                                        </label>
                                    </td>
                                    <td>
                                        <input
                                            type="number"
                                            min="0"
                                            step="1"
                                            class="bouncer-form-input small"
                                            name="<?php echo esc_attr( $threshold_key ); ?>"
                                            value="<?php echo esc_attr( (int) ( $config[ $threshold_key ] ?? 0 ) ); ?>"
                                        />
                                    </td>
                                    <td>
                                        <code>order.abandoned.<?php echo esc_html( AbandonedWebhookDispatcher::STATUS_EVENT_MAP[ $status ] ); ?></code>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <p class="bouncer-form-description" style="margin: 0 0 16px 0;">
                        <?php esc_html_e( 'Orders modified more than the threshold ago get a single webhook per status entry. Set a threshold to 0 to disable that status individually.', 'wc-bouncer-whatsapp' ); ?>
                    </p>

                    <div class="bouncer-divider"></div>

                    <div class="bouncer-form-group">
                        <label class="bouncer-inline-row" style="font-size: 13px; color: #374151;">
                            <input type="checkbox" name="skip_subscriptions" value="1" <?php checked( ! empty( $config['skip_subscriptions'] ) ); ?> />
                            <span><?php esc_html_e( 'Skip subscription renewals (orders with a parent or `_subscription_renewal` meta).', 'wc-bouncer-whatsapp' ); ?></span>
                        </label>
                    </div>
                </div>
            </div>
            <?php endif; ?>
             <div class="bouncer-card">
                 <div class="bouncer-card-header">
                     <h3 class="bouncer-card-title">
                         <span class="dashicons dashicons-cart"></span>
                         <?php esc_html_e( 'CartBounty Polling', 'wc-bouncer-whatsapp' ); ?>
                     </h3>
                 </div>
                <div class="bouncer-card-body">
                    <p class="bouncer-form-description" style="margin: 0 0 16px 0;">
                        <?php esc_html_e( 'CartBounty carts are polled on the configured schedule. Selected steps trigger a WhatsApp message alongside CartBounty emails.', 'wc-bouncer-whatsapp' ); ?>
                    </p>

                    <div class="bouncer-form-group">
                        <label class="bouncer-inline-row" style="font-size: 13px; color: #374151;">
                            <input type="checkbox" name="cartbounty_polling_enabled" value="1" <?php checked( ! empty( $cartbounty_settings['enabled'] ) ); ?> />
                            <span><?php esc_html_e( 'Enable CartBounty polling', 'wc-bouncer-whatsapp' ); ?></span>
                        </label>
                    </div>

                    <div class="bouncer-divider"></div>

                    <div class="bouncer-section-title"><?php esc_html_e( 'Steps', 'wc-bouncer-whatsapp' ); ?></div>
                    <div class="bouncer-form-group">
                        <label class="bouncer-inline-row" style="font-size: 13px; color: #374151;">
                            <input type="checkbox" name="cartbounty_steps[]" value="1" <?php checked( in_array( 1, $cartbounty_settings['steps'], true ) ); ?> />
                            <span><?php esc_html_e( 'Step 1 — First reminder (mirrors first CartBounty email)', 'wc-bouncer-whatsapp' ); ?></span>
                        </label>
                    </div>
                    <div class="bouncer-form-group">
                        <label class="bouncer-inline-row" style="font-size: 13px; color: #374151;">
                            <input type="checkbox" name="cartbounty_steps[]" value="2" <?php checked( in_array( 2, $cartbounty_settings['steps'], true ) ); ?> />
                            <span><?php esc_html_e( 'Step 2 — Second reminder', 'wc-bouncer-whatsapp' ); ?></span>
                        </label>
                    </div>
                    <div class="bouncer-form-group">
                        <label class="bouncer-inline-row" style="font-size: 13px; color: #374151;">
                            <input type="checkbox" name="cartbounty_steps[]" value="3" <?php checked( in_array( 3, $cartbounty_settings['steps'], true ) ); ?> />
                            <span><?php esc_html_e( 'Step 3 — Third reminder', 'wc-bouncer-whatsapp' ); ?></span>
                        </label>
                    </div>

                    <p class="bouncer-form-description" style="margin: 12px 0 0 0;">
                        <?php esc_html_e( "Selected steps trigger WhatsApp messages alongside CartBounty's email automation at the same time intervals. A step is only sent within 24 hours of falling due, so old carts are never messaged automatically.", 'wc-bouncer-whatsapp' ); ?>
                    </p>

                    <?php if ( empty( $cartbounty_table_exists ) ) : ?>
                        <div class="bouncer-alert bouncer-alert-warning" style="margin-top:16px;">
                            <span class="dashicons dashicons-warning"></span>
                            <div class="bouncer-alert-content">
                                <?php esc_html_e( 'CartBounty plugin was not detected. Install and activate CartBounty to use polling.', 'wc-bouncer-whatsapp' ); ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="bouncer-form-actions">
                <button type="submit" class="bouncer-btn bouncer-btn-primary">
                    <span class="dashicons dashicons-saved"></span>
                    <?php esc_html_e( 'Save settings', 'wc-bouncer-whatsapp' ); ?>
                </button>
            </div>
        </form>
    </div>

    <!-- Activity Tab -->
    <div id="activity" class="bouncer-tab-content <?php echo 'activity' === $active_tab ? 'active' : ''; ?>">

        <?php if ( $cart_send_result ) :
            $cb_send_ok     = ! empty( $cart_send_result['success'] );
            $cb_send_reason = (string) ( $cart_send_result['reason'] ?? '' );
            ?>
            <div class="bouncer-alert bouncer-alert-<?php echo $cb_send_ok ? 'success' : 'error'; ?>">
                <span class="dashicons <?php echo $cb_send_ok ? 'dashicons-yes-alt' : 'dashicons-dismiss'; ?>"></span>
                <div class="bouncer-alert-content">
                    <div class="bouncer-alert-title">
                        <?php
                        printf(
                            $cb_send_ok
                                /* translators: 1: step number, 2: cart ID */
                                ? esc_html__( 'Step %1$d sent to cart #%2$d', 'wc-bouncer-whatsapp' )
                                /* translators: 1: step number, 2: cart ID */
                                : esc_html__( 'Step %1$d not sent to cart #%2$d', 'wc-bouncer-whatsapp' ),
                            (int) $cart_send_result['step'],
                            (int) $cart_send_result['cart_id']
                        );
                        ?>
                    </div>
                    <?php if ( '' !== $cb_send_reason ) : ?>
                        <div><?php echo esc_html( $cb_skip_reasons[ $cb_send_reason ] ?? $cb_send_reason ); ?></div>
                    <?php elseif ( ! $cb_send_ok ) : ?>
                        <div><?php echo esc_html( sprintf( 'HTTP %d', (int) $cart_send_result['response_code'] ) ); ?></div>
                        <div class="bouncer-response-box"><?php echo esc_html( $cart_send_result['response_body'] ); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php $cb_carts = $cartbounty_pipeline['carts']; ?>
        <div class="bouncer-card">
            <div class="bouncer-card-header">
                <h3 class="bouncer-card-title">
                    <span class="dashicons dashicons-cart"></span>
                    <?php esc_html_e( 'Live Carts', 'wc-bouncer-whatsapp' ); ?>
                </h3>
                <span class="bouncer-form-description" style="margin: 0;">
                    <?php
                    printf(
                        /* translators: %d: number of carts shown */
                        esc_html( _n( '%d abandoned cart', '%d abandoned carts', count( $cb_carts ), 'wc-bouncer-whatsapp' ) ),
                        count( $cb_carts )
                    );
                    ?>
                </span>
            </div>
            <?php if ( ! $cartbounty_pipeline['available'] ) : ?>
                <div class="bouncer-card-body">
                    <div class="bouncer-empty-state">
                        <span class="dashicons dashicons-warning"></span>
                        <p><?php esc_html_e( 'CartBounty table not found. Install and activate the CartBounty plugin.', 'wc-bouncer-whatsapp' ); ?></p>
                    </div>
                </div>
            <?php elseif ( empty( $cb_carts ) ) : ?>
                <div class="bouncer-card-body">
                    <div class="bouncer-empty-state">
                        <span class="dashicons dashicons-cart"></span>
                        <p><?php esc_html_e( 'No abandoned carts right now.', 'wc-bouncer-whatsapp' ); ?></p>
                    </div>
                </div>
            <?php else : ?>
                <table class="bouncer-table">
                    <thead>
                        <tr>
                            <th style="width: 70px;"><?php esc_html_e( 'Cart', 'wc-bouncer-whatsapp' ); ?></th>
                            <th><?php esc_html_e( 'Customer', 'wc-bouncer-whatsapp' ); ?></th>
                            <th><?php esc_html_e( 'Phone', 'wc-bouncer-whatsapp' ); ?></th>
                            <th style="width: 110px;"><?php esc_html_e( 'Total', 'wc-bouncer-whatsapp' ); ?></th>
                            <th style="width: 110px;"><?php esc_html_e( 'Abandoned', 'wc-bouncer-whatsapp' ); ?></th>
                            <th style="width: 170px;"><?php esc_html_e( 'Steps', 'wc-bouncer-whatsapp' ); ?></th>
                            <th style="width: 130px;"><?php esc_html_e( 'Send now', 'wc-bouncer-whatsapp' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $cb_carts as $cb_cart ) : ?>
                            <tr>
                                <td>
                                    <strong>#<?php echo esc_html( (string) $cb_cart['id'] ); ?></strong>
                                </td>
                                <td>
                                    <div style="font-weight: 500; color: #111827;"><?php echo esc_html( $cb_cart['name'] !== '' ? $cb_cart['name'] : '—' ); ?></div>
                                </td>
                                <td><?php echo esc_html( $cb_cart['phone'] !== '' ? $cb_cart['phone'] : '—' ); ?></td>
                                <td><?php echo esc_html( $cb_cart['total'] . ' ' . $cb_cart['currency'] ); ?></td>
                                <td><?php echo esc_html( $cb_cart['abandoned_time'] ); ?></td>
                                <td>
                                    <?php foreach ( $cb_cart['steps'] as $cb_step ) : ?>
                                        <span class="bouncer-status-badge <?php echo $cb_step['was_sent'] ? 'connected' : ( $cb_step['due'] ? 'unknown' : '' ); ?>" style="font-size: 11px; margin-right: 4px;<?php echo ! $cb_step['was_sent'] && ! $cb_step['due'] ? ' background:#f3f4f6; color:#6b7280;' : ''; ?>">
                                            <?php
                                            printf(
                                                /* translators: %d: step number */
                                                esc_html__( 'Step %d', 'wc-bouncer-whatsapp' ),
                                                (int) $cb_step['step']
                                            );
                                            echo $cb_step['was_sent']
                                                ? ' — ' . esc_html__( 'Sent', 'wc-bouncer-whatsapp' )
                                                : ( $cb_step['due'] ? ' — ' . esc_html__( 'Due', 'wc-bouncer-whatsapp' ) : '' );
                                            ?>
                                        </span>
                                    <?php endforeach; ?>
                                    <?php if ( $cartbounty_pipeline['enabled'] && $cb_cart['due_any'] ) : ?>
                                        <span class="bouncer-status-badge connected" style="font-size: 11px;">
                                            <?php esc_html_e( 'Sends next check', 'wc-bouncer-whatsapp' ); ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php foreach ( $cb_cart['steps'] as $cb_step ) :
                                        $cb_confirm = sprintf(
                                            $cb_step['was_sent']
                                                /* translators: 1: step number, 2: phone number */
                                                ? __( 'Step %1$d was already sent to %2$s. Send it again?', 'wc-bouncer-whatsapp' )
                                                /* translators: 1: step number, 2: phone number */
                                                : __( 'Send Step %1$d to %2$s now?', 'wc-bouncer-whatsapp' ),
                                            (int) $cb_step['step'],
                                            $cb_cart['phone']
                                        );
                                        ?>
                                        <form method="post" class="bouncer-send-cart-step" data-confirm="<?php echo esc_attr( $cb_confirm ); ?>" style="margin: 2px 0;">
                                            <?php wp_nonce_field( 'wc_bouncer_send_cart_step', '_wpnonce', true ); ?>
                                            <input type="hidden" name="wc_bouncer_abandoned_action" value="send_cart_step" />
                                            <input type="hidden" name="cart_id" value="<?php echo esc_attr( (string) $cb_cart['id'] ); ?>" />
                                            <input type="hidden" name="step" value="<?php echo esc_attr( (string) $cb_step['step'] ); ?>" />
                                            <button type="submit" class="bouncer-btn bouncer-btn-secondary bouncer-btn-sm">
                                                <?php
                                                echo esc_html(
                                                    sprintf(
                                                        /* translators: %d: step number */
                                                        $cb_step['was_sent'] ? __( 'Resend Step %d', 'wc-bouncer-whatsapp' ) : __( 'Send Step %d', 'wc-bouncer-whatsapp' ),
                                                        (int) $cb_step['step']
                                                    )
                                                );
                                                ?>
                                            </button>
                                        </form>
                                    <?php endforeach; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <p class="bouncer-form-description" style="margin-top: 12px;">
            <?php
            $logs_link = sprintf(
                '<a href="%s">%s</a>',
                esc_url( add_query_arg( 'type', 'message', admin_url( 'admin.php?page=wc-bouncer-whatsapp-logs' ) ) ),
                esc_html__( 'Logs → Messages', 'wc-bouncer-whatsapp' )
            );
            /* translators: %s: link to the filtered logs page */
            printf(
                wp_kses( __( 'WhatsApp delivery history is available in %s.', 'wc-bouncer-whatsapp' ), [ 'a' => [ 'href' => [] ] ] ),
                $logs_link // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already escaped.
            );
            ?>
        </p>

    </div>

    <!-- Check Now Tab -->
    <div id="sweep" class="bouncer-tab-content <?php echo 'sweep' === $active_tab ? 'active' : ''; ?>">
        <div class="bouncer-card">
            <div class="bouncer-card-header">
                <h3 class="bouncer-card-title">
                    <span class="dashicons dashicons-update"></span>
                    <?php esc_html_e( 'Check Now', 'wc-bouncer-whatsapp' ); ?>
                </h3>
            </div>
            <div class="bouncer-card-body">
                <p class="bouncer-form-description" style="margin: 0 0 16px 0;">
                    <?php esc_html_e( 'Run one check immediately. Preview lists candidates without sending webhooks or marking orders as notified.', 'wc-bouncer-whatsapp' ); ?>
                </p>

                <div class="bouncer-inline-row" style="gap: 8px;">
                    <form method="post" style="display: inline;">
                        <?php wp_nonce_field( 'wc_bouncer_abandoned_sweep' ); ?>
                        <input type="hidden" name="wc_bouncer_abandoned_action" value="dry_run" />
                        <button type="submit" class="bouncer-btn bouncer-btn-secondary">
                            <span class="dashicons dashicons-search"></span>
                            <?php esc_html_e( 'Preview', 'wc-bouncer-whatsapp' ); ?>
                        </button>
                    </form>

                    <form method="post" style="display: inline;">
                        <?php wp_nonce_field( 'wc_bouncer_abandoned_sweep' ); ?>
                        <input type="hidden" name="wc_bouncer_abandoned_action" value="run_sweep" />
                        <button type="submit" class="bouncer-btn bouncer-btn-primary">
                            <span class="dashicons dashicons-controls-play"></span>
                            <?php esc_html_e( 'Check now', 'wc-bouncer-whatsapp' ); ?>
                        </button>
                    </form>
                </div>

                <?php if ( $sweep_result && ! $cartbounty_pipeline['available'] ) :
                    $result = $sweep_result['result'];
                    $dry    = ! empty( $sweep_result['dry_run'] );
                    ?>
                    <div style="margin-top: 20px;">
                        <?php if ( ! empty( $result['skipped'] ) ) : ?>
                            <div class="bouncer-alert bouncer-alert-info" style="margin: 0;">
                                <span class="dashicons dashicons-info"></span>
                                <div class="bouncer-alert-content">
                                    <?php esc_html_e( 'Skipped:', 'wc-bouncer-whatsapp' ); ?>
                                    <code><?php echo esc_html( $result['skipped'] ); ?></code>
                                </div>
                            </div>
                        <?php else : ?>
                            <div class="bouncer-section-title" style="margin-bottom: 8px;">
                                <?php echo $dry
                                    ? esc_html__( 'Candidates found per status', 'wc-bouncer-whatsapp' )
                                    : esc_html__( 'Notified per status', 'wc-bouncer-whatsapp' ); ?>
                            </div>
                            <table class="bouncer-table">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e( 'Status', 'wc-bouncer-whatsapp' ); ?></th>
                                        <th style="width: 220px;"><?php esc_html_e( 'Count', 'wc-bouncer-whatsapp' ); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ( $statuses as $status => $label ) :
                                        $count = (int) ( $result['notified'][ $status ] ?? 0 );
                                        $errs  = (int) ( $result['errors'][ $status ] ?? 0 );
                                        ?>
                                        <tr>
                                            <td><?php echo esc_html( $label ); ?></td>
                                            <td>
                                                <strong><?php echo esc_html( (string) $count ); ?></strong>
                                                <?php if ( ! $dry && $errs > 0 ) : ?>
                                                    <span style="color: #b91c1c; margin-left: 8px;">
                                                        (<?php
                                                        printf(
                                                            /* translators: %d: error count */
                                                            esc_html( _n( '%d error', '%d errors', $errs, 'wc-bouncer-whatsapp' ) ),
                                                            $errs
                                                        );
                                                        ?>)
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>

                    <?php endif; ?>
                    <?php
                    $cb_result   = $sweep_result['cartbounty_result'] ?? null;
                    $cb_rows     = $sweep_result['cartbounty_carts'] ?? [];
                    if ( $cb_result ) :
                        $dry        = ! empty( $sweep_result['dry_run'] );
                        $cb_skipped = ! empty( $cb_result['skipped'] ) ? $cb_result['skipped'] : '';
                        ?>
                        <div class="bouncer-divider" style="margin: 20px 0;"></div>
                        <div class="bouncer-section-title" style="margin-bottom: 8px;">
                            <?php esc_html_e( 'CartBounty Abandoned Carts', 'wc-bouncer-whatsapp' ); ?>
                        </div>

                        <?php if ( '' !== $cb_skipped ) : ?>
                            <div class="bouncer-alert bouncer-alert-info" style="margin: 0;">
                                <span class="dashicons dashicons-info"></span>
                                <div class="bouncer-alert-content">
                                    <?php
                                    $cb_messages = [
                                        'disabled'             => __( 'CartBounty integration is disabled. Enable it in Integrations tab.', 'wc-bouncer-whatsapp' ),
                                        'cartbounty_unavailable' => __( 'CartBounty table not found. Install and activate CartBounty plugin.', 'wc-bouncer-whatsapp' ),
                                        'missing_api_key'      => __( 'Bouncer API key is not configured.', 'wc-bouncer-whatsapp' ),
                                    ];
                                    echo esc_html( $cb_messages[ $cb_skipped ] ?? $cb_skipped );
                                    ?>
                                </div>
                            </div>
                        <?php elseif ( ! empty( $cb_rows ) ) : ?>
                            <table class="bouncer-table">
                                <thead>
                                    <tr>
                                        <th style="width: 60px;">ID</th>
                                        <th><?php esc_html_e( 'Customer', 'wc-bouncer-whatsapp' ); ?></th>
                                        <th><?php esc_html_e( 'Phone', 'wc-bouncer-whatsapp' ); ?></th>
                                        <th style="width: 80px;"><?php esc_html_e( 'Step', 'wc-bouncer-whatsapp' ); ?></th>
                                        <th><?php esc_html_e( 'Cart Total', 'wc-bouncer-whatsapp' ); ?></th>
                                        <th><?php esc_html_e( 'Abandoned', 'wc-bouncer-whatsapp' ); ?></th>
                                        <th style="width: 100px;"><?php esc_html_e( 'Status', 'wc-bouncer-whatsapp' ); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ( $cb_rows as $cb_cart ) :
                                        $cb_outcome = (string) ( $cb_cart['outcome'] ?? '' );
                                        ?>
                                        <tr>
                                            <td>#<?php echo esc_html( (string) $cb_cart['id'] ); ?></td>
                                            <td><?php echo esc_html( $cb_cart['name'] ?: '—' ); ?></td>
                                            <td><?php echo esc_html( $cb_cart['phone'] ?: '—' ); ?></td>
                                            <td><?php echo esc_html( (string) $cb_cart['step'] ); ?></td>
                                            <td><?php echo esc_html( $cb_cart['cart_total'] . ' ' . $cb_cart['currency'] ); ?></td>
                                            <td><?php echo esc_html( $cb_cart['time'] ); ?></td>
                                            <td>
                                                <?php if ( $dry ) : ?>
                                                    <span class="bouncer-status-badge" style="font-size: 11px; background: #fef3c7; color: #92400e;">
                                                        <?php esc_html_e( 'Candidate', 'wc-bouncer-whatsapp' ); ?>
                                                    </span>
                                                <?php elseif ( 'sent' === $cb_outcome ) : ?>
                                                    <span class="bouncer-status-badge" style="font-size: 11px; background: #d1fae5; color: #065f46;">
                                                        <?php esc_html_e( 'Sent', 'wc-bouncer-whatsapp' ); ?>
                                                    </span>
                                                <?php elseif ( 'failed' === $cb_outcome ) : ?>
                                                    <span class="bouncer-status-badge" style="font-size: 11px; background: #fee2e2; color: #991b1b;">
                                                        <?php esc_html_e( 'Error', 'wc-bouncer-whatsapp' ); ?>
                                                    </span>
                                                <?php else : ?>
                                                    <span class="bouncer-status-badge" style="font-size: 11px; background: #f3f4f6; color: #6b7280;">
                                                        <?php esc_html_e( 'Skipped', 'wc-bouncer-whatsapp' ); ?>
                                                    </span>
                                                    <div class="bouncer-form-description" style="margin: 4px 0 0 0;"><?php echo esc_html( $cb_skip_reasons[ $cb_outcome ] ?? $cb_outcome ); ?></div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else : ?>
                            <div class="bouncer-alert bouncer-alert-info" style="margin: 0;">
                                <span class="dashicons dashicons-info"></span>
                                <div class="bouncer-alert-content">
                                    <?php echo $dry
                                        ? esc_html__( 'No CartBounty carts due for WhatsApp messages.', 'wc-bouncer-whatsapp' )
                                        : esc_html__( 'No CartBounty carts were sent (none due or already sent).', 'wc-bouncer-whatsapp' ); ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
            </div>
        </div>
    </div>
    <div id="test" class="bouncer-tab-content <?php echo 'test' === $active_tab ? 'active' : ''; ?>">
        <div class="bouncer-card">
            <div class="bouncer-card-header">
                <h3 class="bouncer-card-title">
                    <span class="dashicons dashicons-email-alt"></span>
                    <?php esc_html_e( 'Send Test Webhook', 'wc-bouncer-whatsapp' ); ?>
                </h3>
            </div>
            <div class="bouncer-card-body">
                <p class="bouncer-form-description" style="margin: 0 0 16px 0;">
                    <?php esc_html_e( 'Send a one-off abandoned webhook for a specific order. The order will still be picked up on the next scheduled check.', 'wc-bouncer-whatsapp' ); ?>
                </p>

                <form method="post">
                    <?php wp_nonce_field( 'wc_bouncer_abandoned_test' ); ?>
                    <input type="hidden" name="wc_bouncer_abandoned_action" value="send_test" />

                    <div class="bouncer-form-row">
                        <div class="bouncer-form-group">
                            <label class="bouncer-form-label" for="test_order_id">
                                <?php esc_html_e( 'Order ID', 'wc-bouncer-whatsapp' ); ?>
                            </label>
                            <input
                                type="number"
                                id="test_order_id"
                                name="test_order_id"
                                min="0"
                                class="bouncer-form-input"
                                value="0"
                                placeholder="0"
                            />
                            <p class="bouncer-form-description">
                                <?php esc_html_e( 'Use 0 to pick the most recent order in the selected status.', 'wc-bouncer-whatsapp' ); ?>
                            </p>
                        </div>

                        <div class="bouncer-form-group">
                            <label class="bouncer-form-label" for="test_status">
                                <?php esc_html_e( 'Event', 'wc-bouncer-whatsapp' ); ?>
                            </label>
                            <select id="test_status" name="test_status" class="bouncer-form-select">
                                <?php foreach ( $statuses as $status => $label ) : ?>
                                    <option value="<?php echo esc_attr( $status ); ?>">
                                        <?php echo esc_html( sprintf( '%s — abandoned.%s', $label, AbandonedWebhookDispatcher::STATUS_EVENT_MAP[ $status ] ) ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <button type="submit" class="bouncer-btn bouncer-btn-primary">
                        <span class="dashicons dashicons-migrate"></span>
                        <?php esc_html_e( 'Send test webhook', 'wc-bouncer-whatsapp' ); ?>
                    </button>
                </form>

                <?php if ( $test_result ) :
                    $is_success = ! empty( $test_result['success'] );
                    ?>
                    <div style="margin-top: 20px;">
                        <div class="bouncer-alert bouncer-alert-<?php echo $is_success ? 'success' : 'error'; ?>" style="margin: 0;">
                            <span class="dashicons <?php echo $is_success ? 'dashicons-yes-alt' : 'dashicons-dismiss'; ?>"></span>
                            <div class="bouncer-alert-content">
                                <div class="bouncer-alert-title">
                                    <?php
                                    if ( $is_success ) {
                                        esc_html_e( 'Webhook delivered', 'wc-bouncer-whatsapp' );
                                    } else {
                                        esc_html_e( 'Webhook failed', 'wc-bouncer-whatsapp' );
                                    }
                                    ?>
                                </div>
                                <div>
                                    <?php esc_html_e( 'HTTP', 'wc-bouncer-whatsapp' ); ?>
                                    <strong><?php echo (int) $test_result['code']; ?></strong>
                                    <?php if ( ! empty( $test_result['event_slug'] ) ) : ?>
                                        — <code>order.abandoned.<?php echo esc_html( $test_result['event_slug'] ); ?></code>
                                    <?php endif; ?>
                                    <?php if ( ! empty( $test_result['order_id'] ) ) : ?>
                                        — <?php esc_html_e( 'Order', 'wc-bouncer-whatsapp' ); ?> #<?php echo (int) $test_result['order_id']; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <?php if ( ! empty( $test_result['body'] ) ) : ?>
                            <div class="bouncer-response-box"><?php echo esc_html( $test_result['body'] ); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var tabs = document.querySelectorAll('.bouncer-admin-wrap .bouncer-tab');
        var contents = document.querySelectorAll('.bouncer-admin-wrap .bouncer-tab-content');

        function activate(slug) {
            tabs.forEach(function(t) {
                t.classList.toggle('active', t.getAttribute('data-tab') === slug);
            });
            contents.forEach(function(c) {
                c.classList.toggle('active', c.id === slug);
            });
        }

        tabs.forEach(function(t) {
            t.addEventListener('click', function(e) {
                e.preventDefault();
                var slug = this.getAttribute('data-tab');
                activate(slug);
                if (history.replaceState) {
                    history.replaceState(null, null, '#' + slug);
                }
            });
        });

        // Manual sends message a real customer: confirm first, then block double clicks.
        document.querySelectorAll('.bouncer-send-cart-step').forEach(function(form) {
            form.addEventListener('submit', function(e) {
                if (!window.confirm(form.getAttribute('data-confirm'))) {
                    e.preventDefault();
                    return;
                }
                form.querySelector('button').disabled = true;
            });
        });

        // Honor URL hash on load.
        if (window.location.hash) {
            var hash = window.location.hash.substring(1);
            if (document.getElementById(hash)) {
                activate(hash);
            }
        }
    })();
    </script>
</div>
