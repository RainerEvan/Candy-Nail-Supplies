<?php

if (!defined('ABSPATH')) {
    exit;
}

class CN_Loyalty_Manager
{
    public static function get_account_balance($user_id)
    {
        global $wpdb;

        $user_id = absint($user_id);

        if (!$user_id) {
            return 0;
        }

        $table = CN_DB::loyalty_accounts_table();

        $balance = $wpdb->get_var(
            $wpdb->prepare(
                "
                SELECT points_balance
                FROM {$table}
                WHERE user_id = %d
                LIMIT 1
                ",
                $user_id
            )
        );

        return $balance !== null ? (int) $balance : 0;
    }

    public static function get_balance($user_id)
    {
        $balance = self::get_account_balance($user_id);
        $held = self::get_held_points($user_id);

        return max(0, $balance - $held);
    }

    public static function get_held_points($user_id)
    {
        global $wpdb;

        $user_id = absint($user_id);

        if (!$user_id) {
            return 0;
        }

        $table = CN_DB::reservations_table();

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "
                SELECT COALESCE(SUM(points), 0)
                FROM {$table}
                WHERE user_id = %d
                AND status = 'held'
                ",
                $user_id
            )
        );
    }

    /**
     * Adjust balance and keep expiration buckets in sync.
     *
     * Positive earn points are automatically placed into the correct
     * expiration bucket based on the earning date.
     *
     * Negative refund_earn points are removed from the bucket in which
     * the original earning transaction was created.
     */
    public static function adjust_balance(
        $user_id,
        $points,
        $type,
        $order_id = null,
        $reference = null,
        $notes = null,
        $expiration_bucket = null
    ) {
        global $wpdb;

        $user_id = absint($user_id);
        $points = (int) $points;
        $order_id = $order_id ? absint($order_id) : null;
        $type = sanitize_key($type);

        if (!$user_id || $points === 0) {
            return false;
        }

        $accounts_table = CN_DB::loyalty_accounts_table();
        $points_table = CN_DB::points_table();

        $wpdb->query('START TRANSACTION');

        try {
            $now = current_time('mysql');

            $wpdb->query(
                $wpdb->prepare(
                    "
                    INSERT IGNORE INTO {$accounts_table}
                    (
                        user_id,
                        points_balance,
                        points_expiring_this_year,
                        points_expiring_next_year,
                        created_at,
                        updated_at
                    )
                    VALUES
                    (
                        %d,
                        0,
                        0,
                        0,
                        %s,
                        %s
                    )
                    ",
                    $user_id,
                    $now,
                    $now
                )
            );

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
                throw new Exception('Unable to load loyalty account.');
            }

            if ($reference) {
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
                    $wpdb->query('COMMIT');
                    return true;
                }
            }

            $old_balance = (int) $account->points_balance;
            $new_balance = $old_balance + $points;

            $this_year = (int) $account->points_expiring_this_year;
            $next_year = (int) $account->points_expiring_next_year;

            if (
                $points > 0 &&
                in_array($type, ['earn', 'admin_adjustment'], true)
            ) {
                $bucket = $expiration_bucket ?: self::get_current_earning_bucket();

                if ($bucket === 'next_year') {
                    $next_year += $points;
                } else {
                    $this_year += $points;
                }
            }

            if ($points < 0 && $type === 'refund_earn') {
                $bucket = $expiration_bucket ?: 'this_year';
                $amount = abs($points);

                if ($bucket === 'next_year') {
                    $next_year = max(0, $next_year - $amount);
                } else {
                    $this_year = max(0, $this_year - $amount);
                }
            }

            $updated = $wpdb->update(
                $accounts_table,
                [
                    'points_balance' => $new_balance,
                    'points_expiring_this_year' => $this_year,
                    'points_expiring_next_year' => $next_year,
                    'updated_at' => $now,
                ],
                ['user_id' => $user_id],
                ['%d', '%d', '%d', '%s'],
                ['%d']
            );

            if ($updated === false) {
                throw new Exception('Unable to update loyalty balance.');
            }

            $inserted = $wpdb->insert(
                $points_table,
                [
                    'user_id' => $user_id,
                    'order_id' => $order_id,
                    'type' => $type,
                    'points' => $points,
                    'reference' => $reference,
                    'notes' => $notes,
                    'status' => 'active',
                    'created_at' => $now,
                ],
                [
                    '%d',
                    $order_id === null ? null : '%d',
                    '%s',
                    '%d',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                ]
            );

            if ($inserted === false) {
                throw new Exception('Unable to create loyalty transaction.');
            }

            $wpdb->query('COMMIT');

            return true;
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');

            error_log(
                'Candy Nail Loyalty Error: ' . $e->getMessage()
            );

            return false;
        }
    }

    /**
     * Add loyalty points manually by admin.
     *
     * Points are added to the current expiration bucket.
     */
    public static function add_admin_points(
        $user_id,
        $points,
        $reference = null,
        $notes = null
    ) {
        $user_id = absint($user_id);
        $points = (int) $points;

        if (!$user_id || $points <= 0) {
            return false;
        }

        return self::adjust_balance(
            $user_id,
            $points,
            'admin_adjustment',
            null,
            $reference,
            $notes,
            self::get_current_earning_bucket()
        );
    }


    /**
     * Remove loyalty points manually by admin.
     *
     * Points are removed from the oldest expiration bucket first.
     */
    public static function remove_admin_points(
        $user_id,
        $points,
        $reference = null,
        $notes = null
    ) {
        global $wpdb;

        $user_id = absint($user_id);
        $points = (int) $points;

        if (!$user_id || $points <= 0) {
            return false;
        }

        $accounts_table = CN_DB::loyalty_accounts_table();
        $points_table = CN_DB::points_table();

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
                throw new Exception(
                    'Loyalty account does not exist.'
                );
            }

            if ($reference) {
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
                    $wpdb->query('COMMIT');

                    return true;
                }
            }

            $balance = (int) $account->points_balance;
            $this_year = (int) $account->points_expiring_this_year;
            $next_year = (int) $account->points_expiring_next_year;

            if ($balance < $points) {
                throw new Exception(
                    'Insufficient reward points.'
                );
            }

            $remove_from_this_year = min(
                $this_year,
                $points
            );

            $remaining = $points - $remove_from_this_year;

            if ($remaining > $next_year) {
                throw new Exception(
                    'Expiration buckets are inconsistent with the account balance.'
                );
            }

            $this_year -= $remove_from_this_year;
            $next_year -= $remaining;

            $new_balance = $balance - $points;

            $now = current_time('mysql');

            $updated = $wpdb->update(
                $accounts_table,
                [
                    'points_balance' => $new_balance,
                    'points_expiring_this_year' => $this_year,
                    'points_expiring_next_year' => $next_year,
                    'updated_at' => $now,
                ],
                [
                    'user_id' => $user_id,
                ],
                [
                    '%d',
                    '%d',
                    '%d',
                    '%s',
                ],
                [
                    '%d',
                ]
            );

            if ($updated === false) {
                throw new Exception(
                    'Unable to update loyalty balance.'
                );
            }

            $inserted = $wpdb->insert(
                $points_table,
                [
                    'user_id' => $user_id,
                    'order_id' => null,
                    'type' => 'admin_adjustment',
                    'points' => -$points,
                    'reference' => $reference,
                    'notes' => $notes,
                    'status' => 'active',
                    'created_at' => $now,
                ],
                [
                    '%d',
                    null,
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
                    'Unable to create loyalty transaction.'
                );
            }

            $wpdb->query('COMMIT');

            return true;
        } catch (Throwable $e) {

            $wpdb->query('ROLLBACK');

            error_log(
                'Candy Nail Loyalty Admin Removal Error: ' .
                    $e->getMessage()
            );

            return false;
        }
    }

    /**
     * Redeem points using the oldest expiration bucket first.
     *
     * This operation is atomic and updates both the balance and buckets.
     */
    public static function redeem_balance(
        $user_id,
        $points,
        $order_id = null,
        $reference = null,
        $notes = null
    ) {
        global $wpdb;

        $user_id = absint($user_id);
        $points = (int) $points;
        $order_id = $order_id ? absint($order_id) : null;

        if (!$user_id || $points <= 0) {
            return false;
        }

        $accounts_table = CN_DB::loyalty_accounts_table();
        $points_table = CN_DB::points_table();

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
                throw new Exception('Loyalty account does not exist.');
            }

            if ($reference) {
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
                    $wpdb->query('COMMIT');
                    return true;
                }
            }

            $balance = (int) $account->points_balance;
            $this_year = (int) $account->points_expiring_this_year;
            $next_year = (int) $account->points_expiring_next_year;
            if ($balance < $points) {
                throw new Exception('Insufficient reward points.');
            }

            $redeem_from_this_year = min($this_year, $points);
            $remaining = $points - $redeem_from_this_year;

            if ($remaining > $next_year) {
                throw new Exception('Expiration buckets are inconsistent with the account balance.');
            }

            $this_year -= $redeem_from_this_year;
            $next_year -= $remaining;
            $new_balance = $balance - $points;
            $now = current_time('mysql');

            $updated = $wpdb->update(
                $accounts_table,
                [
                    'points_balance' => $new_balance,
                    'points_expiring_this_year' => $this_year,
                    'points_expiring_next_year' => $next_year,
                    'updated_at' => $now,
                ],
                ['user_id' => $user_id],
                ['%d', '%d', '%d', '%s'],
                ['%d']
            );

            if ($updated === false) {
                throw new Exception('Unable to update redeemed points.');
            }

            $inserted = $wpdb->insert(
                $points_table,
                [
                    'user_id' => $user_id,
                    'order_id' => $order_id,
                    'type' => 'redeem',
                    'points' => -$points,
                    'reference' => $reference,
                    'notes' => $notes,
                    'status' => 'active',
                    'created_at' => $now,
                ],
                [
                    '%d',
                    $order_id === null ? null : '%d',
                    '%s',
                    '%d',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                ]
            );

            if ($inserted === false) {
                throw new Exception('Unable to create redemption transaction.');
            }

            $wpdb->query('COMMIT');

            return true;
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');

            error_log(
                'Candy Nail Loyalty Redemption Error: ' . $e->getMessage()
            );

            return false;
        }
    }

    public static function get_current_earning_bucket()
    {
        return ((int) current_time('n') <= 9)
            ? 'this_year'
            : 'next_year';
    }

    public static function get_earning_bucket_from_date($datetime)
    {
        $timestamp = strtotime($datetime);

        if (!$timestamp) {
            return 'this_year';
        }

        return ((int) wp_date('n', $timestamp) <= 9)
            ? 'this_year'
            : 'next_year';
    }

    public static function get_transactions($user_id, $limit = 20)
    {
        global $wpdb;

        $user_id = absint($user_id);
        $limit = absint($limit);

        if (!$user_id) {
            return [];
        }

        if ($limit === 0) {
            $limit = 20;
        }

        $table = CN_DB::points_table();

        return $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT *
                FROM {$table}
                WHERE user_id = %d
                ORDER BY created_at DESC, id DESC
                LIMIT %d
                ",
                $user_id,
                $limit
            )
        );
    }

    public static function get_account($user_id)
    {
        global $wpdb;

        $table = CN_DB::loyalty_accounts_table();

        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
             FROM {$table}
             WHERE user_id = %d
             LIMIT 1",
                $user_id
            )
        );
    }
}
