<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * @var WP_User $user
 * @var object $account
 * @var array $transactions
 */

$balance = (int) $account->points_balance;
$expiring_this_year = (int) $account->points_expiring_this_year;
$expiring_next_year = (int) $account->points_expiring_next_year;
?>

<div class="wrap">

    <h1 class="wp-heading-inline">
        <?php
        echo esc_html(
            sprintf(
                __('Loyalty Points — %s', 'candy-nail-core'),
                $user->display_name
            )
        );
        ?>
    </h1>

    <a
        href="<?php echo esc_url(
            admin_url('admin.php?page=cn-loyalty-points')
        ); ?>"
        class="page-title-action"
    >
        <?php echo esc_html__('Back to Customers', 'candy-nail-core'); ?>
    </a>

    <hr class="wp-header-end" style="margin-bottom:20px;">

    <?php CN_Loyalty_Admin::render_notice(); ?>

    <!-- Customer Information -->
    <div class="postbox">
        <div class="postbox-header" style="padding-left:12px; padding-right:12px;">
            <h2 class="hndle">
                <?php echo esc_html__('Customer Information', 'candy-nail-core'); ?>
            </h2>
        </div>

        <div class="inside">

            <p>
                <strong>
                    <?php echo esc_html__('Name:', 'candy-nail-core'); ?>
                </strong>

                <?php echo esc_html($user->display_name); ?>
            </p>

            <p>
                <strong>
                    <?php echo esc_html__('Email:', 'candy-nail-core'); ?>
                </strong>

                <?php echo esc_html($user->user_email); ?>
            </p>

        </div>
    </div>

    <!-- Points Summary -->
    <div
        style="
            display:grid;
            grid-template-columns:repeat(3, minmax(0, 1fr));
            gap:20px;
            margin:20px 0;
        "
    >

        <div class="postbox" style="margin:0;">
            <div class="inside">

                <p
                    style="
                        margin:0 0 6px;
                        color:#646970;
                    "
                >
                    <?php
                    echo esc_html__(
                        'Available Points',
                        'candy-nail-core'
                    );
                    ?>
                </p>

                <strong
                    style="
                        font-size:24px;
                    "
                >
                    <?php
                    echo esc_html(
                        number_format_i18n($balance)
                    );
                    ?>
                </strong>

            </div>
        </div>

        <div class="postbox" style="margin:0;">
            <div class="inside">

                <p
                    style="
                        margin:0 0 6px;
                        color:#646970;
                    "
                >
                    <?php
                    echo esc_html__(
                        'Expiring This Year',
                        'candy-nail-core'
                    );
                    ?>
                </p>

                <strong
                    style="
                        font-size:24px;
                    "
                >
                    <?php
                    echo esc_html(
                        number_format_i18n(
                            $expiring_this_year
                        )
                    );
                    ?>
                </strong>

            </div>
        </div>

        <div class="postbox" style="margin:0;">
            <div class="inside">

                <p
                    style="
                        margin:0 0 6px;
                        color:#646970;
                    "
                >
                    <?php
                    echo esc_html__(
                        'Expiring Next Year',
                        'candy-nail-core'
                    );
                    ?>
                </p>

                <strong
                    style="
                        font-size:24px;
                    "
                >
                    <?php
                    echo esc_html(
                        number_format_i18n(
                            $expiring_next_year
                        )
                    );
                    ?>
                </strong>

            </div>
        </div>

    </div>

    <!-- Main Content -->
    <div
        style="
            display:grid;
            grid-template-columns:repeat(3, minmax(0, 1fr));
            gap:20px;
            align-items:start;
        "
    >

        <!-- Adjust Points -->
        <div class="postbox" style="margin:0;">

            <div class="postbox-header" style="padding-left:12px; padding-right:12px;">
                <h2 class="hndle">
                    <?php
                    echo esc_html__(
                        'Adjust Points',
                        'candy-nail-core'
                    );
                    ?>
                </h2>
            </div>

            <div class="inside">

                <form
                    method="post"
                    action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                >

                    <input
                        type="hidden"
                        name="action"
                        value="cn_loyalty_adjust_points"
                    >

                    <input
                        type="hidden"
                        name="user_id"
                        value="<?php echo esc_attr($user->ID); ?>"
                    >

                    <?php wp_nonce_field('cn_loyalty_adjust_points'); ?>

                    <table class="form-table" role="presentation">

                        <tr>
                            <th scope="row">
                                <label for="adjustment_action">
                                    <?php
                                    echo esc_html__(
                                        'Action',
                                        'candy-nail-core'
                                    );
                                    ?>
                                </label>
                            </th>

                            <td>
                                <select
                                    name="adjustment_action"
                                    id="adjustment_action"
                                    class="regular-text"
                                >
                                    <option value="add">
                                        <?php
                                        echo esc_html__(
                                            'Add Points',
                                            'candy-nail-core'
                                        );
                                        ?>
                                    </option>

                                    <option value="remove">
                                        <?php
                                        echo esc_html__(
                                            'Remove Points',
                                            'candy-nail-core'
                                        );
                                        ?>
                                    </option>
                                </select>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="points">
                                    <?php
                                    echo esc_html__(
                                        'Points',
                                        'candy-nail-core'
                                    );
                                    ?>
                                </label>
                            </th>

                            <td>
                                <input
                                    type="number"
                                    name="points"
                                    id="points"
                                    class="regular-text"
                                    min="1"
                                    step="1"
                                    required
                                >
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="notes">
                                    <?php
                                    echo esc_html__(
                                        'Reason',
                                        'candy-nail-core'
                                    );
                                    ?>
                                </label>
                            </th>

                            <td>
                                <textarea
                                    name="notes"
                                    id="notes"
                                    class="large-text"
                                    rows="4"
                                ></textarea>

                                <p class="description">
                                    <?php
                                    echo esc_html__(
                                        'Optional. Add a note explaining the adjustment.',
                                        'candy-nail-core'
                                    );
                                    ?>
                                </p>
                            </td>
                        </tr>

                    </table>

                    <?php submit_button(
                        __('Save Adjustment', 'candy-nail-core'),
                        'primary',
                        'submit',
                        false
                    ); ?>

                </form>

            </div>

        </div>

        <!-- Transaction History -->
        <div class="postbox" style="margin:0;grid-column:span 2;">

            <div class="postbox-header" style="padding-left:12px; padding-right:12px;">
                <h2 class="hndle">
                    <?php
                    echo esc_html__(
                        'Transaction History',
                        'candy-nail-core'
                    );
                    ?>
                </h2>
            </div>

            <div class="inside" style="padding:0;">

                <table class="wp-list-table widefat fixed striped">

                    <thead>
                        <tr>

                            <th>
                                <?php
                                echo esc_html__(
                                    'Date',
                                    'candy-nail-core'
                                );
                                ?>
                            </th>

                            <th>
                                <?php
                                echo esc_html__(
                                    'Type',
                                    'candy-nail-core'
                                );
                                ?>
                            </th>

                            <th>
                                <?php
                                echo esc_html__(
                                    'Points',
                                    'candy-nail-core'
                                );
                                ?>
                            </th>

                            <th>
                                <?php
                                echo esc_html__(
                                    'Reference',
                                    'candy-nail-core'
                                );
                                ?>
                            </th>

                            <th>
                                <?php
                                echo esc_html__(
                                    'Notes',
                                    'candy-nail-core'
                                );
                                ?>
                            </th>

                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($transactions)) : ?>

                            <tr>
                                <td colspan="5">
                                    <?php
                                    echo esc_html__(
                                        'No transactions found.',
                                        'candy-nail-core'
                                    );
                                    ?>
                                </td>
                            </tr>

                        <?php else : ?>

                            <?php foreach ($transactions as $transaction) : ?>

                                <?php
                                $date = DateTimeImmutable::createFromFormat(
                                    'Y-m-d H:i:s',
                                    $transaction->created_at,
                                    wp_timezone()
                                );
                                ?>

                                <tr>

                                    <td>
                                        <?php
                                        echo esc_html(
                                            $date
                                                ? $date->format(
                                                    get_option('date_format')
                                                )
                                                : ''
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo esc_html(
                                            $transaction->type
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <?php
                                        $transaction_points =
                                            (int) $transaction->points;

                                        echo esc_html(
                                            ($transaction_points >= 0 ? '+' : '') .
                                            number_format_i18n(
                                                $transaction_points
                                            )
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo esc_html(
                                            $transaction->reference
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo esc_html(
                                            $transaction->notes
                                        );
                                        ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>