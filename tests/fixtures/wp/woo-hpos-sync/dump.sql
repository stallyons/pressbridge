
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `wp_actionscheduler_actions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_actionscheduler_actions` (
  `action_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `hook` varchar(191) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `scheduled_date_gmt` datetime DEFAULT '0000-00-00 00:00:00',
  `scheduled_date_local` datetime DEFAULT '0000-00-00 00:00:00',
  `priority` tinyint(3) unsigned NOT NULL DEFAULT '10',
  `args` varchar(191) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `schedule` longtext COLLATE utf8mb4_unicode_520_ci,
  `group_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `attempts` int(11) NOT NULL DEFAULT '0',
  `last_attempt_gmt` datetime DEFAULT '0000-00-00 00:00:00',
  `last_attempt_local` datetime DEFAULT '0000-00-00 00:00:00',
  `claim_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `extended_args` varchar(8000) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  PRIMARY KEY (`action_id`),
  KEY `hook_status_scheduled_date_gmt` (`hook`(163),`status`,`scheduled_date_gmt`),
  KEY `status_scheduled_date_gmt` (`status`,`scheduled_date_gmt`),
  KEY `scheduled_date_gmt` (`scheduled_date_gmt`),
  KEY `args` (`args`),
  KEY `group_id` (`group_id`),
  KEY `last_attempt_gmt` (`last_attempt_gmt`),
  KEY `claim_id_status_priority_scheduled_date_gmt` (`claim_id`,`status`,`priority`,`scheduled_date_gmt`),
  KEY `status_last_attempt_gmt` (`status`,`last_attempt_gmt`),
  KEY `status_claim_id` (`status`,`claim_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_actionscheduler_actions` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_actionscheduler_actions` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_actionscheduler_claims`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_actionscheduler_claims` (
  `claim_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `date_created_gmt` datetime DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`claim_id`),
  KEY `date_created_gmt` (`date_created_gmt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_actionscheduler_claims` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_actionscheduler_claims` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_actionscheduler_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_actionscheduler_groups` (
  `group_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  PRIMARY KEY (`group_id`),
  KEY `slug` (`slug`(191))
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_actionscheduler_groups` DISABLE KEYS */;
INSERT INTO `wp_actionscheduler_groups` VALUES (1,'ActionScheduler'),(2,'woocommerce-db-updates'),(3,'action-scheduler-migration'),(4,''),(5,'wc_batch_processes'),(6,'woocommerce-sales'),(7,'woocommerce'),(8,'wc-admin-data');
/*!40000 ALTER TABLE `wp_actionscheduler_groups` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_actionscheduler_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_actionscheduler_logs` (
  `log_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `action_id` bigint(20) unsigned NOT NULL,
  `message` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `log_date_gmt` datetime DEFAULT '0000-00-00 00:00:00',
  `log_date_local` datetime DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`log_id`),
  KEY `action_id` (`action_id`),
  KEY `log_date_gmt` (`log_date_gmt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_actionscheduler_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_actionscheduler_logs` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_commentmeta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_commentmeta` (
  `meta_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `comment_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`meta_id`),
  KEY `comment_id` (`comment_id`),
  KEY `meta_key` (`meta_key`(191))
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_commentmeta` DISABLE KEYS */;
INSERT INTO `wp_commentmeta` VALUES (1,2,'pb_comment_note','pb comment meta value'),(2,12,'is_customer_note','1'),(3,13,'note_group','email_notification'),(4,14,'note_group','product_stock'),(5,15,'note_group','email_notification'),(6,16,'note_group','order_update'),(7,17,'note_group','email_notification'),(8,18,'note_group','order_update'),(9,19,'note_group','email_notification'),(10,20,'note_group','email_notification'),(11,21,'note_group','product_stock'),(12,22,'note_group','order_update'),(13,23,'note_group','email_notification'),(14,24,'note_group','email_notification'),(15,25,'note_group','product_stock'),(16,26,'note_group','order_update'),(17,27,'note_group','email_notification'),(18,28,'note_group','email_notification');
/*!40000 ALTER TABLE `wp_commentmeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_comments` (
  `comment_ID` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `comment_post_ID` bigint(20) unsigned NOT NULL DEFAULT '0',
  `comment_author` tinytext COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `comment_author_email` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `comment_author_url` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `comment_author_IP` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `comment_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `comment_date_gmt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `comment_content` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `comment_karma` int(11) NOT NULL DEFAULT '0',
  `comment_approved` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '1',
  `comment_agent` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `comment_type` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'comment',
  `comment_parent` bigint(20) unsigned NOT NULL DEFAULT '0',
  `user_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`comment_ID`),
  KEY `comment_post_ID` (`comment_post_ID`),
  KEY `comment_approved_date_gmt` (`comment_approved`,`comment_date_gmt`),
  KEY `comment_date_gmt` (`comment_date_gmt`),
  KEY `comment_parent` (`comment_parent`),
  KEY `comment_author_email` (`comment_author_email`(10)),
  KEY `woo_idx_comment_type` (`comment_type`),
  KEY `woo_idx_comment_date_type` (`comment_date_gmt`,`comment_type`,`comment_approved`,`comment_post_ID`),
  KEY `woo_idx_comment_approved_type` (`comment_approved`,`comment_type`,`comment_post_ID`)
) ENGINE=InnoDB AUTO_INCREMENT=29 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_comments` DISABLE KEYS */;
INSERT INTO `wp_comments` VALUES (2,10,'subscriber1','subscriber1@pressbridge.test','','127.0.0.1','2026-01-02 10:02:00','2026-01-02 10:02:00','An approved comment.',0,'1','pressbridge-fixture','comment',0,4),(3,10,'editor1','editor1@pressbridge.test','','127.0.0.1','2026-01-02 10:03:00','2026-01-02 10:03:00','An approved reply.',0,'1','pressbridge-fixture','comment',2,2),(4,10,'subscriber1','subscriber1@pressbridge.test','','127.0.0.1','2026-01-02 10:04:00','2026-01-02 10:04:00','A comment waiting for moderation.',0,'0','pressbridge-fixture','comment',0,4),(5,10,'PB Visitor','visitor@pressbridge.test','','127.0.0.1','2026-01-02 10:05:00','2026-01-02 10:05:00','A comment marked as spam.',0,'spam','pressbridge-fixture','comment',0,0),(6,34,'PB Guest','guest@pressbridge.test','','','2026-01-02 10:06:00','2026-01-02 10:06:00','PB evidence comment',0,'1','','comment',0,0),(7,34,'Editor One','editor1@pressbridge.test','','','2026-01-02 10:07:00','2026-01-02 10:07:00','PB evidence reply',0,'1','','comment',6,2),(8,34,'PB Pending','pending@pressbridge.test','','','2026-01-02 10:08:00','2026-01-02 10:08:00','PB pending comment',0,'0','','comment',0,0),(9,34,'PB Ping','','https://example.com/ping','','2026-01-02 10:09:00','2026-01-02 10:09:00','PB pingback',0,'1','','pingback',0,0),(10,34,'PB Note','','','','2026-01-02 10:10:00','2026-01-02 10:10:00','PB note',0,'1','','note',0,0),(11,59,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:11:00','2026-01-02 10:11:00','PB private note on the first order.',0,'1','WooCommerce','order_note',0,0),(12,59,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:12:00','2026-01-02 10:12:00','PB note to the customer on the first order.',0,'1','WooCommerce','order_note',0,0),(13,59,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:13:00','2026-01-02 10:13:00','Email \"Customer note\" sent.',0,'1','WooCommerce','order_note',0,0),(14,59,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:14:00','2026-01-02 10:14:00','Stock levels reduced: PB Simple Shirt (50&rarr;48), PB Variable Shirt - Red (10&rarr;9)',0,'1','WooCommerce','order_note',0,0),(15,59,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:15:00','2026-01-02 10:15:00','Email \"Completed order\" sent.',0,'1','WooCommerce','order_note',0,0),(16,59,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:16:00','2026-01-02 10:16:00','Order status changed from Pending payment to Completed.',0,'1','WooCommerce','order_note',0,0),(17,59,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:17:00','2026-01-02 10:17:00','Email \"New order\" sent.',0,'1','WooCommerce','order_note',0,0),(18,60,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:18:00','2026-01-02 10:18:00','Order status changed from Pending payment to Processing.',0,'1','WooCommerce','order_note',0,0),(19,60,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:19:00','2026-01-02 10:19:00','Email \"New order\" sent.',0,'1','WooCommerce','order_note',0,0),(20,60,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:20:00','2026-01-02 10:20:00','Email \"Processing order\" sent.',0,'1','WooCommerce','order_note',0,0),(21,61,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:21:00','2026-01-02 10:21:00','Stock levels reduced: PB Variable Shirt - Blue (5&rarr;4)',0,'1','WooCommerce','order_note',0,0),(22,61,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:22:00','2026-01-02 10:22:00','Order status changed from Pending payment to On hold.',0,'1','WooCommerce','order_note',0,0),(23,61,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:23:00','2026-01-02 10:23:00','Email \"New order\" sent.',0,'1','WooCommerce','order_note',0,0),(24,61,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:24:00','2026-01-02 10:24:00','Email \"Order on-hold\" sent.',0,'1','WooCommerce','order_note',0,0),(25,65,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:25:00','2026-01-02 10:25:00','Stock levels reduced: PB Simple Shirt (48&rarr;47)',0,'1','WooCommerce','order_note',0,0),(26,65,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:26:00','2026-01-02 10:26:00','Order status changed from Pending payment to Processing.',0,'1','WooCommerce','order_note',0,0),(27,65,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:27:00','2026-01-02 10:27:00','Email \"New order\" sent.',0,'1','WooCommerce','order_note',0,0),(28,65,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:28:00','2026-01-02 10:28:00','Email \"Processing order\" sent.',0,'1','WooCommerce','order_note',0,0);
/*!40000 ALTER TABLE `wp_comments` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_links` (
  `link_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `link_url` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `link_name` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `link_image` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `link_target` varchar(25) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `link_description` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `link_visible` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'Y',
  `link_owner` bigint(20) unsigned NOT NULL DEFAULT '1',
  `link_rating` int(11) NOT NULL DEFAULT '0',
  `link_updated` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `link_rel` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `link_notes` mediumtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `link_rss` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`link_id`),
  KEY `link_visible` (`link_visible`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_links` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_links` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_options`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_options` (
  `option_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `option_name` varchar(191) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `option_value` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `autoload` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'yes',
  PRIMARY KEY (`option_id`),
  UNIQUE KEY `option_name` (`option_name`),
  KEY `autoload` (`autoload`)
) ENGINE=InnoDB AUTO_INCREMENT=442 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_options` DISABLE KEYS */;
INSERT INTO `wp_options` VALUES (1,'cron','a:1:{s:7:\"version\";i:2;}','on'),(2,'siteurl','http://pressbridge.test','on'),(3,'home','http://pressbridge.test','on'),(4,'blogname','PressBridge Fixture','on'),(5,'blogdescription','','on'),(6,'users_can_register','0','on'),(7,'admin_email','admin@pressbridge.test','on'),(8,'start_of_week','1','on'),(9,'use_balanceTags','0','on'),(10,'use_smilies','1','on'),(11,'require_name_email','1','on'),(12,'comments_notify','1','on'),(13,'posts_per_rss','10','on'),(14,'rss_use_excerpt','0','on'),(15,'mailserver_url','mail.example.com','on'),(16,'mailserver_login','login@example.com','on'),(17,'mailserver_pass','','on'),(18,'mailserver_port','110','on'),(19,'default_category','1','on'),(20,'default_comment_status','open','on'),(21,'default_ping_status','open','on'),(22,'default_pingback_flag','1','on'),(23,'posts_per_page','10','on'),(24,'date_format','F j, Y','on'),(25,'time_format','g:i a','on'),(26,'links_updated_date_format','F j, Y g:i a','on'),(27,'comment_moderation','0','on'),(28,'moderation_notify','1','on'),(29,'permalink_structure','','on'),(30,'rewrite_rules','','on'),(31,'hack_file','0','on'),(32,'blog_charset','UTF-8','on'),(33,'moderation_keys','','off'),(34,'active_plugins','a:1:{i:0;s:27:\"woocommerce/woocommerce.php\";}','on'),(35,'category_base','','on'),(36,'ping_sites','https://rpc.pingomatic.com/','on'),(37,'comment_max_links','2','on'),(38,'gmt_offset','0','on'),(39,'default_email_category','1','on'),(40,'recently_edited','','off'),(41,'template','twentytwentyfive','on'),(42,'stylesheet','twentytwentyfive','on'),(43,'comment_registration','0','on'),(44,'html_type','text/html','on'),(45,'use_trackback','0','on'),(46,'default_role','subscriber','on'),(47,'db_version','61833','on'),(48,'uploads_use_yearmonth_folders','0','on'),(49,'upload_path','','on'),(50,'blog_public','1','on'),(51,'default_link_category','2','on'),(52,'show_on_front','posts','on'),(53,'tag_base','','on'),(54,'show_avatars','1','on'),(55,'avatar_rating','G','on'),(56,'upload_url_path','','on'),(57,'thumbnail_size_w','150','on'),(58,'thumbnail_size_h','150','on'),(59,'thumbnail_crop','1','on'),(60,'medium_size_w','300','on'),(61,'medium_size_h','300','on'),(62,'avatar_default','mystery','on'),(63,'large_size_w','1024','on'),(64,'large_size_h','1024','on'),(65,'image_default_link_type','none','on'),(66,'image_default_size','','on'),(67,'image_default_align','','on'),(68,'close_comments_for_old_posts','0','on'),(69,'close_comments_days_old','14','on'),(70,'thread_comments','1','on'),(71,'thread_comments_depth','5','on'),(72,'page_comments','0','on'),(73,'comments_per_page','50','on'),(74,'default_comments_page','newest','on'),(75,'comment_order','asc','on'),(76,'sticky_posts','a:1:{i:0;i:12;}','on'),(77,'widget_categories','a:0:{}','on'),(78,'widget_text','a:0:{}','on'),(79,'widget_rss','a:0:{}','on'),(80,'uninstall_plugins','a:0:{}','off'),(81,'timezone_string','','on'),(82,'page_for_posts','0','on'),(83,'page_on_front','0','on'),(84,'default_post_format','0','on'),(85,'link_manager_enabled','0','on'),(86,'finished_splitting_shared_terms','1','on'),(87,'site_icon','0','on'),(88,'medium_large_size_w','768','on'),(89,'medium_large_size_h','0','on'),(90,'wp_page_for_privacy_policy','0','on'),(91,'show_comments_cookies_opt_in','1','on'),(92,'admin_email_lifespan','1767261600','on'),(93,'disallowed_keys','','off'),(94,'comment_previously_approved','1','on'),(95,'auto_plugin_theme_update_emails','a:0:{}','off'),(96,'auto_update_core_dev','enabled','on'),(97,'auto_update_core_minor','enabled','on'),(98,'auto_update_core_major','enabled','on'),(99,'wp_force_deactivated_plugins','a:0:{}','on'),(100,'wp_attachment_pages_enabled','0','on'),(101,'wp_notes_notify','1','on'),(102,'initial_db_version','61833','on'),(103,'wp_user_roles','a:8:{s:13:\"administrator\";a:2:{s:4:\"name\";s:13:\"Administrator\";s:12:\"capabilities\";a:115:{s:13:\"switch_themes\";b:1;s:11:\"edit_themes\";b:1;s:16:\"activate_plugins\";b:1;s:12:\"edit_plugins\";b:1;s:10:\"edit_users\";b:1;s:10:\"edit_files\";b:1;s:14:\"manage_options\";b:1;s:17:\"moderate_comments\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:12:\"upload_files\";b:1;s:6:\"import\";b:1;s:15:\"unfiltered_html\";b:1;s:10:\"edit_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:10:\"edit_pages\";b:1;s:4:\"read\";b:1;s:8:\"level_10\";b:1;s:7:\"level_9\";b:1;s:7:\"level_8\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:17:\"edit_others_pages\";b:1;s:20:\"edit_published_pages\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_pages\";b:1;s:19:\"delete_others_pages\";b:1;s:22:\"delete_published_pages\";b:1;s:12:\"delete_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:22:\"delete_published_posts\";b:1;s:20:\"delete_private_posts\";b:1;s:18:\"edit_private_posts\";b:1;s:18:\"read_private_posts\";b:1;s:20:\"delete_private_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"read_private_pages\";b:1;s:12:\"delete_users\";b:1;s:12:\"create_users\";b:1;s:17:\"unfiltered_upload\";b:1;s:14:\"edit_dashboard\";b:1;s:14:\"update_plugins\";b:1;s:14:\"delete_plugins\";b:1;s:15:\"install_plugins\";b:1;s:13:\"update_themes\";b:1;s:14:\"install_themes\";b:1;s:11:\"update_core\";b:1;s:10:\"list_users\";b:1;s:12:\"remove_users\";b:1;s:13:\"promote_users\";b:1;s:18:\"edit_theme_options\";b:1;s:13:\"delete_themes\";b:1;s:6:\"export\";b:1;s:18:\"manage_woocommerce\";b:1;s:16:\"create_customers\";b:1;s:24:\"view_woocommerce_reports\";b:1;s:12:\"edit_product\";b:1;s:12:\"read_product\";b:1;s:14:\"delete_product\";b:1;s:13:\"edit_products\";b:1;s:20:\"edit_others_products\";b:1;s:16:\"publish_products\";b:1;s:21:\"read_private_products\";b:1;s:15:\"delete_products\";b:1;s:23:\"delete_private_products\";b:1;s:25:\"delete_published_products\";b:1;s:22:\"delete_others_products\";b:1;s:21:\"edit_private_products\";b:1;s:23:\"edit_published_products\";b:1;s:20:\"manage_product_terms\";b:1;s:18:\"edit_product_terms\";b:1;s:20:\"delete_product_terms\";b:1;s:20:\"assign_product_terms\";b:1;s:15:\"edit_shop_order\";b:1;s:15:\"read_shop_order\";b:1;s:17:\"delete_shop_order\";b:1;s:16:\"edit_shop_orders\";b:1;s:23:\"edit_others_shop_orders\";b:1;s:19:\"publish_shop_orders\";b:1;s:24:\"read_private_shop_orders\";b:1;s:18:\"delete_shop_orders\";b:1;s:26:\"delete_private_shop_orders\";b:1;s:28:\"delete_published_shop_orders\";b:1;s:25:\"delete_others_shop_orders\";b:1;s:24:\"edit_private_shop_orders\";b:1;s:26:\"edit_published_shop_orders\";b:1;s:23:\"manage_shop_order_terms\";b:1;s:21:\"edit_shop_order_terms\";b:1;s:23:\"delete_shop_order_terms\";b:1;s:23:\"assign_shop_order_terms\";b:1;s:16:\"edit_shop_coupon\";b:1;s:16:\"read_shop_coupon\";b:1;s:18:\"delete_shop_coupon\";b:1;s:17:\"edit_shop_coupons\";b:1;s:24:\"edit_others_shop_coupons\";b:1;s:20:\"publish_shop_coupons\";b:1;s:25:\"read_private_shop_coupons\";b:1;s:19:\"delete_shop_coupons\";b:1;s:27:\"delete_private_shop_coupons\";b:1;s:29:\"delete_published_shop_coupons\";b:1;s:26:\"delete_others_shop_coupons\";b:1;s:25:\"edit_private_shop_coupons\";b:1;s:27:\"edit_published_shop_coupons\";b:1;s:24:\"manage_shop_coupon_terms\";b:1;s:22:\"edit_shop_coupon_terms\";b:1;s:24:\"delete_shop_coupon_terms\";b:1;s:24:\"assign_shop_coupon_terms\";b:1;}}s:6:\"editor\";a:2:{s:4:\"name\";s:6:\"Editor\";s:12:\"capabilities\";a:34:{s:17:\"moderate_comments\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:12:\"upload_files\";b:1;s:15:\"unfiltered_html\";b:1;s:10:\"edit_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:10:\"edit_pages\";b:1;s:4:\"read\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:17:\"edit_others_pages\";b:1;s:20:\"edit_published_pages\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_pages\";b:1;s:19:\"delete_others_pages\";b:1;s:22:\"delete_published_pages\";b:1;s:12:\"delete_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:22:\"delete_published_posts\";b:1;s:20:\"delete_private_posts\";b:1;s:18:\"edit_private_posts\";b:1;s:18:\"read_private_posts\";b:1;s:20:\"delete_private_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"read_private_pages\";b:1;}}s:6:\"author\";a:2:{s:4:\"name\";s:6:\"Author\";s:12:\"capabilities\";a:10:{s:12:\"upload_files\";b:1;s:10:\"edit_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:4:\"read\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:12:\"delete_posts\";b:1;s:22:\"delete_published_posts\";b:1;}}s:11:\"contributor\";a:2:{s:4:\"name\";s:11:\"Contributor\";s:12:\"capabilities\";a:5:{s:10:\"edit_posts\";b:1;s:4:\"read\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:12:\"delete_posts\";b:1;}}s:10:\"subscriber\";a:2:{s:4:\"name\";s:10:\"Subscriber\";s:12:\"capabilities\";a:2:{s:4:\"read\";b:1;s:7:\"level_0\";b:1;}}s:8:\"customer\";a:2:{s:4:\"name\";s:8:\"Customer\";s:12:\"capabilities\";a:1:{s:4:\"read\";b:1;}}s:12:\"shop_manager\";a:2:{s:4:\"name\";s:12:\"Shop manager\";s:12:\"capabilities\";a:93:{s:7:\"level_9\";b:1;s:7:\"level_8\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:4:\"read\";b:1;s:18:\"read_private_pages\";b:1;s:18:\"read_private_posts\";b:1;s:10:\"edit_posts\";b:1;s:10:\"edit_pages\";b:1;s:20:\"edit_published_posts\";b:1;s:20:\"edit_published_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"edit_private_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:17:\"edit_others_pages\";b:1;s:13:\"publish_posts\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_posts\";b:1;s:12:\"delete_pages\";b:1;s:20:\"delete_private_pages\";b:1;s:20:\"delete_private_posts\";b:1;s:22:\"delete_published_pages\";b:1;s:22:\"delete_published_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:19:\"delete_others_pages\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:17:\"moderate_comments\";b:1;s:12:\"upload_files\";b:1;s:6:\"export\";b:1;s:6:\"import\";b:1;s:10:\"list_users\";b:1;s:18:\"edit_theme_options\";b:1;s:18:\"manage_woocommerce\";b:1;s:16:\"create_customers\";b:1;s:24:\"view_woocommerce_reports\";b:1;s:12:\"edit_product\";b:1;s:12:\"read_product\";b:1;s:14:\"delete_product\";b:1;s:13:\"edit_products\";b:1;s:20:\"edit_others_products\";b:1;s:16:\"publish_products\";b:1;s:21:\"read_private_products\";b:1;s:15:\"delete_products\";b:1;s:23:\"delete_private_products\";b:1;s:25:\"delete_published_products\";b:1;s:22:\"delete_others_products\";b:1;s:21:\"edit_private_products\";b:1;s:23:\"edit_published_products\";b:1;s:20:\"manage_product_terms\";b:1;s:18:\"edit_product_terms\";b:1;s:20:\"delete_product_terms\";b:1;s:20:\"assign_product_terms\";b:1;s:15:\"edit_shop_order\";b:1;s:15:\"read_shop_order\";b:1;s:17:\"delete_shop_order\";b:1;s:16:\"edit_shop_orders\";b:1;s:23:\"edit_others_shop_orders\";b:1;s:19:\"publish_shop_orders\";b:1;s:24:\"read_private_shop_orders\";b:1;s:18:\"delete_shop_orders\";b:1;s:26:\"delete_private_shop_orders\";b:1;s:28:\"delete_published_shop_orders\";b:1;s:25:\"delete_others_shop_orders\";b:1;s:24:\"edit_private_shop_orders\";b:1;s:26:\"edit_published_shop_orders\";b:1;s:23:\"manage_shop_order_terms\";b:1;s:21:\"edit_shop_order_terms\";b:1;s:23:\"delete_shop_order_terms\";b:1;s:23:\"assign_shop_order_terms\";b:1;s:16:\"edit_shop_coupon\";b:1;s:16:\"read_shop_coupon\";b:1;s:18:\"delete_shop_coupon\";b:1;s:17:\"edit_shop_coupons\";b:1;s:24:\"edit_others_shop_coupons\";b:1;s:20:\"publish_shop_coupons\";b:1;s:25:\"read_private_shop_coupons\";b:1;s:19:\"delete_shop_coupons\";b:1;s:27:\"delete_private_shop_coupons\";b:1;s:29:\"delete_published_shop_coupons\";b:1;s:26:\"delete_others_shop_coupons\";b:1;s:25:\"edit_private_shop_coupons\";b:1;s:27:\"edit_published_shop_coupons\";b:1;s:24:\"manage_shop_coupon_terms\";b:1;s:22:\"edit_shop_coupon_terms\";b:1;s:24:\"delete_shop_coupon_terms\";b:1;s:24:\"assign_shop_coupon_terms\";b:1;}}s:7:\"pb_role\";a:2:{s:4:\"name\";s:7:\"PB Role\";s:12:\"capabilities\";a:3:{s:4:\"read\";b:1;s:11:\"pb_role_cap\";b:1;s:7:\"level_3\";b:1;}}}','on'),(104,'fresh_site','0','off'),(105,'user_count','16','off'),(106,'widget_block','a:6:{i:2;a:1:{s:7:\"content\";s:19:\"<!-- wp:search /-->\";}i:3;a:1:{s:7:\"content\";s:154:\"<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:heading --><h2>Recent Posts</h2><!-- /wp:heading --><!-- wp:latest-posts /--></div><!-- /wp:group -->\";}i:4;a:1:{s:7:\"content\";s:227:\"<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:heading --><h2>Recent Comments</h2><!-- /wp:heading --><!-- wp:latest-comments {\"displayAvatar\":false,\"displayDate\":false,\"displayExcerpt\":false} /--></div><!-- /wp:group -->\";}i:5;a:1:{s:7:\"content\";s:146:\"<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:heading --><h2>Archives</h2><!-- /wp:heading --><!-- wp:archives /--></div><!-- /wp:group -->\";}i:6;a:1:{s:7:\"content\";s:150:\"<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:heading --><h2>Categories</h2><!-- /wp:heading --><!-- wp:categories /--></div><!-- /wp:group -->\";}s:12:\"_multiwidget\";i:1;}','auto'),(107,'sidebars_widgets','a:4:{s:19:\"wp_inactive_widgets\";a:0:{}s:9:\"sidebar-1\";a:3:{i:0;s:7:\"block-2\";i:1;s:7:\"block-3\";i:2;s:7:\"block-4\";}s:9:\"sidebar-2\";a:2:{i:0;s:7:\"block-5\";i:1;s:7:\"block-6\";}s:13:\"array_version\";i:3;}','auto'),(108,'widget_pages','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(109,'widget_calendar','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(110,'widget_archives','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(111,'widget_media_audio','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(112,'widget_media_image','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(113,'widget_media_gallery','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(114,'widget_media_video','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(115,'widget_meta','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(116,'widget_search','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(117,'widget_recent-posts','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(118,'widget_recent-comments','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(119,'widget_tag_cloud','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(120,'widget_nav_menu','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(121,'widget_custom_html','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(131,'action_scheduler_hybrid_store_demarkation','4','auto'),(132,'schema-ActionScheduler_StoreSchema','8.0.1767261600','auto'),(133,'schema-ActionScheduler_LoggerSchema','3.0.1767261600','auto'),(142,'woocommerce_newly_installed','yes','auto'),(143,'woocommerce_order_stats_has_fulfillment_column','no','off'),(144,'woocommerce_schema_version','920','auto'),(145,'woocommerce_store_address','','on'),(146,'woocommerce_store_address_2','','on'),(147,'woocommerce_store_city','','on'),(148,'woocommerce_default_country','US:CA','on'),(149,'woocommerce_store_postcode','','on'),(150,'woocommerce_allowed_countries','all','on'),(151,'woocommerce_all_except_countries','','on'),(152,'woocommerce_specific_allowed_countries','','on'),(153,'woocommerce_ship_to_countries','','on'),(154,'woocommerce_specific_ship_to_countries','','on'),(155,'woocommerce_default_customer_address','base','on'),(156,'woocommerce_address_autocomplete_enabled','no','on'),(157,'woocommerce_calc_taxes','yes','on'),(158,'woocommerce_enable_coupons','yes','on'),(159,'woocommerce_calc_discounts_sequentially','no','off'),(160,'woocommerce_currency','USD','on'),(161,'woocommerce_currency_pos','left','on'),(162,'woocommerce_price_thousand_sep',',','on'),(163,'woocommerce_price_decimal_sep','.','on'),(164,'woocommerce_price_num_decimals','2','on'),(165,'woocommerce_shop_page_id','0','on'),(166,'woocommerce_cart_redirect_after_add','no','on'),(167,'woocommerce_enable_ajax_add_to_cart','yes','on'),(168,'woocommerce_placeholder_image','0','on'),(169,'woocommerce_weight_unit','lbs','on'),(170,'woocommerce_dimension_unit','in','on'),(171,'woocommerce_enable_reviews','yes','on'),(172,'woocommerce_review_rating_verification_label','yes','off'),(173,'woocommerce_review_rating_verification_required','no','off'),(174,'woocommerce_enable_review_rating','yes','on'),(175,'woocommerce_review_rating_required','yes','off'),(176,'woocommerce_manage_stock','yes','on'),(177,'woocommerce_hold_stock_minutes','60','off'),(178,'woocommerce_notify_low_stock','yes','off'),(179,'woocommerce_notify_no_stock','yes','off'),(180,'woocommerce_notify_backorder','yes','off'),(181,'woocommerce_stock_email_recipient','admin@pressbridge.test','off'),(182,'woocommerce_notify_low_stock_amount','2','off'),(183,'woocommerce_notify_no_stock_amount','0','on'),(184,'woocommerce_hide_out_of_stock_items','no','on'),(185,'woocommerce_stock_format','','on'),(186,'woocommerce_file_download_method','force','off'),(187,'woocommerce_downloads_redirect_fallback_allowed','no','off'),(188,'woocommerce_downloads_require_login','no','off'),(189,'woocommerce_downloads_grant_access_after_payment','yes','off'),(190,'woocommerce_downloads_deliver_inline','','off'),(191,'woocommerce_downloads_add_hash_to_filename','yes','on'),(192,'woocommerce_downloads_count_partial','yes','on'),(194,'woocommerce_attribute_lookup_direct_updates','no','on'),(195,'woocommerce_attribute_lookup_optimized_updates','no','on'),(196,'woocommerce_product_match_featured_image_by_sku','no','on'),(197,'woocommerce_prices_include_tax','no','on'),(198,'woocommerce_tax_based_on','shipping','on'),(199,'woocommerce_shipping_tax_class','inherit','on'),(200,'woocommerce_tax_round_at_subtotal','no','on'),(201,'woocommerce_tax_classes','','on'),(202,'woocommerce_tax_display_shop','excl','on'),(203,'woocommerce_tax_display_cart','excl','on'),(204,'woocommerce_price_display_suffix','','on'),(205,'woocommerce_tax_total_display','itemized','off'),(206,'woocommerce_enable_shipping_calc','yes','off'),(207,'woocommerce_shipping_cost_requires_address','no','on'),(208,'woocommerce_shipping_hide_rates_when_free','no','off'),(209,'woocommerce_ship_to_destination','billing','off'),(210,'woocommerce_shipping_debug_mode','no','on'),(211,'woocommerce_enable_guest_checkout','yes','off'),(212,'woocommerce_enable_checkout_login_reminder','no','off'),(213,'woocommerce_enable_signup_and_login_from_checkout','no','off'),(214,'woocommerce_enable_myaccount_registration','no','off'),(215,'woocommerce_registration_generate_password','yes','off'),(216,'woocommerce_registration_generate_username','yes','off'),(217,'woocommerce_erasure_request_removes_order_data','no','off'),(218,'woocommerce_erasure_request_removes_download_data','no','off'),(219,'woocommerce_allow_bulk_remove_personal_data','no','off'),(220,'woocommerce_registration_privacy_policy_text','PB registration privacy text.','on'),(221,'woocommerce_checkout_privacy_policy_text','PB checkout privacy text.','on'),(222,'woocommerce_delete_inactive_accounts','a:2:{s:6:\"number\";s:0:\"\";s:4:\"unit\";s:6:\"months\";}','off'),(223,'woocommerce_trash_pending_orders','','off'),(224,'woocommerce_trash_failed_orders','','off'),(225,'woocommerce_trash_cancelled_orders','','off'),(226,'woocommerce_anonymize_refunded_orders','a:2:{s:6:\"number\";s:0:\"\";s:4:\"unit\";s:6:\"months\";}','off'),(227,'woocommerce_anonymize_completed_orders','a:2:{s:6:\"number\";s:0:\"\";s:4:\"unit\";s:6:\"months\";}','off'),(228,'woocommerce_email_from_address','admin@pressbridge.test','off'),(229,'woocommerce_email_reply_to_enabled','no','off'),(230,'woocommerce_email_reply_to_name','','off'),(231,'woocommerce_email_reply_to_address','','off'),(232,'woocommerce_email_header_image','','off'),(233,'woocommerce_email_header_image_width','120','on'),(234,'woocommerce_email_header_alignment','left','on'),(235,'woocommerce_email_font_family','Helvetica','on'),(236,'woocommerce_email_footer_text','PB e-mail footer for {site_title}.','off'),(237,'woocommerce_email_base_color','#720eec','off'),(238,'woocommerce_email_background_color','#f7f7f7','off'),(239,'woocommerce_email_body_background_color','#ffffff','off'),(240,'woocommerce_email_text_color','#3c3c3c','off'),(241,'woocommerce_email_footer_text_color','#3c3c3c','off'),(242,'woocommerce_email_auto_sync_with_theme','no','off'),(243,'woocommerce_pos_store_address','','on'),(244,'woocommerce_pos_store_phone','','on'),(245,'woocommerce_pos_store_email','admin@pressbridge.test','on'),(246,'woocommerce_pos_refund_returns_policy','','on'),(247,'woocommerce_cart_page_id','0','off'),(248,'woocommerce_checkout_page_id','0','off'),(249,'woocommerce_myaccount_page_id','0','off'),(250,'woocommerce_terms_page_id','0','off'),(251,'woocommerce_refund_returns_page_id','0','off'),(252,'woocommerce_force_ssl_checkout','no','on'),(253,'woocommerce_unforce_ssl_checkout','no','on'),(254,'woocommerce_checkout_pay_endpoint','order-pay','on'),(255,'woocommerce_checkout_order_received_endpoint','order-received','on'),(256,'woocommerce_myaccount_add_payment_method_endpoint','add-payment-method','on'),(257,'woocommerce_myaccount_delete_payment_method_endpoint','delete-payment-method','on'),(258,'woocommerce_myaccount_set_default_payment_method_endpoint','set-default-payment-method','on'),(259,'woocommerce_myaccount_orders_endpoint','orders','on'),(260,'woocommerce_myaccount_view_order_endpoint','view-order','on'),(261,'woocommerce_myaccount_downloads_endpoint','downloads','on'),(262,'woocommerce_myaccount_edit_account_endpoint','edit-account','on'),(263,'woocommerce_myaccount_edit_address_endpoint','edit-address','on'),(264,'woocommerce_myaccount_payment_methods_endpoint','payment-methods','on'),(265,'woocommerce_myaccount_lost_password_endpoint','lost-password','on'),(266,'woocommerce_logout_endpoint','customer-logout','on'),(267,'woocommerce_allow_tracking','no','on'),(268,'woocommerce_show_marketplace_suggestions','no','off'),(269,'woocommerce_custom_orders_table_enabled','yes','on'),(270,'woocommerce_analytics_enabled','yes','on'),(271,'woocommerce_feature_rate_limit_checkout_enabled','no','on'),(272,'woocommerce_feature_order_withdrawal_enabled','no','on'),(273,'woocommerce_queue_flush_rewrite_rules','no','auto'),(274,'woocommerce_feature_order_attribution_enabled','yes','on'),(275,'woocommerce_hpos_datastore_caching_enabled','no','on'),(276,'woocommerce_feature_remote_logging_enabled','yes','on'),(277,'woocommerce_feature_deferred_transactional_emails_enabled','no','on'),(278,'woocommerce_feature_customer_review_request_enabled','no','on'),(279,'woocommerce_feature_email_improvements_enabled','no','on'),(282,'woocommerce_email_improvements_disabled_count','1','auto'),(283,'woocommerce_email_improvements_first_disabled_at','2026-01-01 10:00:00','auto'),(284,'woocommerce_email_improvements_last_disabled_at','2026-01-01 10:00:00','auto'),(285,'woocommerce_feature_blueprint_enabled','yes','on'),(286,'woocommerce_feature_cost_of_goods_sold_enabled','no','on'),(287,'woocommerce_feature_product_gallery_videos_enabled','no','on'),(288,'woocommerce_hpos_fts_index_enabled','no','on'),(289,'woocommerce_feature_block_email_editor_enabled','no','on'),(290,'woocommerce_feature_destroy-empty-sessions_enabled','no','on'),(291,'woocommerce_feature_rest_api_caching_enabled','no','on'),(292,'woocommerce_cart_save_for_later_enabled','no','on'),(293,'woocommerce_product_wishlist_enabled','no','on'),(294,'woocommerce_feature_product_instance_caching_enabled','no','on'),(295,'woocommerce_feature_customer_stock_notifications_enabled','no','on'),(296,'woocommerce_feature_block_editor_unified_assets_enabled','no','on'),(297,'woocommerce_feature_extensible_abilities_enabled','no','on'),(298,'woocommerce_single_image_width','600','on'),(299,'woocommerce_thumbnail_image_width','300','on'),(300,'woocommerce_checkout_highlight_required_fields','yes','on'),(301,'woocommerce_demo_store','no','off'),(302,'wc_downloads_approved_directories_mode','enabled','auto'),(303,'woocommerce_permalinks','a:5:{s:12:\"product_base\";s:7:\"product\";s:13:\"category_base\";s:16:\"product-category\";s:8:\"tag_base\";s:11:\"product-tag\";s:14:\"attribute_base\";s:0:\"\";s:22:\"use_verbose_page_rules\";b:0;}','auto'),(306,'default_product_cat','15','auto'),(309,'woocommerce_paypal_settings','a:25:{s:7:\"enabled\";s:2:\"no\";s:5:\"title\";s:6:\"PayPal\";s:11:\"description\";s:31:\"PB placeholder for description.\";s:5:\"email\";s:22:\"admin@pressbridge.test\";s:8:\"advanced\";s:0:\"\";s:8:\"testmode\";s:2:\"no\";s:13:\"paymentaction\";s:4:\"sale\";s:14:\"paypal_buttons\";s:3:\"yes\";s:14:\"invoice_prefix\";s:3:\"WC-\";s:13:\"send_shipping\";s:3:\"yes\";s:16:\"address_override\";s:2:\"no\";s:5:\"debug\";s:2:\"no\";s:9:\"image_url\";s:0:\"\";s:16:\"ipn_notification\";s:3:\"yes\";s:14:\"receiver_email\";s:22:\"admin@pressbridge.test\";s:14:\"identity_token\";s:0:\"\";s:11:\"api_details\";s:0:\"\";s:12:\"api_username\";s:0:\"\";s:12:\"api_password\";s:0:\"\";s:13:\"api_signature\";s:0:\"\";s:20:\"sandbox_api_username\";s:0:\"\";s:20:\"sandbox_api_password\";s:0:\"\";s:21:\"sandbox_api_signature\";s:0:\"\";s:28:\"transact_onboarding_complete\";s:2:\"no\";s:12:\"_should_load\";s:2:\"no\";}','on'),(310,'woocommerce_version','11.3.1','auto'),(311,'woocommerce_db_version','11.3.1','auto'),(312,'woocommerce_store_id','00000000-0000-4000-8000-000000000001','auto'),(313,'woocommerce_admin_install_timestamp','1767261600','auto'),(314,'woocommerce_inbox_variant_assignment','1','auto'),(315,'woocommerce_remote_variant_assignment','1','auto'),(316,'woocommerce_attribute_lookup_enabled','no','auto'),(321,'woocommerce_admin_notices','a:0:{}','auto'),(322,'woocommerce_maxmind_geolocation_settings','a:1:{s:15:\"database_prefix\";s:32:\"00000000000000000000000000000000\";}','on'),(324,'widget_woocommerce_widget_cart','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(325,'widget_woocommerce_layered_nav_filters','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(326,'widget_woocommerce_layered_nav','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(327,'widget_woocommerce_price_filter','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(328,'widget_woocommerce_product_categories','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(329,'widget_woocommerce_product_search','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(330,'widget_woocommerce_product_tag_cloud','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(331,'widget_woocommerce_products','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(332,'widget_woocommerce_recently_viewed_products','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(333,'widget_woocommerce_top_rated_products','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(334,'widget_woocommerce_recent_reviews','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(335,'widget_woocommerce_rating_filter','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(336,'widget_wc_brands_brand_description','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(337,'widget_woocommerce_brand_nav','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(338,'widget_wc_brands_brand_thumbnails','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(342,'woocommerce_checkout_phone_field','optional','auto'),(343,'woocommerce_checkout_company_field','hidden','auto'),(344,'woocommerce_checkout_address_2_field','optional','auto'),(349,'wp_calendar_block_has_published_posts','1','auto'),(354,'genre_children','a:1:{i:21;a:1:{i:0;i:22;}}','auto'),(355,'pb_scalar_option','pb option value','auto'),(356,'pb_array_option','a:3:{s:7:\"enabled\";b:1;s:5:\"items\";a:2:{i:0;s:3:\"one\";i:1;s:3:\"two\";}s:5:\"count\";i:3;}','auto'),(357,'using_application_passwords','1','off'),(363,'pb_term_evidence','a:5:{s:28:\"PB Arts & Crafts <b>bold</b>\";i:25;s:15:\"PB Email @ Work\";i:26;s:9:\"PB خبر\";i:27;s:15:\"PB Café Crème\";i:28;s:16:\"PB \"Quoted\" Name\";i:29;}','auto'),(365,'category_children','a:2:{i:16;a:1:{i:0;i:17;}i:32;a:1:{i:0;i:33;}}','auto'),(366,'pb_tree_evidence','a:2:{s:6:\"parent\";i:32;s:5:\"child\";i:33;}','auto'),(367,'pb_cap_evidence','a:15:{s:5:\"admin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:1;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:1;s:12:\"edit_plugins\";b:1;s:11:\"edit_themes\";b:1;s:15:\"install_plugins\";b:1;s:11:\"update_core\";b:1;s:10:\"edit_users\";b:1;s:12:\"create_users\";b:1;s:12:\"delete_users\";b:1;s:7:\"level_8\";b:1;s:8:\"level_10\";b:1;}s:7:\"editor1\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:1;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:7:\"author1\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:11:\"subscriber1\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:5:\"multi\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:1;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:6:\"pbcaps\";a:26:{s:4:\"read\";b:0;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:1;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:8:\"pbcustom\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:1;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:1;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:6:\"pbgone\";a:26:{s:4:\"read\";b:0;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:1;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:8:\"pbassign\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:13:\"pbassign_twin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:8:\"pbremove\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:13:\"pbremove_twin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:1;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:7:\"pblevel\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:1;s:8:\"level_10\";b:0;}s:12:\"pblevel_twin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:1;s:8:\"level_10\";b:0;}s:11:\"pbsiteadmin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:1;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:1;s:12:\"edit_plugins\";b:1;s:11:\"edit_themes\";b:1;s:15:\"install_plugins\";b:1;s:11:\"update_core\";b:1;s:10:\"edit_users\";b:1;s:12:\"create_users\";b:1;s:12:\"delete_users\";b:1;s:7:\"level_8\";b:1;s:8:\"level_10\";b:1;}}','auto'),(368,'pb_user_ids','a:10:{s:6:\"pbcaps\";i:6;s:8:\"pbcustom\";i:7;s:6:\"pbgone\";i:8;s:8:\"pbassign\";i:9;s:13:\"pbassign_twin\";i:10;s:8:\"pbremove\";i:11;s:13:\"pbremove_twin\";i:12;s:7:\"pblevel\";i:13;s:12:\"pblevel_twin\";i:14;s:11:\"pbsiteadmin\";i:15;}','auto'),(369,'pb_comment_evidence','a:5:{s:4:\"post\";i:34;s:4:\"twin\";i:35;s:3:\"ids\";a:5:{s:5:\"guest\";i:6;s:5:\"reply\";i:7;s:7:\"pending\";i:8;s:8:\"pingback\";i:9;s:4:\"note\";i:10;}s:5:\"count\";i:3;s:6:\"stored\";i:3;}','auto'),(370,'theme_mods_twentytwentyfive','a:1:{s:18:\"nav_menu_locations\";a:1:{s:6:\"header\";i:24;}}','auto'),(372,'woocommerce_default_homepage_layout','two_columns','auto'),(373,'woocommerce_task_list_hidden_lists','a:1:{i:0;s:5:\"setup\";}','auto'),(374,'woocommerce_coming_soon','no','auto'),(375,'woocommerce_analytics_scheduled_import','no','auto'),(376,'woocommerce_onboarding_profile','a:1:{s:7:\"skipped\";b:1;}','auto'),(377,'wc_variation_gallery_migration_completed_at','1767261600','auto'),(378,'action_scheduler_migration_status','complete','auto'),(379,'as_has_wp_comment_logs','no','on'),(380,'woocommerce_custom_orders_table_created','yes','auto'),(381,'woocommerce_custom_orders_table_data_sync_enabled','yes','auto'),(384,'wc_pending_batch_processes','a:0:{}','off'),(389,'product_cat_children','a:1:{i:34;a:1:{i:0;i:35;}}','auto'),(395,'woocommerce_task_list_tracked_completed_tasks','a:1:{i:0;s:8:\"products\";}','auto'),(430,'woocommerce_task_list_tracked_completed_actions','a:1:{i:0;s:3:\"tax\";}','auto');
/*!40000 ALTER TABLE `wp_options` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_postmeta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_postmeta` (
  `meta_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `post_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`meta_id`),
  KEY `post_id` (`post_id`),
  KEY `meta_key` (`meta_key`(191))
) ENGINE=InnoDB AUTO_INCREMENT=671 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_postmeta` DISABLE KEYS */;
INSERT INTO `wp_postmeta` VALUES (5,10,'_pingme','1'),(6,10,'_encloseme','1'),(7,10,'pb_scalar','pb post meta value'),(8,10,'pb_array','a:2:{s:4:\"size\";s:5:\"large\";s:5:\"flags\";a:3:{i:0;i:1;i:1;i:2;i:2;i:3;}}'),(9,10,'pb_multi','first'),(10,10,'pb_multi','second'),(11,11,'_wp_attached_file','pb-pixel.png'),(12,11,'_wp_attachment_metadata','a:6:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:8:\"filesize\";i:70;s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:13:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}s:3:\"alt\";s:0:\"\";}}'),(13,10,'_thumbnail_id','11'),(14,12,'_pingme','1'),(15,12,'_encloseme','1'),(16,13,'_pingme','1'),(17,13,'_encloseme','1'),(18,15,'_pingme','1'),(19,15,'_encloseme','1'),(20,16,'_pingme','1'),(21,16,'_encloseme','1'),(22,20,'_pingme','1'),(23,20,'_encloseme','1'),(24,20,'_wp_trash_meta_status','publish'),(25,20,'_wp_trash_meta_time','1767261600'),(26,20,'_wp_desired_post_slug','pb-trashed-post'),(27,27,'_menu_item_type','post_type'),(28,27,'_menu_item_menu_item_parent','0'),(29,27,'_menu_item_object_id','22'),(30,27,'_menu_item_object','page'),(31,27,'_menu_item_target',''),(32,27,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(33,27,'_menu_item_xfn',''),(34,27,'_menu_item_url',''),(35,28,'_menu_item_type','post_type'),(36,28,'_menu_item_menu_item_parent','27'),(37,28,'_menu_item_object_id','12'),(38,28,'_menu_item_object','post'),(39,28,'_menu_item_target',''),(40,28,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(41,28,'_menu_item_xfn',''),(42,28,'_menu_item_url',''),(43,29,'_menu_item_type','taxonomy'),(44,29,'_menu_item_menu_item_parent','0'),(45,29,'_menu_item_object_id','16'),(46,29,'_menu_item_object','category'),(47,29,'_menu_item_target',''),(48,29,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(49,29,'_menu_item_xfn',''),(50,29,'_menu_item_url',''),(51,30,'_menu_item_type','custom'),(52,30,'_menu_item_menu_item_parent','0'),(53,30,'_menu_item_object_id','30'),(54,30,'_menu_item_object','custom'),(55,30,'_menu_item_target',''),(56,30,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(57,30,'_menu_item_xfn',''),(58,30,'_menu_item_url','https://example.com/pressbridge'),(59,31,'_wp_attached_file','pb-pixel.png'),(60,31,'_wp_attachment_metadata','a:6:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:8:\"filesize\";i:70;s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:13:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}s:3:\"alt\";s:0:\"\";}}'),(61,32,'_wp_attached_file','pb-pixel.png'),(62,32,'_wp_attachment_metadata','a:6:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:8:\"filesize\";i:70;s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:13:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}s:3:\"alt\";s:0:\"\";}}'),(63,33,'_menu_item_type','custom'),(64,33,'_menu_item_menu_item_parent','0'),(65,33,'_menu_item_object_id','33'),(66,33,'_menu_item_object','custom'),(67,33,'_menu_item_target',''),(68,33,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(69,33,'_menu_item_xfn',''),(70,33,'_menu_item_url','https://example.com/pressbridge-draft'),(71,34,'_pingme','1'),(72,34,'_encloseme','1'),(73,35,'_pingme','1'),(74,35,'_encloseme','1'),(75,36,'_menu_item_type','custom'),(76,36,'_menu_item_menu_item_parent','28'),(77,36,'_menu_item_object_id','36'),(78,36,'_menu_item_object','custom'),(79,36,'_menu_item_target',''),(80,36,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(81,36,'_menu_item_xfn',''),(82,36,'_menu_item_url','https://example.com/pressbridge-grandchild'),(83,37,'_menu_item_type','post_type'),(84,37,'_menu_item_menu_item_parent','0'),(85,37,'_menu_item_object_id','23'),(86,37,'_menu_item_object','page'),(87,37,'_menu_item_target',''),(88,37,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(89,37,'_menu_item_xfn',''),(90,37,'_menu_item_url',''),(91,38,'_menu_item_type','taxonomy'),(92,38,'_menu_item_menu_item_parent','0'),(93,38,'_menu_item_object_id','21'),(94,38,'_menu_item_object','genre'),(95,38,'_menu_item_target',''),(96,38,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(97,38,'_menu_item_xfn',''),(98,38,'_menu_item_url',''),(99,39,'_menu_item_type','post_type'),(100,39,'_menu_item_menu_item_parent','0'),(101,39,'_menu_item_object_id','17'),(102,39,'_menu_item_object','post'),(103,39,'_menu_item_target',''),(104,39,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(105,39,'_menu_item_xfn',''),(106,39,'_menu_item_url',''),(107,40,'_wp_trash_meta_status','publish'),(108,40,'_wp_trash_meta_time','1767261600'),(109,40,'_wp_desired_post_slug','pb-menu-trashed-target'),(110,42,'_menu_item_type','post_type'),(111,42,'_menu_item_menu_item_parent','0'),(112,42,'_menu_item_object_id','40'),(113,42,'_menu_item_object','page'),(114,42,'_menu_item_target',''),(115,42,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(116,42,'_menu_item_xfn',''),(117,42,'_menu_item_url',''),(118,43,'_sku','PB-SIMPLE'),(119,43,'_regular_price','20.00'),(120,43,'_sale_price','15.00'),(121,43,'total_sales','3'),(122,43,'_tax_status','taxable'),(123,43,'_tax_class',''),(124,43,'_manage_stock','yes'),(125,43,'_backorders','no'),(126,43,'_sold_individually','no'),(127,43,'_weight','0.5'),(128,43,'_virtual','no'),(129,43,'_downloadable','no'),(130,43,'_download_limit','-1'),(131,43,'_download_expiry','-1'),(132,43,'_stock','47'),(133,43,'_stock_status','instock'),(134,43,'_wc_average_rating','0'),(135,43,'_wc_review_count','0'),(136,43,'_product_version','11.3.1'),(137,43,'_price','15.00'),(138,44,'_sku','PB-VARIABLE'),(139,44,'total_sales','2'),(140,44,'_tax_status','taxable'),(141,44,'_tax_class',''),(142,44,'_manage_stock','no'),(143,44,'_backorders','no'),(144,44,'_sold_individually','no'),(145,44,'_virtual','no'),(146,44,'_downloadable','no'),(147,44,'_download_limit','-1'),(148,44,'_download_expiry','-1'),(149,44,'_stock',NULL),(150,44,'_stock_status','instock'),(151,44,'_wc_average_rating','0'),(152,44,'_wc_review_count','0'),(153,44,'_product_attributes','a:1:{s:8:\"pa_color\";a:6:{s:4:\"name\";s:8:\"pa_color\";s:5:\"value\";s:0:\"\";s:8:\"position\";i:0;s:10:\"is_visible\";i:1;s:12:\"is_variation\";i:1;s:11:\"is_taxonomy\";i:1;}}'),(154,44,'_product_version','11.3.1'),(155,45,'_variation_description',''),(156,45,'_sku','PB-VARIABLE-RED'),(157,45,'_regular_price','25.00'),(158,45,'total_sales','0'),(159,45,'_tax_status','taxable'),(160,45,'_tax_class','parent'),(161,45,'_manage_stock','yes'),(162,45,'_backorders','no'),(163,45,'_sold_individually','no'),(164,45,'_virtual','no'),(165,45,'_downloadable','no'),(166,45,'_download_limit','-1'),(167,45,'_download_expiry','-1'),(168,45,'_stock','9'),(169,45,'_stock_status','instock'),(170,45,'_wc_average_rating','0'),(171,45,'_wc_review_count','0'),(172,45,'attribute_pa_color','red'),(173,45,'_price','25.00'),(174,45,'_product_version','11.3.1'),(175,46,'_variation_description',''),(176,46,'_sku','PB-VARIABLE-BLUE'),(177,46,'_regular_price','27.00'),(178,46,'total_sales','0'),(179,46,'_tax_status','taxable'),(180,46,'_tax_class','parent'),(181,46,'_manage_stock','yes'),(182,46,'_backorders','no'),(183,46,'_sold_individually','no'),(184,46,'_virtual','no'),(185,46,'_downloadable','no'),(186,46,'_download_limit','-1'),(187,46,'_download_expiry','-1'),(188,46,'_stock','4'),(189,46,'_stock_status','instock'),(190,46,'_wc_average_rating','0'),(191,46,'_wc_review_count','0'),(192,46,'attribute_pa_color','blue'),(193,46,'_price','27.00'),(194,46,'_product_version','11.3.1'),(197,47,'_sku','PB-CHILD-1'),(198,47,'_regular_price','10.00'),(199,47,'total_sales','1'),(200,47,'_tax_status','taxable'),(201,47,'_tax_class',''),(202,47,'_manage_stock','no'),(203,47,'_backorders','no'),(204,47,'_sold_individually','no'),(205,47,'_virtual','no'),(206,47,'_downloadable','no'),(207,47,'_download_limit','-1'),(208,47,'_download_expiry','-1'),(209,47,'_stock',NULL),(210,47,'_stock_status','instock'),(211,47,'_wc_average_rating','0'),(212,47,'_wc_review_count','0'),(213,47,'_product_version','11.3.1'),(214,47,'_price','10.00'),(215,48,'_sku','PB-CHILD-2'),(216,48,'_regular_price','12.00'),(217,48,'total_sales','0'),(218,48,'_tax_status','taxable'),(219,48,'_tax_class',''),(220,48,'_manage_stock','no'),(221,48,'_backorders','no'),(222,48,'_sold_individually','no'),(223,48,'_virtual','no'),(224,48,'_downloadable','no'),(225,48,'_download_limit','-1'),(226,48,'_download_expiry','-1'),(227,48,'_stock',NULL),(228,48,'_stock_status','instock'),(229,48,'_wc_average_rating','0'),(230,48,'_wc_review_count','0'),(231,48,'_product_version','11.3.1'),(232,48,'_price','12.00'),(233,49,'_children','a:2:{i:0;i:47;i:1;i:48;}'),(234,49,'_sku','PB-GROUPED'),(235,49,'total_sales','0'),(236,49,'_tax_status','taxable'),(237,49,'_tax_class',''),(238,49,'_manage_stock','no'),(239,49,'_backorders','no'),(240,49,'_sold_individually','no'),(241,49,'_virtual','no'),(242,49,'_downloadable','no'),(243,49,'_download_limit','-1'),(244,49,'_download_expiry','-1'),(245,49,'_stock',NULL),(246,49,'_stock_status','instock'),(247,49,'_wc_average_rating','0'),(248,49,'_wc_review_count','0'),(249,49,'_product_version','11.3.1'),(250,49,'_price','10.00'),(251,49,'_price','12.00'),(252,50,'_sku','PB-EXTERNAL'),(253,50,'_regular_price','30.00'),(254,50,'total_sales','0'),(255,50,'_tax_status','taxable'),(256,50,'_tax_class',''),(257,50,'_manage_stock','no'),(258,50,'_backorders','no'),(259,50,'_sold_individually','no'),(260,50,'_virtual','no'),(261,50,'_downloadable','no'),(262,50,'_download_limit','-1'),(263,50,'_download_expiry','-1'),(264,50,'_stock',NULL),(265,50,'_stock_status','instock'),(266,50,'_wc_average_rating','0'),(267,50,'_wc_review_count','0'),(268,50,'_product_url','https://example.com/pb-external-jacket'),(269,50,'_button_text','Buy at PB Partner'),(270,50,'_product_version','11.3.1'),(271,50,'_price','30.00'),(272,51,'_sku','PB-OOS'),(273,51,'_regular_price','8.00'),(274,51,'total_sales','0'),(275,51,'_tax_status','taxable'),(276,51,'_tax_class',''),(277,51,'_manage_stock','yes'),(278,51,'_backorders','no'),(279,51,'_sold_individually','no'),(280,51,'_virtual','no'),(281,51,'_downloadable','no'),(282,51,'_download_limit','-1'),(283,51,'_download_expiry','-1'),(284,51,'_stock','0'),(285,51,'_stock_status','outofstock'),(286,51,'_wc_average_rating','0'),(287,51,'_wc_review_count','0'),(288,51,'_product_version','11.3.1'),(289,51,'_price','8.00'),(290,52,'_sku','PB-SALE-PAST'),(291,52,'_regular_price','40.00'),(292,52,'_sale_price','30.00'),(293,52,'_sale_price_dates_from','946684800'),(294,52,'_sale_price_dates_to','946771200'),(295,52,'total_sales','0'),(296,52,'_tax_status','taxable'),(297,52,'_tax_class',''),(298,52,'_manage_stock','no'),(299,52,'_backorders','no'),(300,52,'_sold_individually','no'),(301,52,'_virtual','no'),(302,52,'_downloadable','no'),(303,52,'_download_limit','-1'),(304,52,'_download_expiry','-1'),(305,52,'_stock',NULL),(306,52,'_stock_status','instock'),(307,52,'_wc_average_rating','0'),(308,52,'_wc_review_count','0'),(309,52,'_product_version','11.3.1'),(310,52,'_price','40.00'),(311,53,'_sku','PB-SALE-FUTURE'),(312,53,'_regular_price','40.00'),(313,53,'_sale_price','30.00'),(314,53,'_sale_price_dates_from','4070908800'),(315,53,'_sale_price_dates_to','4070995200'),(316,53,'total_sales','0'),(317,53,'_tax_status','taxable'),(318,53,'_tax_class',''),(319,53,'_manage_stock','no'),(320,53,'_backorders','no'),(321,53,'_sold_individually','no'),(322,53,'_virtual','no'),(323,53,'_downloadable','no'),(324,53,'_download_limit','-1'),(325,53,'_download_expiry','-1'),(326,53,'_stock',NULL),(327,53,'_stock_status','instock'),(328,53,'_wc_average_rating','0'),(329,53,'_wc_review_count','0'),(330,53,'_product_version','11.3.1'),(331,53,'_price','40.00'),(332,54,'_sku','PB-SALE-OPEN'),(333,54,'_regular_price','40.00'),(334,54,'_sale_price','30.00'),(335,54,'_sale_price_dates_to','4102358400'),(336,54,'total_sales','0'),(337,54,'_tax_status','taxable'),(338,54,'_tax_class',''),(339,54,'_manage_stock','no'),(340,54,'_backorders','no'),(341,54,'_sold_individually','no'),(342,54,'_virtual','no'),(343,54,'_downloadable','no'),(344,54,'_download_limit','-1'),(345,54,'_download_expiry','-1'),(346,54,'_stock',NULL),(347,54,'_stock_status','instock'),(348,54,'_wc_average_rating','0'),(349,54,'_wc_review_count','0'),(350,54,'_product_version','11.3.1'),(351,54,'_price','30.00'),(352,55,'_sku','PB-VARIABLE-SALE'),(353,55,'total_sales','0'),(354,55,'_tax_status','taxable'),(355,55,'_tax_class',''),(356,55,'_manage_stock','no'),(357,55,'_backorders','no'),(358,55,'_sold_individually','no'),(359,55,'_virtual','no'),(360,55,'_downloadable','no'),(361,55,'_download_limit','-1'),(362,55,'_download_expiry','-1'),(363,55,'_stock',NULL),(364,55,'_stock_status','instock'),(365,55,'_wc_average_rating','0'),(366,55,'_wc_review_count','0'),(367,55,'_product_attributes','a:1:{s:8:\"pa_color\";a:6:{s:4:\"name\";s:8:\"pa_color\";s:5:\"value\";s:0:\"\";s:8:\"position\";i:0;s:10:\"is_visible\";i:1;s:12:\"is_variation\";i:1;s:11:\"is_taxonomy\";i:1;}}'),(368,55,'_product_version','11.3.1'),(369,56,'_variation_description',''),(370,56,'_sku','PB-VARIABLE-SALE-RED'),(371,56,'_regular_price','50.00'),(372,56,'_sale_price','45.00'),(373,56,'total_sales','0'),(374,56,'_tax_status','taxable'),(375,56,'_tax_class','parent'),(376,56,'_manage_stock','no'),(377,56,'_backorders','no'),(378,56,'_sold_individually','no'),(379,56,'_virtual','no'),(380,56,'_downloadable','no'),(381,56,'_download_limit','-1'),(382,56,'_download_expiry','-1'),(383,56,'_stock',NULL),(384,56,'_stock_status','instock'),(385,56,'_wc_average_rating','0'),(386,56,'_wc_review_count','0'),(387,56,'attribute_pa_color','red'),(388,56,'_price','45.00'),(389,56,'_product_version','11.3.1'),(390,57,'_variation_description',''),(391,57,'_sku','PB-VARIABLE-SALE-BLUE'),(392,57,'_regular_price','50.00'),(393,57,'total_sales','0'),(394,57,'_tax_status','taxable'),(395,57,'_tax_class','parent'),(396,57,'_manage_stock','no'),(397,57,'_backorders','no'),(398,57,'_sold_individually','no'),(399,57,'_virtual','no'),(400,57,'_downloadable','no'),(401,57,'_download_limit','-1'),(402,57,'_download_expiry','-1'),(403,57,'_stock',NULL),(404,57,'_stock_status','instock'),(405,57,'_wc_average_rating','0'),(406,57,'_wc_review_count','0'),(407,57,'attribute_pa_color','blue'),(408,57,'_price','50.00'),(409,57,'_product_version','11.3.1'),(412,58,'discount_type','percent'),(413,58,'coupon_amount','10'),(414,58,'individual_use','no'),(415,58,'usage_limit','100'),(416,58,'usage_limit_per_user','0'),(417,58,'limit_usage_to_x_items',NULL),(418,58,'usage_count','1'),(419,58,'date_expires','2114294400'),(420,58,'free_shipping','no'),(421,58,'exclude_sale_items','no'),(422,59,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(423,59,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US '),(424,59,'_order_key','wc_order_PBfixture0001'),(425,59,'_customer_user','16'),(426,59,'_customer_ip_address','127.0.0.1'),(427,59,'_customer_user_agent','WP CLI 3.0.1'),(428,59,'_created_via','admin'),(429,59,'_download_permissions_granted','yes'),(430,59,'_recorded_sales','yes'),(431,59,'_recorded_coupon_usage_counts','yes'),(432,59,'_new_order_email_sent','true'),(433,59,'_order_stock_reduced','yes'),(434,59,'_billing_email','customer1@pressbridge.test'),(435,59,'_order_currency','USD'),(436,59,'_cart_discount','5.5'),(437,59,'_cart_discount_tax','0'),(438,59,'_order_shipping','5'),(439,59,'_order_shipping_tax','0'),(440,59,'_order_tax','0'),(441,59,'_order_total','57.00'),(442,59,'_order_version','11.3.1'),(443,59,'_prices_include_tax','no'),(444,59,'_payment_method','bacs'),(445,59,'_payment_method_title','Direct bank transfer'),(446,59,'_billing_first_name','Customer'),(447,59,'_billing_last_name','One'),(448,59,'_billing_company','PB Test Company'),(449,59,'_billing_address_1','1 Fixture Street'),(450,59,'_billing_address_2','Suite 2'),(451,59,'_billing_city','San Francisco'),(452,59,'_billing_state','CA'),(453,59,'_billing_postcode','94103'),(454,59,'_billing_country','US'),(455,59,'_billing_phone','555-0100'),(456,59,'_shipping_first_name','Customer'),(457,59,'_shipping_last_name','One'),(458,59,'_shipping_company','PB Test Company'),(459,59,'_shipping_address_1','1 Fixture Street'),(460,59,'_shipping_address_2','Suite 2'),(461,59,'_shipping_city','San Francisco'),(462,59,'_shipping_state','CA'),(463,59,'_shipping_postcode','94103'),(464,59,'_shipping_country','US'),(465,58,'_used_by','16'),(466,59,'_date_completed','1767268740'),(467,59,'_date_paid','1767266940'),(468,59,'_paid_date','2026-01-01 11:29:00'),(469,59,'_completed_date','2026-01-01 11:59:00'),(470,60,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(471,60,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US '),(472,60,'_order_key','wc_order_PBfixture0002'),(473,60,'_customer_user','16'),(474,60,'_customer_ip_address','127.0.0.1'),(475,60,'_customer_user_agent','WP CLI 3.0.1'),(476,60,'_created_via','admin'),(477,60,'_download_permissions_granted','yes'),(478,60,'_recorded_sales','yes'),(479,60,'_recorded_coupon_usage_counts','yes'),(480,60,'_new_order_email_sent','true'),(481,60,'_order_stock_reduced','yes'),(482,60,'_billing_email','customer1@pressbridge.test'),(483,60,'_order_currency','USD'),(484,60,'_cart_discount','0'),(485,60,'_cart_discount_tax','0'),(486,60,'_order_shipping','0'),(487,60,'_order_shipping_tax','0'),(488,60,'_order_tax','0'),(489,60,'_order_total','10.00'),(490,60,'_order_version','11.3.1'),(491,60,'_prices_include_tax','no'),(492,60,'_payment_method','bacs'),(493,60,'_payment_method_title','Direct bank transfer'),(494,60,'_billing_first_name','Customer'),(495,60,'_billing_last_name','One'),(496,60,'_billing_company','PB Test Company'),(497,60,'_billing_address_1','1 Fixture Street'),(498,60,'_billing_address_2','Suite 2'),(499,60,'_billing_city','San Francisco'),(500,60,'_billing_state','CA'),(501,60,'_billing_postcode','94103'),(502,60,'_billing_country','US'),(503,60,'_billing_phone','555-0100'),(504,60,'_shipping_first_name','Customer'),(505,60,'_shipping_last_name','One'),(506,60,'_shipping_company','PB Test Company'),(507,60,'_shipping_address_1','1 Fixture Street'),(508,60,'_shipping_address_2','Suite 2'),(509,60,'_shipping_city','San Francisco'),(510,60,'_shipping_state','CA'),(511,60,'_shipping_postcode','94103'),(512,60,'_shipping_country','US'),(513,60,'_date_paid','1767267000'),(514,60,'_paid_date','2026-01-01 11:30:00'),(515,61,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(516,61,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US '),(517,61,'_order_key','wc_order_PBfixture0003'),(518,61,'_customer_user','16'),(519,61,'_customer_ip_address','127.0.0.1'),(520,61,'_customer_user_agent','WP CLI 3.0.1'),(521,61,'_created_via','admin'),(522,61,'_download_permissions_granted','no'),(523,61,'_recorded_sales','yes'),(524,61,'_recorded_coupon_usage_counts','yes'),(525,61,'_new_order_email_sent','true'),(526,61,'_order_stock_reduced','yes'),(527,61,'_billing_email','customer1@pressbridge.test'),(528,61,'_order_currency','USD'),(529,61,'_cart_discount','0'),(530,61,'_cart_discount_tax','0'),(531,61,'_order_shipping','0'),(532,61,'_order_shipping_tax','0'),(533,61,'_order_tax','0'),(534,61,'_order_total','27.00'),(535,61,'_order_version','11.3.1'),(536,61,'_prices_include_tax','no'),(537,61,'_payment_method','bacs'),(538,61,'_payment_method_title','Direct bank transfer'),(539,61,'_billing_first_name','Customer'),(540,61,'_billing_last_name','One'),(541,61,'_billing_company','PB Test Company'),(542,61,'_billing_address_1','1 Fixture Street'),(543,61,'_billing_address_2','Suite 2'),(544,61,'_billing_city','San Francisco'),(545,61,'_billing_state','CA'),(546,61,'_billing_postcode','94103'),(547,61,'_billing_country','US'),(548,61,'_billing_phone','555-0100'),(549,61,'_shipping_first_name','Customer'),(550,61,'_shipping_last_name','One'),(551,61,'_shipping_company','PB Test Company'),(552,61,'_shipping_address_1','1 Fixture Street'),(553,61,'_shipping_address_2','Suite 2'),(554,61,'_shipping_city','San Francisco'),(555,61,'_shipping_state','CA'),(556,61,'_shipping_postcode','94103'),(557,61,'_shipping_country','US'),(558,62,'_billing_address_index','Guest Buyer  9 Guest Road  Austin TX 73301 US guest@pressbridge.test 555-0199'),(559,62,'_shipping_address_index','Guest Buyer  9 Guest Road  Austin TX 73301 US '),(560,62,'_order_key','wc_order_PBfixture0004'),(561,62,'_customer_user','0'),(562,62,'_customer_ip_address','127.0.0.1'),(563,62,'_customer_user_agent','WP CLI 3.0.1'),(564,62,'_created_via','admin'),(565,62,'_download_permissions_granted','no'),(566,62,'_recorded_sales','no'),(567,62,'_recorded_coupon_usage_counts','no'),(568,62,'_new_order_email_sent','false'),(569,62,'_order_stock_reduced','no'),(570,62,'_order_currency','USD'),(571,62,'_cart_discount','0'),(572,62,'_cart_discount_tax','0'),(573,62,'_order_shipping','0'),(574,62,'_order_shipping_tax','0'),(575,62,'_order_tax','0'),(576,62,'_order_total','36.00'),(577,62,'_order_version','11.3.1'),(578,62,'_prices_include_tax','no'),(579,62,'_payment_method','bacs'),(580,62,'_payment_method_title','Direct bank transfer'),(581,62,'_billing_first_name','Guest'),(582,62,'_billing_last_name','Buyer'),(583,62,'_billing_address_1','9 Guest Road'),(584,62,'_billing_city','Austin'),(585,62,'_billing_state','TX'),(586,62,'_billing_postcode','73301'),(587,62,'_billing_country','US'),(588,62,'_billing_email','guest@pressbridge.test'),(589,62,'_billing_phone','555-0199'),(590,62,'_shipping_first_name','Guest'),(591,62,'_shipping_last_name','Buyer'),(592,62,'_shipping_address_1','9 Guest Road'),(593,62,'_shipping_city','Austin'),(594,62,'_shipping_state','TX'),(595,62,'_shipping_postcode','73301'),(596,62,'_shipping_country','US'),(597,63,'_regular_price','5.00'),(598,63,'total_sales','0'),(599,63,'_tax_status','taxable'),(600,63,'_tax_class',''),(601,63,'_manage_stock','no'),(602,63,'_backorders','no'),(603,63,'_sold_individually','no'),(604,63,'_virtual','no'),(605,63,'_downloadable','no'),(606,63,'_download_limit','-1'),(607,63,'_download_expiry','-1'),(608,63,'_stock',NULL),(609,63,'_stock_status','instock'),(610,63,'_wc_average_rating','0'),(611,63,'_wc_review_count','0'),(612,63,'_product_version','11.3.1'),(613,63,'_price','5.00'),(614,64,'_menu_item_type','taxonomy'),(615,64,'_menu_item_menu_item_parent','0'),(616,64,'_menu_item_object_id','34'),(617,64,'_menu_item_object','product_cat'),(618,64,'_menu_item_target',''),(619,64,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(620,64,'_menu_item_xfn',''),(621,64,'_menu_item_url',''),(622,65,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(623,65,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US '),(624,65,'_order_key','wc_order_PBfixture0005'),(625,65,'_customer_user','16'),(626,65,'_customer_ip_address','127.0.0.1'),(627,65,'_customer_user_agent','WP CLI 3.0.1'),(628,65,'_created_via','admin'),(629,65,'_download_permissions_granted','yes'),(630,65,'_recorded_sales','yes'),(631,65,'_recorded_coupon_usage_counts','yes'),(632,65,'_new_order_email_sent','true'),(633,65,'_order_stock_reduced','yes'),(634,65,'_billing_email','customer1@pressbridge.test'),(635,65,'_order_currency','USD'),(636,65,'_cart_discount','0'),(637,65,'_cart_discount_tax','0'),(638,65,'_order_shipping','5'),(639,65,'_order_shipping_tax','0.5'),(640,65,'_order_tax','1.5'),(641,65,'_order_total','22.00'),(642,65,'_order_version','11.3.1'),(643,65,'_prices_include_tax','no'),(644,65,'_payment_method','bacs'),(645,65,'_payment_method_title','Direct bank transfer'),(646,65,'_billing_first_name','Customer'),(647,65,'_billing_last_name','One'),(648,65,'_billing_company','PB Test Company'),(649,65,'_billing_address_1','1 Fixture Street'),(650,65,'_billing_address_2','Suite 2'),(651,65,'_billing_city','San Francisco'),(652,65,'_billing_state','CA'),(653,65,'_billing_postcode','94103'),(654,65,'_billing_country','US'),(655,65,'_billing_phone','555-0100'),(656,65,'_shipping_first_name','Customer'),(657,65,'_shipping_last_name','One'),(658,65,'_shipping_company','PB Test Company'),(659,65,'_shipping_address_1','1 Fixture Street'),(660,65,'_shipping_address_2','Suite 2'),(661,65,'_shipping_city','San Francisco'),(662,65,'_shipping_state','CA'),(663,65,'_shipping_postcode','94103'),(664,65,'_shipping_country','US'),(665,65,'_date_paid','1767267300'),(666,65,'_paid_date','2026-01-01 11:35:00'),(667,44,'_price','25.00'),(668,44,'_price','27.00'),(669,55,'_price','45.00'),(670,55,'_price','50.00');
/*!40000 ALTER TABLE `wp_postmeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_posts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_posts` (
  `ID` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `post_author` bigint(20) unsigned NOT NULL DEFAULT '0',
  `post_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `post_date_gmt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `post_content` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `post_title` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `post_excerpt` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `post_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'publish',
  `comment_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'open',
  `ping_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'open',
  `post_password` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `post_name` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `to_ping` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `pinged` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `post_modified` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `post_modified_gmt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `post_content_filtered` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `post_parent` bigint(20) unsigned NOT NULL DEFAULT '0',
  `guid` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `menu_order` int(11) NOT NULL DEFAULT '0',
  `post_type` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'post',
  `post_mime_type` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `comment_count` bigint(20) NOT NULL DEFAULT '0',
  PRIMARY KEY (`ID`),
  KEY `post_name` (`post_name`(191)),
  KEY `type_status_date` (`post_type`,`post_status`,`post_date`,`ID`),
  KEY `post_parent` (`post_parent`),
  KEY `post_author` (`post_author`),
  KEY `type_status_author` (`post_type`,`post_status`,`post_author`)
) ENGINE=InnoDB AUTO_INCREMENT=66 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_posts` DISABLE KEYS */;
INSERT INTO `wp_posts` VALUES (10,2,'2026-01-01 10:10:00','2026-01-01 10:10:00','<p>A post with a featured image, meta and comments.</p>','PB Featured Post','','publish','open','closed','','pb-post-featured','','','2026-01-01 10:10:00','2026-01-01 10:10:00','',0,'http://pressbridge.test/?p=10',0,'post','',2),(11,2,'2026-01-01 10:11:00','2026-01-01 10:11:00','','PB Pixel','','inherit','open','closed','','pb-pixel','','','2026-01-01 10:11:00','2026-01-01 10:11:00','',10,'http://pressbridge.test/?attachment_id=11',0,'attachment','image/png',0),(12,2,'2026-01-01 10:12:00','2026-01-01 10:12:00','<p>This post is sticky.</p>','PB Sticky Post','','publish','open','closed','','pb-post-sticky','','','2026-01-01 10:12:00','2026-01-01 10:12:00','',0,'http://pressbridge.test/?p=12',0,'post','',0),(13,2,'2026-01-01 10:13:00','2026-01-01 10:13:00','<p>Second version of the text.</p>','PB Revised Post','','publish','open','closed','','pb-post-revised','','','2026-01-01 10:13:00','2026-01-01 10:13:00','',0,'http://pressbridge.test/?p=13',0,'post','',0),(14,1,'2026-01-01 10:14:00','2026-01-01 10:14:00','<p>Second version of the text.</p>','PB Revised Post','','inherit','closed','closed','','13-revision-v1','','','2026-01-01 10:14:00','2026-01-01 10:14:00','',13,'http://pressbridge.test/?p=14',0,'revision','',0),(15,2,'2026-01-01 10:15:00','2026-01-01 10:15:00','<p>Text before the shortcodes.</p>\n\n[gallery ids=\"11\"]\n\n[pb_note type=\"info\"]A note inside a shortcode.[/pb_note]','PB Shortcode Post','','publish','open','closed','','pb-post-shortcodes','','','2026-01-01 10:15:00','2026-01-01 10:15:00','',0,'http://pressbridge.test/?p=15',0,'post','',0),(16,2,'2026-01-01 10:16:00','2026-01-01 10:16:00','<!-- wp:paragraph -->\n<p>An opening paragraph block.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:group {\"className\":\"pb-group\"} -->\n<div class=\"wp-block-group pb-group\"><!-- wp:heading {\"level\":3} -->\n<h3>A heading inside a group</h3>\n<!-- /wp:heading -->\n\n<!-- wp:columns -->\n<div class=\"wp-block-columns\"><!-- wp:column -->\n<div class=\"wp-block-column\"><!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"has-text-align-center\">Left column.</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:column -->\n\n<!-- wp:column -->\n<div class=\"wp-block-column\"><!-- wp:paragraph -->\n<p>Right column.</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:column --></div>\n<!-- /wp:columns --></div>\n<!-- /wp:group -->\n\n<!-- wp:latest-posts {\"postsToShow\":2} /-->','PB Block Post','','publish','open','closed','','pb-post-blocks','','','2026-01-01 10:16:00','2026-01-01 10:16:00','',0,'http://pressbridge.test/?p=16',0,'post','',0),(17,2,'2026-01-01 10:17:00','2026-01-01 10:17:00','<p>A draft.</p>','PB Draft Post','','draft','open','closed','','pb-draft-post','','','2026-01-01 10:17:00','2026-01-01 10:17:00','',0,'http://pressbridge.test/?p=17',0,'post','',0),(18,2,'2036-01-01 10:00:00','2036-01-01 10:00:00','<p>A scheduled post.</p>','PB Future Post','','future','open','closed','','pb-future-post','','','2036-01-01 10:00:00','2036-01-01 10:00:00','',0,'http://pressbridge.test/?p=18',0,'post','',0),(19,2,'2026-01-01 10:19:00','2026-01-01 10:19:00','<p>A private post.</p>','PB Private Post','','private','open','closed','','pb-private-post','','','2026-01-01 10:19:00','2026-01-01 10:19:00','',0,'http://pressbridge.test/?p=19',0,'post','',0),(20,2,'2026-01-01 10:20:00','2026-01-01 10:20:00','<p>A post in the trash.</p>','PB Trashed Post','','trash','open','closed','','pb-trashed-post__trashed','','','2026-01-01 10:20:00','2026-01-01 10:20:00','',0,'http://pressbridge.test/?p=20',0,'post','',0),(21,1,'2026-01-01 10:21:00','2026-01-01 10:21:00','<p>A post in the trash.</p>','PB Trashed Post','','inherit','closed','closed','','20-revision-v1','','','2026-01-01 10:21:00','2026-01-01 10:21:00','',20,'http://pressbridge.test/?p=21',0,'revision','',0),(22,1,'2026-01-01 10:22:00','2026-01-01 10:22:00','<p>A parent page.</p>','PB Parent Page','','publish','closed','closed','','pb-parent-page','','','2026-01-01 10:22:00','2026-01-01 10:22:00','',0,'http://pressbridge.test/?page_id=22',0,'page','',0),(23,1,'2026-01-01 10:23:00','2026-01-01 10:23:00','<p>A child page.</p>','PB Child Page','','publish','closed','closed','','pb-child-page','','','2026-01-01 10:23:00','2026-01-01 10:23:00','',22,'http://pressbridge.test/?page_id=23',0,'page','',0),(24,3,'2026-01-01 10:24:00','2026-01-01 10:24:00','<p>A book entry.</p>','PB Book One','','publish','closed','closed','','pb-book-one','','','2026-01-01 10:24:00','2026-01-01 10:24:00','',0,'http://pressbridge.test/?book=pb-book-one',0,'book','',0),(25,3,'2026-01-01 10:25:00','2026-01-01 10:25:00','<p>A book entry.</p>','PB Book Two','','publish','closed','closed','','pb-book-two','','','2026-01-01 10:25:00','2026-01-01 10:25:00','',0,'http://pressbridge.test/?book=pb-book-two',0,'book','',0),(26,3,'2026-01-01 10:26:00','2026-01-01 10:26:00','<p>A book entry.</p>','PB Book Three','','publish','closed','closed','','pb-book-three','','','2026-01-01 10:26:00','2026-01-01 10:26:00','',0,'http://pressbridge.test/?book=pb-book-three',0,'book','',0),(27,1,'2026-01-01 10:27:00','2026-01-01 10:27:00',' ','','','publish','closed','closed','','27','','','2026-01-01 10:27:00','2026-01-01 10:27:00','',0,'http://pressbridge.test/?p=27',1,'nav_menu_item','',0),(28,1,'2026-01-01 10:28:00','2026-01-01 10:28:00',' ','','','publish','closed','closed','','28','','','2026-01-01 10:28:00','2026-01-01 10:28:00','',0,'http://pressbridge.test/?p=28',2,'nav_menu_item','',0),(29,1,'2026-01-01 10:29:00','2026-01-01 10:29:00',' ','','','publish','closed','closed','','29','','','2026-01-01 10:29:00','2026-01-01 10:29:00','',0,'http://pressbridge.test/?p=29',3,'nav_menu_item','',0),(30,1,'2026-01-01 10:30:00','2026-01-01 10:30:00','','PB Link','','publish','closed','closed','','pb-link','','','2026-01-01 10:30:00','2026-01-01 10:30:00','',0,'http://pressbridge.test/?p=30',4,'nav_menu_item','',0),(31,2,'2026-01-01 10:31:00','2026-01-01 10:31:00','','PB Media Published','','inherit','open','closed','','pb-media-published','','','2026-01-01 10:31:00','2026-01-01 10:31:00','',12,'http://pressbridge.test/?attachment_id=31',0,'attachment','image/png',0),(32,2,'2026-01-01 10:32:00','2026-01-01 10:32:00','','PB Media Draft','','inherit','open','closed','','pb-media-draft','','','2026-01-01 10:32:00','2026-01-01 10:32:00','',17,'http://pressbridge.test/?attachment_id=32',0,'attachment','image/png',0),(33,1,'2026-01-01 10:33:00','2026-01-01 10:33:00','','PB Draft Item','','draft','closed','closed','','','','','2026-01-01 10:33:00','2026-01-01 10:33:00','',0,'http://pressbridge.test/?p=33',5,'nav_menu_item','',0),(34,1,'2026-01-01 10:34:00','2026-01-01 10:34:00','<p>Comment evidence.</p>','PB Comment Evidence','','publish','open','closed','','pb-comment-evidence','','','2026-01-01 10:34:00','2026-01-01 10:34:00','',0,'http://pressbridge.test/?p=34',0,'post','',3),(35,1,'2026-01-01 10:35:00','2026-01-01 10:35:00','<p>Comment evidence twin.</p>','PB Comment Evidence Twin','','publish','open','closed','','pb-comment-evidence-twin','','','2026-01-01 10:35:00','2026-01-01 10:35:00','',0,'http://pressbridge.test/?p=35',0,'post','',0),(36,1,'2026-01-01 10:36:00','2026-01-01 10:36:00','','PB Grandchild Link','','publish','closed','closed','','pb-grandchild-link','','','2026-01-01 10:36:00','2026-01-01 10:36:00','',0,'http://pressbridge.test/?p=36',6,'nav_menu_item','',0),(37,1,'2026-01-01 10:37:00','2026-01-01 10:37:00','','PB Custom Label','','publish','closed','closed','','pb-custom-label','','','2026-01-01 10:37:00','2026-01-01 10:37:00','',22,'http://pressbridge.test/?p=37',7,'nav_menu_item','',0),(38,1,'2026-01-01 10:38:00','2026-01-01 10:38:00',' ','','','publish','closed','closed','','38','','','2026-01-01 10:38:00','2026-01-01 10:38:00','',0,'http://pressbridge.test/?p=38',8,'nav_menu_item','',0),(39,1,'2026-01-01 10:39:00','2026-01-01 10:39:00',' ','','','publish','closed','closed','','39','','','2026-01-01 10:39:00','2026-01-01 10:39:00','',0,'http://pressbridge.test/?p=39',9,'nav_menu_item','',0),(40,1,'2026-01-01 10:40:00','2026-01-01 10:40:00','<p>A page in the trash.</p>','PB Menu Trashed Target','','trash','closed','closed','','pb-menu-trashed-target__trashed','','','2026-01-01 10:40:00','2026-01-01 10:40:00','',0,'http://pressbridge.test/?page_id=40',0,'page','',0),(41,1,'2026-01-01 10:41:00','2026-01-01 10:41:00','<p>A page in the trash.</p>','PB Menu Trashed Target','','inherit','closed','closed','','40-revision-v1','','','2026-01-01 10:41:00','2026-01-01 10:41:00','',40,'http://pressbridge.test/?p=41',0,'revision','',0),(42,1,'2026-01-01 10:42:00','2026-01-01 10:42:00',' ','','','publish','closed','closed','','42','','','2026-01-01 10:42:00','2026-01-01 10:42:00','',0,'http://pressbridge.test/?p=42',10,'nav_menu_item','',0),(43,1,'2026-01-01 10:43:00','2026-01-01 10:43:00','<p>Description of PB Simple Shirt.</p>','PB Simple Shirt','Short description of PB Simple Shirt.','publish','open','closed','','pb-simple-shirt','','','2026-01-01 10:43:00','2026-01-01 10:43:00','',0,'http://pressbridge.test/?product=pb-simple-shirt',0,'product','',0),(44,1,'2026-01-01 10:44:00','2026-01-01 10:44:00','<p>Description of PB Variable Shirt.</p>','PB Variable Shirt','Short description of PB Variable Shirt.','publish','open','closed','','pb-variable-shirt','','','2026-01-01 10:44:00','2026-01-01 10:44:00','',0,'http://pressbridge.test/?product=pb-variable-shirt',0,'product','',0),(45,1,'2026-01-01 10:45:00','2026-01-01 10:45:00','','PB Variable Shirt - Red','pa_color: Red','publish','closed','closed','','pb-variable-shirt-red','','','2026-01-01 10:45:00','2026-01-01 10:45:00','',44,'http://pressbridge.test/?post_type=product_variation&p=45',0,'product_variation','',0),(46,1,'2026-01-01 10:46:00','2026-01-01 10:46:00','','PB Variable Shirt - Blue','pa_color: Blue','publish','closed','closed','','pb-variable-shirt-blue','','','2026-01-01 10:46:00','2026-01-01 10:46:00','',44,'http://pressbridge.test/?post_type=product_variation&p=46',0,'product_variation','',0),(47,1,'2026-01-01 10:47:00','2026-01-01 10:47:00','<p>Description of PB Grouped Child One.</p>','PB Grouped Child One','Short description of PB Grouped Child One.','publish','open','closed','','pb-grouped-child-one','','','2026-01-01 10:47:00','2026-01-01 10:47:00','',0,'http://pressbridge.test/?product=pb-grouped-child-one',0,'product','',0),(48,1,'2026-01-01 10:48:00','2026-01-01 10:48:00','<p>Description of PB Grouped Child Two.</p>','PB Grouped Child Two','Short description of PB Grouped Child Two.','publish','open','closed','','pb-grouped-child-two','','','2026-01-01 10:48:00','2026-01-01 10:48:00','',0,'http://pressbridge.test/?product=pb-grouped-child-two',0,'product','',0),(49,1,'2026-01-01 10:49:00','2026-01-01 10:49:00','<p>Description of PB Grouped Set.</p>','PB Grouped Set','Short description of PB Grouped Set.','publish','open','closed','','pb-grouped-set','','','2026-01-01 10:49:00','2026-01-01 10:49:00','',0,'http://pressbridge.test/?product=pb-grouped-set',0,'product','',0),(50,1,'2026-01-01 10:50:00','2026-01-01 10:50:00','<p>Description of PB External Jacket.</p>','PB External Jacket','Short description of PB External Jacket.','publish','open','closed','','pb-external-jacket','','','2026-01-01 10:50:00','2026-01-01 10:50:00','',0,'http://pressbridge.test/?product=pb-external-jacket',0,'product','',0),(51,1,'2026-01-01 10:51:00','2026-01-01 10:51:00','<p>Description of PB Sold Out Cap.</p>','PB Sold Out Cap','Short description of PB Sold Out Cap.','publish','open','closed','','pb-sold-out-cap','','','2026-01-01 10:51:00','2026-01-01 10:51:00','',0,'http://pressbridge.test/?product=pb-sold-out-cap',0,'product','',0),(52,1,'2026-01-01 10:52:00','2026-01-01 10:52:00','<p>Description of PB Past Sale Scarf.</p>','PB Past Sale Scarf','Short description of PB Past Sale Scarf.','publish','open','closed','','pb-past-sale-scarf','','','2026-01-01 10:52:00','2026-01-01 10:52:00','',0,'http://pressbridge.test/?product=pb-past-sale-scarf',0,'product','',0),(53,1,'2026-01-01 10:53:00','2026-01-01 10:53:00','<p>Description of PB Future Sale Scarf.</p>','PB Future Sale Scarf','Short description of PB Future Sale Scarf.','publish','open','closed','','pb-future-sale-scarf','','','2026-01-01 10:53:00','2026-01-01 10:53:00','',0,'http://pressbridge.test/?product=pb-future-sale-scarf',0,'product','',0),(54,1,'2026-01-01 10:54:00','2026-01-01 10:54:00','<p>Description of PB Open Sale Scarf.</p>','PB Open Sale Scarf','Short description of PB Open Sale Scarf.','publish','open','closed','','pb-open-sale-scarf','','','2026-01-01 10:54:00','2026-01-01 10:54:00','',0,'http://pressbridge.test/?product=pb-open-sale-scarf',0,'product','',0),(55,1,'2026-01-01 10:55:00','2026-01-01 10:55:00','<p>Description of PB Variable Sale Shirt.</p>','PB Variable Sale Shirt','Short description of PB Variable Sale Shirt.','publish','open','closed','','pb-variable-sale-shirt','','','2026-01-01 10:55:00','2026-01-01 10:55:00','',0,'http://pressbridge.test/?product=pb-variable-sale-shirt',0,'product','',0),(56,1,'2026-01-01 10:56:00','2026-01-01 10:56:00','','PB Variable Sale Shirt - Red','pa_color: Red','publish','closed','closed','','pb-variable-sale-shirt-red','','','2026-01-01 10:56:00','2026-01-01 10:56:00','',55,'http://pressbridge.test/?post_type=product_variation&p=56',0,'product_variation','',0),(57,1,'2026-01-01 10:57:00','2026-01-01 10:57:00','','PB Variable Sale Shirt - Blue','pa_color: Blue','publish','closed','closed','','pb-variable-sale-shirt-blue','','','2026-01-01 10:57:00','2026-01-01 10:57:00','',55,'http://pressbridge.test/?post_type=product_variation&p=57',0,'product_variation','',0),(58,1,'2026-01-01 10:58:00','2026-01-01 10:58:00','','pbsave10','PB ten percent off.','publish','closed','closed','','pbsave10','','','2026-01-01 10:58:00','2026-01-01 10:58:00','',0,'http://pressbridge.test/?post_type=shop_coupon&p=58',0,'shop_coupon','',0),(59,1,'2026-01-01 10:59:00','2026-01-01 10:59:00','','Order &ndash; January 1, 2026 @ 10:59 AM','PB customer note on the first order.','wc-completed','open','closed','','order-january-1-2026-1059-am','','','2026-01-01 10:59:00','2026-01-01 10:59:00','',0,'http://pressbridge.test/?post_type=shop_order&#038;p=59',0,'shop_order','',7),(60,1,'2026-01-01 11:00:00','2026-01-01 11:00:00','','Order &ndash; January 1, 2026 @ 11:00 AM','','wc-processing','open','closed','','order-january-1-2026-1100-am','','','2026-01-01 11:00:00','2026-01-01 11:00:00','',0,'http://pressbridge.test/?post_type=shop_order&#038;p=60',0,'shop_order','',3),(61,1,'2026-01-01 11:01:00','2026-01-01 11:01:00','','Order &ndash; January 1, 2026 @ 11:01 AM','','wc-on-hold','open','closed','','order-january-1-2026-1101-am','','','2026-01-01 11:01:00','2026-01-01 11:01:00','',0,'http://pressbridge.test/?post_type=shop_order&#038;p=61',0,'shop_order','',4),(62,1,'2026-01-01 11:02:00','2026-01-01 11:02:00','','Order &ndash; January 1, 2026 @ 11:02 AM','','wc-pending','open','closed','','order-january-1-2026-1102-am','','','2026-01-01 11:02:00','2026-01-01 11:02:00','',0,'http://pressbridge.test/?post_type=shop_order&#038;p=62',0,'shop_order','',0),(63,1,'2026-01-01 11:03:00','2026-01-01 11:03:00','','PB Draft Product','','draft','open','closed','','pb-draft-product','','','2026-01-01 11:03:00','2026-01-01 11:03:00','',0,'http://pressbridge.test/?post_type=product&p=63',0,'product','',0),(64,1,'2026-01-01 11:04:00','2026-01-01 11:04:00',' ','','','publish','closed','closed','','64','','','2026-01-01 11:04:00','2026-01-01 11:04:00','',0,'http://pressbridge.test/?p=64',11,'nav_menu_item','',0),(65,1,'2026-01-01 11:05:00','2026-01-01 11:05:00','','Order &ndash; January 1, 2026 @ 11:05 AM','','wc-processing','open','closed','','order-january-1-2026-1105-am','','','2026-01-01 11:05:00','2026-01-01 11:05:00','',0,'http://pressbridge.test/?post_type=shop_order&#038;p=65',0,'shop_order','',4);
/*!40000 ALTER TABLE `wp_posts` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_term_relationships`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_term_relationships` (
  `object_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `term_taxonomy_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `term_order` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`object_id`,`term_taxonomy_id`),
  KEY `term_taxonomy_id` (`term_taxonomy_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_term_relationships` DISABLE KEYS */;
