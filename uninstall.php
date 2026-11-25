<?php
if (!defined('WP_UNINSTALL_PLUGIN')) exit;

$pmcai_settings = get_option('pmcai_settings', array());
if (!is_array($pmcai_settings) || empty($pmcai_settings['limits']['delete_on_uninstall'])) return;

wp_clear_scheduled_hook('pmcai_daily');
wp_clear_scheduled_hook('pmcai_hourly');
wp_clear_scheduled_hook('pmcai_learn');
wp_clear_scheduled_hook('pmcai_weekly_report');
global $wpdb;
foreach (array('conversations', 'messages', 'usage', 'budget', 'knowledge', 'contacts', 'reservations', 'counters') as $pmcai_table) {
    $wpdb->query('DROP TABLE IF EXISTS `' . esc_sql($wpdb->prefix . 'pmcai_' . $pmcai_table) . '`'); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- own fixed table names.
}
foreach (array('pmcai_settings', 'pmcai_api_keys', 'pmcai_setup_v1', 'pmcai_db_version', 'pmcai_alerts', 'pmcai_facts_version', 'pmcai_knowledge_status', 'pmcai_knowledge_queue', 'pmcai_site_map', 'pmcai_report_sent') as $pmcai_option) {
    delete_option($pmcai_option);
}
