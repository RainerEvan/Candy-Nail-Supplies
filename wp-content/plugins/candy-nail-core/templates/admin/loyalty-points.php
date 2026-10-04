<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * @var array  $customers
 * @var string $search
 * @var int    $page
 * @var int    $per_page
 * @var int    $total_customers
 * @var int    $total_pages
 */
?>

<div class="wrap">

    <h1 class="wp-heading-inline">
        <?php echo esc_html__('Loyalty Points', 'candy-nail-core'); ?>
    </h1>

    <hr class="wp-header-end">

    <form method="get">
        <input
            type="hidden"
            name="page"
            value="cn-loyalty-points">

        <p class="search-box">

            <label
                class="screen-reader-text"
                for="cn-loyalty-search">
                <?php
                echo esc_html__(
                    'Search customers:',
                    'candy-nail-core'
                );
                ?>
            </label>

            <input
                type="search"
                id="cn-loyalty-search"
                name="s"
                value="<?php echo esc_attr($search); ?>">

            <button
                type="submit"
                class="button">
                <?php
                echo esc_html__(
                    'Search Customers',
                    'candy-nail-core'
                );
                ?>
            </button>

            <?php if ($search !== '') : ?>

                <a
                    href="<?php echo esc_url(
                                add_query_arg(
                                    [
                                        'page' => 'cn-loyalty-points',
                                    ],
                                    admin_url('admin.php')
                                )
                            ); ?>"
                    class="button">
                    <?php
                    echo esc_html__(
                        'Clear Search',
                        'candy-nail-core'
                    );
                    ?>
                </a>

            <?php endif; ?>

        </p>
    </form>

    <?php CN_Loyalty_Admin::render_notice(); ?>

    <div class="tablenav top">

        <div class="alignleft actions">

            <span class="displaying-num">
                <?php
                printf(
                    esc_html(
                        _n(
                            '%s customer',
                            '%s customers',
                            $total_customers,
                            'candy-nail-core'
                        )
                    ),
                    number_format_i18n($total_customers)
                );
                ?>
            </span>

        </div>

    </div>

    <table class="wp-list-table widefat fixed striped">

        <thead>
            <tr>
                <th>
                    <?php echo esc_html__('Customer', 'candy-nail-core'); ?>
                </th>

                <th>
                    <?php echo esc_html__('Email', 'candy-nail-core'); ?>
                </th>

                <th>
                    <?php echo esc_html__('Available Points', 'candy-nail-core'); ?>
                </th>

                <th>
                    <?php echo esc_html__('Expiring This Year', 'candy-nail-core'); ?>
                </th>

                <th>
                    <?php echo esc_html__('Expiring Next Year', 'candy-nail-core'); ?>
                </th>

                <th>
                    <?php echo esc_html__('Manage', 'candy-nail-core'); ?>
                </th>
            </tr>
        </thead>

        <tbody>

            <?php if (empty($customers)) : ?>

                <tr>
                    <td colspan="6">
                        <?php
                        echo esc_html__(
                            'No loyalty accounts found.',
                            'candy-nail-core'
                        );
                        ?>
                    </td>
                </tr>

            <?php else : ?>

                <?php foreach ($customers as $customer) : ?>

                    <tr>

                        <td>
                            <strong>
                                <?php
                                echo esc_html(
                                    $customer->display_name
                                );
                                ?>
                            </strong>
                        </td>

                        <td>
                            <?php
                            echo esc_html(
                                $customer->user_email
                            );
                            ?>
                        </td>

                        <td>
                            <strong>
                                <?php
                                echo esc_html(
                                    number_format_i18n(
                                        (int) $customer->points_balance
                                    )
                                );
                                ?>
                            </strong>
                        </td>

                        <td>
                            <?php
                            echo esc_html(
                                number_format_i18n(
                                    (int) $customer->points_expiring_this_year
                                )
                            );
                            ?>
                        </td>

                        <td>
                            <?php
                            echo esc_html(
                                number_format_i18n(
                                    (int) $customer->points_expiring_next_year
                                )
                            );
                            ?>
                        </td>

                        <td>
                            <a
                                href="<?php echo esc_url(
                                            add_query_arg(
                                                [
                                                    'page' => 'cn-loyalty-points',
                                                    'customer_id' => (int) $customer->user_id,
                                                ],
                                                admin_url('admin.php')
                                            )
                                        ); ?>"
                                class="button">
                                <?php
                                echo esc_html__(
                                    'Manage',
                                    'candy-nail-core'
                                );
                                ?>
                            </a>
                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php endif; ?>

        </tbody>

    </table>

    <?php if ($total_pages > 1) : ?>

        <div class="tablenav bottom">

            <div class="tablenav-pages">

                <?php
                echo wp_kses_post(
                    paginate_links(
                        [
                            'base' => add_query_arg(
                                [
                                    'page' => 'cn-loyalty-points',
                                    's' => $search,
                                    'paged' => '%#%',
                                ],
                                admin_url('admin.php')
                            ),
                            'format' => '',
                            'current' => $page,
                            'total' => $total_pages,
                            'prev_text' => __('&laquo;', 'candy-nail-core'),
                            'next_text' => __('&raquo;', 'candy-nail-core'),
                        ]
                    )
                );
                ?>

            </div>

        </div>

    <?php endif; ?>

</div>