INSERT INTO `wp_term_relationships` VALUES (10,16,0),(10,18,0),(10,19,0),(12,17,0),(12,20,0),(13,1,0),(15,1,0),(16,1,0),(17,1,0),(18,1,0),(19,1,0),(20,1,0),(24,21,0),(25,22,0),(26,23,0),(27,24,0),(28,24,0),(29,24,0),(30,24,0),(31,30,0),(32,30,0),(33,24,0),(34,1,0),(35,1,0),(36,24,0),(37,24,0),(38,24,0),(39,24,0),(42,24,0),(43,2,0),(43,34,0),(43,35,0),(44,4,0),(44,34,0),(44,36,0),(44,37,0),(47,2,0),(47,33,0),(48,2,0),(48,33,0),(49,3,0),(49,33,0),(50,5,0),(50,33,0),(51,2,0),(51,9,0),(51,33,0),(52,2,0),(52,33,0),(53,2,0),(53,33,0),(54,2,0),(54,33,0),(55,4,0),(55,34,0),(55,36,0),(55,37,0),(63,2,0),(63,33,0),(64,24,0);
/*!40000 ALTER TABLE `wp_term_relationships` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_term_taxonomy`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_term_taxonomy` (
  `term_taxonomy_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `term_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `taxonomy` varchar(32) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `description` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `parent` bigint(20) unsigned NOT NULL DEFAULT '0',
  `count` bigint(20) NOT NULL DEFAULT '0',
  PRIMARY KEY (`term_taxonomy_id`),
  UNIQUE KEY `term_id_taxonomy` (`term_id`,`taxonomy`),
  KEY `taxonomy` (`taxonomy`)
) ENGINE=InnoDB AUTO_INCREMENT=38 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_term_taxonomy` DISABLE KEYS */;
INSERT INTO `wp_term_taxonomy` VALUES (1,1,'category','',0,5),(2,2,'product_type','',0,7),(3,3,'product_type','',0,1),(4,4,'product_type','',0,2),(5,5,'product_type','',0,1),(6,6,'product_visibility','',0,0),(7,7,'product_visibility','',0,0),(8,8,'product_visibility','',0,0),(9,9,'product_visibility','',0,1),(10,10,'product_visibility','',0,0),(11,11,'product_visibility','',0,0),(12,12,'product_visibility','',0,0),(13,13,'product_visibility','',0,0),(14,14,'product_visibility','',0,0),(15,15,'product_cat','',0,0),(16,16,'category','',0,1),(17,17,'category','',16,1),(18,18,'post_tag','',0,1),(19,19,'post_tag','',0,1),(20,20,'post_tag','',0,1),(21,21,'genre','',0,1),(22,22,'genre','',21,1),(23,23,'genre','',0,1),(24,24,'nav_menu','',0,10),(25,25,'category','',0,0),(26,26,'category','',0,0),(27,27,'category','',0,0),(28,28,'category','',0,0),(29,29,'category','',0,0),(30,30,'post_tag','',0,0),(31,32,'category','',0,0),(32,33,'category','',32,0),(33,34,'product_cat','',0,8),(34,35,'product_cat','',34,3),(35,36,'product_tag','',0,1),(36,37,'pa_color','',0,2),(37,38,'pa_color','',0,2);
/*!40000 ALTER TABLE `wp_term_taxonomy` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_termmeta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_termmeta` (
  `meta_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `term_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`meta_id`),
  KEY `term_id` (`term_id`),
  KEY `meta_key` (`meta_key`(191))
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_termmeta` DISABLE KEYS */;
INSERT INTO `wp_termmeta` VALUES (1,16,'pb_term_note','pb term meta value'),(2,35,'product_count_product_cat','3'),(3,34,'product_count_product_cat','11'),(4,36,'product_count_product_tag','1');
/*!40000 ALTER TABLE `wp_termmeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_terms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_terms` (
  `term_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `slug` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `term_group` bigint(10) NOT NULL DEFAULT '0',
  PRIMARY KEY (`term_id`),
  KEY `slug` (`slug`(191)),
  KEY `name` (`name`(191))
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_terms` DISABLE KEYS */;
INSERT INTO `wp_terms` VALUES (1,'Uncategorized','uncategorized',0),(2,'simple','simple',0),(3,'grouped','grouped',0),(4,'variable','variable',0),(5,'external','external',0),(6,'exclude-from-search','exclude-from-search',0),(7,'exclude-from-catalog','exclude-from-catalog',0),(8,'featured','featured',0),(9,'outofstock','outofstock',0),(10,'rated-1','rated-1',0),(11,'rated-2','rated-2',0),(12,'rated-3','rated-3',0),(13,'rated-4','rated-4',0),(14,'rated-5','rated-5',0),(15,'Uncategorized','uncategorized',0),(16,'PB News','pb-news',0),(17,'PB Local News','pb-local-news',0),(18,'PB Tag One','pb-tag-one',0),(19,'PB Tag Two','pb-tag-two',0),(20,'PB Tag Three','pb-tag-three',0),(21,'PB Fiction','pb-fiction',0),(22,'PB Fantasy','pb-fantasy',0),(23,'PB Non-fiction','pb-non-fiction',0),(24,'Main','main',0),(25,'PB Arts &amp; Crafts bold','pb-arts-crafts-bold',0),(26,'PB Email @ Work','pb-email-work',0),(27,'PB خبر','pb-%d8%ae%d8%a8%d8%b1',0),(28,'PB Café Crème','pb-cafe-creme',0),(29,'PB \"Quoted\" Name','pb-quoted-name',0),(30,'PB Media Tag','pb-media-tag',0),(32,'PB Tree Parent','pb-tree-parent',0),(33,'PB Tree Child','pb-tree-child',0),(34,'PB Shop Clothing','pb-shop-clothing',0),(35,'PB Shop Shirts','pb-shop-shirts',0),(36,'PB Shop Sale','pb-shop-sale',0),(37,'Red','red',0),(38,'Blue','blue',0);
/*!40000 ALTER TABLE `wp_terms` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_usermeta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_usermeta` (
  `umeta_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`umeta_id`),
  KEY `user_id` (`user_id`),
  KEY `meta_key` (`meta_key`(191))
) ENGINE=InnoDB AUTO_INCREMENT=272 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_usermeta` DISABLE KEYS */;
INSERT INTO `wp_usermeta` VALUES (1,1,'nickname','admin'),(2,1,'first_name',''),(3,1,'last_name',''),(4,1,'description',''),(5,1,'rich_editing','true'),(6,1,'syntax_highlighting','true'),(7,1,'infinite_scrolling','true'),(8,1,'comment_shortcuts','false'),(9,1,'admin_color','modern'),(10,1,'use_ssl','0'),(11,1,'show_admin_bar_front','true'),(12,1,'locale',''),(13,1,'wp_capabilities','a:1:{s:13:\"administrator\";b:1;}'),(14,1,'wp_user_level','10'),(15,1,'dismissed_wp_pointers',''),(16,1,'show_welcome_panel','1'),(18,1,'_woocommerce_persistent_cart_1','a:1:{s:4:\"cart\";a:0:{}}'),(19,2,'nickname','editor1'),(20,2,'first_name','Ed'),(21,2,'last_name','One'),(22,2,'description','PB editor bio'),(23,2,'rich_editing','true'),(24,2,'syntax_highlighting','true'),(25,2,'infinite_scrolling','true'),(26,2,'comment_shortcuts','false'),(27,2,'admin_color','modern'),(28,2,'use_ssl','0'),(29,2,'show_admin_bar_front','true'),(30,2,'locale',''),(31,2,'wp_capabilities','a:1:{s:6:\"editor\";b:1;}'),(32,2,'wp_user_level','7'),(33,2,'dismissed_wp_pointers',''),(34,3,'nickname','author1'),(35,3,'first_name',''),(36,3,'last_name',''),(37,3,'description',''),(38,3,'rich_editing','true'),(39,3,'syntax_highlighting','true'),(40,3,'infinite_scrolling','true'),(41,3,'comment_shortcuts','false'),(42,3,'admin_color','modern'),(43,3,'use_ssl','0'),(44,3,'show_admin_bar_front','true'),(45,3,'locale',''),(46,3,'wp_capabilities','a:1:{s:6:\"author\";b:1;}'),(47,3,'wp_user_level','2'),(48,3,'dismissed_wp_pointers',''),(49,4,'nickname','subscriber1'),(50,4,'first_name',''),(51,4,'last_name',''),(52,4,'description',''),(53,4,'rich_editing','true'),(54,4,'syntax_highlighting','true'),(55,4,'infinite_scrolling','true'),(56,4,'comment_shortcuts','false'),(57,4,'admin_color','modern'),(58,4,'use_ssl','0'),(59,4,'show_admin_bar_front','true'),(60,4,'locale',''),(61,4,'wp_capabilities','a:1:{s:10:\"subscriber\";b:1;}'),(62,4,'wp_user_level','0'),(63,4,'dismissed_wp_pointers',''),(64,5,'nickname','multi'),(65,5,'first_name',''),(66,5,'last_name',''),(67,5,'description',''),(68,5,'rich_editing','true'),(69,5,'syntax_highlighting','true'),(70,5,'infinite_scrolling','true'),(71,5,'comment_shortcuts','false'),(72,5,'admin_color','modern'),(73,5,'use_ssl','0'),(74,5,'show_admin_bar_front','true'),(75,5,'locale',''),(76,5,'wp_capabilities','a:2:{s:6:\"editor\";b:1;s:6:\"author\";b:1;}'),(77,5,'wp_user_level','7'),(78,5,'dismissed_wp_pointers',''),(79,2,'pb_scalar','pb user meta value'),(80,2,'pb_array','a:2:{s:6:\"colour\";s:4:\"blue\";s:4:\"tags\";a:2:{i:0;s:3:\"one\";i:1;s:3:\"two\";}}'),(81,2,'_application_passwords','a:1:{i:0;a:7:{s:4:\"uuid\";s:36:\"0b1c5e2a-7f3d-4c1e-9a2b-5d6e7f8a9b0c\";s:6:\"app_id\";s:0:\"\";s:4:\"name\";s:19:\"PressBridge fixture\";s:8:\"password\";s:49:\"$generic$JyDvmYbKVNSU0kAtDPFX8iG_s9S77Vz8NCaU9GA7\";s:7:\"created\";i:1767265200;s:9:\"last_used\";N;s:7:\"last_ip\";N;}}'),(82,2,'last_update','1767261600'),(83,6,'nickname','pbcaps'),(84,6,'first_name',''),(85,6,'last_name',''),(86,6,'description',''),(87,6,'rich_editing','true'),(88,6,'syntax_highlighting','true'),(89,6,'infinite_scrolling','true'),(90,6,'comment_shortcuts','false'),(91,6,'admin_color','modern'),(92,6,'use_ssl','0'),(93,6,'show_admin_bar_front','true'),(94,6,'locale',''),(95,6,'wp_capabilities','a:3:{s:10:\"subscriber\";b:1;s:13:\"pb_custom_cap\";b:1;s:4:\"read\";b:0;}'),(96,6,'wp_user_level','0'),(97,6,'dismissed_wp_pointers',''),(98,7,'nickname','pbcustom'),(99,7,'first_name',''),(100,7,'last_name',''),(101,7,'description',''),(102,7,'rich_editing','true'),(103,7,'syntax_highlighting','true'),(104,7,'infinite_scrolling','true'),(105,7,'comment_shortcuts','false'),(106,7,'admin_color','modern'),(107,7,'use_ssl','0'),(108,7,'show_admin_bar_front','true'),(109,7,'locale',''),(110,7,'wp_capabilities','a:1:{s:7:\"pb_role\";b:1;}'),(111,7,'wp_user_level','3'),(112,7,'dismissed_wp_pointers',''),(113,8,'nickname','pbgone'),(114,8,'first_name',''),(115,8,'last_name',''),(116,8,'description',''),(117,8,'rich_editing','true'),(118,8,'syntax_highlighting','true'),(119,8,'infinite_scrolling','true'),(120,8,'comment_shortcuts','false'),(121,8,'admin_color','modern'),(122,8,'use_ssl','0'),(123,8,'show_admin_bar_front','true'),(124,8,'locale',''),(125,8,'wp_capabilities','a:1:{s:7:\"pb_gone\";b:1;}'),(126,8,'wp_user_level','0'),(127,8,'dismissed_wp_pointers',''),(128,9,'nickname','pbassign'),(129,9,'first_name',''),(130,9,'last_name',''),(131,9,'description',''),(132,9,'rich_editing','true'),(133,9,'syntax_highlighting','true'),(134,9,'infinite_scrolling','true'),(135,9,'comment_shortcuts','false'),(136,9,'admin_color','modern'),(137,9,'use_ssl','0'),(138,9,'show_admin_bar_front','true'),(139,9,'locale',''),(140,9,'wp_capabilities','a:2:{s:10:\"subscriber\";b:1;s:6:\"author\";b:1;}'),(141,9,'wp_user_level','2'),(142,9,'dismissed_wp_pointers',''),(143,10,'nickname','pbassign_twin'),(144,10,'first_name',''),(145,10,'last_name',''),(146,10,'description',''),(147,10,'rich_editing','true'),(148,10,'syntax_highlighting','true'),(149,10,'infinite_scrolling','true'),(150,10,'comment_shortcuts','false'),(151,10,'admin_color','modern'),(152,10,'use_ssl','0'),(153,10,'show_admin_bar_front','true'),(154,10,'locale',''),(155,10,'wp_capabilities','a:1:{s:10:\"subscriber\";b:1;}'),(156,10,'wp_user_level','0'),(157,10,'dismissed_wp_pointers',''),(158,11,'nickname','pbremove'),(159,11,'first_name',''),(160,11,'last_name',''),(161,11,'description',''),(162,11,'rich_editing','true'),(163,11,'syntax_highlighting','true'),(164,11,'infinite_scrolling','true'),(165,11,'comment_shortcuts','false'),(166,11,'admin_color','modern'),(167,11,'use_ssl','0'),(168,11,'show_admin_bar_front','true'),(169,11,'locale',''),(170,11,'wp_capabilities','a:1:{s:6:\"author\";b:1;}'),(171,11,'wp_user_level','2'),(172,11,'dismissed_wp_pointers',''),(173,12,'nickname','pbremove_twin'),(174,12,'first_name',''),(175,12,'last_name',''),(176,12,'description',''),(177,12,'rich_editing','true'),(178,12,'syntax_highlighting','true'),(179,12,'infinite_scrolling','true'),(180,12,'comment_shortcuts','false'),(181,12,'admin_color','modern'),(182,12,'use_ssl','0'),(183,12,'show_admin_bar_front','true'),(184,12,'locale',''),(185,12,'wp_capabilities','a:2:{s:6:\"editor\";b:1;s:6:\"author\";b:1;}'),(186,12,'wp_user_level','7'),(187,12,'dismissed_wp_pointers',''),(188,13,'nickname','pblevel'),(189,13,'first_name',''),(190,13,'last_name',''),(191,13,'description',''),(192,13,'rich_editing','true'),(193,13,'syntax_highlighting','true'),(194,13,'infinite_scrolling','true'),(195,13,'comment_shortcuts','false'),(196,13,'admin_color','modern'),(197,13,'use_ssl','0'),(198,13,'show_admin_bar_front','true'),(199,13,'locale',''),(200,13,'wp_capabilities','a:3:{s:10:\"subscriber\";b:1;s:7:\"level_8\";b:1;s:6:\"author\";b:1;}'),(201,13,'wp_user_level','8'),(202,13,'dismissed_wp_pointers',''),(203,14,'nickname','pblevel_twin'),(204,14,'first_name',''),(205,14,'last_name',''),(206,14,'description',''),(207,14,'rich_editing','true'),(208,14,'syntax_highlighting','true'),(209,14,'infinite_scrolling','true'),(210,14,'comment_shortcuts','false'),(211,14,'admin_color','modern'),(212,14,'use_ssl','0'),(213,14,'show_admin_bar_front','true'),(214,14,'locale',''),(215,14,'wp_capabilities','a:2:{s:10:\"subscriber\";b:1;s:7:\"level_8\";b:1;}'),(216,14,'wp_user_level','8'),(217,14,'dismissed_wp_pointers',''),(218,15,'nickname','pbsiteadmin'),(219,15,'first_name',''),(220,15,'last_name',''),(221,15,'description',''),(222,15,'rich_editing','true'),(223,15,'syntax_highlighting','true'),(224,15,'infinite_scrolling','true'),(225,15,'comment_shortcuts','false'),(226,15,'admin_color','modern'),(227,15,'use_ssl','0'),(228,15,'show_admin_bar_front','true'),(229,15,'locale',''),(230,15,'wp_capabilities','a:1:{s:13:\"administrator\";b:1;}'),(231,15,'wp_user_level','10'),(232,15,'dismissed_wp_pointers',''),(233,16,'nickname','customer1'),(234,16,'first_name','Customer'),(235,16,'last_name','One'),(236,16,'description',''),(237,16,'rich_editing','true'),(238,16,'syntax_highlighting','true'),(239,16,'infinite_scrolling','true'),(240,16,'comment_shortcuts','false'),(241,16,'admin_color','modern'),(242,16,'use_ssl','0'),(243,16,'show_admin_bar_front','true'),(244,16,'locale',''),(245,16,'wp_capabilities','a:1:{s:8:\"customer\";b:1;}'),(246,16,'wp_user_level','0'),(247,16,'dismissed_wp_pointers',''),(248,16,'last_update','1767261600'),(250,16,'billing_first_name','Customer'),(251,16,'billing_last_name','One'),(252,16,'billing_company','PB Test Company'),(253,16,'billing_address_1','1 Fixture Street'),(254,16,'billing_address_2','Suite 2'),(255,16,'billing_city','San Francisco'),(256,16,'billing_state','CA'),(257,16,'billing_postcode','94103'),(258,16,'billing_country','US'),(259,16,'billing_email','customer1@pressbridge.test'),(260,16,'billing_phone','555-0100'),(261,16,'shipping_first_name','Customer'),(262,16,'shipping_last_name','One'),(263,16,'shipping_company','PB Test Company'),(264,16,'shipping_address_1','1 Fixture Street'),(265,16,'shipping_address_2','Suite 2'),(266,16,'shipping_city','San Francisco'),(267,16,'shipping_state','CA'),(268,16,'shipping_postcode','94103'),(269,16,'shipping_country','US'),(270,16,'wc_last_active','1767261600'),(271,16,'paying_customer','1');
/*!40000 ALTER TABLE `wp_usermeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_users` (
  `ID` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_login` varchar(60) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `user_pass` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `user_nicename` varchar(50) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `user_email` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `user_url` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `user_registered` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `user_activation_key` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `user_status` int(11) NOT NULL DEFAULT '0',
  `display_name` varchar(250) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`ID`),
  KEY `user_login_key` (`user_login`),
  KEY `user_nicename` (`user_nicename`),
  KEY `user_email` (`user_email`)
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_users` DISABLE KEYS */;
INSERT INTO `wp_users` VALUES (1,'admin','$wp$2y$12$Hd67Fh9tYsq1nFzmJJnXXetP8OYg4FfMpauNENOnbkO6WVWu9OGmW','admin','admin@pressbridge.test','http://pressbridge.test','2025-12-31 10:01:00','',0,'admin'),(2,'editor1','$wp$2y$12$Ycf0un/E8zsh0593CskzXO1/oJKrJemmHNwvpq.O8XUTVGSTsYbPy','editor1','editor1@pressbridge.test','','2025-12-31 10:02:00','',0,'Editor One'),(3,'author1','$wp$2y$12$Ja3.A4d96Koy.BBwU6JUxOuWyUzZjivYEVgwXSg63q86xndDmX.Zu','author1','author1@pressbridge.test','','2025-12-31 10:03:00','',0,'Author One'),(4,'subscriber1','$wp$2y$12$i6sQRLIWWNJ8Tb5NkI1agOcGYz10e4FCOyASLxGt3WacFMzYVL/ge','subscriber1','subscriber1@pressbridge.test','','2025-12-31 10:04:00','',0,'Subscriber One'),(5,'multi','$wp$2y$12$/XMSeRlKkXkIxGSSwYfrVuvJAcFLZiPNZ5pfaxDFSehzR2FQFclIG','multi','multi@pressbridge.test','','2025-12-31 10:05:00','',0,'Multi Role'),(6,'pbcaps','$wp$2y$12$/p64GXW1xbY/UUHJQX4.ke.b1onmaF3g5pAJZUu8uBgO6HY4Djwz2','pbcaps','pbcaps@pressbridge.test','','2025-12-31 10:06:00','',0,'pbcaps'),(7,'pbcustom','$wp$2y$12$dcmVGRt7Mjs1ScxdF3hcVebRMClxXdjcFAPZC2S/4FUX2cNlEp.PC','pbcustom','pbcustom@pressbridge.test','','2025-12-31 10:07:00','',0,'pbcustom'),(8,'pbgone','$wp$2y$12$DItU0RkboGrusUOwzmIXJuhQdy6UWA3ZCl0Ayvi.bYdwqYY0FGeVK','pbgone','pbgone@pressbridge.test','','2025-12-31 10:08:00','',0,'pbgone'),(9,'pbassign','$wp$2y$12$8wvXLYfDX4xPFe/Em2Z4k.2nHq6Re7Vd2EejOl6DEFzPsbiauGv9O','pbassign','pbassign@pressbridge.test','','2025-12-31 10:09:00','',0,'pbassign'),(10,'pbassign_twin','$wp$2y$12$PcRoPYGXmxzAAVMj1DP1vOwShPDzw0nIeNiliEGEG8AMkVyzlOz0K','pbassign_twin','pbassign_twin@pressbridge.test','','2025-12-31 10:10:00','',0,'pbassign_twin'),(11,'pbremove','$wp$2y$12$Z6hJ.y7r6hjmt8T0JRJdCuwlkqJUjSVT9ilkzunvZcG16VO4MdQcS','pbremove','pbremove@pressbridge.test','','2025-12-31 10:11:00','',0,'pbremove'),(12,'pbremove_twin','$wp$2y$12$CjzIO1hlqQ3GWzSErirrfukMgtxq8HPF9xFA19y0/BY6pFmpEhTHe','pbremove_twin','pbremove_twin@pressbridge.test','','2025-12-31 10:12:00','',0,'pbremove_twin'),(13,'pblevel','$wp$2y$12$D9QNs.3/.0Pn8hMcpWGeSelVTRdlLpZWUIs27HOn.Mh9sLFobBy/S','pblevel','pblevel@pressbridge.test','','2025-12-31 10:13:00','',0,'pblevel'),(14,'pblevel_twin','$wp$2y$12$WTu.HMF5f0EaJaUxMsUyYemy0JBS6SKU7zpGRsLrx72tVLMPMZoW.','pblevel_twin','pblevel_twin@pressbridge.test','','2025-12-31 10:14:00','',0,'pblevel_twin'),(15,'pbsiteadmin','$wp$2y$12$VY766j7dU7W62ZqISUkcsOup4bFI/SlPHa9Khg7iRe5Mx4/ICCsd.','pbsiteadmin','pbsiteadmin@pressbridge.test','','2025-12-31 10:15:00','',0,'pbsiteadmin'),(16,'customer1','$wp$2y$12$yQYzyTlMSE2CsfPKP1o3/O.TFZGPxv4rpjWdchjqe4oRWXLAxfn2e','customer1','customer1@pressbridge.test','','2025-12-31 10:16:00','',0,'Customer One');
/*!40000 ALTER TABLE `wp_users` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_admin_note_actions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_admin_note_actions` (
  `action_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `note_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `label` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `query` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `status` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `actioned_text` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `nonce_action` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `nonce_name` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  PRIMARY KEY (`action_id`),
  KEY `note_id` (`note_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_admin_note_actions` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_wc_admin_note_actions` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_admin_notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_admin_notes` (
  `note_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `locale` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `title` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `content` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `content_data` longtext COLLATE utf8mb4_unicode_520_ci,
  `status` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `source` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `date_created` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `date_reminder` datetime DEFAULT NULL,
  `is_snoozable` tinyint(1) NOT NULL DEFAULT '0',
  `layout` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `image` varchar(200) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `is_deleted` tinyint(1) NOT NULL DEFAULT '0',
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `icon` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'info',
  PRIMARY KEY (`note_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_admin_notes` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_wc_admin_notes` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_category_lookup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_category_lookup` (
  `category_tree_id` bigint(20) unsigned NOT NULL,
  `category_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`category_tree_id`,`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_category_lookup` DISABLE KEYS */;
