<?php

if (!defined('ABSPATH')) {
    exit;
}

class CN_Loyalty_Admin
{
    private const MENU_SLUG = 'cn-loyalty-points';

    public static function init()
    {
        add_action(
            'admin_menu',
            [self::class, 'register_menu']
        );

        add_action(
            'admin_post_cn_loyalty_adjust_points',
            [self::class, 'handle_adjust_points']
        );
    }

    public static function register_menu()
    {
        add_menu_page(
            __('Loyalty Points', 'candy-nail-core'),
            __('Loyalty Points', 'candy-nail-core'),
            'manage_woocommerce',
            self::MENU_SLUG,
            [self::class, 'render_page'],
            'dashicons-star-filled',
            56
        );
    }

    public static function render_page()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(
                esc_html__(
                    'You do not have permission to access this page.',
                    'candy-nail-core'
                )
            );
        }

        $customer_id = isset($_GET['customer_id'])
            ? absint($_GET['customer_id'])
            : 0;

        if ($customer_id > 0) {
            self::render_customer_page($customer_id);

            return;
        }

        self::render_customer_list();
    }

    private static function render_customer_list()
    {
        $search = isset($_GET['s'])
            ? sanitize_text_field(wp_unslash($_GET['s']))
            : '';

        $page = isset($_GET['paged'])
            ? max(1, absint($_GET['paged']))
            : 1;

        $per_page = 20;

        $customers = self::get_customers(
            $search,
            $page,
            $per_page
        );

        $total_customers = self::count_customers($search);

        $total_pages = (int) ceil(
            $total_customers / $per_page
        );

        include CN_CORE_PATH . 'templates/admin/loyalty-points.php';
    }

    private static function render_customer_page($user_id)
    {
        $user = get_user_by('id', $user_id);

        if (!$user) {
            wp_die(
                esc_html__(
                    'Customer not found.',
                    'candy-nail-core'
                )
            );
        }

        $account = self::get_account($user_id);

        if (!$account) {
            wp_die(
                esc_html__(
                    'Loyalty account not found.',
                    'candy-nail-core'
                )
            );
        }

        $transactions = CN_Loyalty_Manager::get_transactions($user_id);

        include CN_CORE_PATH . 'templates/admin/loyalty-customer.php';
    }

    private static function get_customers(
        $search = '',
        $page = 1,
        $per_page = 20
    ) {
        global $wpdb;

        $accounts_table = CN_DB::loyalty_accounts_table();
        $users_table = $wpdb->users;

        $search = trim($search);
        $page = max(1, absint($page));
        $per_page = max(1, absint($per_page));
        $offset = ($page - 1) * $per_page;

        $where = '';
        $params = [];

        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';

            $where = "
            WHERE (
                u.display_name LIKE %s
                OR u.user_email LIKE %s
                OR u.user_login LIKE %s
            )
        ";

            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $params[] = $per_page;
        $params[] = $offset;

        $sql = "
            SELECT
                a.user_id,
                a.points_balance,
                a.points_expiring_this_year,
                a.points_expiring_next_year,
                u.display_name,
                u.user_email
            FROM {$accounts_table} a
            INNER JOIN {$users_table} u
                ON u.ID = a.user_id
            {$where}
            ORDER BY u.display_name ASC
            LIMIT %d OFFSET %d
        ";

        return $wpdb->get_results(
            $wpdb->prepare($sql, $params)
        );
    }

    private static function count_customers($search = '')
    {
        global $wpdb;

        $accounts_table = CN_DB::loyalty_accounts_table();
        $users_table = $wpdb->users;

        $search = trim($search);

        if ($search === '') {
            return (int) $wpdb->get_var(
                "
            SELECT COUNT(*)
            FROM {$accounts_table} a
            INNER JOIN {$users_table} u
                ON u.ID = a.user_id
            "
            );
        }

        $like = '%' . $wpdb->esc_like($search) . '%';

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "
            SELECT COUNT(*)
            FROM {$accounts_table} a
            INNER JOIN {$users_table} u
                ON u.ID = a.user_id
            WHERE
                u.display_name LIKE %s
                OR u.user_email LIKE %s
                OR u.user_login LIKE %s
            ",
                $like,
                $like,
                $like
            )
        );
    }

    private static function get_account($user_id)
    {
        global $wpdb;

        $accounts_table = CN_DB::loyalty_accounts_table();

        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$accounts_table}
                 WHERE user_id = %d
                 LIMIT 1",
                $user_id
            )
        );
    }

    public static function handle_adjust_points()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(
                esc_html__(
                    'You do not have permission to perform this action.',
                    'candy-nail-core'
                )
            );
        }

        check_admin_referer('cn_loyalty_adjust_points');

        $user_id = isset($_POST['user_id'])
            ? absint($_POST['user_id'])
            : 0;

        $action = isset($_POST['adjustment_action'])
            ? sanitize_key($_POST['adjustment_action'])
            : '';

        $points = isset($_POST['points'])
            ? absint($_POST['points'])
            : 0;

        $notes = isset($_POST['notes'])
            ? sanitize_textarea_field($_POST['notes'])
            : '';

        if (!$user_id || !$points) {
            self::redirect_customer(
                $user_id,
                'error',
                __(
                    'Please enter a valid points amount.',
                    'candy-nail-core'
                )
            );
        }

        if (!in_array($action, ['add', 'remove'], true)) {
            self::redirect_customer(
                $user_id,
                'error',
                __(
                    'Invalid points adjustment.',
                    'candy-nail-core'
                )
            );
        }

        $user = get_user_by('id', $user_id);

        if (!$user) {
            self::redirect_customer(
                $user_id,
                'error',
                __(
                    'Customer not found.',
                    'candy-nail-core'
                )
            );
        }

        $reference = sprintf(
            'ADMIN-%d-%s',
            get_current_user_id(),
            wp_generate_uuid4()
        );

        $transaction_notes = $notes !== ''
            ? $notes
            : (
                $action === 'add'
                ? __(
                    'Manual points added by admin.',
                    'candy-nail-core'
                )
                : __(
                    'Manual points removed by admin.',
                    'candy-nail-core'
                )
            );

        if ($action === 'add') {
            $result = CN_Loyalty_Manager::add_admin_points(
                $user_id,
                $points,
                $reference,
                $transaction_notes
            );
        } else {
            $result = CN_Loyalty_Manager::remove_admin_points(
                $user_id,
                $points,
                $reference,
                $transaction_notes
            );
        }

        if (!$result) {
            self::redirect_customer(
                $user_id,
                'error',
                $action === 'add'
                    ? __(
                        'Unable to add loyalty points.',
                        'candy-nail-core'
                    )
                    : __(
                        'Unable to remove loyalty points. Please check the available balance.',
                        'candy-nail-core'
                    )
            );
        }

        self::redirect_customer(
            $user_id,
            'success',
            $action === 'add'
                ? __(
                    'Points added successfully.',
                    'candy-nail-core'
                )
                : __(
                    'Points removed successfully.',
                    'candy-nail-core'
                )
        );
    }

    private static function redirect_customer(
        $user_id,
        $type,
        $message
    ) {
        $url = add_query_arg(
            [
                'page'        => self::MENU_SLUG,
                'customer_id' => absint($user_id),
                'cn_notice'   => $type,
                'cn_message'  => rawurlencode($message),
            ],
            admin_url('admin.php')
        );

        wp_safe_redirect($url);

        exit;
    }

    public static function render_notice()
    {
        if (
            empty($_GET['cn_notice']) ||
            empty($_GET['cn_message'])
        ) {
            return;
        }

        $type = sanitize_key($_GET['cn_notice']);

        if (!in_array($type, ['success', 'error'], true)) {
            return;
        }

        $message = sanitize_text_field(
            wp_unslash($_GET['cn_message'])
        );

        printf(
            '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
            esc_attr($type),
            esc_html($message)
        );
    }
}
