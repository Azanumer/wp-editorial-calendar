<?php
/**
 * Plugin Name:       WP Editorial Calendar
 * Plugin URI:        https://github.com/Azanumer/wp-editorial-calendar
 * Description:       A month-view calendar of your content — published, scheduled and draft posts on one page, with per-day lists and edit links. No JavaScript, no extra tables, just your posts laid out by date.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Azanumer
 * Author URI:        https://github.com/Azanumer
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-editorial-calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WEC_VERSION', '1.0.0' );

/**
 * Add the calendar page under Tools.
 */
function wec_add_tools_page() {
    add_management_page(
        __( 'Editorial Calendar', 'wp-editorial-calendar' ),
        __( 'Editorial Calendar', 'wp-editorial-calendar' ),
        'edit_posts',
        'wec-calendar',
        'wec_render_calendar_page'
    );
}
add_action( 'admin_menu', 'wec_add_tools_page' );

/**
 * Normalise a ?wec_month=YYYY-MM value to the first day of that month.
 *
 * @param string $raw Raw query value.
 * @return DateTimeImmutable
 */
function wec_parse_month( $raw ) {
    $now = new DateTimeImmutable( 'now', wp_timezone() );
    if ( ! is_string( $raw ) || ! preg_match( '/^(\d{4})-(\d{2})$/', $raw, $m ) ) {
        return $now->setDate( (int) $now->format( 'Y' ), (int) $now->format( 'm' ), 1 )->setTime( 0, 0 );
    }
    $year  = (int) $m[1];
    $month = (int) $m[2];
    if ( $year < 2000 || $year > 2100 || $month < 1 || $month > 12 ) {
        return $now->setDate( (int) $now->format( 'Y' ), (int) $now->format( 'm' ), 1 )->setTime( 0, 0 );
    }
    return $now->setDate( $year, $month, 1 )->setTime( 0, 0 );
}

/**
 * Fetch the month's posts, grouped by Y-m-d.
 *
 * @param DateTimeImmutable $first_day First day of the month.
 * @param string            $status    Post status filter: all|publish|future|draft|pending.
 * @return array Y-m-d => array of WP_Post, plus a 'counts' key with per-status totals.
 */
function wec_get_month_posts( $first_day, $status ) {
    $tz        = wp_timezone();
    $last_day  = $first_day->modify( 'last day of this month' )->setTime( 23, 59, 59 );
    $statuses  = array( 'publish', 'future', 'draft', 'pending' );
    $wanted    = ( 'all' === $status ) ? $statuses : array( $status );

    $posts = get_posts( array(
        'post_type'      => 'post',
        'post_status'    => $wanted,
        'posts_per_page' => -1,
        'date_query'     => array(
            array(
                'after'     => $first_day->format( 'Y-m-d H:i:s' ),
                'before'    => $last_day->format( 'Y-m-d H:i:s' ),
                'inclusive' => true,
            ),
        ),
        'orderby'        => 'date',
        'order'          => 'ASC',
    ) );

    $grouped = array();
    $counts  = array_fill_keys( $statuses, 0 );
    foreach ( $posts as $post ) {
        $day = get_post_time( 'Y-m-d', false, $post, false );
        if ( ! isset( $grouped[ $day ] ) ) {
            $grouped[ $day ] = array();
        }
        $grouped[ $day ][] = $post;
        if ( isset( $counts[ $post->post_status ] ) ) {
            $counts[ $post->post_status ]++;
        }
    }

    return array(
        'grouped' => $grouped,
        'counts'  => $counts,
    );
}

/**
 * Render the calendar page.
 */