INSERT INTO `wp_wc_category_lookup` VALUES (34,34),(34,35),(35,35);
/*!40000 ALTER TABLE `wp_wc_category_lookup` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_customer_lookup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_customer_lookup` (
  `customer_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `username` varchar(60) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `first_name` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `last_name` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `date_last_active` timestamp NULL DEFAULT NULL,
  `date_registered` timestamp NULL DEFAULT NULL,
  `country` char(2) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `postcode` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `city` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `state` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `billing_phone` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `shipping_phone` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`customer_id`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_customer_lookup` DISABLE KEYS */;
INSERT INTO `wp_wc_customer_lookup` VALUES (1,16,'customer1','Customer','One','customer1@pressbridge.test','2026-01-01 11:05:00','2025-12-31 10:16:00','US','94103','San Francisco','CA','555-0100',''),(2,NULL,'','Guest','Buyer','guest@pressbridge.test','2026-01-01 11:02:00',NULL,'US','73301','Austin','TX','555-0199','');
/*!40000 ALTER TABLE `wp_wc_customer_lookup` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_download_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_download_log` (
  `download_log_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `timestamp` datetime NOT NULL,
  `permission_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `user_ip_address` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  PRIMARY KEY (`download_log_id`),
  KEY `permission_id` (`permission_id`),
  KEY `timestamp` (`timestamp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_download_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_wc_download_log` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_order_addresses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_order_addresses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `address_type` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `first_name` text COLLATE utf8mb4_unicode_520_ci,
  `last_name` text COLLATE utf8mb4_unicode_520_ci,
  `company` text COLLATE utf8mb4_unicode_520_ci,
  `address_1` text COLLATE utf8mb4_unicode_520_ci,
  `address_2` text COLLATE utf8mb4_unicode_520_ci,
  `city` text COLLATE utf8mb4_unicode_520_ci,
  `state` text COLLATE utf8mb4_unicode_520_ci,
  `postcode` text COLLATE utf8mb4_unicode_520_ci,
  `country` text COLLATE utf8mb4_unicode_520_ci,
  `email` varchar(320) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `phone` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `address_type_order_id` (`address_type`,`order_id`),
  KEY `order_id` (`order_id`),
  KEY `email` (`email`(191)),
  KEY `phone` (`phone`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_order_addresses` DISABLE KEYS */;
