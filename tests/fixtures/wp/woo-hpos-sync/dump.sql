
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
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_actionscheduler_groups` DISABLE KEYS */;
INSERT INTO `wp_actionscheduler_groups` VALUES (1,'ActionScheduler'),(2,'woocommerce-db-updates'),(3,'action-scheduler-migration'),(4,''),(5,'wc_batch_processes'),(6,'woocommerce'),(7,'wc-admin-data');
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
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_commentmeta` DISABLE KEYS */;
INSERT INTO `wp_commentmeta` VALUES (1,2,'pb_comment_note','pb comment meta value'),(2,7,'is_customer_note','1'),(3,8,'note_group','email_notification'),(4,9,'note_group','product_stock'),(5,10,'note_group','email_notification'),(6,11,'note_group','order_update'),(7,12,'note_group','email_notification'),(8,13,'note_group','order_update'),(9,14,'note_group','email_notification'),(10,15,'note_group','email_notification'),(11,16,'note_group','product_stock'),(12,17,'note_group','order_update'),(13,18,'note_group','email_notification'),(14,19,'note_group','email_notification');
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
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_comments` DISABLE KEYS */;
INSERT INTO `wp_comments` VALUES (2,10,'subscriber1','subscriber1@pressbridge.test','','127.0.0.1','2026-01-02 10:02:00','2026-01-02 10:02:00','An approved comment.',0,'1','pressbridge-fixture','comment',0,4),(3,10,'editor1','editor1@pressbridge.test','','127.0.0.1','2026-01-02 10:03:00','2026-01-02 10:03:00','An approved reply.',0,'1','pressbridge-fixture','comment',2,2),(4,10,'subscriber1','subscriber1@pressbridge.test','','127.0.0.1','2026-01-02 10:04:00','2026-01-02 10:04:00','A comment waiting for moderation.',0,'0','pressbridge-fixture','comment',0,4),(5,10,'PB Visitor','visitor@pressbridge.test','','127.0.0.1','2026-01-02 10:05:00','2026-01-02 10:05:00','A comment marked as spam.',0,'spam','pressbridge-fixture','comment',0,0),(6,41,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:06:00','2026-01-02 10:06:00','PB private note on the first order.',0,'1','WooCommerce','order_note',0,0),(7,41,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:07:00','2026-01-02 10:07:00','PB note to the customer on the first order.',0,'1','WooCommerce','order_note',0,0),(8,41,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:08:00','2026-01-02 10:08:00','Email \"Customer note\" sent.',0,'1','WooCommerce','order_note',0,0),(9,41,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:09:00','2026-01-02 10:09:00','Stock levels reduced: PB Simple Shirt (50&rarr;48), PB Variable Shirt - Red (10&rarr;9)',0,'1','WooCommerce','order_note',0,0),(10,41,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:10:00','2026-01-02 10:10:00','Email \"Completed order\" sent.',0,'1','WooCommerce','order_note',0,0),(11,41,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:11:00','2026-01-02 10:11:00','Order status changed from Pending payment to Completed.',0,'1','WooCommerce','order_note',0,0),(12,41,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:12:00','2026-01-02 10:12:00','Email \"New order\" sent.',0,'1','WooCommerce','order_note',0,0),(13,42,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:13:00','2026-01-02 10:13:00','Order status changed from Pending payment to Processing.',0,'1','WooCommerce','order_note',0,0),(14,42,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:14:00','2026-01-02 10:14:00','Email \"New order\" sent.',0,'1','WooCommerce','order_note',0,0),(15,42,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:15:00','2026-01-02 10:15:00','Email \"Processing order\" sent.',0,'1','WooCommerce','order_note',0,0),(16,43,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:16:00','2026-01-02 10:16:00','Stock levels reduced: PB Variable Shirt - Blue (5&rarr;4)',0,'1','WooCommerce','order_note',0,0),(17,43,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:17:00','2026-01-02 10:17:00','Order status changed from Pending payment to On hold.',0,'1','WooCommerce','order_note',0,0),(18,43,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:18:00','2026-01-02 10:18:00','Email \"New order\" sent.',0,'1','WooCommerce','order_note',0,0),(19,43,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:19:00','2026-01-02 10:19:00','Email \"Order on-hold\" sent.',0,'1','WooCommerce','order_note',0,0);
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
) ENGINE=InnoDB AUTO_INCREMENT=405 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_options` DISABLE KEYS */;
INSERT INTO `wp_options` VALUES (1,'cron','a:1:{s:7:\"version\";i:2;}','on'),(2,'siteurl','http://pressbridge.test','on'),(3,'home','http://pressbridge.test','on'),(4,'blogname','PressBridge Fixture','on'),(5,'blogdescription','','on'),(6,'users_can_register','0','on'),(7,'admin_email','admin@pressbridge.test','on'),(8,'start_of_week','1','on'),(9,'use_balanceTags','0','on'),(10,'use_smilies','1','on'),(11,'require_name_email','1','on'),(12,'comments_notify','1','on'),(13,'posts_per_rss','10','on'),(14,'rss_use_excerpt','0','on'),(15,'mailserver_url','mail.example.com','on'),(16,'mailserver_login','login@example.com','on'),(17,'mailserver_pass','','on'),(18,'mailserver_port','110','on'),(19,'default_category','1','on'),(20,'default_comment_status','open','on'),(21,'default_ping_status','open','on'),(22,'default_pingback_flag','1','on'),(23,'posts_per_page','10','on'),(24,'date_format','F j, Y','on'),(25,'time_format','g:i a','on'),(26,'links_updated_date_format','F j, Y g:i a','on'),(27,'comment_moderation','0','on'),(28,'moderation_notify','1','on'),(29,'permalink_structure','','on'),(30,'rewrite_rules','','on'),(31,'hack_file','0','on'),(32,'blog_charset','UTF-8','on'),(33,'moderation_keys','','off'),(34,'active_plugins','a:1:{i:0;s:27:\"woocommerce/woocommerce.php\";}','on'),(35,'category_base','','on'),(36,'ping_sites','https://rpc.pingomatic.com/','on'),(37,'comment_max_links','2','on'),(38,'gmt_offset','0','on'),(39,'default_email_category','1','on'),(40,'recently_edited','','off'),(41,'template','twentytwentyfive','on'),(42,'stylesheet','twentytwentyfive','on'),(43,'comment_registration','0','on'),(44,'html_type','text/html','on'),(45,'use_trackback','0','on'),(46,'default_role','subscriber','on'),(47,'db_version','61833','on'),(48,'uploads_use_yearmonth_folders','0','on'),(49,'upload_path','','on'),(50,'blog_public','1','on'),(51,'default_link_category','2','on'),(52,'show_on_front','posts','on'),(53,'tag_base','','on'),(54,'show_avatars','1','on'),(55,'avatar_rating','G','on'),(56,'upload_url_path','','on'),(57,'thumbnail_size_w','150','on'),(58,'thumbnail_size_h','150','on'),(59,'thumbnail_crop','1','on'),(60,'medium_size_w','300','on'),(61,'medium_size_h','300','on'),(62,'avatar_default','mystery','on'),(63,'large_size_w','1024','on'),(64,'large_size_h','1024','on'),(65,'image_default_link_type','none','on'),(66,'image_default_size','','on'),(67,'image_default_align','','on'),(68,'close_comments_for_old_posts','0','on'),(69,'close_comments_days_old','14','on'),(70,'thread_comments','1','on'),(71,'thread_comments_depth','5','on'),(72,'page_comments','0','on'),(73,'comments_per_page','50','on'),(74,'default_comments_page','newest','on'),(75,'comment_order','asc','on'),(76,'sticky_posts','a:1:{i:0;i:12;}','on'),(77,'widget_categories','a:0:{}','on'),(78,'widget_text','a:0:{}','on'),(79,'widget_rss','a:0:{}','on'),(80,'uninstall_plugins','a:0:{}','off'),(81,'timezone_string','','on'),(82,'page_for_posts','0','on'),(83,'page_on_front','0','on'),(84,'default_post_format','0','on'),(85,'link_manager_enabled','0','on'),(86,'finished_splitting_shared_terms','1','on'),(87,'site_icon','0','on'),(88,'medium_large_size_w','768','on'),(89,'medium_large_size_h','0','on'),(90,'wp_page_for_privacy_policy','0','on'),(91,'show_comments_cookies_opt_in','1','on'),(92,'admin_email_lifespan','1767261600','on'),(93,'disallowed_keys','','off'),(94,'comment_previously_approved','1','on'),(95,'auto_plugin_theme_update_emails','a:0:{}','off'),(96,'auto_update_core_dev','enabled','on'),(97,'auto_update_core_minor','enabled','on'),(98,'auto_update_core_major','enabled','on'),(99,'wp_force_deactivated_plugins','a:0:{}','on'),(100,'wp_attachment_pages_enabled','0','on'),(101,'wp_notes_notify','1','on'),(102,'initial_db_version','61833','on'),(103,'wp_user_roles','a:7:{s:13:\"administrator\";a:2:{s:4:\"name\";s:13:\"Administrator\";s:12:\"capabilities\";a:115:{s:13:\"switch_themes\";b:1;s:11:\"edit_themes\";b:1;s:16:\"activate_plugins\";b:1;s:12:\"edit_plugins\";b:1;s:10:\"edit_users\";b:1;s:10:\"edit_files\";b:1;s:14:\"manage_options\";b:1;s:17:\"moderate_comments\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:12:\"upload_files\";b:1;s:6:\"import\";b:1;s:15:\"unfiltered_html\";b:1;s:10:\"edit_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:10:\"edit_pages\";b:1;s:4:\"read\";b:1;s:8:\"level_10\";b:1;s:7:\"level_9\";b:1;s:7:\"level_8\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:17:\"edit_others_pages\";b:1;s:20:\"edit_published_pages\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_pages\";b:1;s:19:\"delete_others_pages\";b:1;s:22:\"delete_published_pages\";b:1;s:12:\"delete_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:22:\"delete_published_posts\";b:1;s:20:\"delete_private_posts\";b:1;s:18:\"edit_private_posts\";b:1;s:18:\"read_private_posts\";b:1;s:20:\"delete_private_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"read_private_pages\";b:1;s:12:\"delete_users\";b:1;s:12:\"create_users\";b:1;s:17:\"unfiltered_upload\";b:1;s:14:\"edit_dashboard\";b:1;s:14:\"update_plugins\";b:1;s:14:\"delete_plugins\";b:1;s:15:\"install_plugins\";b:1;s:13:\"update_themes\";b:1;s:14:\"install_themes\";b:1;s:11:\"update_core\";b:1;s:10:\"list_users\";b:1;s:12:\"remove_users\";b:1;s:13:\"promote_users\";b:1;s:18:\"edit_theme_options\";b:1;s:13:\"delete_themes\";b:1;s:6:\"export\";b:1;s:18:\"manage_woocommerce\";b:1;s:16:\"create_customers\";b:1;s:24:\"view_woocommerce_reports\";b:1;s:12:\"edit_product\";b:1;s:12:\"read_product\";b:1;s:14:\"delete_product\";b:1;s:13:\"edit_products\";b:1;s:20:\"edit_others_products\";b:1;s:16:\"publish_products\";b:1;s:21:\"read_private_products\";b:1;s:15:\"delete_products\";b:1;s:23:\"delete_private_products\";b:1;s:25:\"delete_published_products\";b:1;s:22:\"delete_others_products\";b:1;s:21:\"edit_private_products\";b:1;s:23:\"edit_published_products\";b:1;s:20:\"manage_product_terms\";b:1;s:18:\"edit_product_terms\";b:1;s:20:\"delete_product_terms\";b:1;s:20:\"assign_product_terms\";b:1;s:15:\"edit_shop_order\";b:1;s:15:\"read_shop_order\";b:1;s:17:\"delete_shop_order\";b:1;s:16:\"edit_shop_orders\";b:1;s:23:\"edit_others_shop_orders\";b:1;s:19:\"publish_shop_orders\";b:1;s:24:\"read_private_shop_orders\";b:1;s:18:\"delete_shop_orders\";b:1;s:26:\"delete_private_shop_orders\";b:1;s:28:\"delete_published_shop_orders\";b:1;s:25:\"delete_others_shop_orders\";b:1;s:24:\"edit_private_shop_orders\";b:1;s:26:\"edit_published_shop_orders\";b:1;s:23:\"manage_shop_order_terms\";b:1;s:21:\"edit_shop_order_terms\";b:1;s:23:\"delete_shop_order_terms\";b:1;s:23:\"assign_shop_order_terms\";b:1;s:16:\"edit_shop_coupon\";b:1;s:16:\"read_shop_coupon\";b:1;s:18:\"delete_shop_coupon\";b:1;s:17:\"edit_shop_coupons\";b:1;s:24:\"edit_others_shop_coupons\";b:1;s:20:\"publish_shop_coupons\";b:1;s:25:\"read_private_shop_coupons\";b:1;s:19:\"delete_shop_coupons\";b:1;s:27:\"delete_private_shop_coupons\";b:1;s:29:\"delete_published_shop_coupons\";b:1;s:26:\"delete_others_shop_coupons\";b:1;s:25:\"edit_private_shop_coupons\";b:1;s:27:\"edit_published_shop_coupons\";b:1;s:24:\"manage_shop_coupon_terms\";b:1;s:22:\"edit_shop_coupon_terms\";b:1;s:24:\"delete_shop_coupon_terms\";b:1;s:24:\"assign_shop_coupon_terms\";b:1;}}s:6:\"editor\";a:2:{s:4:\"name\";s:6:\"Editor\";s:12:\"capabilities\";a:34:{s:17:\"moderate_comments\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:12:\"upload_files\";b:1;s:15:\"unfiltered_html\";b:1;s:10:\"edit_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:10:\"edit_pages\";b:1;s:4:\"read\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:17:\"edit_others_pages\";b:1;s:20:\"edit_published_pages\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_pages\";b:1;s:19:\"delete_others_pages\";b:1;s:22:\"delete_published_pages\";b:1;s:12:\"delete_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:22:\"delete_published_posts\";b:1;s:20:\"delete_private_posts\";b:1;s:18:\"edit_private_posts\";b:1;s:18:\"read_private_posts\";b:1;s:20:\"delete_private_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"read_private_pages\";b:1;}}s:6:\"author\";a:2:{s:4:\"name\";s:6:\"Author\";s:12:\"capabilities\";a:10:{s:12:\"upload_files\";b:1;s:10:\"edit_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:4:\"read\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:12:\"delete_posts\";b:1;s:22:\"delete_published_posts\";b:1;}}s:11:\"contributor\";a:2:{s:4:\"name\";s:11:\"Contributor\";s:12:\"capabilities\";a:5:{s:10:\"edit_posts\";b:1;s:4:\"read\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:12:\"delete_posts\";b:1;}}s:10:\"subscriber\";a:2:{s:4:\"name\";s:10:\"Subscriber\";s:12:\"capabilities\";a:2:{s:4:\"read\";b:1;s:7:\"level_0\";b:1;}}s:8:\"customer\";a:2:{s:4:\"name\";s:8:\"Customer\";s:12:\"capabilities\";a:1:{s:4:\"read\";b:1;}}s:12:\"shop_manager\";a:2:{s:4:\"name\";s:12:\"Shop manager\";s:12:\"capabilities\";a:93:{s:7:\"level_9\";b:1;s:7:\"level_8\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:4:\"read\";b:1;s:18:\"read_private_pages\";b:1;s:18:\"read_private_posts\";b:1;s:10:\"edit_posts\";b:1;s:10:\"edit_pages\";b:1;s:20:\"edit_published_posts\";b:1;s:20:\"edit_published_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"edit_private_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:17:\"edit_others_pages\";b:1;s:13:\"publish_posts\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_posts\";b:1;s:12:\"delete_pages\";b:1;s:20:\"delete_private_pages\";b:1;s:20:\"delete_private_posts\";b:1;s:22:\"delete_published_pages\";b:1;s:22:\"delete_published_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:19:\"delete_others_pages\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:17:\"moderate_comments\";b:1;s:12:\"upload_files\";b:1;s:6:\"export\";b:1;s:6:\"import\";b:1;s:10:\"list_users\";b:1;s:18:\"edit_theme_options\";b:1;s:18:\"manage_woocommerce\";b:1;s:16:\"create_customers\";b:1;s:24:\"view_woocommerce_reports\";b:1;s:12:\"edit_product\";b:1;s:12:\"read_product\";b:1;s:14:\"delete_product\";b:1;s:13:\"edit_products\";b:1;s:20:\"edit_others_products\";b:1;s:16:\"publish_products\";b:1;s:21:\"read_private_products\";b:1;s:15:\"delete_products\";b:1;s:23:\"delete_private_products\";b:1;s:25:\"delete_published_products\";b:1;s:22:\"delete_others_products\";b:1;s:21:\"edit_private_products\";b:1;s:23:\"edit_published_products\";b:1;s:20:\"manage_product_terms\";b:1;s:18:\"edit_product_terms\";b:1;s:20:\"delete_product_terms\";b:1;s:20:\"assign_product_terms\";b:1;s:15:\"edit_shop_order\";b:1;s:15:\"read_shop_order\";b:1;s:17:\"delete_shop_order\";b:1;s:16:\"edit_shop_orders\";b:1;s:23:\"edit_others_shop_orders\";b:1;s:19:\"publish_shop_orders\";b:1;s:24:\"read_private_shop_orders\";b:1;s:18:\"delete_shop_orders\";b:1;s:26:\"delete_private_shop_orders\";b:1;s:28:\"delete_published_shop_orders\";b:1;s:25:\"delete_others_shop_orders\";b:1;s:24:\"edit_private_shop_orders\";b:1;s:26:\"edit_published_shop_orders\";b:1;s:23:\"manage_shop_order_terms\";b:1;s:21:\"edit_shop_order_terms\";b:1;s:23:\"delete_shop_order_terms\";b:1;s:23:\"assign_shop_order_terms\";b:1;s:16:\"edit_shop_coupon\";b:1;s:16:\"read_shop_coupon\";b:1;s:18:\"delete_shop_coupon\";b:1;s:17:\"edit_shop_coupons\";b:1;s:24:\"edit_others_shop_coupons\";b:1;s:20:\"publish_shop_coupons\";b:1;s:25:\"read_private_shop_coupons\";b:1;s:19:\"delete_shop_coupons\";b:1;s:27:\"delete_private_shop_coupons\";b:1;s:29:\"delete_published_shop_coupons\";b:1;s:26:\"delete_others_shop_coupons\";b:1;s:25:\"edit_private_shop_coupons\";b:1;s:27:\"edit_published_shop_coupons\";b:1;s:24:\"manage_shop_coupon_terms\";b:1;s:22:\"edit_shop_coupon_terms\";b:1;s:24:\"delete_shop_coupon_terms\";b:1;s:24:\"assign_shop_coupon_terms\";b:1;}}}','on'),(104,'fresh_site','0','off'),(105,'user_count','6','off'),(106,'widget_block','a:6:{i:2;a:1:{s:7:\"content\";s:19:\"<!-- wp:search /-->\";}i:3;a:1:{s:7:\"content\";s:154:\"<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:heading --><h2>Recent Posts</h2><!-- /wp:heading --><!-- wp:latest-posts /--></div><!-- /wp:group -->\";}i:4;a:1:{s:7:\"content\";s:227:\"<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:heading --><h2>Recent Comments</h2><!-- /wp:heading --><!-- wp:latest-comments {\"displayAvatar\":false,\"displayDate\":false,\"displayExcerpt\":false} /--></div><!-- /wp:group -->\";}i:5;a:1:{s:7:\"content\";s:146:\"<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:heading --><h2>Archives</h2><!-- /wp:heading --><!-- wp:archives /--></div><!-- /wp:group -->\";}i:6;a:1:{s:7:\"content\";s:150:\"<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:heading --><h2>Categories</h2><!-- /wp:heading --><!-- wp:categories /--></div><!-- /wp:group -->\";}s:12:\"_multiwidget\";i:1;}','auto'),(107,'sidebars_widgets','a:4:{s:19:\"wp_inactive_widgets\";a:0:{}s:9:\"sidebar-1\";a:3:{i:0;s:7:\"block-2\";i:1;s:7:\"block-3\";i:2;s:7:\"block-4\";}s:9:\"sidebar-2\";a:2:{i:0;s:7:\"block-5\";i:1;s:7:\"block-6\";}s:13:\"array_version\";i:3;}','auto'),(108,'widget_pages','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(109,'widget_calendar','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(110,'widget_archives','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(111,'widget_media_audio','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(112,'widget_media_image','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(113,'widget_media_gallery','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(114,'widget_media_video','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(115,'widget_meta','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(116,'widget_search','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(117,'widget_recent-posts','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(118,'widget_recent-comments','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(119,'widget_tag_cloud','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(120,'widget_nav_menu','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(121,'widget_custom_html','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(131,'action_scheduler_hybrid_store_demarkation','4','auto'),(132,'schema-ActionScheduler_StoreSchema','8.0.1767261600','auto'),(133,'schema-ActionScheduler_LoggerSchema','3.0.1767261600','auto'),(142,'woocommerce_newly_installed','yes','auto'),(143,'woocommerce_order_stats_has_fulfillment_column','no','off'),(144,'woocommerce_schema_version','920','auto'),(145,'woocommerce_store_address','','on'),(146,'woocommerce_store_address_2','','on'),(147,'woocommerce_store_city','','on'),(148,'woocommerce_default_country','US:CA','on'),(149,'woocommerce_store_postcode','','on'),(150,'woocommerce_allowed_countries','all','on'),(151,'woocommerce_all_except_countries','','on'),(152,'woocommerce_specific_allowed_countries','','on'),(153,'woocommerce_ship_to_countries','','on'),(154,'woocommerce_specific_ship_to_countries','','on'),(155,'woocommerce_default_customer_address','base','on'),(156,'woocommerce_address_autocomplete_enabled','no','on'),(157,'woocommerce_calc_taxes','no','on'),(158,'woocommerce_enable_coupons','yes','on'),(159,'woocommerce_calc_discounts_sequentially','no','off'),(160,'woocommerce_currency','USD','on'),(161,'woocommerce_currency_pos','left','on'),(162,'woocommerce_price_thousand_sep',',','on'),(163,'woocommerce_price_decimal_sep','.','on'),(164,'woocommerce_price_num_decimals','2','on'),(165,'woocommerce_shop_page_id','0','on'),(166,'woocommerce_cart_redirect_after_add','no','on'),(167,'woocommerce_enable_ajax_add_to_cart','yes','on'),(168,'woocommerce_placeholder_image','0','on'),(169,'woocommerce_weight_unit','lbs','on'),(170,'woocommerce_dimension_unit','in','on'),(171,'woocommerce_enable_reviews','yes','on'),(172,'woocommerce_review_rating_verification_label','yes','off'),(173,'woocommerce_review_rating_verification_required','no','off'),(174,'woocommerce_enable_review_rating','yes','on'),(175,'woocommerce_review_rating_required','yes','off'),(176,'woocommerce_manage_stock','yes','on'),(177,'woocommerce_hold_stock_minutes','60','off'),(178,'woocommerce_notify_low_stock','yes','off'),(179,'woocommerce_notify_no_stock','yes','off'),(180,'woocommerce_notify_backorder','yes','off'),(181,'woocommerce_stock_email_recipient','admin@pressbridge.test','off'),(182,'woocommerce_notify_low_stock_amount','2','off'),(183,'woocommerce_notify_no_stock_amount','0','on'),(184,'woocommerce_hide_out_of_stock_items','no','on'),(185,'woocommerce_stock_format','','on'),(186,'woocommerce_file_download_method','force','off'),(187,'woocommerce_downloads_redirect_fallback_allowed','no','off'),(188,'woocommerce_downloads_require_login','no','off'),(189,'woocommerce_downloads_grant_access_after_payment','yes','off'),(190,'woocommerce_downloads_deliver_inline','','off'),(191,'woocommerce_downloads_add_hash_to_filename','yes','on'),(192,'woocommerce_downloads_count_partial','yes','on'),(194,'woocommerce_attribute_lookup_direct_updates','no','on'),(195,'woocommerce_attribute_lookup_optimized_updates','no','on'),(196,'woocommerce_product_match_featured_image_by_sku','no','on'),(197,'woocommerce_prices_include_tax','no','on'),(198,'woocommerce_tax_based_on','shipping','on'),(199,'woocommerce_shipping_tax_class','inherit','on'),(200,'woocommerce_tax_round_at_subtotal','no','on'),(201,'woocommerce_tax_classes','','on'),(202,'woocommerce_tax_display_shop','excl','on'),(203,'woocommerce_tax_display_cart','excl','on'),(204,'woocommerce_price_display_suffix','','on'),(205,'woocommerce_tax_total_display','itemized','off'),(206,'woocommerce_enable_shipping_calc','yes','off'),(207,'woocommerce_shipping_cost_requires_address','no','on'),(208,'woocommerce_shipping_hide_rates_when_free','no','off'),(209,'woocommerce_ship_to_destination','billing','off'),(210,'woocommerce_shipping_debug_mode','no','on'),(211,'woocommerce_enable_guest_checkout','yes','off'),(212,'woocommerce_enable_checkout_login_reminder','no','off'),(213,'woocommerce_enable_signup_and_login_from_checkout','no','off'),(214,'woocommerce_enable_myaccount_registration','no','off'),(215,'woocommerce_registration_generate_password','yes','off'),(216,'woocommerce_registration_generate_username','yes','off'),(217,'woocommerce_erasure_request_removes_order_data','no','off'),(218,'woocommerce_erasure_request_removes_download_data','no','off'),(219,'woocommerce_allow_bulk_remove_personal_data','no','off'),(220,'woocommerce_registration_privacy_policy_text','Your personal data will be used to support your experience throughout this website, to manage access to your account, and for other purposes described in our [privacy_policy].','on'),(221,'woocommerce_checkout_privacy_policy_text','Your personal data will be used to process your order, support your experience throughout this website, and for other purposes described in our [privacy_policy].','on'),(222,'woocommerce_delete_inactive_accounts','a:2:{s:6:\"number\";s:0:\"\";s:4:\"unit\";s:6:\"months\";}','off'),(223,'woocommerce_trash_pending_orders','','off'),(224,'woocommerce_trash_failed_orders','','off'),(225,'woocommerce_trash_cancelled_orders','','off'),(226,'woocommerce_anonymize_refunded_orders','a:2:{s:6:\"number\";s:0:\"\";s:4:\"unit\";s:6:\"months\";}','off'),(227,'woocommerce_anonymize_completed_orders','a:2:{s:6:\"number\";s:0:\"\";s:4:\"unit\";s:6:\"months\";}','off'),(228,'woocommerce_email_from_address','admin@pressbridge.test','off'),(229,'woocommerce_email_reply_to_enabled','no','off'),(230,'woocommerce_email_reply_to_name','','off'),(231,'woocommerce_email_reply_to_address','','off'),(232,'woocommerce_email_header_image','','off'),(233,'woocommerce_email_header_image_width','120','on'),(234,'woocommerce_email_header_alignment','left','on'),(235,'woocommerce_email_font_family','Helvetica','on'),(236,'woocommerce_email_footer_text','{site_title}<br />{store_address}','off'),(237,'woocommerce_email_base_color','#720eec','off'),(238,'woocommerce_email_background_color','#f7f7f7','off'),(239,'woocommerce_email_body_background_color','#ffffff','off'),(240,'woocommerce_email_text_color','#3c3c3c','off'),(241,'woocommerce_email_footer_text_color','#3c3c3c','off'),(242,'woocommerce_email_auto_sync_with_theme','no','off'),(243,'woocommerce_pos_store_address','','on'),(244,'woocommerce_pos_store_phone','','on'),(245,'woocommerce_pos_store_email','admin@pressbridge.test','on'),(246,'woocommerce_pos_refund_returns_policy','','on'),(247,'woocommerce_cart_page_id','0','off'),(248,'woocommerce_checkout_page_id','0','off'),(249,'woocommerce_myaccount_page_id','0','off'),(250,'woocommerce_terms_page_id','0','off'),(251,'woocommerce_refund_returns_page_id','0','off'),(252,'woocommerce_force_ssl_checkout','no','on'),(253,'woocommerce_unforce_ssl_checkout','no','on'),(254,'woocommerce_checkout_pay_endpoint','order-pay','on'),(255,'woocommerce_checkout_order_received_endpoint','order-received','on'),(256,'woocommerce_myaccount_add_payment_method_endpoint','add-payment-method','on'),(257,'woocommerce_myaccount_delete_payment_method_endpoint','delete-payment-method','on'),(258,'woocommerce_myaccount_set_default_payment_method_endpoint','set-default-payment-method','on'),(259,'woocommerce_myaccount_orders_endpoint','orders','on'),(260,'woocommerce_myaccount_view_order_endpoint','view-order','on'),(261,'woocommerce_myaccount_downloads_endpoint','downloads','on'),(262,'woocommerce_myaccount_edit_account_endpoint','edit-account','on'),(263,'woocommerce_myaccount_edit_address_endpoint','edit-address','on'),(264,'woocommerce_myaccount_payment_methods_endpoint','payment-methods','on'),(265,'woocommerce_myaccount_lost_password_endpoint','lost-password','on'),(266,'woocommerce_logout_endpoint','customer-logout','on'),(267,'woocommerce_allow_tracking','no','on'),(268,'woocommerce_show_marketplace_suggestions','no','off'),(269,'woocommerce_custom_orders_table_enabled','yes','on'),(270,'woocommerce_analytics_enabled','yes','on'),(271,'woocommerce_feature_rate_limit_checkout_enabled','no','on'),(272,'woocommerce_feature_order_withdrawal_enabled','no','on'),(273,'woocommerce_queue_flush_rewrite_rules','no','auto'),(274,'woocommerce_feature_order_attribution_enabled','yes','on'),(275,'woocommerce_hpos_datastore_caching_enabled','no','on'),(276,'woocommerce_feature_remote_logging_enabled','yes','on'),(277,'woocommerce_feature_deferred_transactional_emails_enabled','no','on'),(278,'woocommerce_feature_customer_review_request_enabled','no','on'),(279,'woocommerce_feature_email_improvements_enabled','no','on'),(282,'woocommerce_email_improvements_disabled_count','1','auto'),(283,'woocommerce_email_improvements_first_disabled_at','2026-01-01 10:00:00','auto'),(284,'woocommerce_email_improvements_last_disabled_at','2026-01-01 10:00:00','auto'),(285,'woocommerce_feature_blueprint_enabled','yes','on'),(286,'woocommerce_feature_cost_of_goods_sold_enabled','no','on'),(287,'woocommerce_feature_product_gallery_videos_enabled','no','on'),(288,'woocommerce_hpos_fts_index_enabled','no','on'),(289,'woocommerce_feature_block_email_editor_enabled','no','on'),(290,'woocommerce_feature_destroy-empty-sessions_enabled','no','on'),(291,'woocommerce_feature_rest_api_caching_enabled','no','on'),(292,'woocommerce_cart_save_for_later_enabled','no','on'),(293,'woocommerce_product_wishlist_enabled','no','on'),(294,'woocommerce_feature_product_instance_caching_enabled','no','on'),(295,'woocommerce_feature_customer_stock_notifications_enabled','no','on'),(296,'woocommerce_feature_block_editor_unified_assets_enabled','no','on'),(297,'woocommerce_feature_extensible_abilities_enabled','no','on'),(298,'woocommerce_single_image_width','600','on'),(299,'woocommerce_thumbnail_image_width','300','on'),(300,'woocommerce_checkout_highlight_required_fields','yes','on'),(301,'woocommerce_demo_store','no','off'),(302,'wc_downloads_approved_directories_mode','enabled','auto'),(303,'woocommerce_permalinks','a:5:{s:12:\"product_base\";s:7:\"product\";s:13:\"category_base\";s:16:\"product-category\";s:8:\"tag_base\";s:11:\"product-tag\";s:14:\"attribute_base\";s:0:\"\";s:22:\"use_verbose_page_rules\";b:0;}','auto'),(306,'default_product_cat','15','auto'),(309,'woocommerce_paypal_settings','a:25:{s:7:\"enabled\";s:2:\"no\";s:5:\"title\";s:6:\"PayPal\";s:11:\"description\";s:85:\"Pay via PayPal; you can pay with your credit card if you don\'t have a PayPal account.\";s:5:\"email\";s:22:\"admin@pressbridge.test\";s:8:\"advanced\";s:0:\"\";s:8:\"testmode\";s:2:\"no\";s:13:\"paymentaction\";s:4:\"sale\";s:14:\"paypal_buttons\";s:3:\"yes\";s:14:\"invoice_prefix\";s:3:\"WC-\";s:13:\"send_shipping\";s:3:\"yes\";s:16:\"address_override\";s:2:\"no\";s:5:\"debug\";s:2:\"no\";s:9:\"image_url\";s:0:\"\";s:16:\"ipn_notification\";s:3:\"yes\";s:14:\"receiver_email\";s:22:\"admin@pressbridge.test\";s:14:\"identity_token\";s:0:\"\";s:11:\"api_details\";s:0:\"\";s:12:\"api_username\";s:0:\"\";s:12:\"api_password\";s:0:\"\";s:13:\"api_signature\";s:0:\"\";s:20:\"sandbox_api_username\";s:0:\"\";s:20:\"sandbox_api_password\";s:0:\"\";s:21:\"sandbox_api_signature\";s:0:\"\";s:28:\"transact_onboarding_complete\";s:2:\"no\";s:12:\"_should_load\";s:2:\"no\";}','on'),(310,'woocommerce_version','11.3.1','auto'),(311,'woocommerce_db_version','11.3.1','auto'),(312,'woocommerce_store_id','00000000-0000-4000-8000-000000000001','auto'),(313,'woocommerce_admin_install_timestamp','1767261600','auto'),(314,'woocommerce_inbox_variant_assignment','1','auto'),(315,'woocommerce_remote_variant_assignment','1','auto'),(316,'woocommerce_attribute_lookup_enabled','no','auto'),(321,'woocommerce_admin_notices','a:0:{}','auto'),(322,'woocommerce_maxmind_geolocation_settings','a:1:{s:15:\"database_prefix\";s:32:\"00000000000000000000000000000000\";}','on'),(324,'widget_woocommerce_widget_cart','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(325,'widget_woocommerce_layered_nav_filters','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(326,'widget_woocommerce_layered_nav','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(327,'widget_woocommerce_price_filter','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(328,'widget_woocommerce_product_categories','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(329,'widget_woocommerce_product_search','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(330,'widget_woocommerce_product_tag_cloud','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(331,'widget_woocommerce_products','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(332,'widget_woocommerce_recently_viewed_products','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(333,'widget_woocommerce_top_rated_products','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(334,'widget_woocommerce_recent_reviews','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(335,'widget_woocommerce_rating_filter','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(336,'widget_wc_brands_brand_description','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(337,'widget_woocommerce_brand_nav','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(338,'widget_wc_brands_brand_thumbnails','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(342,'woocommerce_checkout_phone_field','optional','auto'),(343,'woocommerce_checkout_company_field','hidden','auto'),(344,'woocommerce_checkout_address_2_field','optional','auto'),(349,'wp_calendar_block_has_published_posts','1','auto'),(351,'category_children','a:1:{i:16;a:1:{i:0;i:17;}}','auto'),(354,'genre_children','a:1:{i:21;a:1:{i:0;i:22;}}','auto'),(355,'pb_scalar_option','pb option value','auto'),(356,'pb_array_option','a:3:{s:7:\"enabled\";b:1;s:5:\"items\";a:2:{i:0;s:3:\"one\";i:1;s:3:\"two\";}s:5:\"count\";i:3;}','auto'),(357,'using_application_passwords','1','off'),(359,'woocommerce_default_homepage_layout','two_columns','auto'),(360,'woocommerce_task_list_hidden_lists','a:1:{i:0;s:5:\"setup\";}','auto'),(361,'woocommerce_coming_soon','no','auto'),(362,'woocommerce_analytics_scheduled_import','no','auto'),(363,'woocommerce_onboarding_profile','a:1:{s:7:\"skipped\";b:1;}','auto'),(364,'wc_variation_gallery_migration_completed_at','1767261600','auto'),(365,'action_scheduler_migration_status','complete','auto'),(366,'as_has_wp_comment_logs','no','on'),(367,'woocommerce_custom_orders_table_created','yes','auto'),(368,'woocommerce_custom_orders_table_data_sync_enabled','yes','auto'),(371,'wc_pending_batch_processes','a:0:{}','off'),(376,'product_cat_children','a:1:{i:25;a:1:{i:0;i:26;}}','auto'),(382,'woocommerce_task_list_tracked_completed_tasks','a:1:{i:0;s:8:\"products\";}','auto');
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
) ENGINE=InnoDB AUTO_INCREMENT=418 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_postmeta` DISABLE KEYS */;
INSERT INTO `wp_postmeta` VALUES (5,10,'_pingme','1'),(6,10,'_encloseme','1'),(7,10,'pb_scalar','pb post meta value'),(8,10,'pb_array','a:2:{s:4:\"size\";s:5:\"large\";s:5:\"flags\";a:3:{i:0;i:1;i:1;i:2;i:2;i:3;}}'),(9,10,'pb_multi','first'),(10,10,'pb_multi','second'),(11,11,'_wp_attached_file','pb-pixel.png'),(12,11,'_wp_attachment_metadata','a:6:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:8:\"filesize\";i:70;s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:13:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}s:3:\"alt\";s:0:\"\";}}'),(13,10,'_thumbnail_id','11'),(14,12,'_pingme','1'),(15,12,'_encloseme','1'),(16,13,'_pingme','1'),(17,13,'_encloseme','1'),(18,15,'_pingme','1'),(19,15,'_encloseme','1'),(20,16,'_pingme','1'),(21,16,'_encloseme','1'),(22,20,'_pingme','1'),(23,20,'_encloseme','1'),(24,20,'_wp_trash_meta_status','publish'),(25,20,'_wp_trash_meta_time','1767261600'),(26,20,'_wp_desired_post_slug','pb-trashed-post'),(27,27,'_menu_item_type','post_type'),(28,27,'_menu_item_menu_item_parent','0'),(29,27,'_menu_item_object_id','22'),(30,27,'_menu_item_object','page'),(31,27,'_menu_item_target',''),(32,27,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(33,27,'_menu_item_xfn',''),(34,27,'_menu_item_url',''),(35,28,'_menu_item_type','post_type'),(36,28,'_menu_item_menu_item_parent','27'),(37,28,'_menu_item_object_id','12'),(38,28,'_menu_item_object','post'),(39,28,'_menu_item_target',''),(40,28,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(41,28,'_menu_item_xfn',''),(42,28,'_menu_item_url',''),(43,29,'_menu_item_type','taxonomy'),(44,29,'_menu_item_menu_item_parent','0'),(45,29,'_menu_item_object_id','16'),(46,29,'_menu_item_object','category'),(47,29,'_menu_item_target',''),(48,29,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(49,29,'_menu_item_xfn',''),(50,29,'_menu_item_url',''),(51,30,'_menu_item_type','custom'),(52,30,'_menu_item_menu_item_parent','0'),(53,30,'_menu_item_object_id','30'),(54,30,'_menu_item_object','custom'),(55,30,'_menu_item_target',''),(56,30,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(57,30,'_menu_item_xfn',''),(58,30,'_menu_item_url','https://example.com/pressbridge'),(59,31,'_sku','PB-SIMPLE'),(60,31,'_regular_price','20.00'),(61,31,'_sale_price','15.00'),(62,31,'total_sales','2'),(63,31,'_tax_status','taxable'),(64,31,'_tax_class',''),(65,31,'_manage_stock','yes'),(66,31,'_backorders','no'),(67,31,'_sold_individually','no'),(68,31,'_weight','0.5'),(69,31,'_virtual','no'),(70,31,'_downloadable','no'),(71,31,'_download_limit','-1'),(72,31,'_download_expiry','-1'),(73,31,'_stock','48'),(74,31,'_stock_status','instock'),(75,31,'_wc_average_rating','0'),(76,31,'_wc_review_count','0'),(77,31,'_product_version','11.3.1'),(78,31,'_price','15.00'),(79,32,'_sku','PB-VARIABLE'),(80,32,'total_sales','2'),(81,32,'_tax_status','taxable'),(82,32,'_tax_class',''),(83,32,'_manage_stock','no'),(84,32,'_backorders','no'),(85,32,'_sold_individually','no'),(86,32,'_virtual','no'),(87,32,'_downloadable','no'),(88,32,'_download_limit','-1'),(89,32,'_download_expiry','-1'),(90,32,'_stock',NULL),(91,32,'_stock_status','instock'),(92,32,'_wc_average_rating','0'),(93,32,'_wc_review_count','0'),(94,32,'_product_attributes','a:1:{s:8:\"pa_color\";a:6:{s:4:\"name\";s:8:\"pa_color\";s:5:\"value\";s:0:\"\";s:8:\"position\";i:0;s:10:\"is_visible\";i:1;s:12:\"is_variation\";i:1;s:11:\"is_taxonomy\";i:1;}}'),(95,32,'_product_version','11.3.1'),(96,33,'_variation_description',''),(97,33,'_sku','PB-VARIABLE-RED'),(98,33,'_regular_price','25.00'),(99,33,'total_sales','0'),(100,33,'_tax_status','taxable'),(101,33,'_tax_class','parent'),(102,33,'_manage_stock','yes'),(103,33,'_backorders','no'),(104,33,'_sold_individually','no'),(105,33,'_virtual','no'),(106,33,'_downloadable','no'),(107,33,'_download_limit','-1'),(108,33,'_download_expiry','-1'),(109,33,'_stock','9'),(110,33,'_stock_status','instock'),(111,33,'_wc_average_rating','0'),(112,33,'_wc_review_count','0'),(113,33,'attribute_pa_color','red'),(114,33,'_price','25.00'),(115,33,'_product_version','11.3.1'),(116,34,'_variation_description',''),(117,34,'_sku','PB-VARIABLE-BLUE'),(118,34,'_regular_price','27.00'),(119,34,'total_sales','0'),(120,34,'_tax_status','taxable'),(121,34,'_tax_class','parent'),(122,34,'_manage_stock','yes'),(123,34,'_backorders','no'),(124,34,'_sold_individually','no'),(125,34,'_virtual','no'),(126,34,'_downloadable','no'),(127,34,'_download_limit','-1'),(128,34,'_download_expiry','-1'),(129,34,'_stock','4'),(130,34,'_stock_status','instock'),(131,34,'_wc_average_rating','0'),(132,34,'_wc_review_count','0'),(133,34,'attribute_pa_color','blue'),(134,34,'_price','27.00'),(135,34,'_product_version','11.3.1'),(138,35,'_sku','PB-CHILD-1'),(139,35,'_regular_price','10.00'),(140,35,'total_sales','1'),(141,35,'_tax_status','taxable'),(142,35,'_tax_class',''),(143,35,'_manage_stock','no'),(144,35,'_backorders','no'),(145,35,'_sold_individually','no'),(146,35,'_virtual','no'),(147,35,'_downloadable','no'),(148,35,'_download_limit','-1'),(149,35,'_download_expiry','-1'),(150,35,'_stock',NULL),(151,35,'_stock_status','instock'),(152,35,'_wc_average_rating','0'),(153,35,'_wc_review_count','0'),(154,35,'_product_version','11.3.1'),(155,35,'_price','10.00'),(156,36,'_sku','PB-CHILD-2'),(157,36,'_regular_price','12.00'),(158,36,'total_sales','0'),(159,36,'_tax_status','taxable'),(160,36,'_tax_class',''),(161,36,'_manage_stock','no'),(162,36,'_backorders','no'),(163,36,'_sold_individually','no'),(164,36,'_virtual','no'),(165,36,'_downloadable','no'),(166,36,'_download_limit','-1'),(167,36,'_download_expiry','-1'),(168,36,'_stock',NULL),(169,36,'_stock_status','instock'),(170,36,'_wc_average_rating','0'),(171,36,'_wc_review_count','0'),(172,36,'_product_version','11.3.1'),(173,36,'_price','12.00'),(174,37,'_children','a:2:{i:0;i:35;i:1;i:36;}'),(175,37,'_sku','PB-GROUPED'),(176,37,'total_sales','0'),(177,37,'_tax_status','taxable'),(178,37,'_tax_class',''),(179,37,'_manage_stock','no'),(180,37,'_backorders','no'),(181,37,'_sold_individually','no'),(182,37,'_virtual','no'),(183,37,'_downloadable','no'),(184,37,'_download_limit','-1'),(185,37,'_download_expiry','-1'),(186,37,'_stock',NULL),(187,37,'_stock_status','instock'),(188,37,'_wc_average_rating','0'),(189,37,'_wc_review_count','0'),(190,37,'_product_version','11.3.1'),(191,37,'_price','10.00'),(192,37,'_price','12.00'),(193,38,'_sku','PB-EXTERNAL'),(194,38,'_regular_price','30.00'),(195,38,'total_sales','0'),(196,38,'_tax_status','taxable'),(197,38,'_tax_class',''),(198,38,'_manage_stock','no'),(199,38,'_backorders','no'),(200,38,'_sold_individually','no'),(201,38,'_virtual','no'),(202,38,'_downloadable','no'),(203,38,'_download_limit','-1'),(204,38,'_download_expiry','-1'),(205,38,'_stock',NULL),(206,38,'_stock_status','instock'),(207,38,'_wc_average_rating','0'),(208,38,'_wc_review_count','0'),(209,38,'_product_url','https://example.com/pb-external-jacket'),(210,38,'_button_text','Buy at PB Partner'),(211,38,'_product_version','11.3.1'),(212,38,'_price','30.00'),(213,39,'_sku','PB-OOS'),(214,39,'_regular_price','8.00'),(215,39,'total_sales','0'),(216,39,'_tax_status','taxable'),(217,39,'_tax_class',''),(218,39,'_manage_stock','yes'),(219,39,'_backorders','no'),(220,39,'_sold_individually','no'),(221,39,'_virtual','no'),(222,39,'_downloadable','no'),(223,39,'_download_limit','-1'),(224,39,'_download_expiry','-1'),(225,39,'_stock','0'),(226,39,'_stock_status','outofstock'),(227,39,'_wc_average_rating','0'),(228,39,'_wc_review_count','0'),(229,39,'_product_version','11.3.1'),(230,39,'_price','8.00'),(231,40,'discount_type','percent'),(232,40,'coupon_amount','10'),(233,40,'individual_use','no'),(234,40,'usage_limit','100'),(235,40,'usage_limit_per_user','0'),(236,40,'limit_usage_to_x_items',NULL),(237,40,'usage_count','1'),(238,40,'date_expires','2114294400'),(239,40,'free_shipping','no'),(240,40,'exclude_sale_items','no'),(241,41,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(242,41,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US '),(243,41,'_order_key','wc_order_PBfixture0001'),(244,41,'_customer_user','6'),(245,41,'_customer_ip_address','127.0.0.1'),(246,41,'_customer_user_agent','WP CLI 3.0.1'),(247,41,'_created_via','admin'),(248,41,'_download_permissions_granted','yes'),(249,41,'_recorded_sales','yes'),(250,41,'_recorded_coupon_usage_counts','yes'),(251,41,'_new_order_email_sent','true'),(252,41,'_order_stock_reduced','yes'),(253,41,'_billing_email','customer1@pressbridge.test'),(254,41,'_order_currency','USD'),(255,41,'_cart_discount','5.5'),(256,41,'_cart_discount_tax','0'),(257,41,'_order_shipping','5'),(258,41,'_order_shipping_tax','0'),(259,41,'_order_tax','0'),(260,41,'_order_total','57.00'),(261,41,'_order_version','11.3.1'),(262,41,'_prices_include_tax','no'),(263,41,'_payment_method','bacs'),(264,41,'_payment_method_title','Direct bank transfer'),(265,41,'_billing_first_name','Customer'),(266,41,'_billing_last_name','One'),(267,41,'_billing_company','PB Test Company'),(268,41,'_billing_address_1','1 Fixture Street'),(269,41,'_billing_address_2','Suite 2'),(270,41,'_billing_city','San Francisco'),(271,41,'_billing_state','CA'),(272,41,'_billing_postcode','94103'),(273,41,'_billing_country','US'),(274,41,'_billing_phone','555-0100'),(275,41,'_shipping_first_name','Customer'),(276,41,'_shipping_last_name','One'),(277,41,'_shipping_company','PB Test Company'),(278,41,'_shipping_address_1','1 Fixture Street'),(279,41,'_shipping_address_2','Suite 2'),(280,41,'_shipping_city','San Francisco'),(281,41,'_shipping_state','CA'),(282,41,'_shipping_postcode','94103'),(283,41,'_shipping_country','US'),(284,40,'_used_by','6'),(285,41,'_date_completed','1767267660'),(286,41,'_date_paid','1767265860'),(287,41,'_paid_date','2026-01-01 11:11:00'),(288,41,'_completed_date','2026-01-01 11:41:00'),(289,42,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(290,42,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US '),(291,42,'_order_key','wc_order_PBfixture0002'),(292,42,'_customer_user','6'),(293,42,'_customer_ip_address','127.0.0.1'),(294,42,'_customer_user_agent','WP CLI 3.0.1'),(295,42,'_created_via','admin'),(296,42,'_download_permissions_granted','yes'),(297,42,'_recorded_sales','yes'),(298,42,'_recorded_coupon_usage_counts','yes'),(299,42,'_new_order_email_sent','true'),(300,42,'_order_stock_reduced','yes'),(301,42,'_billing_email','customer1@pressbridge.test'),(302,42,'_order_currency','USD'),(303,42,'_cart_discount','0'),(304,42,'_cart_discount_tax','0'),(305,42,'_order_shipping','0'),(306,42,'_order_shipping_tax','0'),(307,42,'_order_tax','0'),(308,42,'_order_total','10.00'),(309,42,'_order_version','11.3.1'),(310,42,'_prices_include_tax','no'),(311,42,'_payment_method','bacs'),(312,42,'_payment_method_title','Direct bank transfer'),(313,42,'_billing_first_name','Customer'),(314,42,'_billing_last_name','One'),(315,42,'_billing_company','PB Test Company'),(316,42,'_billing_address_1','1 Fixture Street'),(317,42,'_billing_address_2','Suite 2'),(318,42,'_billing_city','San Francisco'),(319,42,'_billing_state','CA'),(320,42,'_billing_postcode','94103'),(321,42,'_billing_country','US'),(322,42,'_billing_phone','555-0100'),(323,42,'_shipping_first_name','Customer'),(324,42,'_shipping_last_name','One'),(325,42,'_shipping_company','PB Test Company'),(326,42,'_shipping_address_1','1 Fixture Street'),(327,42,'_shipping_address_2','Suite 2'),(328,42,'_shipping_city','San Francisco'),(329,42,'_shipping_state','CA'),(330,42,'_shipping_postcode','94103'),(331,42,'_shipping_country','US'),(332,42,'_date_paid','1767265920'),(333,42,'_paid_date','2026-01-01 11:12:00'),(334,43,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(335,43,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US '),(336,43,'_order_key','wc_order_PBfixture0003'),(337,43,'_customer_user','6'),(338,43,'_customer_ip_address','127.0.0.1'),(339,43,'_customer_user_agent','WP CLI 3.0.1'),(340,43,'_created_via','admin'),(341,43,'_download_permissions_granted','no'),(342,43,'_recorded_sales','yes'),(343,43,'_recorded_coupon_usage_counts','yes'),(344,43,'_new_order_email_sent','true'),(345,43,'_order_stock_reduced','yes'),(346,43,'_billing_email','customer1@pressbridge.test'),(347,43,'_order_currency','USD'),(348,43,'_cart_discount','0'),(349,43,'_cart_discount_tax','0'),(350,43,'_order_shipping','0'),(351,43,'_order_shipping_tax','0'),(352,43,'_order_tax','0'),(353,43,'_order_total','27.00'),(354,43,'_order_version','11.3.1'),(355,43,'_prices_include_tax','no'),(356,43,'_payment_method','bacs'),(357,43,'_payment_method_title','Direct bank transfer'),(358,43,'_billing_first_name','Customer'),(359,43,'_billing_last_name','One'),(360,43,'_billing_company','PB Test Company'),(361,43,'_billing_address_1','1 Fixture Street'),(362,43,'_billing_address_2','Suite 2'),(363,43,'_billing_city','San Francisco'),(364,43,'_billing_state','CA'),(365,43,'_billing_postcode','94103'),(366,43,'_billing_country','US'),(367,43,'_billing_phone','555-0100'),(368,43,'_shipping_first_name','Customer'),(369,43,'_shipping_last_name','One'),(370,43,'_shipping_company','PB Test Company'),(371,43,'_shipping_address_1','1 Fixture Street'),(372,43,'_shipping_address_2','Suite 2'),(373,43,'_shipping_city','San Francisco'),(374,43,'_shipping_state','CA'),(375,43,'_shipping_postcode','94103'),(376,43,'_shipping_country','US'),(377,44,'_billing_address_index','Guest Buyer  9 Guest Road  Austin TX 73301 US guest@pressbridge.test 555-0199'),(378,44,'_shipping_address_index','Guest Buyer  9 Guest Road  Austin TX 73301 US '),(379,44,'_order_key','wc_order_PBfixture0004'),(380,44,'_customer_user','0'),(381,44,'_customer_ip_address','127.0.0.1'),(382,44,'_customer_user_agent','WP CLI 3.0.1'),(383,44,'_created_via','admin'),(384,44,'_download_permissions_granted','no'),(385,44,'_recorded_sales','no'),(386,44,'_recorded_coupon_usage_counts','no'),(387,44,'_new_order_email_sent','false'),(388,44,'_order_stock_reduced','no'),(389,44,'_order_currency','USD'),(390,44,'_cart_discount','0'),(391,44,'_cart_discount_tax','0'),(392,44,'_order_shipping','0'),(393,44,'_order_shipping_tax','0'),(394,44,'_order_tax','0'),(395,44,'_order_total','36.00'),(396,44,'_order_version','11.3.1'),(397,44,'_prices_include_tax','no'),(398,44,'_payment_method','bacs'),(399,44,'_payment_method_title','Direct bank transfer'),(400,44,'_billing_first_name','Guest'),(401,44,'_billing_last_name','Buyer'),(402,44,'_billing_address_1','9 Guest Road'),(403,44,'_billing_city','Austin'),(404,44,'_billing_state','TX'),(405,44,'_billing_postcode','73301'),(406,44,'_billing_country','US'),(407,44,'_billing_email','guest@pressbridge.test'),(408,44,'_billing_phone','555-0199'),(409,44,'_shipping_first_name','Guest'),(410,44,'_shipping_last_name','Buyer'),(411,44,'_shipping_address_1','9 Guest Road'),(412,44,'_shipping_city','Austin'),(413,44,'_shipping_state','TX'),(414,44,'_shipping_postcode','73301'),(415,44,'_shipping_country','US'),(416,32,'_price','25.00'),(417,32,'_price','27.00');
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
) ENGINE=InnoDB AUTO_INCREMENT=45 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_posts` DISABLE KEYS */;
INSERT INTO `wp_posts` VALUES (10,2,'2026-01-01 10:10:00','2026-01-01 10:10:00','<p>A post with a featured image, meta and comments.</p>','PB Featured Post','','publish','open','closed','','pb-post-featured','','','2026-01-01 10:10:00','2026-01-01 10:10:00','',0,'http://pressbridge.test/?p=10',0,'post','',2),(11,2,'2026-01-01 10:11:00','2026-01-01 10:11:00','','PB Pixel','','inherit','open','closed','','pb-pixel','','','2026-01-01 10:11:00','2026-01-01 10:11:00','',10,'http://pressbridge.test/?attachment_id=11',0,'attachment','image/png',0),(12,2,'2026-01-01 10:12:00','2026-01-01 10:12:00','<p>This post is sticky.</p>','PB Sticky Post','','publish','open','closed','','pb-post-sticky','','','2026-01-01 10:12:00','2026-01-01 10:12:00','',0,'http://pressbridge.test/?p=12',0,'post','',0),(13,2,'2026-01-01 10:13:00','2026-01-01 10:13:00','<p>Second version of the text.</p>','PB Revised Post','','publish','open','closed','','pb-post-revised','','','2026-01-01 10:13:00','2026-01-01 10:13:00','',0,'http://pressbridge.test/?p=13',0,'post','',0),(14,1,'2026-01-01 10:14:00','2026-01-01 10:14:00','<p>Second version of the text.</p>','PB Revised Post','','inherit','closed','closed','','13-revision-v1','','','2026-01-01 10:14:00','2026-01-01 10:14:00','',13,'http://pressbridge.test/?p=14',0,'revision','',0),(15,2,'2026-01-01 10:15:00','2026-01-01 10:15:00','<p>Text before the shortcodes.</p>\n\n[gallery ids=\"11\"]\n\n[pb_note type=\"info\"]A note inside a shortcode.[/pb_note]','PB Shortcode Post','','publish','open','closed','','pb-post-shortcodes','','','2026-01-01 10:15:00','2026-01-01 10:15:00','',0,'http://pressbridge.test/?p=15',0,'post','',0),(16,2,'2026-01-01 10:16:00','2026-01-01 10:16:00','<!-- wp:paragraph -->\n<p>An opening paragraph block.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:group {\"className\":\"pb-group\"} -->\n<div class=\"wp-block-group pb-group\"><!-- wp:heading {\"level\":3} -->\n<h3>A heading inside a group</h3>\n<!-- /wp:heading -->\n\n<!-- wp:columns -->\n<div class=\"wp-block-columns\"><!-- wp:column -->\n<div class=\"wp-block-column\"><!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"has-text-align-center\">Left column.</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:column -->\n\n<!-- wp:column -->\n<div class=\"wp-block-column\"><!-- wp:paragraph -->\n<p>Right column.</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:column --></div>\n<!-- /wp:columns --></div>\n<!-- /wp:group -->\n\n<!-- wp:latest-posts {\"postsToShow\":2} /-->','PB Block Post','','publish','open','closed','','pb-post-blocks','','','2026-01-01 10:16:00','2026-01-01 10:16:00','',0,'http://pressbridge.test/?p=16',0,'post','',0),(17,2,'2026-01-01 10:17:00','2026-01-01 10:17:00','<p>A draft.</p>','PB Draft Post','','draft','open','closed','','pb-draft-post','','','2026-01-01 10:17:00','2026-01-01 10:17:00','',0,'http://pressbridge.test/?p=17',0,'post','',0),(18,2,'2036-01-01 10:00:00','2036-01-01 10:00:00','<p>A scheduled post.</p>','PB Future Post','','future','open','closed','','pb-future-post','','','2036-01-01 10:00:00','2036-01-01 10:00:00','',0,'http://pressbridge.test/?p=18',0,'post','',0),(19,2,'2026-01-01 10:19:00','2026-01-01 10:19:00','<p>A private post.</p>','PB Private Post','','private','open','closed','','pb-private-post','','','2026-01-01 10:19:00','2026-01-01 10:19:00','',0,'http://pressbridge.test/?p=19',0,'post','',0),(20,2,'2026-01-01 10:20:00','2026-01-01 10:20:00','<p>A post in the trash.</p>','PB Trashed Post','','trash','open','closed','','pb-trashed-post__trashed','','','2026-01-01 10:20:00','2026-01-01 10:20:00','',0,'http://pressbridge.test/?p=20',0,'post','',0),(21,1,'2026-01-01 10:21:00','2026-01-01 10:21:00','<p>A post in the trash.</p>','PB Trashed Post','','inherit','closed','closed','','20-revision-v1','','','2026-01-01 10:21:00','2026-01-01 10:21:00','',20,'http://pressbridge.test/?p=21',0,'revision','',0),(22,1,'2026-01-01 10:22:00','2026-01-01 10:22:00','<p>A parent page.</p>','PB Parent Page','','publish','closed','closed','','pb-parent-page','','','2026-01-01 10:22:00','2026-01-01 10:22:00','',0,'http://pressbridge.test/?page_id=22',0,'page','',0),(23,1,'2026-01-01 10:23:00','2026-01-01 10:23:00','<p>A child page.</p>','PB Child Page','','publish','closed','closed','','pb-child-page','','','2026-01-01 10:23:00','2026-01-01 10:23:00','',22,'http://pressbridge.test/?page_id=23',0,'page','',0),(24,3,'2026-01-01 10:24:00','2026-01-01 10:24:00','<p>A book entry.</p>','PB Book One','','publish','closed','closed','','pb-book-one','','','2026-01-01 10:24:00','2026-01-01 10:24:00','',0,'http://pressbridge.test/?book=pb-book-one',0,'book','',0),(25,3,'2026-01-01 10:25:00','2026-01-01 10:25:00','<p>A book entry.</p>','PB Book Two','','publish','closed','closed','','pb-book-two','','','2026-01-01 10:25:00','2026-01-01 10:25:00','',0,'http://pressbridge.test/?book=pb-book-two',0,'book','',0),(26,3,'2026-01-01 10:26:00','2026-01-01 10:26:00','<p>A book entry.</p>','PB Book Three','','publish','closed','closed','','pb-book-three','','','2026-01-01 10:26:00','2026-01-01 10:26:00','',0,'http://pressbridge.test/?book=pb-book-three',0,'book','',0),(27,1,'2026-01-01 10:27:00','2026-01-01 10:27:00',' ','','','publish','closed','closed','','27','','','2026-01-01 10:27:00','2026-01-01 10:27:00','',0,'http://pressbridge.test/?p=27',1,'nav_menu_item','',0),(28,1,'2026-01-01 10:28:00','2026-01-01 10:28:00',' ','','','publish','closed','closed','','28','','','2026-01-01 10:28:00','2026-01-01 10:28:00','',0,'http://pressbridge.test/?p=28',2,'nav_menu_item','',0),(29,1,'2026-01-01 10:29:00','2026-01-01 10:29:00',' ','','','publish','closed','closed','','29','','','2026-01-01 10:29:00','2026-01-01 10:29:00','',0,'http://pressbridge.test/?p=29',3,'nav_menu_item','',0),(30,1,'2026-01-01 10:30:00','2026-01-01 10:30:00','','PB Link','','publish','closed','closed','','pb-link','','','2026-01-01 10:30:00','2026-01-01 10:30:00','',0,'http://pressbridge.test/?p=30',4,'nav_menu_item','',0),(31,1,'2026-01-01 10:31:00','2026-01-01 10:31:00','<p>Description of PB Simple Shirt.</p>','PB Simple Shirt','Short description of PB Simple Shirt.','publish','open','closed','','pb-simple-shirt','','','2026-01-01 10:31:00','2026-01-01 10:31:00','',0,'http://pressbridge.test/?product=pb-simple-shirt',0,'product','',0),(32,1,'2026-01-01 10:32:00','2026-01-01 10:32:00','<p>Description of PB Variable Shirt.</p>','PB Variable Shirt','Short description of PB Variable Shirt.','publish','open','closed','','pb-variable-shirt','','','2026-01-01 10:32:00','2026-01-01 10:32:00','',0,'http://pressbridge.test/?product=pb-variable-shirt',0,'product','',0),(33,1,'2026-01-01 10:33:00','2026-01-01 10:33:00','','PB Variable Shirt - Red','pa_color: Red','publish','closed','closed','','pb-variable-shirt-red','','','2026-01-01 10:33:00','2026-01-01 10:33:00','',32,'http://pressbridge.test/?post_type=product_variation&p=33',0,'product_variation','',0),(34,1,'2026-01-01 10:34:00','2026-01-01 10:34:00','','PB Variable Shirt - Blue','pa_color: Blue','publish','closed','closed','','pb-variable-shirt-blue','','','2026-01-01 10:34:00','2026-01-01 10:34:00','',32,'http://pressbridge.test/?post_type=product_variation&p=34',0,'product_variation','',0),(35,1,'2026-01-01 10:35:00','2026-01-01 10:35:00','<p>Description of PB Grouped Child One.</p>','PB Grouped Child One','Short description of PB Grouped Child One.','publish','open','closed','','pb-grouped-child-one','','','2026-01-01 10:35:00','2026-01-01 10:35:00','',0,'http://pressbridge.test/?product=pb-grouped-child-one',0,'product','',0),(36,1,'2026-01-01 10:36:00','2026-01-01 10:36:00','<p>Description of PB Grouped Child Two.</p>','PB Grouped Child Two','Short description of PB Grouped Child Two.','publish','open','closed','','pb-grouped-child-two','','','2026-01-01 10:36:00','2026-01-01 10:36:00','',0,'http://pressbridge.test/?product=pb-grouped-child-two',0,'product','',0),(37,1,'2026-01-01 10:37:00','2026-01-01 10:37:00','<p>Description of PB Grouped Set.</p>','PB Grouped Set','Short description of PB Grouped Set.','publish','open','closed','','pb-grouped-set','','','2026-01-01 10:37:00','2026-01-01 10:37:00','',0,'http://pressbridge.test/?product=pb-grouped-set',0,'product','',0),(38,1,'2026-01-01 10:38:00','2026-01-01 10:38:00','<p>Description of PB External Jacket.</p>','PB External Jacket','Short description of PB External Jacket.','publish','open','closed','','pb-external-jacket','','','2026-01-01 10:38:00','2026-01-01 10:38:00','',0,'http://pressbridge.test/?product=pb-external-jacket',0,'product','',0),(39,1,'2026-01-01 10:39:00','2026-01-01 10:39:00','<p>Description of PB Sold Out Cap.</p>','PB Sold Out Cap','Short description of PB Sold Out Cap.','publish','open','closed','','pb-sold-out-cap','','','2026-01-01 10:39:00','2026-01-01 10:39:00','',0,'http://pressbridge.test/?product=pb-sold-out-cap',0,'product','',0),(40,1,'2026-01-01 10:40:00','2026-01-01 10:40:00','','pbsave10','PB ten percent off.','publish','closed','closed','','pbsave10','','','2026-01-01 10:40:00','2026-01-01 10:40:00','',0,'http://pressbridge.test/?post_type=shop_coupon&p=40',0,'shop_coupon','',0),(41,1,'2026-01-01 10:41:00','2026-01-01 10:41:00','','Order &ndash; January 1, 2026 @ 10:41 AM','PB customer note on the first order.','wc-completed','open','closed','','order-january-1-2026-1041-am','','','2026-01-01 10:41:00','2026-01-01 10:41:00','',0,'http://pressbridge.test/?post_type=shop_order&#038;p=41',0,'shop_order','',7),(42,1,'2026-01-01 10:42:00','2026-01-01 10:42:00','','Order &ndash; January 1, 2026 @ 10:42 AM','','wc-processing','open','closed','','order-january-1-2026-1042-am','','','2026-01-01 10:42:00','2026-01-01 10:42:00','',0,'http://pressbridge.test/?post_type=shop_order&#038;p=42',0,'shop_order','',3),(43,1,'2026-01-01 10:43:00','2026-01-01 10:43:00','','Order &ndash; January 1, 2026 @ 10:43 AM','','wc-on-hold','open','closed','','order-january-1-2026-1043-am','','','2026-01-01 10:43:00','2026-01-01 10:43:00','',0,'http://pressbridge.test/?post_type=shop_order&#038;p=43',0,'shop_order','',4),(44,1,'2026-01-01 10:44:00','2026-01-01 10:44:00','','Order &ndash; January 1, 2026 @ 10:44 AM','','wc-pending','open','closed','','order-january-1-2026-1044-am','','','2026-01-01 10:44:00','2026-01-01 10:44:00','',0,'http://pressbridge.test/?post_type=shop_order&#038;p=44',0,'shop_order','',0);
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
INSERT INTO `wp_term_relationships` VALUES (10,16,0),(10,18,0),(10,19,0),(12,17,0),(12,20,0),(13,1,0),(15,1,0),(16,1,0),(17,1,0),(18,1,0),(19,1,0),(20,1,0),(24,21,0),(25,22,0),(26,23,0),(27,24,0),(28,24,0),(29,24,0),(30,24,0),(31,2,0),(31,26,0),(31,27,0),(32,4,0),(32,26,0),(32,28,0),(32,29,0),(35,2,0),(35,25,0),(36,2,0),(36,25,0),(37,3,0),(37,25,0),(38,5,0),(38,25,0),(39,2,0),(39,9,0),(39,25,0);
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
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_term_taxonomy` DISABLE KEYS */;
INSERT INTO `wp_term_taxonomy` VALUES (1,1,'category','',0,3),(2,2,'product_type','',0,4),(3,3,'product_type','',0,1),(4,4,'product_type','',0,1),(5,5,'product_type','',0,1),(6,6,'product_visibility','',0,0),(7,7,'product_visibility','',0,0),(8,8,'product_visibility','',0,0),(9,9,'product_visibility','',0,1),(10,10,'product_visibility','',0,0),(11,11,'product_visibility','',0,0),(12,12,'product_visibility','',0,0),(13,13,'product_visibility','',0,0),(14,14,'product_visibility','',0,0),(15,15,'product_cat','',0,0),(16,16,'category','',0,1),(17,17,'category','',16,1),(18,18,'post_tag','',0,1),(19,19,'post_tag','',0,1),(20,20,'post_tag','',0,1),(21,21,'genre','',0,1),(22,22,'genre','',21,1),(23,23,'genre','',0,1),(24,24,'nav_menu','',0,4),(25,25,'product_cat','',0,5),(26,26,'product_cat','',25,2),(27,27,'product_tag','',0,1),(28,28,'pa_color','',0,1),(29,29,'pa_color','',0,1);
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
INSERT INTO `wp_termmeta` VALUES (1,16,'pb_term_note','pb term meta value'),(2,26,'product_count_product_cat','2'),(3,25,'product_count_product_cat','7'),(4,27,'product_count_product_tag','1');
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
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_terms` DISABLE KEYS */;
INSERT INTO `wp_terms` VALUES (1,'Uncategorized','uncategorized',0),(2,'simple','simple',0),(3,'grouped','grouped',0),(4,'variable','variable',0),(5,'external','external',0),(6,'exclude-from-search','exclude-from-search',0),(7,'exclude-from-catalog','exclude-from-catalog',0),(8,'featured','featured',0),(9,'outofstock','outofstock',0),(10,'rated-1','rated-1',0),(11,'rated-2','rated-2',0),(12,'rated-3','rated-3',0),(13,'rated-4','rated-4',0),(14,'rated-5','rated-5',0),(15,'Uncategorized','uncategorized',0),(16,'PB News','pb-news',0),(17,'PB Local News','pb-local-news',0),(18,'PB Tag One','pb-tag-one',0),(19,'PB Tag Two','pb-tag-two',0),(20,'PB Tag Three','pb-tag-three',0),(21,'PB Fiction','pb-fiction',0),(22,'PB Fantasy','pb-fantasy',0),(23,'PB Non-fiction','pb-non-fiction',0),(24,'Main','main',0),(25,'PB Shop Clothing','pb-shop-clothing',0),(26,'PB Shop Shirts','pb-shop-shirts',0),(27,'PB Shop Sale','pb-shop-sale',0),(28,'Red','red',0),(29,'Blue','blue',0);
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
) ENGINE=InnoDB AUTO_INCREMENT=121 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_usermeta` DISABLE KEYS */;
INSERT INTO `wp_usermeta` VALUES (1,1,'nickname','admin'),(2,1,'first_name',''),(3,1,'last_name',''),(4,1,'description',''),(5,1,'rich_editing','true'),(6,1,'syntax_highlighting','true'),(7,1,'infinite_scrolling','true'),(8,1,'comment_shortcuts','false'),(9,1,'admin_color','modern'),(10,1,'use_ssl','0'),(11,1,'show_admin_bar_front','true'),(12,1,'locale',''),(13,1,'wp_capabilities','a:1:{s:13:\"administrator\";b:1;}'),(14,1,'wp_user_level','10'),(15,1,'dismissed_wp_pointers',''),(16,1,'show_welcome_panel','1'),(18,1,'_woocommerce_persistent_cart_1','a:1:{s:4:\"cart\";a:0:{}}'),(19,2,'nickname','editor1'),(20,2,'first_name',''),(21,2,'last_name',''),(22,2,'description',''),(23,2,'rich_editing','true'),(24,2,'syntax_highlighting','true'),(25,2,'infinite_scrolling','true'),(26,2,'comment_shortcuts','false'),(27,2,'admin_color','modern'),(28,2,'use_ssl','0'),(29,2,'show_admin_bar_front','true'),(30,2,'locale',''),(31,2,'wp_capabilities','a:1:{s:6:\"editor\";b:1;}'),(32,2,'wp_user_level','7'),(33,2,'dismissed_wp_pointers',''),(34,3,'nickname','author1'),(35,3,'first_name',''),(36,3,'last_name',''),(37,3,'description',''),(38,3,'rich_editing','true'),(39,3,'syntax_highlighting','true'),(40,3,'infinite_scrolling','true'),(41,3,'comment_shortcuts','false'),(42,3,'admin_color','modern'),(43,3,'use_ssl','0'),(44,3,'show_admin_bar_front','true'),(45,3,'locale',''),(46,3,'wp_capabilities','a:1:{s:6:\"author\";b:1;}'),(47,3,'wp_user_level','2'),(48,3,'dismissed_wp_pointers',''),(49,4,'nickname','subscriber1'),(50,4,'first_name',''),(51,4,'last_name',''),(52,4,'description',''),(53,4,'rich_editing','true'),(54,4,'syntax_highlighting','true'),(55,4,'infinite_scrolling','true'),(56,4,'comment_shortcuts','false'),(57,4,'admin_color','modern'),(58,4,'use_ssl','0'),(59,4,'show_admin_bar_front','true'),(60,4,'locale',''),(61,4,'wp_capabilities','a:1:{s:10:\"subscriber\";b:1;}'),(62,4,'wp_user_level','0'),(63,4,'dismissed_wp_pointers',''),(64,5,'nickname','multi'),(65,5,'first_name',''),(66,5,'last_name',''),(67,5,'description',''),(68,5,'rich_editing','true'),(69,5,'syntax_highlighting','true'),(70,5,'infinite_scrolling','true'),(71,5,'comment_shortcuts','false'),(72,5,'admin_color','modern'),(73,5,'use_ssl','0'),(74,5,'show_admin_bar_front','true'),(75,5,'locale',''),(76,5,'wp_capabilities','a:2:{s:6:\"editor\";b:1;s:6:\"author\";b:1;}'),(77,5,'wp_user_level','7'),(78,5,'dismissed_wp_pointers',''),(79,2,'pb_scalar','pb user meta value'),(80,2,'pb_array','a:2:{s:6:\"colour\";s:4:\"blue\";s:4:\"tags\";a:2:{i:0;s:3:\"one\";i:1;s:3:\"two\";}}'),(81,2,'_application_passwords','a:1:{i:0;a:7:{s:4:\"uuid\";s:36:\"0b1c5e2a-7f3d-4c1e-9a2b-5d6e7f8a9b0c\";s:6:\"app_id\";s:0:\"\";s:4:\"name\";s:19:\"PressBridge fixture\";s:8:\"password\";s:49:\"$generic$JyDvmYbKVNSU0kAtDPFX8iG_s9S77Vz8NCaU9GA7\";s:7:\"created\";i:1767265200;s:9:\"last_used\";N;s:7:\"last_ip\";N;}}'),(82,6,'nickname','customer1'),(83,6,'first_name','Customer'),(84,6,'last_name','One'),(85,6,'description',''),(86,6,'rich_editing','true'),(87,6,'syntax_highlighting','true'),(88,6,'infinite_scrolling','true'),(89,6,'comment_shortcuts','false'),(90,6,'admin_color','modern'),(91,6,'use_ssl','0'),(92,6,'show_admin_bar_front','true'),(93,6,'locale',''),(94,6,'wp_capabilities','a:1:{s:8:\"customer\";b:1;}'),(95,6,'wp_user_level','0'),(96,6,'dismissed_wp_pointers',''),(97,6,'last_update','1767261600'),(99,6,'billing_first_name','Customer'),(100,6,'billing_last_name','One'),(101,6,'billing_company','PB Test Company'),(102,6,'billing_address_1','1 Fixture Street'),(103,6,'billing_address_2','Suite 2'),(104,6,'billing_city','San Francisco'),(105,6,'billing_state','CA'),(106,6,'billing_postcode','94103'),(107,6,'billing_country','US'),(108,6,'billing_email','customer1@pressbridge.test'),(109,6,'billing_phone','555-0100'),(110,6,'shipping_first_name','Customer'),(111,6,'shipping_last_name','One'),(112,6,'shipping_company','PB Test Company'),(113,6,'shipping_address_1','1 Fixture Street'),(114,6,'shipping_address_2','Suite 2'),(115,6,'shipping_city','San Francisco'),(116,6,'shipping_state','CA'),(117,6,'shipping_postcode','94103'),(118,6,'shipping_country','US'),(119,6,'wc_last_active','1767261600'),(120,6,'paying_customer','1');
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
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_users` DISABLE KEYS */;
INSERT INTO `wp_users` VALUES (1,'admin','$wp$2y$12$uoa7W8D7K1v40eS.6CrgYeHBj8LS7WVfc7i0t3FL5mgtiMGBMdI/a','admin','admin@pressbridge.test','http://pressbridge.test','2025-12-31 10:01:00','',0,'admin'),(2,'editor1','$wp$2y$12$/D7wz2.vIlbgiVj5UhzZiOmz5Zoh7kIJpz6HWj2yzFzUPxgpnAhHu','editor1','editor1@pressbridge.test','','2025-12-31 10:02:00','',0,'Editor One'),(3,'author1','$wp$2y$12$aUVYtzMSSUcruD.oZH17JOsUhDaSK5VnHh.Kz9rjvG6Tcd6rW7nnG','author1','author1@pressbridge.test','','2025-12-31 10:03:00','',0,'Author One'),(4,'subscriber1','$wp$2y$12$IoJa2VGPK13DzG404yWiJuE0kRQinWqT0UqSa/YKS1hLA.6miPcZ2','subscriber1','subscriber1@pressbridge.test','','2025-12-31 10:04:00','',0,'Subscriber One'),(5,'multi','$wp$2y$12$MK7annihU9OTGjFAneOyLOus8rlBMBqyByambYDO4geCxc605bWje','multi','multi@pressbridge.test','','2025-12-31 10:05:00','',0,'Multi Role'),(6,'customer1','$wp$2y$12$UjQxtNysQix8.65L07z12uv.pZffT8drRS9bCLumGlGYjxxIQpSGy','customer1','customer1@pressbridge.test','','2025-12-31 10:06:00','',0,'Customer One');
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
INSERT INTO `wp_wc_category_lookup` VALUES (25,25),(25,26),(26,26);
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
INSERT INTO `wp_wc_customer_lookup` VALUES (1,6,'customer1','Customer','One','customer1@pressbridge.test','2026-01-01 10:43:00','2025-12-31 10:06:00','US','94103','San Francisco','CA','555-0100',''),(2,NULL,'','Guest','Buyer','guest@pressbridge.test','2026-01-01 10:44:00',NULL,'US','73301','Austin','TX','555-0199','');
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
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_order_addresses` DISABLE KEYS */;
INSERT INTO `wp_wc_order_addresses` VALUES (1,41,'billing','Customer','One','PB Test Company','1 Fixture Street','Suite 2','San Francisco','CA','94103','US','customer1@pressbridge.test','555-0100'),(2,41,'shipping','Customer','One','PB Test Company','1 Fixture Street','Suite 2','San Francisco','CA','94103','US',NULL,NULL),(3,42,'billing','Customer','One','PB Test Company','1 Fixture Street','Suite 2','San Francisco','CA','94103','US','customer1@pressbridge.test','555-0100'),(4,42,'shipping','Customer','One','PB Test Company','1 Fixture Street','Suite 2','San Francisco','CA','94103','US',NULL,NULL),(5,43,'billing','Customer','One','PB Test Company','1 Fixture Street','Suite 2','San Francisco','CA','94103','US','customer1@pressbridge.test','555-0100'),(6,43,'shipping','Customer','One','PB Test Company','1 Fixture Street','Suite 2','San Francisco','CA','94103','US',NULL,NULL),(7,44,'billing','Guest','Buyer',NULL,'9 Guest Road',NULL,'Austin','TX','73301','US','guest@pressbridge.test','555-0199'),(8,44,'shipping','Guest','Buyer',NULL,'9 Guest Road',NULL,'Austin','TX','73301','US',NULL,NULL);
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
INSERT INTO `wp_wc_order_coupon_lookup` VALUES (41,40,'2026-01-01 10:41:00',5.5);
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
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_order_operational_data` DISABLE KEYS */;
INSERT INTO `wp_wc_order_operational_data` VALUES (1,41,'admin','11.3.1',0,1,1,'',1,'wc_order_PBfixture0001',1,'2026-01-01 11:11:00','2026-01-01 11:41:00',0.00000000,5.00000000,0.00000000,5.50000000,1),(13,42,'admin','11.3.1',0,1,1,'',1,'wc_order_PBfixture0002',1,'2026-01-01 11:12:00',NULL,0.00000000,0.00000000,0.00000000,0.00000000,1),(22,43,'admin','11.3.1',0,1,0,'',1,'wc_order_PBfixture0003',1,NULL,NULL,0.00000000,0.00000000,0.00000000,0.00000000,1),(28,44,'admin','11.3.1',0,0,0,'',0,'wc_order_PBfixture0004',0,NULL,NULL,0.00000000,0.00000000,0.00000000,0.00000000,0);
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
INSERT INTO `wp_wc_order_product_lookup` VALUES (1,41,31,0,1,'2026-01-01 10:41:00',2,27,30.333333,3,0,3.333333,0),(2,41,32,33,1,'2026-01-01 10:41:00',1,22.5,24.166667,2.5,0,1.666667,0),(6,42,35,0,1,'2026-01-01 10:42:00',1,10,10,0,0,0,0),(7,43,32,34,1,'2026-01-01 10:43:00',1,27,27,0,0,0,0),(8,44,36,0,2,'2026-01-01 10:44:00',3,36,36,0,0,0,0);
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
INSERT INTO `wp_wc_order_stats` VALUES (41,0,'2026-01-01 10:41:00','2026-01-01 10:41:00','2026-01-01 11:11:00','2026-01-01 11:41:00',3,57,0,5,52,0,'wc-completed',1,'bacs'),(42,0,'2026-01-01 10:42:00','2026-01-01 10:42:00','2026-01-01 11:12:00',NULL,1,10,0,0,10,1,'wc-processing',1,'bacs'),(43,0,'2026-01-01 10:43:00','2026-01-01 10:43:00',NULL,NULL,1,27,0,0,27,1,'wc-on-hold',1,'bacs'),(44,0,'2026-01-01 10:44:00','2026-01-01 10:44:00',NULL,NULL,3,36,0,0,36,0,'wc-pending',2,'bacs');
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
INSERT INTO `wp_wc_orders` VALUES (41,'wc-completed','USD','shop_order',0.00000000,57.00000000,6,'customer1@pressbridge.test','2026-01-01 10:41:00','2026-01-01 10:41:00',0,'bacs','Direct bank transfer','','127.0.0.1','WP CLI 3.0.1','PB customer note on the first order.'),(42,'wc-processing','USD','shop_order',0.00000000,10.00000000,6,'customer1@pressbridge.test','2026-01-01 10:42:00','2026-01-01 10:42:00',0,'bacs','Direct bank transfer','','127.0.0.1','WP CLI 3.0.1',''),(43,'wc-on-hold','USD','shop_order',0.00000000,27.00000000,6,'customer1@pressbridge.test','2026-01-01 10:43:00','2026-01-01 10:43:00',0,'bacs','Direct bank transfer','','127.0.0.1','WP CLI 3.0.1',''),(44,'wc-pending','USD','shop_order',0.00000000,36.00000000,0,'guest@pressbridge.test','2026-01-01 10:44:00','2026-01-01 10:44:00',0,'bacs','Direct bank transfer','','127.0.0.1','WP CLI 3.0.1','');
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
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_orders_meta` DISABLE KEYS */;
INSERT INTO `wp_wc_orders_meta` VALUES (1,41,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(2,41,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US '),(3,42,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(4,42,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US '),(5,43,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(6,43,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US '),(7,44,'_billing_address_index','Guest Buyer  9 Guest Road  Austin TX 73301 US guest@pressbridge.test 555-0199'),(8,44,'_shipping_address_index','Guest Buyer  9 Guest Road  Austin TX 73301 US ');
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
INSERT INTO `wp_wc_product_attributes_lookup` VALUES (33,32,'pa_color',28,1,1),(34,32,'pa_color',29,1,1);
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
INSERT INTO `wp_wc_product_meta_lookup` VALUES (31,'PB-SIMPLE',NULL,0,0,15.0000,15.0000,1,48,'instock',0,0.00,2,'taxable',''),(32,'PB-VARIABLE',NULL,0,0,25.0000,27.0000,0,NULL,'instock',0,0.00,2,'taxable',''),(33,'PB-VARIABLE-RED',NULL,0,0,25.0000,25.0000,0,9,'instock',0,0.00,0,'taxable','parent'),(34,'PB-VARIABLE-BLUE',NULL,0,0,27.0000,27.0000,0,4,'instock',0,0.00,0,'taxable','parent'),(35,'PB-CHILD-1',NULL,0,0,10.0000,10.0000,0,NULL,'instock',0,0.00,1,'taxable',''),(36,'PB-CHILD-2',NULL,0,0,12.0000,12.0000,0,NULL,'instock',0,0.00,0,'taxable',''),(37,'PB-GROUPED',NULL,0,0,10.0000,12.0000,0,NULL,'instock',0,0.00,0,'taxable',''),(38,'PB-EXTERNAL',NULL,0,0,30.0000,30.0000,0,NULL,'instock',0,0.00,0,'taxable',''),(39,'PB-OOS',NULL,0,0,8.0000,8.0000,0,0,'outofstock',0,0.00,0,'taxable','');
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
) ENGINE=InnoDB AUTO_INCREMENT=65 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_order_itemmeta` DISABLE KEYS */;
INSERT INTO `wp_woocommerce_order_itemmeta` VALUES (1,1,'_product_id','31'),(2,1,'_variation_id','0'),(3,1,'_qty','2'),(4,1,'_tax_class',''),(5,1,'_line_subtotal','30'),(6,1,'_line_subtotal_tax','0'),(7,1,'_line_total','27'),(8,1,'_line_tax','0'),(9,1,'_line_tax_data','a:2:{s:5:\"total\";a:0:{}s:8:\"subtotal\";a:0:{}}'),(10,2,'_product_id','32'),(11,2,'_variation_id','33'),(12,2,'_qty','1'),(13,2,'_tax_class',''),(14,2,'_line_subtotal','25'),(15,2,'_line_subtotal_tax','0'),(16,2,'_line_total','22.5'),(17,2,'_line_tax','0'),(18,2,'_line_tax_data','a:2:{s:5:\"total\";a:0:{}s:8:\"subtotal\";a:0:{}}'),(19,2,'pa_color','red'),(20,3,'method_id','flat_rate'),(21,3,'instance_id',''),(22,3,'cost','5.00'),(23,3,'total_tax','0'),(24,3,'taxes','a:1:{s:5:\"total\";a:0:{}}'),(25,4,'_fee_amount','2.50'),(26,4,'_tax_class',''),(27,4,'_tax_status','none'),(28,4,'_line_total','2.50'),(29,4,'_line_tax','0'),(30,4,'_line_tax_data','a:1:{s:5:\"total\";a:0:{}}'),(31,5,'discount_amount','5.5'),(32,5,'discount_amount_tax','0'),(33,5,'coupon_info','[40,\"pbsave10\",\"percent\",10]'),(34,1,'_reduced_stock','2'),(35,2,'_reduced_stock','1'),(36,6,'_product_id','35'),(37,6,'_variation_id','0'),(38,6,'_qty','1'),(39,6,'_tax_class',''),(40,6,'_line_subtotal','10'),(41,6,'_line_subtotal_tax','0'),(42,6,'_line_total','10'),(43,6,'_line_tax','0'),(44,6,'_line_tax_data','a:2:{s:8:\"subtotal\";a:0:{}s:5:\"total\";a:0:{}}'),(45,7,'_product_id','32'),(46,7,'_variation_id','34'),(47,7,'_qty','1'),(48,7,'_tax_class',''),(49,7,'_line_subtotal','27'),(50,7,'_line_subtotal_tax','0'),(51,7,'_line_total','27'),(52,7,'_line_tax','0'),(53,7,'_line_tax_data','a:2:{s:8:\"subtotal\";a:0:{}s:5:\"total\";a:0:{}}'),(54,7,'pa_color','blue'),(55,7,'_reduced_stock','1'),(56,8,'_product_id','36'),(57,8,'_variation_id','0'),(58,8,'_qty','3'),(59,8,'_tax_class',''),(60,8,'_line_subtotal','36'),(61,8,'_line_subtotal_tax','0'),(62,8,'_line_total','36'),(63,8,'_line_tax','0'),(64,8,'_line_tax_data','a:2:{s:8:\"subtotal\";a:0:{}s:5:\"total\";a:0:{}}');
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
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_order_items` DISABLE KEYS */;
INSERT INTO `wp_woocommerce_order_items` VALUES (1,'PB Simple Shirt','line_item',41),(2,'PB Variable Shirt - Red','line_item',41),(3,'Flat rate','shipping',41),(4,'PB handling fee','fee',41),(5,'pbsave10','coupon',41),(6,'PB Grouped Child One','line_item',42),(7,'PB Variable Shirt - Blue','line_item',43),(8,'PB Grouped Child Two','line_item',44);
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_tax_rates` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_woocommerce_tax_rates` ENABLE KEYS */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

