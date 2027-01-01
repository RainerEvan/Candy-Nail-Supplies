<?php

if (!defined('ABSPATH')) {
    exit;
}

class CN_Loyalty_Expiration
{
    const CRON_HOOK = 'cn_loyalty_daily_expiration';

    public static function init()
    {
        add_action(
            self::CRON_HOOK,
            [self::class, 'run']
        );
    }

    /**
     * Process the yearly expiration/rollover during January.
     *
     * WP-Cron may run more than once during January, but the yearly
     * option prevents duplicate processing.
     */
    public static function run()
    {
        global $wpdb;

        $year  = (int) current_time('Y');
        $expiration_year = $year - 1;
        $month = (int) current_time('n');

        // Run only in January, according to the WordPress site timezone.
        if ($month !== 1) {
            error_log('Candy Nail Loyalty Expiration: skipped; not January in WordPress timezone.');
            return false;
        }

        // Prevent overlapping executions (e.g. manual run + server cron).
        $lock_name = 'cn_loyalty_expiration_' . get_current_blog_id();
        $lock_acquired = (int) $wpdb->get_var(
            $wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock_name)
        );

        if ($lock_acquired !== 1) {
            error_log('Candy Nail Loyalty Expiration: another run is already in progress.');
            return false;
        }

        try {
            $last_run = (int) get_option('cn_loyalty_last_expiration_run_year', 0);

            if ($last_run >= $year) {
                error_log('Candy Nail Loyalty Expiration: already completed for ' . $year . '.');
                return true;
            }

            $accounts_table = CN_DB::loyalty_accounts_table();

            $accounts = $wpdb->get_col(
                "SELECT user_id
                 FROM {$accounts_table}
                 WHERE points_expiring_this_year > 0
                    OR points_expiring_next_year > 0"
            );

            if ($accounts === null) {
                error_log('Candy Nail Loyalty Expiration: failed to fetch loyalty accounts.');
                return false;
            }

            $failed = [];

            foreach ($accounts as $user_id) {
                if (!self::expire_account((int) $user_id, $expiration_year)) {
                    $failed[] = (int) $user_id;
                }
            }

            // Do not mark the year complete if any account failed.
            // A later cron/manual retry can safely reprocess successful accounts.
            if (!empty($failed)) {
                error_log(
                    'Candy Nail Loyalty Expiration: failed user IDs: ' .
                    implode(',', $failed)
                );
                return false;
            }

            update_option('cn_loyalty_last_expiration_run_year', $year, false);
            error_log('Candy Nail Loyalty Expiration: completed successfully for ' . $year . '.');
            return true;
        } finally {
            $wpdb->get_var(
                $wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name)
            );
        }
    }

    /**
     * Expire the current-year bucket and roll next year's bucket forward.
     */
    private static function expire_account($user_id, $year)
    {
        global $wpdb;

        $accounts_table = CN_DB::loyalty_accounts_table();
        $points_table = CN_DB::points_table();
        $reservation_table = CN_DB::reservations_table();

        $wpdb->query('START TRANSACTION');

        try {
            $account = $wpdb->get_row(
                $wpdb->prepare(
                    "
                    SELECT *
                    FROM {$accounts_table}
                    WHERE user_id = %d
                    FOR UPDATE
                    ",
                    $user_id
                )
            );

            if (!$account) {
                $wpdb->query('ROLLBACK');
                return true;
            }

            $balance = (int) $account->points_balance;
            $this_year = max(
                0,
                (int) $account->points_expiring_this_year
            );
            $next_year = max(
                0,
                (int) $account->points_expiring_next_year
            );

            $held = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "
                    SELECT COALESCE(SUM(points), 0)
                    FROM {$reservation_table}
                    WHERE user_id = %d
                    AND status = 'held'
                    ",
                    $user_id
                )
            );

            /*
             * Held points are protected from expiration.
             */
            $available = max(
                0,
                $balance - $held
            );

            $expire_points = min(
                $this_year,
                $available
            );

            $new_balance = $balance - $expire_points;
            $new_this_year =
                ($this_year - $expire_points) + $next_year;
            $new_next_year = 0;
            $now = current_time('mysql');

            $updated = $wpdb->update(
                $accounts_table,
                [
                    'points_balance' => $new_balance,
                    'points_expiring_this_year' => $new_this_year,
                    'points_expiring_next_year' => $new_next_year,
                    'updated_at' => $now,
                ],
                ['user_id' => $user_id],
                ['%d', '%d', '%d', '%s'],
                ['%d']
            );

            if ($updated === false) {
                throw new Exception(
                    'Unable to update expiration balance.'
                );
            }

            if ($expire_points > 0) {
                $reference = 'EXPIRE-' . $year;

                $existing = $wpdb->get_var(
                    $wpdb->prepare(
                        "
                        SELECT id
                        FROM {$points_table}
                        WHERE user_id = %d
                        AND reference = %s
                        LIMIT 1
                        ",
                        $user_id,
                        $reference
                    )
                );

                if ($existing) {
                    throw new Exception(
                        'Expiration transaction already exists.'
                    );
                }

                $inserted = $wpdb->insert(
                    $points_table,
                    [
                        'user_id' => $user_id,
                        'type' => 'expire',
                        'points' => -$expire_points,
                        'reference' => $reference,
                        'notes' =>
                            'Points expired for ' . $year,
                        'status' => 'active',
                        'created_at' => $now,
                    ],
                    [
                        '%d',
                        '%s',
                        '%d',
                        '%s',
                        '%s',
                        '%s',
                        '%s',
                    ]
                );

                if ($inserted === false) {
                    throw new Exception(
                        'Unable to create expiration transaction.'
                    );
                }
            }

            $committed = $wpdb->query('COMMIT');
            if ($committed === false) {
                throw new Exception('Unable to commit expiration transaction.');
            }
            return true;
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');

            error_log(
                'Candy Nail Loyalty Expiration Error: ' .
                'User ' . $user_id . ': ' . $e->getMessage()
            );
            return false;
        }
    }
}