INSERT INTO `wp_wc_order_addresses` VALUES (1,59,'billing','Customer','One','PB Test Company','1 Fixture Street','Suite 2','San Francisco','CA','94103','US','customer1@pressbridge.test','555-0100'),(2,59,'shipping','Customer','One','PB Test Company','1 Fixture Street','Suite 2','San Francisco','CA','94103','US',NULL,NULL),(3,60,'billing','Customer','One','PB Test Company','1 Fixture Street','Suite 2','San Francisco','CA','94103','US','customer1@pressbridge.test','555-0100'),(4,60,'shipping','Customer','One','PB Test Company','1 Fixture Street','Suite 2','San Francisco','CA','94103','US',NULL,NULL),(5,61,'billing','Customer','One','PB Test Company','1 Fixture Street','Suite 2','San Francisco','CA','94103','US','customer1@pressbridge.test','555-0100'),(6,61,'shipping','Customer','One','PB Test Company','1 Fixture Street','Suite 2','San Francisco','CA','94103','US',NULL,NULL),(7,62,'billing','Guest','Buyer',NULL,'9 Guest Road',NULL,'Austin','TX','73301','US','guest@pressbridge.test','555-0199'),(8,62,'shipping','Guest','Buyer',NULL,'9 Guest Road',NULL,'Austin','TX','73301','US',NULL,NULL),(9,65,'billing','Customer','One','PB Test Company','1 Fixture Street','Suite 2','San Francisco','CA','94103','US','customer1@pressbridge.test','555-0100'),(10,65,'shipping','Customer','One','PB Test Company','1 Fixture Street','Suite 2','San Francisco','CA','94103','US',NULL,NULL);
/*!40000 ALTER TABLE `wp_wc_order_addresses` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_order_coupon_lookup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_order_coupon_lookup` (
  `order_id` bigint(20) unsigned NOT NULL,
  `coupon_id` bigint(20) NOT NULL,
  `date_created` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `discount_amount` double NOT NULL DEFAULT '0',
  PRIMARY KEY (`order_id`,`coupon_id`),
  KEY `coupon_id` (`coupon_id`),
  KEY `date_created` (`date_created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_order_coupon_lookup` DISABLE KEYS */;
