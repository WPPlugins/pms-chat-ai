<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Schema {
    const VERSION = 4;
    const OPTION = 'pmcai_db_version';

    public static function tables(): array {
        global $wpdb;
        $prefix = $wpdb->prefix . 'pmcai_';
        return array(
            'conversations' => $prefix . 'conversations',
            'messages' => $prefix . 'messages',
            'usage' => $prefix . 'usage',
            'budget' => $prefix . 'budget',
            'knowledge' => $prefix . 'knowledge',
            'contacts' => $prefix . 'contacts',
            'reservations' => $prefix . 'reservations',
            'counters' => $prefix . 'counters',
        );
    }

    public static function maybe_upgrade(): void {
        if ((int) get_option(self::OPTION, 0) >= self::VERSION) return;
        self::install();
    }

    public static function install(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = self::tables();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$t['conversations']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  session_hash char(64) NOT NULL,
  mode varchar(20) NOT NULL DEFAULT 'public',
  status varchar(20) NOT NULL DEFAULT 'open',
  language varchar(10) NOT NULL DEFAULT '',
  started_at datetime NOT NULL,
  last_activity_at datetime NOT NULL,
  ended_at datetime DEFAULT NULL,
  end_reason varchar(20) NOT NULL DEFAULT '',
  message_count int(10) unsigned NOT NULL DEFAULT 0,
  cost_micro bigint(20) unsigned NOT NULL DEFAULT 0,
  reserved_micro bigint(20) unsigned NOT NULL DEFAULT 0,
  strikes tinyint(3) unsigned NOT NULL DEFAULT 0,
  summary text NULL,
  PRIMARY KEY  (id),
  KEY session_hash (session_hash),
  KEY last_activity_at (last_activity_at)
) $charset;");
        dbDelta("CREATE TABLE {$t['messages']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  conversation_id bigint(20) unsigned NOT NULL,
  role varchar(20) NOT NULL,
  content mediumtext NOT NULL,
  cards text NULL,
  response_ms int(10) unsigned NOT NULL DEFAULT 0,
  error varchar(40) NOT NULL DEFAULT '',
  category varchar(20) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY conversation_id (conversation_id)
) $charset;");
        dbDelta("CREATE TABLE {$t['usage']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  purpose varchar(20) NOT NULL,
  provider varchar(20) NOT NULL,
  model varchar(60) NOT NULL,
  input_tokens int(10) unsigned NOT NULL DEFAULT 0,
  cached_tokens int(10) unsigned NOT NULL DEFAULT 0,
  output_tokens int(10) unsigned NOT NULL DEFAULT 0,
  reasoning_tokens int(10) unsigned NOT NULL DEFAULT 0,
  price_version varchar(20) NOT NULL DEFAULT '',
  cost_micro bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'ok',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY conversation_id (conversation_id),
  KEY created_at (created_at)
) $charset;");
        dbDelta("CREATE TABLE {$t['budget']} (
  period varchar(20) NOT NULL,
  spent_micro bigint(20) unsigned NOT NULL DEFAULT 0,
  reserved_micro bigint(20) unsigned NOT NULL DEFAULT 0,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (period)
) $charset;");
        dbDelta("CREATE TABLE {$t['knowledge']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL,
  chunk int(10) unsigned NOT NULL DEFAULT 0,
  title text NOT NULL,
  content mediumtext NOT NULL,
  terms mediumtext NOT NULL,
  source_hash char(64) NOT NULL,
  synced_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY post_id (post_id)
) $charset;");
        dbDelta("CREATE TABLE {$t['contacts']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(200) NOT NULL DEFAULT '',
  email varchar(200) NOT NULL DEFAULT '',
  phone varchar(40) NOT NULL DEFAULT '',
  message text NULL,
  consent_at datetime NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY conversation_id (conversation_id)
) $charset;");
        dbDelta("CREATE TABLE {$t['reservations']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  day_period varchar(20) NOT NULL,
  month_period varchar(20) NOT NULL,
  amount_micro bigint(20) unsigned NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at)
) $charset;");
        dbDelta("CREATE TABLE {$t['counters']} (
  counter_key varchar(80) NOT NULL,
  counter_value int(10) unsigned NOT NULL DEFAULT 0,
  expires_at datetime NOT NULL,
  PRIMARY KEY  (counter_key),
  KEY expires_at (expires_at)
) $charset;");
        update_option(self::OPTION, self::VERSION, false);
    }
}
