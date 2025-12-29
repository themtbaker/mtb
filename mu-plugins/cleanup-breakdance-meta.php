<?php
/**
 * Plugin Name: Cleanup Breakdance Corrupted Meta
 * Description: Deletes invalid Breakdance builder JSON meta keys that crash io-ts. Safe.
 * Version: 1.0
 */

add_action('init', function () {
    global $wpdb;
    // 1) Delete rogue meta containing builder JSON (except _breakdance_data)
    $bad_rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT meta_id FROM {$wpdb->postmeta}
             WHERE meta_key != %s
             AND meta_value LIKE %s",
            '_breakdance_data',
            '%"builderElements"%'
        )
    );
    if ($bad_rows) {
        foreach ($bad_rows as $row) {
            $wpdb->delete($wpdb->postmeta, ['meta_id' => (int) $row->meta_id], ['%d']);
        }
    }

    // 2) Remove known bad keys entirely (builderElements/builder_data/breakdanceBuilder/layout_json)
    $keys = ["builderElements","builder_data","breakdanceBuilder","layout_json"];
    foreach ($keys as $k) {
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = %s",
            $k
        ));
        if ($ids) {
            foreach ($ids as $mid) {
                $wpdb->delete($wpdb->postmeta, ['meta_id' => (int) $mid], ['%d']);
            }
        }
    }

    // 3) Normalize singularity meta to string "false" (Breakdance expects literal false, not 1/true)
    $wpdb->query(
        "UPDATE {$wpdb->postmeta}
         SET meta_value = 'false'
         WHERE meta_key LIKE '%singularity%'
           AND meta_value NOT IN ('false')"
    );

    // One-time targeted cleanup for homepage (post_id=9)
    if (!get_option('omtb_breakdance_cleanup_post9_v1')) {
        $post_id = 9;
        // Delete rogue builder JSON on post 9 (except _breakdance_data)
        $bad_rows_post = $wpdb->get_col($wpdb->prepare(
            "SELECT meta_id FROM {$wpdb->postmeta}
             WHERE post_id = %d
               AND meta_key != %s
               AND meta_value LIKE %s",
            $post_id,
            '_breakdance_data',
            '%\"builderElements\"%'
        ));
        if ($bad_rows_post) {
            foreach ($bad_rows_post as $mid) {
                $wpdb->delete($wpdb->postmeta, ['meta_id' => (int) $mid], ['%d']);
            }
        }
        // Delete known bad keys on post 9
        $bad_keys = ['builderElements','builder_data','breakdanceBuilder','layout_json'];
        foreach ($bad_keys as $k) {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s",
                $post_id,
                $k
            ));
            if ($ids) {
                foreach ($ids as $mid) {
                    $wpdb->delete($wpdb->postmeta, ['meta_id' => (int) $mid], ['%d']);
                }
            }
        }
        // Normalize singularity on post 9
        $wpdb->update(
            $wpdb->postmeta,
            ['meta_value' => 'false'],
            ['post_id' => $post_id, 'meta_key' => '_breakdance_singularity_meta'],
            ['%s'],
            ['%d','%s']
        );
        $wpdb->update(
            $wpdb->postmeta,
            ['meta_value' => 'false'],
            ['post_id' => $post_id, 'meta_key' => 'breakdance_singularity_meta'],
            ['%s'],
            ['%d','%s']
        );
        $wpdb->update(
            $wpdb->postmeta,
            ['meta_value' => 'false'],
            ['post_id' => $post_id, 'meta_key' => 'singularity_meta'],
            ['%s'],
            ['%d','%s']
        );

        update_option('omtb_breakdance_cleanup_post9_v1', 'done');
    }
});

// Admin-post: dump Breakdance-related meta for a given post ID (for debugging)
add_action('admin_post_omtb_dump_breakdance_meta', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized', 403);
    }
    $post_id = intval($_GET['post_id'] ?? 0);
    if (!$post_id) {
        wp_die('Missing post_id', 400);
    }
    $meta = get_post_meta($post_id);
    $filtered = [];
    foreach ($meta as $k => $vals) {
        if (stripos($k, 'breakdance') !== false || stripos($k, 'singularity') !== false || stripos($k, 'builder') !== false) {
            $filtered[$k] = $vals;
        }
    }
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    echo wp_json_encode([
        'post_id' => $post_id,
        'meta' => $filtered,
    ], JSON_PRETTY_PRINT);
    exit;
});