INSERT INTO `wp_wc_order_coupon_lookup` VALUES (59,58,'2026-01-01 10:59:00',5.5);
/*!40000 ALTER TABLE `wp_wc_order_coupon_lookup` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_order_operational_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_order_operational_data` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `created_via` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `woocommerce_version` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `prices_include_tax` tinyint(1) DEFAULT NULL,
  `coupon_usages_are_counted` tinyint(1) DEFAULT NULL,
  `download_permission_granted` tinyint(1) DEFAULT NULL,
  `cart_hash` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `new_order_email_sent` tinyint(1) DEFAULT NULL,
  `order_key` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `order_stock_reduced` tinyint(1) DEFAULT NULL,
  `date_paid_gmt` datetime DEFAULT NULL,
  `date_completed_gmt` datetime DEFAULT NULL,
  `shipping_tax_amount` decimal(26,8) DEFAULT NULL,
  `shipping_total_amount` decimal(26,8) DEFAULT NULL,
  `discount_tax_amount` decimal(26,8) DEFAULT NULL,
  `discount_total_amount` decimal(26,8) DEFAULT NULL,
  `recorded_sales` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_id` (`order_id`),
  KEY `order_key` (`order_key`)
) ENGINE=InnoDB AUTO_INCREMENT=40 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_order_operational_data` DISABLE KEYS */;
INSERT INTO `wp_wc_order_operational_data` VALUES (1,59,'admin','11.3.1',0,1,1,'',1,'wc_order_PBfixture0001',1,'2026-01-01 11:29:00','2026-01-01 11:59:00',0.00000000,5.00000000,0.00000000,5.50000000,1),(13,60,'admin','11.3.1',0,1,1,'',1,'wc_order_PBfixture0002',1,'2026-01-01 11:30:00',NULL,0.00000000,0.00000000,0.00000000,0.00000000,1),(22,61,'admin','11.3.1',0,1,0,'',1,'wc_order_PBfixture0003',1,NULL,NULL,0.00000000,0.00000000,0.00000000,0.00000000,1),(28,62,'admin','11.3.1',0,0,0,'',0,'wc_order_PBfixture0004',0,NULL,NULL,0.00000000,0.00000000,0.00000000,0.00000000,0),(30,65,'admin','11.3.1',0,1,1,'',1,'wc_order_PBfixture0005',1,'2026-01-01 11:35:00',NULL,0.50000000,5.00000000,0.00000000,0.00000000,1);
/*!40000 ALTER TABLE `wp_wc_order_operational_data` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_order_product_lookup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_order_product_lookup` (
  `order_item_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `variation_id` bigint(20) unsigned NOT NULL,
  `customer_id` bigint(20) unsigned DEFAULT NULL,
  `date_created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `product_qty` int(11) NOT NULL,
  `product_net_revenue` double NOT NULL DEFAULT '0',
  `product_gross_revenue` double NOT NULL DEFAULT '0',
  `coupon_amount` double NOT NULL DEFAULT '0',
  `tax_amount` double NOT NULL DEFAULT '0',
  `shipping_amount` double NOT NULL DEFAULT '0',
  `shipping_tax_amount` double NOT NULL DEFAULT '0',
  PRIMARY KEY (`order_item_id`,`order_id`),
  KEY `order_id` (`order_id`),
  KEY `product_id` (`product_id`),
  KEY `customer_id` (`customer_id`),
  KEY `date_created` (`date_created`),
  KEY `customer_product_date` (`customer_id`,`product_id`,`date_created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_order_product_lookup` DISABLE KEYS */;