function wec_render_calendar_page() {
    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'wp-editorial-calendar' ) );
    }

    $month_raw = isset( $_GET['wec_month'] ) ? sanitize_text_field( wp_unslash( $_GET['wec_month'] ) ) : '';
    $first_day = wec_parse_month( $month_raw );

    $status = isset( $_GET['wec_status'] ) ? sanitize_key( wp_unslash( $_GET['wec_status'] ) ) : 'all';
    if ( ! in_array( $status, array( 'all', 'publish', 'future', 'draft', 'pending' ), true ) ) {
        $status = 'all';
    }

    $selected_day = isset( $_GET['wec_day'] ) ? sanitize_text_field( wp_unslash( $_GET['wec_day'] ) ) : '';
    if ( '' !== $selected_day && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $selected_day ) ) {
        $selected_day = '';
    }

    $data    = wec_get_month_posts( $first_day, $status );
    $grouped = $data['grouped'];
    $counts  = $data['counts'];

    $prev_month = $first_day->modify( '-1 month' )->format( 'Y-m' );
    $next_month = $first_day->modify( '+1 month' )->format( 'Y-m' );
    $base_url   = menu_page_url( 'wec-calendar', false );

    $days_in_month = (int) $first_day->format( 't' );
    $start_weekday = (int) $first_day->format( 'w' ); // 0 = Sunday.
    $today         = current_time( 'Y-m-d' );

    // Status colours, filterable.
    $status_colours = apply_filters( 'wec_status_colours', array(
        'publish' => '#00a32a',
        'future'  => '#dba617',
        'draft'   => '#8c8f94',
        'pending' => '#2271b1',
    ) );
    ?>
    <div class="wrap">
        <h1><?php esc_html_e( 'Editorial Calendar', 'wp-editorial-calendar' ); ?></h1>

        <style>
        .wec-nav{display:flex;gap:12px;align-items:center;margin:12px 0}
        .wec-nav h2{margin:0}
        .wec-legend{margin:10px 0;color:#50575e}
        .wec-legend span{margin-right:14px}
        .wec-dot{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:4px;vertical-align:middle}
        .wec-grid{border-collapse:collapse;width:100%;table-layout:fixed}
        .wec-grid th{background:#f6f7f7;padding:8px;border:1px solid #dcdcde}
        .wec-grid td{border:1px solid #dcdcde;vertical-align:top;height:90px;padding:6px;background:#fff}
        .wec-grid td.wec-other{background:#f6f7f7}
        .wec-grid td.wec-today{background:#f0f6fc;outline:2px solid #2271b1;outline-offset:-2px}
        .wec-daynum{font-weight:700;display:block;margin-bottom:4px}
        .wec-daynum a{text-decoration:none}
        .wec-item{font-size:12px;line-height:1.4;margin:2px 0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .wec-item a{text-decoration:none}
        .wec-more{font-size:12px;color:#50575e}
        </style>

        <div class="wec-nav">
            <a class="button" href="<?php echo esc_url( add_query_arg( array( 'wec_month' => $prev_month, 'wec_status' => $status ), $base_url ) ); ?>">&laquo; <?php esc_html_e( 'Previous', 'wp-editorial-calendar' ); ?></a>
            <h2><?php echo esc_html( date_i18n( 'F Y', $first_day->getTimestamp() ) ); ?></h2>
            <a class="button" href="<?php echo esc_url( add_query_arg( array( 'wec_month' => $next_month, 'wec_status' => $status ), $base_url ) ); ?>"><?php esc_html_e( 'Next', 'wp-editorial-calendar' ); ?> &raquo;</a>
            <a class="button" href="<?php echo esc_url( add_query_arg( array( 'wec_month' => current_time( 'Y-m' ), 'wec_status' => $status ), $base_url ) ); ?>"><?php esc_html_e( 'This month', 'wp-editorial-calendar' ); ?></a>
            <form method="get" style="margin-left:auto;display:flex;gap:6px;align-items:center;">
                <input type="hidden" name="page" value="wec-calendar" />
                <input type="hidden" name="wec_month" value="<?php echo esc_attr( $first_day->format( 'Y-m' ) ); ?>" />
                <label for="wec_status"><?php esc_html_e( 'Show:', 'wp-editorial-calendar' ); ?></label>
                <select name="wec_status" id="wec_status">
                    <?php
                    $labels = array(
                        'all'     => __( 'All statuses', 'wp-editorial-calendar' ),
                        'publish' => __( 'Published', 'wp-editorial-calendar' ),
                        'future'  => __( 'Scheduled', 'wp-editorial-calendar' ),
                        'draft'   => __( 'Drafts', 'wp-editorial-calendar' ),
                        'pending' => __( 'Pending review', 'wp-editorial-calendar' ),
                    );
                    foreach ( $labels as $value => $label ) {
                        printf(
                            '<option value="%s"%s>%s</option>',
                            esc_attr( $value ),
                            selected( $status, $value, false ),
                            esc_html( $label )
                        );
                    }
                    ?>
                </select>
                <?php submit_button( __( 'Filter', 'wp-editorial-calendar' ), 'secondary', '', false ); ?>
            </form>
        </div>

        <p class="wec-legend">
            <?php
            $legend = array(
                'publish' => __( 'Published', 'wp-editorial-calendar' ),
                'future'  => __( 'Scheduled', 'wp-editorial-calendar' ),
                'draft'   => __( 'Draft', 'wp-editorial-calendar' ),
                'pending' => __( 'Pending review', 'wp-editorial-calendar' ),
            );
            foreach ( $legend as $key => $label ) {
                printf(
                    '<span><span class="wec-dot" style="background:%s"></span>%s (%d)</span>',
                    esc_attr( isset( $status_colours[ $key ] ) ? $status_colours[ $key ] : '#8c8f94' ),
                    esc_html( $label ),
                    (int) $counts[ $key ]
                );
            }
            ?>
        </p>

        <table class="wec-grid">
            <thead>
                <tr>
                    <?php
                    $weekdays = array( __( 'Sunday', 'wp-editorial-calendar' ), __( 'Monday', 'wp-editorial-calendar' ), __( 'Tuesday', 'wp-editorial-calendar' ), __( 'Wednesday', 'wp-editorial-calendar' ), __( 'Thursday', 'wp-editorial-calendar' ), __( 'Friday', 'wp-editorial-calendar' ), __( 'Saturday', 'wp-editorial-calendar' ) );
                    foreach ( $weekdays as $weekday ) {
                        echo '<th>' . esc_html( $weekday ) . '</th>';
                    }
                    ?>
                </tr>
            </thead>
            <tbody>
                <?php
                $cell = 0;
                echo '<tr>';
                for ( $i = 0; $i < $start_weekday; $i++ ) {
                    echo '<td class="wec-other"></td>';
                    $cell++;
                }
                for ( $day = 1; $day <= $days_in_month; $day++ ) {
                    $date_key = $first_day->format( 'Y-m-' ) . sprintf( '%02d', $day );
                    $classes  = array();
                    if ( $date_key === $today ) {
                        $classes[] = 'wec-today';
                    }
                    $day_posts = isset( $grouped[ $date_key ] ) ? $grouped[ $date_key ] : array();
                    $day_url   = add_query_arg( array( 'wec_month' => $first_day->format( 'Y-m' ), 'wec_status' => $status, 'wec_day' => $date_key ), $base_url );

                    echo '<td' . ( $classes ? ' class="' . esc_attr( implode( ' ', $classes ) ) . '"' : '' ) . '>';
                    echo '<span class="wec-daynum"><a href="' . esc_url( $day_url ) . '">' . (int) $day . '</a></span>';
                    $shown = 0;
                    foreach ( $day_posts as $post ) {
                        if ( $shown >= 3 ) {
                            break;
                        }
                        $colour = isset( $status_colours[ $post->post_status ] ) ? $status_colours[ $post->post_status ] : '#8c8f94';
                        printf(
                            '<div class="wec-item"><span class="wec-dot" style="background:%s"></span><a href="%s" title="%s">%s</a></div>',
                            esc_attr( $colour ),
                            esc_url( get_edit_post_link( $post->ID ) ),
                            esc_attr( get_the_title( $post ) ),
                            esc_html( wp_trim_words( get_the_title( $post ), 6, '&hellip;' ) )
                        );
                        $shown++;
                    }
                    $remaining = count( $day_posts ) - $shown;
                    if ( $remaining > 0 ) {
                        printf(
                            '<div class="wec-more"><a href="%s">+%d %s</a></div>',
                            esc_url( $day_url ),
                            (int) $remaining,
                            esc_html__( 'more', 'wp-editorial-calendar' )
                        );
                    }
                    echo '</td>';

                    $cell++;
                    if ( 0 === $cell % 7 && $day < $days_in_month ) {
                        echo '</tr><tr>';
                    }
                }
                while ( 0 !== $cell % 7 ) {
                    echo '<td class="wec-other"></td>';
                    $cell++;
                }
                echo '</tr>';
                ?>
            </tbody>
        </table>

        <?php if ( '' !== $selected_day && isset( $grouped[ $selected_day ] ) ) : ?>
            <h2 style="margin-top:24px;">
                <?php
                printf(
                    /* translators: %s: a date like 29 November 2026. */
                    esc_html__( 'Posts on %s', 'wp-editorial-calendar' ),
                    esc_html( date_i18n( get_option( 'date_format', 'F j, Y' ), strtotime( $selected_day ) ) )
                );
                ?>
            </h2>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Title', 'wp-editorial-calendar' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'wp-editorial-calendar' ); ?></th>
                        <th><?php esc_html_e( 'Time', 'wp-editorial-calendar' ); ?></th>
                        <th><?php esc_html_e( 'Author', 'wp-editorial-calendar' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $grouped[ $selected_day ] as $post ) : ?>
                        <tr>
                            <td><a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>"><?php echo esc_html( get_the_title( $post ) ); ?></a></td>
                            <td><?php echo esc_html( get_post_status_object( $post->post_status )->label ); ?></td>
                            <td><?php echo esc_html( get_post_time( get_option( 'time_format', 'g:i a' ), false, $post, false ) ); ?></td>
                            <td><?php echo esc_html( get_the_author_meta( 'display_name', $post->post_author ) ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php elseif ( '' !== $selected_day ) : ?>
            <p style="margin-top:24px;"><?php esc_html_e( 'No posts on this day for the selected status.', 'wp-editorial-calendar' ); ?></p>
        <?php endif; ?>
    </div>
    <?php
}