INSERT INTO `wp_wc_order_product_lookup` VALUES (1,59,43,0,1,'2026-01-01 10:59:00',2,27,30.333333,3,0,3.333333,0),(2,59,44,45,1,'2026-01-01 10:59:00',1,22.5,24.166667,2.5,0,1.666667,0),(6,60,47,0,1,'2026-01-01 11:00:00',1,10,10,0,0,0,0),(7,61,44,46,1,'2026-01-01 11:01:00',1,27,27,0,0,0,0),(8,62,48,0,2,'2026-01-01 11:02:00',3,36,36,0,0,0,0),(9,65,43,0,1,'2026-01-01 11:05:00',1,15,22,0,1.5,5,0.5);
/*!40000 ALTER TABLE `wp_wc_order_product_lookup` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_order_stats`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_order_stats` (
  `order_id` bigint(20) unsigned NOT NULL,
  `parent_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `date_created` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `date_created_gmt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `date_paid` datetime DEFAULT '0000-00-00 00:00:00',
  `date_completed` datetime DEFAULT '0000-00-00 00:00:00',
  `num_items_sold` int(11) NOT NULL DEFAULT '0',
  `total_sales` double NOT NULL DEFAULT '0',
  `tax_total` double NOT NULL DEFAULT '0',
  `shipping_total` double NOT NULL DEFAULT '0',
  `net_total` double NOT NULL DEFAULT '0',
  `returning_customer` tinyint(1) DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
  `payment_method` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  PRIMARY KEY (`order_id`),
  KEY `date_created` (`date_created`),
  KEY `customer_id` (`customer_id`),
  KEY `status` (`status`),
  KEY `idx_date_paid_status_parent` (`date_paid`,`status`,`parent_id`),
  KEY `idx_payment_method_date_paid_status` (`payment_method`,`date_paid`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_order_stats` DISABLE KEYS */;
INSERT INTO `wp_wc_order_stats` VALUES (59,0,'2026-01-01 10:59:00','2026-01-01 10:59:00','2026-01-01 11:29:00','2026-01-01 11:59:00',3,57,0,5,52,0,'wc-completed',1,'bacs'),(60,0,'2026-01-01 11:00:00','2026-01-01 11:00:00','2026-01-01 11:30:00',NULL,1,10,0,0,10,1,'wc-processing',1,'bacs'),(61,0,'2026-01-01 11:01:00','2026-01-01 11:01:00',NULL,NULL,1,27,0,0,27,1,'wc-on-hold',1,'bacs'),(62,0,'2026-01-01 11:02:00','2026-01-01 11:02:00',NULL,NULL,3,36,0,0,36,0,'wc-pending',2,'bacs'),(65,0,'2026-01-01 11:05:00','2026-01-01 11:05:00','2026-01-01 11:35:00',NULL,1,22,2,5,15,1,'wc-processing',1,'bacs');
/*!40000 ALTER TABLE `wp_wc_order_stats` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_order_tax_lookup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_order_tax_lookup` (
  `order_id` bigint(20) unsigned NOT NULL,
  `tax_rate_id` bigint(20) unsigned NOT NULL,
  `order_item_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `date_created` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `shipping_tax` double NOT NULL DEFAULT '0',
  `order_tax` double NOT NULL DEFAULT '0',
  `total_tax` double NOT NULL DEFAULT '0',
  `taxable_amount` double NOT NULL DEFAULT '0',
  `order_taxable_amount` double DEFAULT NULL,
  `shipping_taxable_amount` double DEFAULT NULL,
  PRIMARY KEY (`order_id`,`tax_rate_id`,`order_item_id`),
  KEY `tax_rate_id` (`tax_rate_id`),
  KEY `date_created` (`date_created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_order_tax_lookup` DISABLE KEYS */;
INSERT INTO `wp_wc_order_tax_lookup` VALUES (65,1,10,'2026-01-01 11:05:00',0.5,1.5,2,20,15,5);
/*!40000 ALTER TABLE `wp_wc_order_tax_lookup` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_orders` (
  `id` bigint(20) unsigned NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `currency` varchar(10) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `tax_amount` decimal(26,8) DEFAULT NULL,
  `total_amount` decimal(26,8) DEFAULT NULL,
  `customer_id` bigint(20) unsigned DEFAULT NULL,
  `billing_email` varchar(320) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `date_created_gmt` datetime DEFAULT NULL,
  `date_updated_gmt` datetime DEFAULT NULL,
  `parent_order_id` bigint(20) unsigned DEFAULT NULL,
  `payment_method` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `payment_method_title` text COLLATE utf8mb4_unicode_520_ci,
  `transaction_id` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `ip_address` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_520_ci,
  `customer_note` text COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`id`),
  KEY `status` (`status`),
  KEY `date_created` (`date_created_gmt`),
  KEY `customer_id_billing_email` (`customer_id`,`billing_email`(171)),
  KEY `customer_id_status` (`customer_id`,`status`),
  KEY `billing_email` (`billing_email`(191)),
  KEY `transaction_id` (`transaction_id`(20)),
  KEY `type_status_date` (`type`,`status`,`date_created_gmt`),
  KEY `parent_order_id` (`parent_order_id`),
  KEY `date_updated` (`date_updated_gmt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_orders` DISABLE KEYS */;
INSERT INTO `wp_wc_orders` VALUES (59,'wc-completed','USD','shop_order',0.00000000,57.00000000,16,'customer1@pressbridge.test','2026-01-01 10:59:00','2026-01-01 10:59:00',0,'bacs','Direct bank transfer','','127.0.0.1','WP CLI 3.0.1','PB customer note on the first order.'),(60,'wc-processing','USD','shop_order',0.00000000,10.00000000,16,'customer1@pressbridge.test','2026-01-01 11:00:00','2026-01-01 11:00:00',0,'bacs','Direct bank transfer','','127.0.0.1','WP CLI 3.0.1',''),(61,'wc-on-hold','USD','shop_order',0.00000000,27.00000000,16,'customer1@pressbridge.test','2026-01-01 11:01:00','2026-01-01 11:01:00',0,'bacs','Direct bank transfer','','127.0.0.1','WP CLI 3.0.1',''),(62,'wc-pending','USD','shop_order',0.00000000,36.00000000,0,'guest@pressbridge.test','2026-01-01 11:02:00','2026-01-01 11:02:00',0,'bacs','Direct bank transfer','','127.0.0.1','WP CLI 3.0.1',''),(65,'wc-processing','USD','shop_order',1.50000000,22.00000000,16,'customer1@pressbridge.test','2026-01-01 11:05:00','2026-01-01 11:05:00',0,'bacs','Direct bank transfer','','127.0.0.1','WP CLI 3.0.1','');
/*!40000 ALTER TABLE `wp_wc_orders` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_orders_meta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_orders_meta` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `meta_value` text COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`id`),
  KEY `meta_key_value` (`meta_key`(50),`meta_value`(20)),
  KEY `order_id_meta_key_meta_value` (`order_id`,`meta_key`(100),`meta_value`(82))
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_orders_meta` DISABLE KEYS */;
INSERT INTO `wp_wc_orders_meta` VALUES (1,59,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(2,59,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US '),(3,60,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(4,60,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US '),(5,61,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(6,61,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US '),(7,62,'_billing_address_index','Guest Buyer  9 Guest Road  Austin TX 73301 US guest@pressbridge.test 555-0199'),(8,62,'_shipping_address_index','Guest Buyer  9 Guest Road  Austin TX 73301 US '),(9,65,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(10,65,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US ');
/*!40000 ALTER TABLE `wp_wc_orders_meta` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_product_attributes_lookup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_product_attributes_lookup` (
  `product_id` bigint(20) NOT NULL,
  `product_or_parent_id` bigint(20) NOT NULL,
  `taxonomy` varchar(32) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `term_id` bigint(20) NOT NULL,
  `is_variation_attribute` tinyint(1) NOT NULL,
  `in_stock` tinyint(1) NOT NULL,
  PRIMARY KEY (`product_or_parent_id`,`term_id`,`product_id`,`taxonomy`),
  KEY `is_variation_attribute_term_id` (`is_variation_attribute`,`term_id`),
  KEY `taxonomy_term_id_in_stock_product_or_parent_id` (`taxonomy`,`term_id`,`in_stock`,`product_or_parent_id`),
  KEY `product_id` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_product_attributes_lookup` DISABLE KEYS */;
INSERT INTO `wp_wc_product_attributes_lookup` VALUES (45,44,'pa_color',37,1,1),(46,44,'pa_color',38,1,1),(56,55,'pa_color',37,1,1),(57,55,'pa_color',38,1,1);
/*!40000 ALTER TABLE `wp_wc_product_attributes_lookup` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_product_download_directories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_product_download_directories` (
  `url_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `url` varchar(256) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`url_id`),
  KEY `url` (`url`(191))
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_product_download_directories` DISABLE KEYS */;
INSERT INTO `wp_wc_product_download_directories` VALUES (1,'file:///var/www/html/wp-content/uploads/woocommerce_uploads/',1),(2,'http://pressbridge.test/wp-content/uploads/woocommerce_uploads/',1);
/*!40000 ALTER TABLE `wp_wc_product_download_directories` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_product_meta_lookup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_product_meta_lookup` (
  `product_id` bigint(20) NOT NULL,
  `sku` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `global_unique_id` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `virtual` tinyint(1) DEFAULT '0',
  `downloadable` tinyint(1) DEFAULT '0',
  `min_price` decimal(19,4) DEFAULT NULL,
  `max_price` decimal(19,4) DEFAULT NULL,
  `onsale` tinyint(1) DEFAULT '0',
  `stock_quantity` double DEFAULT NULL,
  `stock_status` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT 'instock',
  `rating_count` bigint(20) DEFAULT '0',
  `average_rating` decimal(3,2) DEFAULT '0.00',
  `total_sales` bigint(20) DEFAULT '0',
  `tax_status` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT 'taxable',
  `tax_class` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  PRIMARY KEY (`product_id`),
  KEY `virtual` (`virtual`),
  KEY `downloadable` (`downloadable`),
  KEY `stock_status` (`stock_status`),
  KEY `stock_quantity` (`stock_quantity`),
  KEY `onsale` (`onsale`),
  KEY `min_max_price` (`min_price`,`max_price`),
  KEY `sku` (`sku`(50)),
  KEY `global_unique_id` (`global_unique_id`(50))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_product_meta_lookup` DISABLE KEYS */;
INSERT INTO `wp_wc_product_meta_lookup` VALUES (43,'PB-SIMPLE',NULL,0,0,15.0000,15.0000,1,47,'instock',0,0.00,3,'taxable',''),(44,'PB-VARIABLE',NULL,0,0,25.0000,27.0000,0,NULL,'instock',0,0.00,2,'taxable',''),(45,'PB-VARIABLE-RED',NULL,0,0,25.0000,25.0000,0,9,'instock',0,0.00,0,'taxable','parent'),(46,'PB-VARIABLE-BLUE',NULL,0,0,27.0000,27.0000,0,4,'instock',0,0.00,0,'taxable','parent'),(47,'PB-CHILD-1',NULL,0,0,10.0000,10.0000,0,NULL,'instock',0,0.00,1,'taxable',''),(48,'PB-CHILD-2',NULL,0,0,12.0000,12.0000,0,NULL,'instock',0,0.00,0,'taxable',''),(49,'PB-GROUPED',NULL,0,0,10.0000,12.0000,0,NULL,'instock',0,0.00,0,'taxable',''),(50,'PB-EXTERNAL',NULL,0,0,30.0000,30.0000,0,NULL,'instock',0,0.00,0,'taxable',''),(51,'PB-OOS',NULL,0,0,8.0000,8.0000,0,0,'outofstock',0,0.00,0,'taxable',''),(52,'PB-SALE-PAST',NULL,0,0,40.0000,40.0000,0,NULL,'instock',0,0.00,0,'taxable',''),(53,'PB-SALE-FUTURE',NULL,0,0,40.0000,40.0000,0,NULL,'instock',0,0.00,0,'taxable',''),(54,'PB-SALE-OPEN',NULL,0,0,30.0000,30.0000,1,NULL,'instock',0,0.00,0,'taxable',''),(55,'PB-VARIABLE-SALE',NULL,0,0,45.0000,50.0000,0,NULL,'instock',0,0.00,0,'taxable',''),(56,'PB-VARIABLE-SALE-RED',NULL,0,0,45.0000,45.0000,1,NULL,'instock',0,0.00,0,'taxable','parent'),(57,'PB-VARIABLE-SALE-BLUE',NULL,0,0,50.0000,50.0000,0,NULL,'instock',0,0.00,0,'taxable','parent'),(63,NULL,NULL,0,0,5.0000,5.0000,0,NULL,'instock',0,0.00,0,'taxable','');
/*!40000 ALTER TABLE `wp_wc_product_meta_lookup` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_rate_limits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_rate_limits` (
  `rate_limit_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `rate_limit_key` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `rate_limit_expiry` bigint(20) unsigned NOT NULL,
  `rate_limit_remaining` smallint(10) NOT NULL DEFAULT '0',
  PRIMARY KEY (`rate_limit_id`),
  UNIQUE KEY `rate_limit_key` (`rate_limit_key`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_rate_limits` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_wc_rate_limits` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_reserved_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_reserved_stock` (
  `order_id` bigint(20) NOT NULL,
  `product_id` bigint(20) NOT NULL,
  `stock_quantity` double NOT NULL DEFAULT '0',
  `timestamp` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `expires` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`order_id`,`product_id`),
  KEY `product_id_expires` (`product_id`,`expires`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_reserved_stock` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_wc_reserved_stock` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_stock_notificationmeta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_stock_notificationmeta` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `notification_id` bigint(20) unsigned NOT NULL,
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`id`),
  KEY `notification_id` (`notification_id`),
  KEY `meta_key` (`meta_key`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_stock_notificationmeta` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_wc_stock_notificationmeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_stock_notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_stock_notifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `user_email` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'pending',
  `date_created_gmt` datetime DEFAULT NULL,
  `date_modified_gmt` datetime DEFAULT NULL,
  `date_confirmed_gmt` datetime DEFAULT NULL,
  `date_last_attempt_gmt` datetime DEFAULT NULL,
  `date_notified_gmt` datetime DEFAULT NULL,
  `date_cancelled_gmt` datetime DEFAULT NULL,
  `cancellation_source` varchar(30) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `product_status_attempt` (`product_id`,`status`,`date_last_attempt_gmt`,`id`),
  KEY `user_lookup` (`user_id`,`product_id`,`status`),
  KEY `email_lookup` (`user_email`,`product_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_stock_notifications` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_wc_stock_notifications` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_tax_rate_classes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_tax_rate_classes` (
  `tax_rate_class_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `slug` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`tax_rate_class_id`),
  UNIQUE KEY `slug` (`slug`(191))
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_tax_rate_classes` DISABLE KEYS */;
INSERT INTO `wp_wc_tax_rate_classes` VALUES (1,'Reduced rate','reduced-rate'),(2,'Zero rate','zero-rate');
/*!40000 ALTER TABLE `wp_wc_tax_rate_classes` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_webhooks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_webhooks` (
  `webhook_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `status` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `name` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `delivery_url` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `secret` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `topic` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `date_created` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `date_created_gmt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `date_modified` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `date_modified_gmt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `api_version` smallint(4) NOT NULL,
  `failure_count` smallint(10) NOT NULL DEFAULT '0',
  `pending_delivery` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`webhook_id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_webhooks` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_wc_webhooks` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_woocommerce_api_keys`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_woocommerce_api_keys` (
  `key_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `description` varchar(200) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `permissions` varchar(10) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `consumer_key` char(64) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `consumer_secret` char(43) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `nonces` longtext COLLATE utf8mb4_unicode_520_ci,
  `truncated_key` char(7) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `last_access` datetime DEFAULT NULL,
  PRIMARY KEY (`key_id`),
  KEY `consumer_key` (`consumer_key`),
  KEY `consumer_secret` (`consumer_secret`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_api_keys` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_woocommerce_api_keys` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_woocommerce_attribute_taxonomies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_woocommerce_attribute_taxonomies` (
  `attribute_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `attribute_name` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `attribute_label` varchar(200) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `attribute_type` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `attribute_orderby` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `attribute_public` int(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`attribute_id`),
  KEY `attribute_name` (`attribute_name`(20))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_attribute_taxonomies` DISABLE KEYS */;
INSERT INTO `wp_woocommerce_attribute_taxonomies` VALUES (1,'color','Color','select','menu_order',0);
/*!40000 ALTER TABLE `wp_woocommerce_attribute_taxonomies` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_woocommerce_downloadable_product_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_woocommerce_downloadable_product_permissions` (
  `permission_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `download_id` varchar(36) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `order_key` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `user_email` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `downloads_remaining` varchar(9) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `access_granted` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `access_expires` datetime DEFAULT NULL,
  `download_count` bigint(20) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`permission_id`),
  KEY `download_order_key_product` (`product_id`,`order_id`,`order_key`(16),`download_id`),
  KEY `download_order_product` (`download_id`,`order_id`,`product_id`),
  KEY `order_id` (`order_id`),
  KEY `user_order_remaining_expires` (`user_id`,`order_id`,`downloads_remaining`,`access_expires`),
  KEY `idx_user_email` (`user_email`(100))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_downloadable_product_permissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_woocommerce_downloadable_product_permissions` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_woocommerce_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_woocommerce_log` (
  `log_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `timestamp` datetime NOT NULL,
  `level` smallint(4) NOT NULL,
  `source` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `message` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `context` longtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`log_id`),
  KEY `level` (`level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_woocommerce_log` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_woocommerce_order_itemmeta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_woocommerce_order_itemmeta` (
  `meta_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_item_id` bigint(20) unsigned NOT NULL,
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`meta_id`),
  KEY `order_item_id` (`order_item_id`),
  KEY `meta_key` (`meta_key`(32))
) ENGINE=InnoDB AUTO_INCREMENT=86 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_order_itemmeta` DISABLE KEYS */;
INSERT INTO `wp_woocommerce_order_itemmeta` VALUES (1,1,'_product_id','43'),(2,1,'_variation_id','0'),(3,1,'_qty','2'),(4,1,'_tax_class',''),(5,1,'_line_subtotal','30'),(6,1,'_line_subtotal_tax','0'),(7,1,'_line_total','27'),(8,1,'_line_tax','0'),(9,1,'_line_tax_data','a:2:{s:5:\"total\";a:0:{}s:8:\"subtotal\";a:0:{}}'),(10,2,'_product_id','44'),(11,2,'_variation_id','45'),(12,2,'_qty','1'),(13,2,'_tax_class',''),(14,2,'_line_subtotal','25'),(15,2,'_line_subtotal_tax','0'),(16,2,'_line_total','22.5'),(17,2,'_line_tax','0'),(18,2,'_line_tax_data','a:2:{s:5:\"total\";a:0:{}s:8:\"subtotal\";a:0:{}}'),(19,2,'pa_color','red'),(20,3,'method_id','flat_rate'),(21,3,'instance_id',''),(22,3,'cost','5.00'),(23,3,'total_tax','0'),(24,3,'taxes','a:1:{s:5:\"total\";a:0:{}}'),(25,4,'_fee_amount','2.50'),(26,4,'_tax_class',''),(27,4,'_tax_status','none'),(28,4,'_line_total','2.50'),(29,4,'_line_tax','0'),(30,4,'_line_tax_data','a:1:{s:5:\"total\";a:0:{}}'),(31,5,'discount_amount','5.5'),(32,5,'discount_amount_tax','0'),(33,5,'coupon_info','[58,\"pbsave10\",\"percent\",10]'),(34,1,'_reduced_stock','2'),(35,2,'_reduced_stock','1'),(36,6,'_product_id','47'),(37,6,'_variation_id','0'),(38,6,'_qty','1'),(39,6,'_tax_class',''),(40,6,'_line_subtotal','10'),(41,6,'_line_subtotal_tax','0'),(42,6,'_line_total','10'),(43,6,'_line_tax','0'),(44,6,'_line_tax_data','a:2:{s:8:\"subtotal\";a:0:{}s:5:\"total\";a:0:{}}'),(45,7,'_product_id','44'),(46,7,'_variation_id','46'),(47,7,'_qty','1'),(48,7,'_tax_class',''),(49,7,'_line_subtotal','27'),(50,7,'_line_subtotal_tax','0'),(51,7,'_line_total','27'),(52,7,'_line_tax','0'),(53,7,'_line_tax_data','a:2:{s:8:\"subtotal\";a:0:{}s:5:\"total\";a:0:{}}'),(54,7,'pa_color','blue'),(55,7,'_reduced_stock','1'),(56,8,'_product_id','48'),(57,8,'_variation_id','0'),(58,8,'_qty','3'),(59,8,'_tax_class',''),(60,8,'_line_subtotal','36'),(61,8,'_line_subtotal_tax','0'),(62,8,'_line_total','36'),(63,8,'_line_tax','0'),(64,8,'_line_tax_data','a:2:{s:8:\"subtotal\";a:0:{}s:5:\"total\";a:0:{}}'),(65,9,'_product_id','43'),(66,9,'_variation_id','0'),(67,9,'_qty','1'),(68,9,'_tax_class',''),(69,9,'_line_subtotal','15'),(70,9,'_line_subtotal_tax','1.5'),(71,9,'_line_total','15'),(72,9,'_line_tax','1.5'),(73,9,'_line_tax_data','a:2:{s:5:\"total\";a:1:{i:1;s:3:\"1.5\";}s:8:\"subtotal\";a:1:{i:1;s:3:\"1.5\";}}'),(74,10,'rate_id','1'),(75,10,'label','PB Tax'),(76,10,'compound',''),(77,10,'tax_amount','1.5'),(78,10,'shipping_tax_amount','0.5'),(79,10,'rate_percent','10'),(80,11,'method_id','flat_rate'),(81,11,'instance_id',''),(82,11,'cost','5.00'),(83,11,'total_tax','0.5'),(84,11,'taxes','a:1:{s:5:\"total\";a:1:{i:1;s:3:\"0.5\";}}'),(85,9,'_reduced_stock','1');
/*!40000 ALTER TABLE `wp_woocommerce_order_itemmeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_woocommerce_order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_woocommerce_order_items` (
  `order_item_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_item_name` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `order_item_type` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `order_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`order_item_id`),
  KEY `order_id` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_order_items` DISABLE KEYS */;
INSERT INTO `wp_woocommerce_order_items` VALUES (1,'PB Simple Shirt','line_item',59),(2,'PB Variable Shirt - Red','line_item',59),(3,'Flat rate','shipping',59),(4,'PB handling fee','fee',59),(5,'pbsave10','coupon',59),(6,'PB Grouped Child One','line_item',60),(7,'PB Variable Shirt - Blue','line_item',61),(8,'PB Grouped Child Two','line_item',62),(9,'PB Simple Shirt','line_item',65),(10,'PB TAX-1','tax',65),(11,'Flat rate','shipping',65);
/*!40000 ALTER TABLE `wp_woocommerce_order_items` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_woocommerce_payment_tokenmeta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_woocommerce_payment_tokenmeta` (
  `meta_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `payment_token_id` bigint(20) unsigned NOT NULL,
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`meta_id`),
  KEY `payment_token_id` (`payment_token_id`),
  KEY `meta_key` (`meta_key`(32))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_payment_tokenmeta` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_woocommerce_payment_tokenmeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_woocommerce_payment_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_woocommerce_payment_tokens` (
  `token_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `gateway_id` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `token` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `type` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`token_id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_payment_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_woocommerce_payment_tokens` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_woocommerce_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_woocommerce_sessions` (
  `session_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `session_key` char(32) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `session_value` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `session_expiry` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`session_id`),
  UNIQUE KEY `session_key` (`session_key`),
  KEY `session_expiry` (`session_expiry`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_sessions` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_woocommerce_sessions` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_woocommerce_shipping_zone_locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_woocommerce_shipping_zone_locations` (
  `location_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `zone_id` bigint(20) unsigned NOT NULL,
  `location_code` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `location_type` varchar(40) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  PRIMARY KEY (`location_id`),
  KEY `zone_id` (`zone_id`),
  KEY `location_type_code` (`location_type`(10),`location_code`(20))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_shipping_zone_locations` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_woocommerce_shipping_zone_locations` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_woocommerce_shipping_zone_methods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_woocommerce_shipping_zone_methods` (
  `zone_id` bigint(20) unsigned NOT NULL,
  `instance_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `method_id` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `method_order` bigint(20) unsigned NOT NULL,
  `is_enabled` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`instance_id`),
  KEY `zone_id` (`zone_id`),
  KEY `method_id` (`method_id`(20))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_shipping_zone_methods` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_woocommerce_shipping_zone_methods` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_woocommerce_shipping_zones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_woocommerce_shipping_zones` (
  `zone_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `zone_name` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `zone_order` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`zone_id`),
  KEY `zone_order_id` (`zone_order`,`zone_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_shipping_zones` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_woocommerce_shipping_zones` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_woocommerce_tax_rate_locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_woocommerce_tax_rate_locations` (
  `location_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `location_code` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `tax_rate_id` bigint(20) unsigned NOT NULL,
  `location_type` varchar(40) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  PRIMARY KEY (`location_id`),
  KEY `tax_rate_id` (`tax_rate_id`),
  KEY `location_type_code` (`location_type`(10),`location_code`(20))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_tax_rate_locations` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_woocommerce_tax_rate_locations` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_woocommerce_tax_rates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_woocommerce_tax_rates` (
  `tax_rate_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tax_rate_country` varchar(2) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `tax_rate_state` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `tax_rate` varchar(8) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `tax_rate_name` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `tax_rate_priority` bigint(20) unsigned NOT NULL,
  `tax_rate_compound` int(1) NOT NULL DEFAULT '0',
  `tax_rate_shipping` int(1) NOT NULL DEFAULT '1',
  `tax_rate_order` bigint(20) unsigned NOT NULL,
  `tax_rate_class` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`tax_rate_id`),
  KEY `tax_rate_country` (`tax_rate_country`),
  KEY `tax_rate_state` (`tax_rate_state`(2)),
  KEY `tax_rate_class` (`tax_rate_class`(10)),
  KEY `tax_rate_priority` (`tax_rate_priority`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_tax_rates` DISABLE KEYS */;
INSERT INTO `wp_woocommerce_tax_rates` VALUES (1,'','','10.0000','PB Tax',1,0,1,0,'');
/*!40000 ALTER TABLE `wp_woocommerce_tax_rates` ENABLE KEYS */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

