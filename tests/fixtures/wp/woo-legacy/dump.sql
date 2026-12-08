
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
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_commentmeta` DISABLE KEYS */;
INSERT INTO `wp_commentmeta` VALUES (1,2,'pb_comment_note','pb comment meta value'),(2,12,'is_customer_note','1');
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
  `comment_type` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `comment_parent` bigint(20) unsigned NOT NULL DEFAULT '0',
  `user_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`comment_ID`),
  KEY `comment_post_ID` (`comment_post_ID`),
  KEY `comment_approved_date_gmt` (`comment_approved`,`comment_date_gmt`),
  KEY `comment_date_gmt` (`comment_date_gmt`),
  KEY `comment_parent` (`comment_parent`),
  KEY `comment_author_email` (`comment_author_email`(10)),
  KEY `woo_idx_comment_type` (`comment_type`)
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_comments` DISABLE KEYS */;
INSERT INTO `wp_comments` VALUES (2,5,'subscriber1','subscriber1@pressbridge.test','','127.0.0.1','2026-01-02 10:02:00','2026-01-02 10:02:00','An approved comment.',0,'1','pressbridge-fixture','',0,4),(3,5,'editor1','editor1@pressbridge.test','','127.0.0.1','2026-01-02 10:03:00','2026-01-02 10:03:00','An approved reply.',0,'1','pressbridge-fixture','',2,2),(4,5,'subscriber1','subscriber1@pressbridge.test','','127.0.0.1','2026-01-02 10:04:00','2026-01-02 10:04:00','A comment waiting for moderation.',0,'0','pressbridge-fixture','',0,4),(5,5,'PB Visitor','visitor@pressbridge.test','','127.0.0.1','2026-01-02 10:05:00','2026-01-02 10:05:00','A comment marked as spam.',0,'spam','pressbridge-fixture','',0,0),(6,29,'PB Guest','guest@pressbridge.test','','','2026-01-02 10:06:00','2026-01-02 10:06:00','PB evidence comment',0,'1','','',0,0),(7,29,'Editor One','editor1@pressbridge.test','','','2026-01-02 10:07:00','2026-01-02 10:07:00','PB evidence reply',0,'1','','',6,2),(8,29,'PB Pending','pending@pressbridge.test','','','2026-01-02 10:08:00','2026-01-02 10:08:00','PB pending comment',0,'0','','',0,0),(9,29,'PB Ping','','https://example.com/ping','','2026-01-02 10:09:00','2026-01-02 10:09:00','PB pingback',0,'1','','pingback',0,0),(10,29,'PB Note','','','','2026-01-02 10:10:00','2026-01-02 10:10:00','PB note',0,'1','','note',0,0),(11,41,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:11:00','2026-01-02 10:11:00','PB private note on the first order.',0,'1','WooCommerce','order_note',0,0),(12,41,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:12:00','2026-01-02 10:12:00','PB note to the customer on the first order.',0,'1','WooCommerce','order_note',0,0),(13,41,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:13:00','2026-01-02 10:13:00','Stock levels reduced: PB Simple Shirt (PB-SIMPLE) 50&rarr;48, PB Variable Shirt - Red (PB-VARIABLE-RED)<span class=\"description\"></span> 10&rarr;9',0,'1','WooCommerce','order_note',0,0),(14,41,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:14:00','2026-01-02 10:14:00','Order status changed from Pending payment to Completed.',0,'1','WooCommerce','order_note',0,0),(15,42,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:15:00','2026-01-02 10:15:00','Order status changed from Pending payment to Processing.',0,'1','WooCommerce','order_note',0,0),(16,43,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:16:00','2026-01-02 10:16:00','Stock levels reduced: PB Variable Shirt - Blue (PB-VARIABLE-BLUE)<span class=\"description\"></span> 5&rarr;4',0,'1','WooCommerce','order_note',0,0),(17,43,'WooCommerce','woocommerce@noreply.com','','','2026-01-02 10:17:00','2026-01-02 10:17:00','Order status changed from Pending payment to On hold.',0,'1','WooCommerce','order_note',0,0);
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
  UNIQUE KEY `option_name` (`option_name`)
) ENGINE=InnoDB AUTO_INCREMENT=300 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_options` DISABLE KEYS */;
INSERT INTO `wp_options` VALUES (1,'siteurl','http://pressbridge.test','yes'),(2,'home','http://pressbridge.test','yes'),(3,'blogname','PressBridge Fixture','yes'),(4,'blogdescription','Just another WordPress site','yes'),(5,'users_can_register','0','yes'),(6,'admin_email','admin@pressbridge.test','yes'),(7,'start_of_week','1','yes'),(8,'use_balanceTags','0','yes'),(9,'use_smilies','1','yes'),(10,'require_name_email','1','yes'),(11,'comments_notify','1','yes'),(12,'posts_per_rss','10','yes'),(13,'rss_use_excerpt','0','yes'),(14,'mailserver_url','mail.example.com','yes'),(15,'mailserver_login','login@example.com','yes'),(16,'mailserver_pass','password','yes'),(17,'mailserver_port','110','yes'),(18,'default_category','1','yes'),(19,'default_comment_status','open','yes'),(20,'default_ping_status','open','yes'),(21,'default_pingback_flag','1','yes'),(22,'posts_per_page','10','yes'),(23,'date_format','F j, Y','yes'),(24,'time_format','g:i a','yes'),(25,'links_updated_date_format','F j, Y g:i a','yes'),(26,'comment_moderation','0','yes'),(27,'moderation_notify','1','yes'),(28,'permalink_structure','','yes'),(29,'rewrite_rules','','yes'),(30,'hack_file','0','yes'),(31,'blog_charset','UTF-8','yes'),(32,'moderation_keys','','no'),(33,'active_plugins','a:1:{i:0;s:27:\"woocommerce/woocommerce.php\";}','yes'),(34,'category_base','','yes'),(35,'ping_sites','http://rpc.pingomatic.com/','yes'),(36,'comment_max_links','2','yes'),(37,'gmt_offset','0','yes'),(38,'default_email_category','1','yes'),(39,'recently_edited','','no'),(40,'template','twentynineteen','yes'),(41,'stylesheet','twentynineteen','yes'),(42,'comment_whitelist','1','yes'),(43,'blacklist_keys','','no'),(44,'comment_registration','0','yes'),(45,'html_type','text/html','yes'),(46,'use_trackback','0','yes'),(47,'default_role','subscriber','yes'),(48,'db_version','43764','yes'),(49,'uploads_use_yearmonth_folders','0','yes'),(50,'upload_path','','yes'),(51,'blog_public','1','yes'),(52,'default_link_category','2','yes'),(53,'show_on_front','posts','yes'),(54,'tag_base','','yes'),(55,'show_avatars','1','yes'),(56,'avatar_rating','G','yes'),(57,'upload_url_path','','yes'),(58,'thumbnail_size_w','150','yes'),(59,'thumbnail_size_h','150','yes'),(60,'thumbnail_crop','1','yes'),(61,'medium_size_w','300','yes'),(62,'medium_size_h','300','yes'),(63,'avatar_default','mystery','yes'),(64,'large_size_w','1024','yes'),(65,'large_size_h','1024','yes'),(66,'image_default_link_type','none','yes'),(67,'image_default_size','','yes'),(68,'image_default_align','','yes'),(69,'close_comments_for_old_posts','0','yes'),(70,'close_comments_days_old','14','yes'),(71,'thread_comments','1','yes'),(72,'thread_comments_depth','5','yes'),(73,'page_comments','0','yes'),(74,'comments_per_page','50','yes'),(75,'default_comments_page','newest','yes'),(76,'comment_order','asc','yes'),(77,'sticky_posts','a:1:{i:0;i:7;}','yes'),(78,'widget_categories','a:2:{i:2;a:4:{s:5:\"title\";s:0:\"\";s:5:\"count\";i:0;s:12:\"hierarchical\";i:0;s:8:\"dropdown\";i:0;}s:12:\"_multiwidget\";i:1;}','yes'),(79,'widget_text','a:0:{}','yes'),(80,'widget_rss','a:0:{}','yes'),(81,'uninstall_plugins','a:0:{}','no'),(82,'timezone_string','','yes'),(83,'page_for_posts','0','yes'),(84,'page_on_front','0','yes'),(85,'default_post_format','0','yes'),(86,'link_manager_enabled','0','yes'),(87,'finished_splitting_shared_terms','1','yes'),(88,'site_icon','0','yes'),(89,'medium_large_size_w','768','yes'),(90,'medium_large_size_h','0','yes'),(91,'wp_page_for_privacy_policy','0','yes'),(92,'show_comments_cookies_opt_in','0','yes'),(93,'initial_db_version','43764','yes'),(94,'wp_user_roles','a:8:{s:13:\"administrator\";a:2:{s:4:\"name\";s:13:\"Administrator\";s:12:\"capabilities\";a:114:{s:13:\"switch_themes\";b:1;s:11:\"edit_themes\";b:1;s:16:\"activate_plugins\";b:1;s:12:\"edit_plugins\";b:1;s:10:\"edit_users\";b:1;s:10:\"edit_files\";b:1;s:14:\"manage_options\";b:1;s:17:\"moderate_comments\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:12:\"upload_files\";b:1;s:6:\"import\";b:1;s:15:\"unfiltered_html\";b:1;s:10:\"edit_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:10:\"edit_pages\";b:1;s:4:\"read\";b:1;s:8:\"level_10\";b:1;s:7:\"level_9\";b:1;s:7:\"level_8\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:17:\"edit_others_pages\";b:1;s:20:\"edit_published_pages\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_pages\";b:1;s:19:\"delete_others_pages\";b:1;s:22:\"delete_published_pages\";b:1;s:12:\"delete_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:22:\"delete_published_posts\";b:1;s:20:\"delete_private_posts\";b:1;s:18:\"edit_private_posts\";b:1;s:18:\"read_private_posts\";b:1;s:20:\"delete_private_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"read_private_pages\";b:1;s:12:\"delete_users\";b:1;s:12:\"create_users\";b:1;s:17:\"unfiltered_upload\";b:1;s:14:\"edit_dashboard\";b:1;s:14:\"update_plugins\";b:1;s:14:\"delete_plugins\";b:1;s:15:\"install_plugins\";b:1;s:13:\"update_themes\";b:1;s:14:\"install_themes\";b:1;s:11:\"update_core\";b:1;s:10:\"list_users\";b:1;s:12:\"remove_users\";b:1;s:13:\"promote_users\";b:1;s:18:\"edit_theme_options\";b:1;s:13:\"delete_themes\";b:1;s:6:\"export\";b:1;s:18:\"manage_woocommerce\";b:1;s:24:\"view_woocommerce_reports\";b:1;s:12:\"edit_product\";b:1;s:12:\"read_product\";b:1;s:14:\"delete_product\";b:1;s:13:\"edit_products\";b:1;s:20:\"edit_others_products\";b:1;s:16:\"publish_products\";b:1;s:21:\"read_private_products\";b:1;s:15:\"delete_products\";b:1;s:23:\"delete_private_products\";b:1;s:25:\"delete_published_products\";b:1;s:22:\"delete_others_products\";b:1;s:21:\"edit_private_products\";b:1;s:23:\"edit_published_products\";b:1;s:20:\"manage_product_terms\";b:1;s:18:\"edit_product_terms\";b:1;s:20:\"delete_product_terms\";b:1;s:20:\"assign_product_terms\";b:1;s:15:\"edit_shop_order\";b:1;s:15:\"read_shop_order\";b:1;s:17:\"delete_shop_order\";b:1;s:16:\"edit_shop_orders\";b:1;s:23:\"edit_others_shop_orders\";b:1;s:19:\"publish_shop_orders\";b:1;s:24:\"read_private_shop_orders\";b:1;s:18:\"delete_shop_orders\";b:1;s:26:\"delete_private_shop_orders\";b:1;s:28:\"delete_published_shop_orders\";b:1;s:25:\"delete_others_shop_orders\";b:1;s:24:\"edit_private_shop_orders\";b:1;s:26:\"edit_published_shop_orders\";b:1;s:23:\"manage_shop_order_terms\";b:1;s:21:\"edit_shop_order_terms\";b:1;s:23:\"delete_shop_order_terms\";b:1;s:23:\"assign_shop_order_terms\";b:1;s:16:\"edit_shop_coupon\";b:1;s:16:\"read_shop_coupon\";b:1;s:18:\"delete_shop_coupon\";b:1;s:17:\"edit_shop_coupons\";b:1;s:24:\"edit_others_shop_coupons\";b:1;s:20:\"publish_shop_coupons\";b:1;s:25:\"read_private_shop_coupons\";b:1;s:19:\"delete_shop_coupons\";b:1;s:27:\"delete_private_shop_coupons\";b:1;s:29:\"delete_published_shop_coupons\";b:1;s:26:\"delete_others_shop_coupons\";b:1;s:25:\"edit_private_shop_coupons\";b:1;s:27:\"edit_published_shop_coupons\";b:1;s:24:\"manage_shop_coupon_terms\";b:1;s:22:\"edit_shop_coupon_terms\";b:1;s:24:\"delete_shop_coupon_terms\";b:1;s:24:\"assign_shop_coupon_terms\";b:1;}}s:6:\"editor\";a:2:{s:4:\"name\";s:6:\"Editor\";s:12:\"capabilities\";a:34:{s:17:\"moderate_comments\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:12:\"upload_files\";b:1;s:15:\"unfiltered_html\";b:1;s:10:\"edit_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:10:\"edit_pages\";b:1;s:4:\"read\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:17:\"edit_others_pages\";b:1;s:20:\"edit_published_pages\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_pages\";b:1;s:19:\"delete_others_pages\";b:1;s:22:\"delete_published_pages\";b:1;s:12:\"delete_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:22:\"delete_published_posts\";b:1;s:20:\"delete_private_posts\";b:1;s:18:\"edit_private_posts\";b:1;s:18:\"read_private_posts\";b:1;s:20:\"delete_private_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"read_private_pages\";b:1;}}s:6:\"author\";a:2:{s:4:\"name\";s:6:\"Author\";s:12:\"capabilities\";a:10:{s:12:\"upload_files\";b:1;s:10:\"edit_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:4:\"read\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:12:\"delete_posts\";b:1;s:22:\"delete_published_posts\";b:1;}}s:11:\"contributor\";a:2:{s:4:\"name\";s:11:\"Contributor\";s:12:\"capabilities\";a:5:{s:10:\"edit_posts\";b:1;s:4:\"read\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:12:\"delete_posts\";b:1;}}s:10:\"subscriber\";a:2:{s:4:\"name\";s:10:\"Subscriber\";s:12:\"capabilities\";a:2:{s:4:\"read\";b:1;s:7:\"level_0\";b:1;}}s:8:\"customer\";a:2:{s:4:\"name\";s:8:\"Customer\";s:12:\"capabilities\";a:1:{s:4:\"read\";b:1;}}s:12:\"shop_manager\";a:2:{s:4:\"name\";s:12:\"Shop manager\";s:12:\"capabilities\";a:92:{s:7:\"level_9\";b:1;s:7:\"level_8\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:4:\"read\";b:1;s:18:\"read_private_pages\";b:1;s:18:\"read_private_posts\";b:1;s:10:\"edit_posts\";b:1;s:10:\"edit_pages\";b:1;s:20:\"edit_published_posts\";b:1;s:20:\"edit_published_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"edit_private_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:17:\"edit_others_pages\";b:1;s:13:\"publish_posts\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_posts\";b:1;s:12:\"delete_pages\";b:1;s:20:\"delete_private_pages\";b:1;s:20:\"delete_private_posts\";b:1;s:22:\"delete_published_pages\";b:1;s:22:\"delete_published_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:19:\"delete_others_pages\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:17:\"moderate_comments\";b:1;s:12:\"upload_files\";b:1;s:6:\"export\";b:1;s:6:\"import\";b:1;s:10:\"list_users\";b:1;s:18:\"edit_theme_options\";b:1;s:18:\"manage_woocommerce\";b:1;s:24:\"view_woocommerce_reports\";b:1;s:12:\"edit_product\";b:1;s:12:\"read_product\";b:1;s:14:\"delete_product\";b:1;s:13:\"edit_products\";b:1;s:20:\"edit_others_products\";b:1;s:16:\"publish_products\";b:1;s:21:\"read_private_products\";b:1;s:15:\"delete_products\";b:1;s:23:\"delete_private_products\";b:1;s:25:\"delete_published_products\";b:1;s:22:\"delete_others_products\";b:1;s:21:\"edit_private_products\";b:1;s:23:\"edit_published_products\";b:1;s:20:\"manage_product_terms\";b:1;s:18:\"edit_product_terms\";b:1;s:20:\"delete_product_terms\";b:1;s:20:\"assign_product_terms\";b:1;s:15:\"edit_shop_order\";b:1;s:15:\"read_shop_order\";b:1;s:17:\"delete_shop_order\";b:1;s:16:\"edit_shop_orders\";b:1;s:23:\"edit_others_shop_orders\";b:1;s:19:\"publish_shop_orders\";b:1;s:24:\"read_private_shop_orders\";b:1;s:18:\"delete_shop_orders\";b:1;s:26:\"delete_private_shop_orders\";b:1;s:28:\"delete_published_shop_orders\";b:1;s:25:\"delete_others_shop_orders\";b:1;s:24:\"edit_private_shop_orders\";b:1;s:26:\"edit_published_shop_orders\";b:1;s:23:\"manage_shop_order_terms\";b:1;s:21:\"edit_shop_order_terms\";b:1;s:23:\"delete_shop_order_terms\";b:1;s:23:\"assign_shop_order_terms\";b:1;s:16:\"edit_shop_coupon\";b:1;s:16:\"read_shop_coupon\";b:1;s:18:\"delete_shop_coupon\";b:1;s:17:\"edit_shop_coupons\";b:1;s:24:\"edit_others_shop_coupons\";b:1;s:20:\"publish_shop_coupons\";b:1;s:25:\"read_private_shop_coupons\";b:1;s:19:\"delete_shop_coupons\";b:1;s:27:\"delete_private_shop_coupons\";b:1;s:29:\"delete_published_shop_coupons\";b:1;s:26:\"delete_others_shop_coupons\";b:1;s:25:\"edit_private_shop_coupons\";b:1;s:27:\"edit_published_shop_coupons\";b:1;s:24:\"manage_shop_coupon_terms\";b:1;s:22:\"edit_shop_coupon_terms\";b:1;s:24:\"delete_shop_coupon_terms\";b:1;s:24:\"assign_shop_coupon_terms\";b:1;}}s:7:\"pb_role\";a:2:{s:4:\"name\";s:7:\"PB Role\";s:12:\"capabilities\";a:3:{s:4:\"read\";b:1;s:11:\"pb_role_cap\";b:1;s:7:\"level_3\";b:1;}}}','yes'),(95,'fresh_site','0','yes'),(96,'widget_search','a:2:{i:2;a:1:{s:5:\"title\";s:0:\"\";}s:12:\"_multiwidget\";i:1;}','yes'),(97,'widget_recent-posts','a:2:{i:2;a:2:{s:5:\"title\";s:0:\"\";s:6:\"number\";i:5;}s:12:\"_multiwidget\";i:1;}','yes'),(98,'widget_recent-comments','a:2:{i:2;a:2:{s:5:\"title\";s:0:\"\";s:6:\"number\";i:5;}s:12:\"_multiwidget\";i:1;}','yes'),(99,'widget_archives','a:2:{i:2;a:3:{s:5:\"title\";s:0:\"\";s:5:\"count\";i:0;s:8:\"dropdown\";i:0;}s:12:\"_multiwidget\";i:1;}','yes'),(100,'widget_meta','a:2:{i:2;a:1:{s:5:\"title\";s:0:\"\";}s:12:\"_multiwidget\";i:1;}','yes'),(101,'sidebars_widgets','a:3:{s:19:\"wp_inactive_widgets\";a:0:{}s:9:\"sidebar-1\";a:6:{i:0;s:8:\"search-2\";i:1;s:14:\"recent-posts-2\";i:2;s:17:\"recent-comments-2\";i:3;s:10:\"archives-2\";i:4;s:12:\"categories-2\";i:5;s:6:\"meta-2\";}s:13:\"array_version\";i:3;}','yes'),(102,'widget_pages','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(103,'widget_calendar','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(104,'widget_media_audio','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(105,'widget_media_image','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(106,'widget_media_gallery','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(107,'widget_media_video','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(108,'widget_tag_cloud','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(109,'widget_nav_menu','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(110,'widget_custom_html','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(111,'cron','a:1:{s:7:\"version\";i:2;}','yes'),(118,'woocommerce_store_address','','yes'),(119,'woocommerce_store_address_2','','yes'),(120,'woocommerce_store_city','','yes'),(121,'woocommerce_default_country','US:CA','yes'),(122,'woocommerce_store_postcode','','yes'),(123,'woocommerce_allowed_countries','all','yes'),(124,'woocommerce_all_except_countries','','yes'),(125,'woocommerce_specific_allowed_countries','','yes'),(126,'woocommerce_ship_to_countries','','yes'),(127,'woocommerce_specific_ship_to_countries','','yes'),(128,'woocommerce_default_customer_address','base','yes'),(129,'woocommerce_calc_taxes','no','yes'),(130,'woocommerce_enable_coupons','yes','yes'),(131,'woocommerce_calc_discounts_sequentially','no','no'),(132,'woocommerce_currency','USD','yes'),(133,'woocommerce_currency_pos','left','yes'),(134,'woocommerce_price_thousand_sep',',','yes'),(135,'woocommerce_price_decimal_sep','.','yes'),(136,'woocommerce_price_num_decimals','2','yes'),(137,'woocommerce_shop_page_id','0','yes'),(138,'woocommerce_cart_redirect_after_add','no','yes'),(139,'woocommerce_enable_ajax_add_to_cart','yes','yes'),(140,'woocommerce_placeholder_image','0','yes'),(141,'woocommerce_weight_unit','kg','yes'),(142,'woocommerce_dimension_unit','cm','yes'),(143,'woocommerce_enable_reviews','yes','yes'),(144,'woocommerce_review_rating_verification_label','yes','no'),(145,'woocommerce_review_rating_verification_required','no','no'),(146,'woocommerce_enable_review_rating','yes','yes'),(147,'woocommerce_review_rating_required','yes','no'),(148,'woocommerce_manage_stock','yes','yes'),(149,'woocommerce_hold_stock_minutes','60','no'),(150,'woocommerce_notify_low_stock','yes','no'),(151,'woocommerce_notify_no_stock','yes','no'),(152,'woocommerce_stock_email_recipient','admin@pressbridge.test','no'),(153,'woocommerce_notify_low_stock_amount','2','no'),(154,'woocommerce_notify_no_stock_amount','0','yes'),(155,'woocommerce_hide_out_of_stock_items','no','yes'),(156,'woocommerce_stock_format','','yes'),(157,'woocommerce_file_download_method','force','no'),(158,'woocommerce_downloads_require_login','no','no'),(159,'woocommerce_downloads_grant_access_after_payment','yes','no'),(160,'woocommerce_prices_include_tax','no','yes'),(161,'woocommerce_tax_based_on','shipping','yes'),(162,'woocommerce_shipping_tax_class','inherit','yes'),(163,'woocommerce_tax_round_at_subtotal','no','yes'),(164,'woocommerce_tax_classes','','yes'),(165,'woocommerce_tax_display_shop','excl','yes'),(166,'woocommerce_tax_display_cart','excl','yes'),(167,'woocommerce_price_display_suffix','','yes'),(168,'woocommerce_tax_total_display','itemized','no'),(169,'woocommerce_enable_shipping_calc','yes','no'),(170,'woocommerce_shipping_cost_requires_address','no','yes'),(171,'woocommerce_ship_to_destination','billing','no'),(172,'woocommerce_shipping_debug_mode','no','yes'),(173,'woocommerce_enable_guest_checkout','yes','no'),(174,'woocommerce_enable_checkout_login_reminder','no','no'),(175,'woocommerce_enable_signup_and_login_from_checkout','no','no'),(176,'woocommerce_enable_myaccount_registration','no','no'),(177,'woocommerce_registration_generate_username','yes','no'),(178,'woocommerce_registration_generate_password','yes','no'),(179,'woocommerce_erasure_request_removes_order_data','no','no'),(180,'woocommerce_erasure_request_removes_download_data','no','no'),(181,'woocommerce_allow_bulk_remove_personal_data','no','no'),(182,'woocommerce_registration_privacy_policy_text','PB registration privacy text.','yes'),(183,'woocommerce_checkout_privacy_policy_text','PB checkout privacy text.','yes'),(184,'woocommerce_delete_inactive_accounts','a:2:{s:6:\"number\";s:0:\"\";s:4:\"unit\";s:6:\"months\";}','no'),(185,'woocommerce_trash_pending_orders','','no'),(186,'woocommerce_trash_failed_orders','','no'),(187,'woocommerce_trash_cancelled_orders','','no'),(188,'woocommerce_anonymize_completed_orders','a:2:{s:6:\"number\";s:0:\"\";s:4:\"unit\";s:6:\"months\";}','no'),(189,'woocommerce_email_from_name','PressBridge Fixture','no'),(190,'woocommerce_email_from_address','admin@pressbridge.test','no'),(191,'woocommerce_email_header_image','','no'),(192,'woocommerce_email_footer_text','PB e-mail footer for {site_title}.','no'),(193,'woocommerce_email_base_color','#96588a','no'),(194,'woocommerce_email_background_color','#f7f7f7','no'),(195,'woocommerce_email_body_background_color','#ffffff','no'),(196,'woocommerce_email_text_color','#3c3c3c','no'),(197,'woocommerce_cart_page_id','0','no'),(198,'woocommerce_checkout_page_id','0','no'),(199,'woocommerce_myaccount_page_id','0','no'),(200,'woocommerce_terms_page_id','0','no'),(201,'woocommerce_force_ssl_checkout','no','yes'),(202,'woocommerce_unforce_ssl_checkout','no','yes'),(203,'woocommerce_checkout_pay_endpoint','order-pay','yes'),(204,'woocommerce_checkout_order_received_endpoint','order-received','yes'),(205,'woocommerce_myaccount_add_payment_method_endpoint','add-payment-method','yes'),(206,'woocommerce_myaccount_delete_payment_method_endpoint','delete-payment-method','yes'),(207,'woocommerce_myaccount_set_default_payment_method_endpoint','set-default-payment-method','yes'),(208,'woocommerce_myaccount_orders_endpoint','orders','yes'),(209,'woocommerce_myaccount_view_order_endpoint','view-order','yes'),(210,'woocommerce_myaccount_downloads_endpoint','downloads','yes'),(211,'woocommerce_myaccount_edit_account_endpoint','edit-account','yes'),(212,'woocommerce_myaccount_edit_address_endpoint','edit-address','yes'),(213,'woocommerce_myaccount_payment_methods_endpoint','payment-methods','yes'),(214,'woocommerce_myaccount_lost_password_endpoint','lost-password','yes'),(215,'woocommerce_logout_endpoint','customer-logout','yes'),(216,'woocommerce_api_enabled','no','yes'),(217,'woocommerce_allow_tracking','no','no'),(218,'woocommerce_show_marketplace_suggestions','no','no'),(219,'woocommerce_single_image_width','600','yes'),(220,'woocommerce_thumbnail_image_width','300','yes'),(221,'woocommerce_checkout_highlight_required_fields','yes','yes'),(222,'woocommerce_demo_store','no','no'),(223,'woocommerce_permalinks','a:5:{s:12:\"product_base\";s:7:\"product\";s:13:\"category_base\";s:16:\"product-category\";s:8:\"tag_base\";s:11:\"product-tag\";s:14:\"attribute_base\";s:0:\"\";s:22:\"use_verbose_page_rules\";b:0;}','yes'),(224,'current_theme_supports_woocommerce','yes','yes'),(225,'woocommerce_queue_flush_rewrite_rules','no','yes'),(228,'default_product_cat','15','yes'),(231,'woocommerce_version','3.9.5','yes'),(232,'woocommerce_db_version','3.9.5','yes'),(233,'woocommerce_admin_notices','a:4:{i:0;s:7:\"install\";i:1;s:20:\"no_secure_connection\";i:2;s:8:\"wc_admin\";i:3;s:14:\"template_files\";}','yes'),(234,'woocommerce_maxmind_geolocation_settings','a:1:{s:15:\"database_prefix\";s:32:\"00000000000000000000000000000000\";}','yes'),(236,'widget_woocommerce_widget_cart','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(237,'widget_woocommerce_layered_nav_filters','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(238,'widget_woocommerce_layered_nav','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(239,'widget_woocommerce_price_filter','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(240,'widget_woocommerce_product_categories','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(241,'widget_woocommerce_product_search','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(242,'widget_woocommerce_product_tag_cloud','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(243,'widget_woocommerce_products','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(244,'widget_woocommerce_recently_viewed_products','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(245,'widget_woocommerce_top_rated_products','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(246,'widget_woocommerce_recent_reviews','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(247,'widget_woocommerce_rating_filter','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(255,'genre_children','a:1:{i:21;a:1:{i:0;i:22;}}','yes'),(256,'pb_scalar_option','pb option value','yes'),(257,'pb_array_option','a:3:{s:7:\"enabled\";b:1;s:5:\"items\";a:2:{i:0;s:3:\"one\";i:1;s:3:\"two\";}s:5:\"count\";i:3;}','yes'),(263,'pb_term_evidence','a:5:{s:28:\"PB Arts & Crafts <b>bold</b>\";i:25;s:15:\"PB Email @ Work\";i:26;s:9:\"PB خبر\";i:27;s:15:\"PB Café Crème\";i:28;s:16:\"PB \"Quoted\" Name\";i:29;}','yes'),(265,'category_children','a:2:{i:16;a:1:{i:0;i:17;}i:32;a:1:{i:0;i:33;}}','yes'),(266,'pb_tree_evidence','a:2:{s:6:\"parent\";i:32;s:5:\"child\";i:33;}','yes'),(267,'pb_cap_evidence','a:15:{s:5:\"admin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:1;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:1;s:12:\"edit_plugins\";b:1;s:11:\"edit_themes\";b:1;s:15:\"install_plugins\";b:1;s:11:\"update_core\";b:1;s:10:\"edit_users\";b:1;s:12:\"create_users\";b:1;s:12:\"delete_users\";b:1;s:7:\"level_8\";b:1;s:8:\"level_10\";b:1;}s:7:\"editor1\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:1;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:7:\"author1\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:11:\"subscriber1\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:5:\"multi\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:1;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:6:\"pbcaps\";a:26:{s:4:\"read\";b:0;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:1;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:8:\"pbcustom\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:1;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:1;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:6:\"pbgone\";a:26:{s:4:\"read\";b:0;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:1;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:8:\"pbassign\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:13:\"pbassign_twin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:8:\"pbremove\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:13:\"pbremove_twin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:1;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:7:\"pblevel\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:1;s:8:\"level_10\";b:0;}s:12:\"pblevel_twin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:1;s:8:\"level_10\";b:0;}s:11:\"pbsiteadmin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:1;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:1;s:12:\"edit_plugins\";b:1;s:11:\"edit_themes\";b:1;s:15:\"install_plugins\";b:1;s:11:\"update_core\";b:1;s:10:\"edit_users\";b:1;s:12:\"create_users\";b:1;s:12:\"delete_users\";b:1;s:7:\"level_8\";b:1;s:8:\"level_10\";b:1;}}','yes'),(268,'pb_user_ids','a:10:{s:6:\"pbcaps\";i:6;s:8:\"pbcustom\";i:7;s:6:\"pbgone\";i:8;s:8:\"pbassign\";i:9;s:13:\"pbassign_twin\";i:10;s:8:\"pbremove\";i:11;s:13:\"pbremove_twin\";i:12;s:7:\"pblevel\";i:13;s:12:\"pblevel_twin\";i:14;s:11:\"pbsiteadmin\";i:15;}','yes'),(269,'pb_comment_evidence','a:5:{s:4:\"post\";i:29;s:4:\"twin\";i:30;s:3:\"ids\";a:5:{s:5:\"guest\";i:6;s:5:\"reply\";i:7;s:7:\"pending\";i:8;s:8:\"pingback\";i:9;s:4:\"note\";i:10;}s:5:\"count\";i:4;s:6:\"stored\";i:4;}','yes'),(270,'woocommerce_task_list_hidden','yes','yes'),(271,'woocommerce_coming_soon','no','yes'),(272,'woocommerce_analytics_scheduled_import','no','yes'),(273,'woocommerce_onboarding_profile','a:1:{s:7:\"skipped\";b:1;}','yes'),(275,'product_cat_children','a:1:{i:34;a:1:{i:0;i:35;}}','yes');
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
) ENGINE=InnoDB AUTO_INCREMENT=445 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_postmeta` DISABLE KEYS */;
INSERT INTO `wp_postmeta` VALUES (5,5,'_pingme','1'),(6,5,'_encloseme','1'),(7,5,'pb_scalar','pb post meta value'),(8,5,'pb_array','a:2:{s:4:\"size\";s:5:\"large\";s:5:\"flags\";a:3:{i:0;i:1;i:1;i:2;i:2;i:3;}}'),(9,5,'pb_multi','first'),(10,5,'pb_multi','second'),(11,6,'_wp_attached_file','pb-pixel.png'),(12,6,'_wp_attachment_metadata','a:5:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:12:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}}}'),(13,5,'_thumbnail_id','6'),(14,7,'_pingme','1'),(15,7,'_encloseme','1'),(16,8,'_pingme','1'),(17,8,'_encloseme','1'),(18,8,'_pingme','1'),(19,8,'_encloseme','1'),(20,10,'_pingme','1'),(21,10,'_encloseme','1'),(22,11,'_pingme','1'),(23,11,'_encloseme','1'),(24,15,'_pingme','1'),(25,15,'_encloseme','1'),(26,15,'_wp_trash_meta_status','publish'),(27,15,'_wp_trash_meta_time','1767261600'),(28,15,'_wp_desired_post_slug','pb-trashed-post'),(29,22,'_menu_item_type','post_type'),(30,22,'_menu_item_menu_item_parent','0'),(31,22,'_menu_item_object_id','17'),(32,22,'_menu_item_object','page'),(33,22,'_menu_item_target',''),(34,22,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(35,22,'_menu_item_xfn',''),(36,22,'_menu_item_url',''),(37,23,'_menu_item_type','post_type'),(38,23,'_menu_item_menu_item_parent','22'),(39,23,'_menu_item_object_id','7'),(40,23,'_menu_item_object','post'),(41,23,'_menu_item_target',''),(42,23,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(43,23,'_menu_item_xfn',''),(44,23,'_menu_item_url',''),(45,24,'_menu_item_type','taxonomy'),(46,24,'_menu_item_menu_item_parent','0'),(47,24,'_menu_item_object_id','16'),(48,24,'_menu_item_object','category'),(49,24,'_menu_item_target',''),(50,24,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(51,24,'_menu_item_xfn',''),(52,24,'_menu_item_url',''),(53,25,'_menu_item_type','custom'),(54,25,'_menu_item_menu_item_parent','0'),(55,25,'_menu_item_object_id','25'),(56,25,'_menu_item_object','custom'),(57,25,'_menu_item_target',''),(58,25,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(59,25,'_menu_item_xfn',''),(60,25,'_menu_item_url','https://example.com/pressbridge'),(61,26,'_wp_attached_file','pb-pixel.png'),(62,26,'_wp_attachment_metadata','a:5:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:12:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}}}'),(63,27,'_wp_attached_file','pb-pixel.png'),(64,27,'_wp_attachment_metadata','a:5:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:12:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}}}'),(65,28,'_menu_item_type','custom'),(66,28,'_menu_item_menu_item_parent','0'),(67,28,'_menu_item_object_id','28'),(68,28,'_menu_item_object','custom'),(69,28,'_menu_item_target',''),(70,28,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(71,28,'_menu_item_xfn',''),(72,28,'_menu_item_url','https://example.com/pressbridge-draft'),(73,29,'_pingme','1'),(74,29,'_encloseme','1'),(75,30,'_pingme','1'),(76,30,'_encloseme','1'),(77,31,'_sku','PB-SIMPLE'),(78,31,'_regular_price','20.00'),(79,31,'_sale_price','15.00'),(80,31,'total_sales','2'),(81,31,'_tax_status','taxable'),(82,31,'_tax_class',''),(83,31,'_manage_stock','yes'),(84,31,'_backorders','no'),(85,31,'_sold_individually','no'),(86,31,'_weight','0.5'),(87,31,'_virtual','no'),(88,31,'_downloadable','no'),(89,31,'_download_limit','-1'),(90,31,'_download_expiry','-1'),(91,31,'_stock','48.000000'),(92,31,'_stock_status','instock'),(93,31,'_wc_average_rating','0'),(94,31,'_wc_review_count','0'),(95,31,'_product_version','3.9.5'),(96,31,'_price','15.00'),(97,32,'_sku','PB-VARIABLE'),(98,32,'total_sales','2'),(99,32,'_tax_status','taxable'),(100,32,'_tax_class',''),(101,32,'_manage_stock','no'),(102,32,'_backorders','no'),(103,32,'_sold_individually','no'),(104,32,'_virtual','no'),(105,32,'_downloadable','no'),(106,32,'_download_limit','-1'),(107,32,'_download_expiry','-1'),(108,32,'_stock',NULL),(109,32,'_stock_status','instock'),(110,32,'_wc_average_rating','0'),(111,32,'_wc_review_count','0'),(112,32,'_product_attributes','a:1:{s:8:\"pa_color\";a:6:{s:4:\"name\";s:8:\"pa_color\";s:5:\"value\";s:0:\"\";s:8:\"position\";s:1:\"0\";s:10:\"is_visible\";s:1:\"1\";s:12:\"is_variation\";s:1:\"1\";s:11:\"is_taxonomy\";s:1:\"1\";}}'),(113,32,'_product_version','3.9.5'),(114,33,'_variation_description',''),(115,33,'_sku','PB-VARIABLE-RED'),(116,33,'_regular_price','25.00'),(117,33,'total_sales','0'),(118,33,'_tax_status','taxable'),(119,33,'_tax_class','parent'),(120,33,'_manage_stock','yes'),(121,33,'_backorders','no'),(122,33,'_sold_individually','no'),(123,33,'_virtual','no'),(124,33,'_downloadable','no'),(125,33,'_download_limit','-1'),(126,33,'_download_expiry','-1'),(127,33,'_stock','9.000000'),(128,33,'_stock_status','instock'),(129,33,'_wc_average_rating','0'),(130,33,'_wc_review_count','0'),(131,33,'attribute_pa_color','red'),(132,33,'_price','25.00'),(133,33,'_product_version','3.9.5'),(134,34,'_variation_description',''),(135,34,'_sku','PB-VARIABLE-BLUE'),(136,34,'_regular_price','27.00'),(137,34,'total_sales','0'),(138,34,'_tax_status','taxable'),(139,34,'_tax_class','parent'),(140,34,'_manage_stock','yes'),(141,34,'_backorders','no'),(142,34,'_sold_individually','no'),(143,34,'_virtual','no'),(144,34,'_downloadable','no'),(145,34,'_download_limit','-1'),(146,34,'_download_expiry','-1'),(147,34,'_stock','4.000000'),(148,34,'_stock_status','instock'),(149,34,'_wc_average_rating','0'),(150,34,'_wc_review_count','0'),(151,34,'attribute_pa_color','blue'),(152,34,'_price','27.00'),(153,34,'_product_version','3.9.5'),(156,35,'_sku','PB-CHILD-1'),(157,35,'_regular_price','10.00'),(158,35,'total_sales','1'),(159,35,'_tax_status','taxable'),(160,35,'_tax_class',''),(161,35,'_manage_stock','no'),(162,35,'_backorders','no'),(163,35,'_sold_individually','no'),(164,35,'_virtual','no'),(165,35,'_downloadable','no'),(166,35,'_download_limit','-1'),(167,35,'_download_expiry','-1'),(168,35,'_stock',NULL),(169,35,'_stock_status','instock'),(170,35,'_wc_average_rating','0'),(171,35,'_wc_review_count','0'),(172,35,'_product_version','3.9.5'),(173,35,'_price','10.00'),(174,36,'_sku','PB-CHILD-2'),(175,36,'_regular_price','12.00'),(176,36,'total_sales','0'),(177,36,'_tax_status','taxable'),(178,36,'_tax_class',''),(179,36,'_manage_stock','no'),(180,36,'_backorders','no'),(181,36,'_sold_individually','no'),(182,36,'_virtual','no'),(183,36,'_downloadable','no'),(184,36,'_download_limit','-1'),(185,36,'_download_expiry','-1'),(186,36,'_stock',NULL),(187,36,'_stock_status','instock'),(188,36,'_wc_average_rating','0'),(189,36,'_wc_review_count','0'),(190,36,'_product_version','3.9.5'),(191,36,'_price','12.00'),(192,37,'_children','a:2:{i:0;i:35;i:1;i:36;}'),(193,37,'_sku','PB-GROUPED'),(194,37,'total_sales','0'),(195,37,'_tax_status','taxable'),(196,37,'_tax_class',''),(197,37,'_manage_stock','no'),(198,37,'_backorders','no'),(199,37,'_sold_individually','no'),(200,37,'_virtual','no'),(201,37,'_downloadable','no'),(202,37,'_download_limit','-1'),(203,37,'_download_expiry','-1'),(204,37,'_stock',NULL),(205,37,'_stock_status','instock'),(206,37,'_wc_average_rating','0'),(207,37,'_wc_review_count','0'),(208,37,'_product_version','3.9.5'),(209,37,'_price','10.00'),(210,37,'_price','12.00'),(211,38,'_sku','PB-EXTERNAL'),(212,38,'_regular_price','30.00'),(213,38,'total_sales','0'),(214,38,'_tax_status','taxable'),(215,38,'_tax_class',''),(216,38,'_manage_stock','no'),(217,38,'_backorders','no'),(218,38,'_sold_individually','no'),(219,38,'_virtual','no'),(220,38,'_downloadable','no'),(221,38,'_download_limit','-1'),(222,38,'_download_expiry','-1'),(223,38,'_stock',NULL),(224,38,'_stock_status','instock'),(225,38,'_wc_average_rating','0'),(226,38,'_wc_review_count','0'),(227,38,'_product_url','https://example.com/pb-external-jacket'),(228,38,'_button_text','Buy at PB Partner'),(229,38,'_product_version','3.9.5'),(230,38,'_price','30.00'),(231,39,'_sku','PB-OOS'),(232,39,'_regular_price','8.00'),(233,39,'total_sales','0'),(234,39,'_tax_status','taxable'),(235,39,'_tax_class',''),(236,39,'_manage_stock','yes'),(237,39,'_backorders','no'),(238,39,'_sold_individually','no'),(239,39,'_virtual','no'),(240,39,'_downloadable','no'),(241,39,'_download_limit','-1'),(242,39,'_download_expiry','-1'),(243,39,'_stock','0'),(244,39,'_stock_status','outofstock'),(245,39,'_wc_average_rating','0'),(246,39,'_wc_review_count','0'),(247,39,'_product_version','3.9.5'),(248,39,'_price','8.00'),(249,40,'discount_type','percent'),(250,40,'coupon_amount','10'),(251,40,'individual_use','no'),(252,40,'usage_limit','100'),(253,40,'usage_limit_per_user','0'),(254,40,'limit_usage_to_x_items',NULL),(255,40,'usage_count','2'),(256,40,'date_expires','2114294400'),(257,40,'free_shipping','no'),(258,40,'exclude_sale_items','no'),(259,41,'_order_key','wc_order_PBfixture0001'),(260,41,'_customer_user','16'),(261,41,'_customer_ip_address','127.0.0.1'),(262,41,'_customer_user_agent','WP CLI 3.0.1'),(263,41,'_created_via','admin'),(264,41,'_billing_email','customer1@pressbridge.test'),(265,41,'_order_currency','USD'),(266,41,'_cart_discount','5.5'),(267,41,'_cart_discount_tax','0'),(268,41,'_order_shipping','5'),(269,41,'_order_shipping_tax','0'),(270,41,'_order_tax','0'),(271,41,'_order_total','57.00'),(272,41,'_order_version','3.9.5'),(273,41,'_prices_include_tax','no'),(274,41,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(275,41,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US'),(276,41,'_payment_method','bacs'),(277,41,'_payment_method_title','Direct bank transfer'),(278,41,'_billing_first_name','Customer'),(279,41,'_billing_last_name','One'),(280,41,'_billing_company','PB Test Company'),(281,41,'_billing_address_1','1 Fixture Street'),(282,41,'_billing_address_2','Suite 2'),(283,41,'_billing_city','San Francisco'),(284,41,'_billing_state','CA'),(285,41,'_billing_postcode','94103'),(286,41,'_billing_country','US'),(287,41,'_billing_phone','555-0100'),(288,41,'_shipping_first_name','Customer'),(289,41,'_shipping_last_name','One'),(290,41,'_shipping_company','PB Test Company'),(291,41,'_shipping_address_1','1 Fixture Street'),(292,41,'_shipping_address_2','Suite 2'),(293,41,'_shipping_city','San Francisco'),(294,41,'_shipping_state','CA'),(295,41,'_shipping_postcode','94103'),(296,41,'_shipping_country','US'),(297,40,'_used_by','16'),(298,41,'_date_completed','1767267660'),(299,41,'_date_paid','1767265860'),(300,41,'_paid_date','2026-01-01 11:11:00'),(301,41,'_completed_date','2026-01-01 11:41:00'),(302,41,'_download_permissions_granted','yes'),(303,41,'_recorded_sales','yes'),(304,41,'_recorded_coupon_usage_counts','yes'),(305,40,'_used_by','16'),(306,41,'_order_stock_reduced','yes'),(307,42,'_order_key','wc_order_PBfixture0002'),(308,42,'_customer_user','16'),(309,42,'_customer_ip_address','127.0.0.1'),(310,42,'_customer_user_agent','WP CLI 3.0.1'),(311,42,'_created_via','admin'),(312,42,'_billing_email','customer1@pressbridge.test'),(313,42,'_order_currency','USD'),(314,42,'_cart_discount','0'),(315,42,'_cart_discount_tax','0'),(316,42,'_order_shipping','0'),(317,42,'_order_shipping_tax','0'),(318,42,'_order_tax','0'),(319,42,'_order_total','10.00'),(320,42,'_order_version','3.9.5'),(321,42,'_prices_include_tax','no'),(322,42,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(323,42,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US'),(324,42,'_payment_method','bacs'),(325,42,'_payment_method_title','Direct bank transfer'),(326,42,'_billing_first_name','Customer'),(327,42,'_billing_last_name','One'),(328,42,'_billing_company','PB Test Company'),(329,42,'_billing_address_1','1 Fixture Street'),(330,42,'_billing_address_2','Suite 2'),(331,42,'_billing_city','San Francisco'),(332,42,'_billing_state','CA'),(333,42,'_billing_postcode','94103'),(334,42,'_billing_country','US'),(335,42,'_billing_phone','555-0100'),(336,42,'_shipping_first_name','Customer'),(337,42,'_shipping_last_name','One'),(338,42,'_shipping_company','PB Test Company'),(339,42,'_shipping_address_1','1 Fixture Street'),(340,42,'_shipping_address_2','Suite 2'),(341,42,'_shipping_city','San Francisco'),(342,42,'_shipping_state','CA'),(343,42,'_shipping_postcode','94103'),(344,42,'_shipping_country','US'),(345,42,'_date_paid','1767265920'),(346,42,'_paid_date','2026-01-01 11:12:00'),(347,42,'_download_permissions_granted','yes'),(348,42,'_recorded_sales','yes'),(349,42,'_recorded_coupon_usage_counts','yes'),(350,42,'_order_stock_reduced','yes'),(351,43,'_order_key','wc_order_PBfixture0003'),(352,43,'_customer_user','16'),(353,43,'_customer_ip_address','127.0.0.1'),(354,43,'_customer_user_agent','WP CLI 3.0.1'),(355,43,'_created_via','admin'),(356,43,'_billing_email','customer1@pressbridge.test'),(357,43,'_order_currency','USD'),(358,43,'_cart_discount','0'),(359,43,'_cart_discount_tax','0'),(360,43,'_order_shipping','0'),(361,43,'_order_shipping_tax','0'),(362,43,'_order_tax','0'),(363,43,'_order_total','27.00'),(364,43,'_order_version','3.9.5'),(365,43,'_prices_include_tax','no'),(366,43,'_billing_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US customer1@pressbridge.test 555-0100'),(367,43,'_shipping_address_index','Customer One PB Test Company 1 Fixture Street Suite 2 San Francisco CA 94103 US'),(368,43,'_payment_method','bacs'),(369,43,'_payment_method_title','Direct bank transfer'),(370,43,'_billing_first_name','Customer'),(371,43,'_billing_last_name','One'),(372,43,'_billing_company','PB Test Company'),(373,43,'_billing_address_1','1 Fixture Street'),(374,43,'_billing_address_2','Suite 2'),(375,43,'_billing_city','San Francisco'),(376,43,'_billing_state','CA'),(377,43,'_billing_postcode','94103'),(378,43,'_billing_country','US'),(379,43,'_billing_phone','555-0100'),(380,43,'_shipping_first_name','Customer'),(381,43,'_shipping_last_name','One'),(382,43,'_shipping_company','PB Test Company'),(383,43,'_shipping_address_1','1 Fixture Street'),(384,43,'_shipping_address_2','Suite 2'),(385,43,'_shipping_city','San Francisco'),(386,43,'_shipping_state','CA'),(387,43,'_shipping_postcode','94103'),(388,43,'_shipping_country','US'),(389,43,'_recorded_sales','yes'),(390,43,'_recorded_coupon_usage_counts','yes'),(391,43,'_order_stock_reduced','yes'),(392,44,'_order_key','wc_order_PBfixture0004'),(393,44,'_customer_user','0'),(394,44,'_customer_ip_address','127.0.0.1'),(395,44,'_customer_user_agent','WP CLI 3.0.1'),(396,44,'_created_via','admin'),(397,44,'_order_currency','USD'),(398,44,'_cart_discount','0'),(399,44,'_cart_discount_tax','0'),(400,44,'_order_shipping','0'),(401,44,'_order_shipping_tax','0'),(402,44,'_order_tax','0'),(403,44,'_order_total','36.00'),(404,44,'_order_version','3.9.5'),(405,44,'_prices_include_tax','no'),(406,44,'_billing_address_index','Guest Buyer  9 Guest Road  Austin TX 73301 US guest@pressbridge.test 555-0199'),(407,44,'_shipping_address_index','Guest Buyer  9 Guest Road  Austin TX 73301 US'),(408,44,'_payment_method','bacs'),(409,44,'_payment_method_title','Direct bank transfer'),(410,44,'_billing_first_name','Guest'),(411,44,'_billing_last_name','Buyer'),(412,44,'_billing_address_1','9 Guest Road'),(413,44,'_billing_city','Austin'),(414,44,'_billing_state','TX'),(415,44,'_billing_postcode','73301'),(416,44,'_billing_country','US'),(417,44,'_billing_email','guest@pressbridge.test'),(418,44,'_billing_phone','555-0199'),(419,44,'_shipping_first_name','Guest'),(420,44,'_shipping_last_name','Buyer'),(421,44,'_shipping_address_1','9 Guest Road'),(422,44,'_shipping_city','Austin'),(423,44,'_shipping_state','TX'),(424,44,'_shipping_postcode','73301'),(425,44,'_shipping_country','US'),(426,45,'_regular_price','5.00'),(427,45,'total_sales','0'),(428,45,'_tax_status','taxable'),(429,45,'_tax_class',''),(430,45,'_manage_stock','no'),(431,45,'_backorders','no'),(432,45,'_sold_individually','no'),(433,45,'_virtual','no'),(434,45,'_downloadable','no'),(435,45,'_download_limit','-1'),(436,45,'_download_expiry','-1'),(437,45,'_stock',NULL),(438,45,'_stock_status','instock'),(439,45,'_wc_average_rating','0'),(440,45,'_wc_review_count','0'),(441,45,'_product_version','3.9.5'),(442,45,'_price','5.00'),(443,32,'_price','25.00'),(444,32,'_price','27.00');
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
  KEY `post_author` (`post_author`)
) ENGINE=InnoDB AUTO_INCREMENT=46 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_posts` DISABLE KEYS */;
INSERT INTO `wp_posts` VALUES (5,2,'2026-01-01 10:05:00','2026-01-01 10:05:00','<p>A post with a featured image, meta and comments.</p>','PB Featured Post','','publish','open','closed','','pb-post-featured','','','2026-01-01 10:05:00','2026-01-01 10:05:00','',0,'http://pressbridge.test/?p=5',0,'post','',2),(6,2,'2026-01-01 10:06:00','2026-01-01 10:06:00','','PB Pixel','','inherit','open','closed','','pb-pixel','','','2026-01-01 10:06:00','2026-01-01 10:06:00','',5,'http://pressbridge.test/?attachment_id=6',0,'attachment','image/png',0),(7,2,'2026-01-01 10:07:00','2026-01-01 10:07:00','<p>This post is sticky.</p>','PB Sticky Post','','publish','open','closed','','pb-post-sticky','','','2026-01-01 10:07:00','2026-01-01 10:07:00','',0,'http://pressbridge.test/?p=7',0,'post','',0),(8,2,'2026-01-01 10:08:00','2026-01-01 10:08:00','<p>Second version of the text.</p>','PB Revised Post','','publish','open','closed','','pb-post-revised','','','2026-01-01 10:08:00','2026-01-01 10:08:00','',0,'http://pressbridge.test/?p=8',0,'post','',0),(9,1,'2026-01-01 10:09:00','2026-01-01 10:09:00','<p>Second version of the text.</p>','PB Revised Post','','inherit','closed','closed','','8-revision-v1','','','2026-01-01 10:09:00','2026-01-01 10:09:00','',8,'http://pressbridge.test/?p=9',0,'revision','',0),(10,2,'2026-01-01 10:10:00','2026-01-01 10:10:00','<p>Text before the shortcodes.</p>\n\n[gallery ids=\"6\"]\n\n[pb_note type=\"info\"]A note inside a shortcode.[/pb_note]','PB Shortcode Post','','publish','open','closed','','pb-post-shortcodes','','','2026-01-01 10:10:00','2026-01-01 10:10:00','',0,'http://pressbridge.test/?p=10',0,'post','',0),(11,2,'2026-01-01 10:11:00','2026-01-01 10:11:00','<!-- wp:paragraph -->\n<p>An opening paragraph block.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:heading {\"level\":3} -->\n<h3>A heading block</h3>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>A closing paragraph block.</p>\n<!-- /wp:paragraph -->','PB Block Post','','publish','open','closed','','pb-post-blocks','','','2026-01-01 10:11:00','2026-01-01 10:11:00','',0,'http://pressbridge.test/?p=11',0,'post','',0),(12,2,'2026-01-01 10:12:00','2026-01-01 10:12:00','<p>A draft.</p>','PB Draft Post','','draft','open','closed','','pb-draft-post','','','2026-01-01 10:12:00','2026-01-01 10:12:00','',0,'http://pressbridge.test/?p=12',0,'post','',0),(13,2,'2036-01-01 10:00:00','2036-01-01 10:00:00','<p>A scheduled post.</p>','PB Future Post','','future','open','closed','','pb-future-post','','','2036-01-01 10:00:00','2036-01-01 10:00:00','',0,'http://pressbridge.test/?p=13',0,'post','',0),(14,2,'2026-01-01 10:14:00','2026-01-01 10:14:00','<p>A private post.</p>','PB Private Post','','private','open','closed','','pb-private-post','','','2026-01-01 10:14:00','2026-01-01 10:14:00','',0,'http://pressbridge.test/?p=14',0,'post','',0),(15,2,'2026-01-01 10:15:00','2026-01-01 10:15:00','<p>A post in the trash.</p>','PB Trashed Post','','trash','open','closed','','pb-trashed-post__trashed','','','2026-01-01 10:15:00','2026-01-01 10:15:00','',0,'http://pressbridge.test/?p=15',0,'post','',0),(16,1,'2026-01-01 10:16:00','2026-01-01 10:16:00','<p>A post in the trash.</p>','PB Trashed Post','','inherit','closed','closed','','15-revision-v1','','','2026-01-01 10:16:00','2026-01-01 10:16:00','',15,'http://pressbridge.test/?p=16',0,'revision','',0),(17,1,'2026-01-01 10:17:00','2026-01-01 10:17:00','<p>A parent page.</p>','PB Parent Page','','publish','closed','closed','','pb-parent-page','','','2026-01-01 10:17:00','2026-01-01 10:17:00','',0,'http://pressbridge.test/?page_id=17',0,'page','',0),(18,1,'2026-01-01 10:18:00','2026-01-01 10:18:00','<p>A child page.</p>','PB Child Page','','publish','closed','closed','','pb-child-page','','','2026-01-01 10:18:00','2026-01-01 10:18:00','',17,'http://pressbridge.test/?page_id=18',0,'page','',0),(19,3,'2026-01-01 10:19:00','2026-01-01 10:19:00','<p>A book entry.</p>','PB Book One','','publish','closed','closed','','pb-book-one','','','2026-01-01 10:19:00','2026-01-01 10:19:00','',0,'http://pressbridge.test/?book=pb-book-one',0,'book','',0),(20,3,'2026-01-01 10:20:00','2026-01-01 10:20:00','<p>A book entry.</p>','PB Book Two','','publish','closed','closed','','pb-book-two','','','2026-01-01 10:20:00','2026-01-01 10:20:00','',0,'http://pressbridge.test/?book=pb-book-two',0,'book','',0),(21,3,'2026-01-01 10:21:00','2026-01-01 10:21:00','<p>A book entry.</p>','PB Book Three','','publish','closed','closed','','pb-book-three','','','2026-01-01 10:21:00','2026-01-01 10:21:00','',0,'http://pressbridge.test/?book=pb-book-three',0,'book','',0),(22,1,'2026-01-01 10:22:00','2026-01-01 10:22:00',' ','','','publish','closed','closed','','22','','','2026-01-01 10:22:00','2026-01-01 10:22:00','',0,'http://pressbridge.test/?p=22',1,'nav_menu_item','',0),(23,1,'2026-01-01 10:23:00','2026-01-01 10:23:00',' ','','','publish','closed','closed','','23','','','2026-01-01 10:23:00','2026-01-01 10:23:00','',0,'http://pressbridge.test/?p=23',2,'nav_menu_item','',0),(24,1,'2026-01-01 10:24:00','2026-01-01 10:24:00',' ','','','publish','closed','closed','','24','','','2026-01-01 10:24:00','2026-01-01 10:24:00','',0,'http://pressbridge.test/?p=24',3,'nav_menu_item','',0),(25,1,'2026-01-01 10:25:00','2026-01-01 10:25:00','','PB Link','','publish','closed','closed','','pb-link','','','2026-01-01 10:25:00','2026-01-01 10:25:00','',0,'http://pressbridge.test/?p=25',4,'nav_menu_item','',0),(26,2,'2026-01-01 10:26:00','2026-01-01 10:26:00','','PB Media Published','','inherit','open','closed','','pb-media-published','','','2026-01-01 10:26:00','2026-01-01 10:26:00','',7,'http://pressbridge.test/?attachment_id=26',0,'attachment','image/png',0),(27,2,'2026-01-01 10:27:00','2026-01-01 10:27:00','','PB Media Draft','','inherit','open','closed','','pb-media-draft','','','2026-01-01 10:27:00','2026-01-01 10:27:00','',12,'http://pressbridge.test/?attachment_id=27',0,'attachment','image/png',0),(28,1,'2026-01-01 10:28:00','2026-01-01 10:28:00','','PB Draft Item','','draft','closed','closed','','','','','2026-01-01 10:28:00','2026-01-01 10:28:00','',0,'http://pressbridge.test/?p=28',5,'nav_menu_item','',0),(29,1,'2026-01-01 10:29:00','2026-01-01 10:29:00','<p>Comment evidence.</p>','PB Comment Evidence','','publish','open','closed','','pb-comment-evidence','','','2026-01-01 10:29:00','2026-01-01 10:29:00','',0,'http://pressbridge.test/?p=29',0,'post','',4),(30,1,'2026-01-01 10:30:00','2026-01-01 10:30:00','<p>Comment evidence twin.</p>','PB Comment Evidence Twin','','publish','open','closed','','pb-comment-evidence-twin','','','2026-01-01 10:30:00','2026-01-01 10:30:00','',0,'http://pressbridge.test/?p=30',0,'post','',0),(31,1,'2026-01-01 10:31:00','2026-01-01 10:31:00','<p>Description of PB Simple Shirt.</p>','PB Simple Shirt','Short description of PB Simple Shirt.','publish','open','closed','','pb-simple-shirt','','','2026-01-01 10:31:00','2026-01-01 10:31:00','',0,'http://pressbridge.test/?product=pb-simple-shirt',0,'product','',0),(32,1,'2026-01-01 10:32:00','2026-01-01 10:32:00','<p>Description of PB Variable Shirt.</p>','PB Variable Shirt','Short description of PB Variable Shirt.','publish','open','closed','','pb-variable-shirt','','','2026-01-01 10:32:00','2026-01-01 10:32:00','',0,'http://pressbridge.test/?product=pb-variable-shirt',0,'product','',0),(33,1,'2026-01-01 10:33:00','2026-01-01 10:33:00','','PB Variable Shirt - Red','Color: Red','publish','closed','closed','','pb-variable-shirt-red','','','2026-01-01 10:33:00','2026-01-01 10:33:00','',32,'http://pressbridge.test/?post_type=product_variation&p=33',0,'product_variation','',0),(34,1,'2026-01-01 10:34:00','2026-01-01 10:34:00','','PB Variable Shirt - Blue','Color: Blue','publish','closed','closed','','pb-variable-shirt-blue','','','2026-01-01 10:34:00','2026-01-01 10:34:00','',32,'http://pressbridge.test/?post_type=product_variation&p=34',0,'product_variation','',0),(35,1,'2026-01-01 10:35:00','2026-01-01 10:35:00','<p>Description of PB Grouped Child One.</p>','PB Grouped Child One','Short description of PB Grouped Child One.','publish','open','closed','','pb-grouped-child-one','','','2026-01-01 10:35:00','2026-01-01 10:35:00','',0,'http://pressbridge.test/?product=pb-grouped-child-one',0,'product','',0),(36,1,'2026-01-01 10:36:00','2026-01-01 10:36:00','<p>Description of PB Grouped Child Two.</p>','PB Grouped Child Two','Short description of PB Grouped Child Two.','publish','open','closed','','pb-grouped-child-two','','','2026-01-01 10:36:00','2026-01-01 10:36:00','',0,'http://pressbridge.test/?product=pb-grouped-child-two',0,'product','',0),(37,1,'2026-01-01 10:37:00','2026-01-01 10:37:00','<p>Description of PB Grouped Set.</p>','PB Grouped Set','Short description of PB Grouped Set.','publish','open','closed','','pb-grouped-set','','','2026-01-01 10:37:00','2026-01-01 10:37:00','',0,'http://pressbridge.test/?product=pb-grouped-set',0,'product','',0),(38,1,'2026-01-01 10:38:00','2026-01-01 10:38:00','<p>Description of PB External Jacket.</p>','PB External Jacket','Short description of PB External Jacket.','publish','open','closed','','pb-external-jacket','','','2026-01-01 10:38:00','2026-01-01 10:38:00','',0,'http://pressbridge.test/?product=pb-external-jacket',0,'product','',0),(39,1,'2026-01-01 10:39:00','2026-01-01 10:39:00','<p>Description of PB Sold Out Cap.</p>','PB Sold Out Cap','Short description of PB Sold Out Cap.','publish','open','closed','','pb-sold-out-cap','','','2026-01-01 10:39:00','2026-01-01 10:39:00','',0,'http://pressbridge.test/?product=pb-sold-out-cap',0,'product','',0),(40,1,'2026-01-01 10:40:00','2026-01-01 10:40:00','','pbsave10','PB ten percent off.','publish','closed','closed','','pbsave10','','','2026-01-01 10:40:00','2026-01-01 10:40:00','',0,'http://pressbridge.test/?post_type=shop_coupon&p=40',0,'shop_coupon','',0),(41,1,'2026-01-01 10:41:00','2026-01-01 10:41:00','','Order &ndash; January 1, 2026 @ 10:41 AM','PB customer note on the first order.','wc-completed','open','closed','wc_order_PBfixture0001','order-january-1-2026-1041-am','','','2026-01-01 10:41:00','2026-01-01 10:41:00','',0,'http://pressbridge.test/?post_type=shop_order&#038;p=41',0,'shop_order','',4),(42,1,'2026-01-01 10:42:00','2026-01-01 10:42:00','','Order &ndash; January 1, 2026 @ 10:42 AM','','wc-processing','open','closed','wc_order_PBfixture0002','order-january-1-2026-1042-am','','','2026-01-01 10:42:00','2026-01-01 10:42:00','',0,'http://pressbridge.test/?post_type=shop_order&#038;p=42',0,'shop_order','',1),(43,1,'2026-01-01 10:43:00','2026-01-01 10:43:00','','Order &ndash; January 1, 2026 @ 10:43 AM','','wc-on-hold','open','closed','wc_order_PBfixture0003','order-january-1-2026-1043-am','','','2026-01-01 10:43:00','2026-01-01 10:43:00','',0,'http://pressbridge.test/?post_type=shop_order&#038;p=43',0,'shop_order','',2),(44,1,'2026-01-01 10:44:00','2026-01-01 10:44:00','','Order &ndash; January 1, 2026 @ 10:44 AM','','wc-pending','open','closed','wc_order_PBfixture0004','order-january-1-2026-1044-am','','','2026-01-01 10:44:00','2026-01-01 10:44:00','',0,'http://pressbridge.test/?post_type=shop_order&#038;p=44',0,'shop_order','',0),(45,1,'2026-01-01 10:45:00','2026-01-01 10:45:00','','PB Draft Product','','draft','open','closed','','pb-draft-product','','','2026-01-01 10:45:00','2026-01-01 10:45:00','',0,'http://pressbridge.test/?post_type=product&p=45',0,'product','',0);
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
INSERT INTO `wp_term_relationships` VALUES (5,16,0),(5,18,0),(5,19,0),(7,17,0),(7,20,0),(8,1,0),(10,1,0),(11,1,0),(12,1,0),(13,1,0),(14,1,0),(15,1,0),(19,21,0),(20,22,0),(21,23,0),(22,24,0),(23,24,0),(24,24,0),(25,24,0),(26,30,0),(27,30,0),(28,24,0),(29,1,0),(30,1,0),(31,2,0),(31,34,0),(31,35,0),(32,4,0),(32,34,0),(32,36,0),(32,37,0),(35,2,0),(35,33,0),(36,2,0),(36,33,0),(37,3,0),(37,33,0),(38,5,0),(38,33,0),(39,2,0),(39,9,0),(39,33,0),(45,2,0),(45,33,0);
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
INSERT INTO `wp_term_taxonomy` VALUES (1,1,'category','',0,5),(2,2,'product_type','',0,4),(3,3,'product_type','',0,1),(4,4,'product_type','',0,1),(5,5,'product_type','',0,1),(6,6,'product_visibility','',0,0),(7,7,'product_visibility','',0,0),(8,8,'product_visibility','',0,0),(9,9,'product_visibility','',0,1),(10,10,'product_visibility','',0,0),(11,11,'product_visibility','',0,0),(12,12,'product_visibility','',0,0),(13,13,'product_visibility','',0,0),(14,14,'product_visibility','',0,0),(15,15,'product_cat','',0,0),(16,16,'category','',0,1),(17,17,'category','',16,1),(18,18,'post_tag','',0,1),(19,19,'post_tag','',0,1),(20,20,'post_tag','',0,1),(21,21,'genre','',0,1),(22,22,'genre','',21,1),(23,23,'genre','',0,1),(24,24,'nav_menu','',0,4),(25,25,'category','',0,0),(26,26,'category','',0,0),(27,27,'category','',0,0),(28,28,'category','',0,0),(29,29,'category','',0,0),(30,30,'post_tag','',0,0),(31,32,'category','',0,0),(32,33,'category','',32,0),(33,34,'product_cat','',0,5),(34,35,'product_cat','',34,2),(35,36,'product_tag','',0,1),(36,37,'pa_color','',0,1),(37,38,'pa_color','',0,1);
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
INSERT INTO `wp_termmeta` VALUES (1,16,'pb_term_note','pb term meta value'),(2,35,'product_count_product_cat','2'),(3,34,'product_count_product_cat','7'),(4,36,'product_count_product_tag','1');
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
) ENGINE=InnoDB AUTO_INCREMENT=253 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_usermeta` DISABLE KEYS */;
INSERT INTO `wp_usermeta` VALUES (1,1,'nickname','admin'),(2,1,'first_name',''),(3,1,'last_name',''),(4,1,'description',''),(5,1,'rich_editing','true'),(6,1,'syntax_highlighting','true'),(7,1,'comment_shortcuts','false'),(8,1,'admin_color','fresh'),(9,1,'use_ssl','0'),(10,1,'show_admin_bar_front','true'),(11,1,'locale',''),(12,1,'wp_capabilities','a:1:{s:13:\"administrator\";b:1;}'),(13,1,'wp_user_level','10'),(14,1,'dismissed_wp_pointers','wp496_privacy'),(15,1,'show_welcome_panel','1'),(17,2,'nickname','editor1'),(18,2,'first_name','Ed'),(19,2,'last_name','One'),(20,2,'description','PB editor bio'),(21,2,'rich_editing','true'),(22,2,'syntax_highlighting','true'),(23,2,'comment_shortcuts','false'),(24,2,'admin_color','fresh'),(25,2,'use_ssl','0'),(26,2,'show_admin_bar_front','true'),(27,2,'locale',''),(28,2,'wp_capabilities','a:1:{s:6:\"editor\";b:1;}'),(29,2,'wp_user_level','7'),(30,2,'dismissed_wp_pointers','wp496_privacy'),(31,3,'nickname','author1'),(32,3,'first_name',''),(33,3,'last_name',''),(34,3,'description',''),(35,3,'rich_editing','true'),(36,3,'syntax_highlighting','true'),(37,3,'comment_shortcuts','false'),(38,3,'admin_color','fresh'),(39,3,'use_ssl','0'),(40,3,'show_admin_bar_front','true'),(41,3,'locale',''),(42,3,'wp_capabilities','a:1:{s:6:\"author\";b:1;}'),(43,3,'wp_user_level','2'),(44,3,'dismissed_wp_pointers','wp496_privacy'),(45,4,'nickname','subscriber1'),(46,4,'first_name',''),(47,4,'last_name',''),(48,4,'description',''),(49,4,'rich_editing','true'),(50,4,'syntax_highlighting','true'),(51,4,'comment_shortcuts','false'),(52,4,'admin_color','fresh'),(53,4,'use_ssl','0'),(54,4,'show_admin_bar_front','true'),(55,4,'locale',''),(56,4,'wp_capabilities','a:1:{s:10:\"subscriber\";b:1;}'),(57,4,'wp_user_level','0'),(58,4,'dismissed_wp_pointers','wp496_privacy'),(59,5,'nickname','multi'),(60,5,'first_name',''),(61,5,'last_name',''),(62,5,'description',''),(63,5,'rich_editing','true'),(64,5,'syntax_highlighting','true'),(65,5,'comment_shortcuts','false'),(66,5,'admin_color','fresh'),(67,5,'use_ssl','0'),(68,5,'show_admin_bar_front','true'),(69,5,'locale',''),(70,5,'wp_capabilities','a:2:{s:6:\"editor\";b:1;s:6:\"author\";b:1;}'),(71,5,'wp_user_level','7'),(72,5,'dismissed_wp_pointers','wp496_privacy'),(73,2,'pb_scalar','pb user meta value'),(74,2,'pb_array','a:2:{s:6:\"colour\";s:4:\"blue\";s:4:\"tags\";a:2:{i:0;s:3:\"one\";i:1;s:3:\"two\";}}'),(75,2,'last_update','1767261600'),(76,6,'nickname','pbcaps'),(77,6,'first_name',''),(78,6,'last_name',''),(79,6,'description',''),(80,6,'rich_editing','true'),(81,6,'syntax_highlighting','true'),(82,6,'comment_shortcuts','false'),(83,6,'admin_color','fresh'),(84,6,'use_ssl','0'),(85,6,'show_admin_bar_front','true'),(86,6,'locale',''),(87,6,'wp_capabilities','a:3:{s:10:\"subscriber\";b:1;s:13:\"pb_custom_cap\";b:1;s:4:\"read\";b:0;}'),(88,6,'wp_user_level','0'),(89,6,'dismissed_wp_pointers','wp496_privacy'),(90,7,'nickname','pbcustom'),(91,7,'first_name',''),(92,7,'last_name',''),(93,7,'description',''),(94,7,'rich_editing','true'),(95,7,'syntax_highlighting','true'),(96,7,'comment_shortcuts','false'),(97,7,'admin_color','fresh'),(98,7,'use_ssl','0'),(99,7,'show_admin_bar_front','true'),(100,7,'locale',''),(101,7,'wp_capabilities','a:1:{s:7:\"pb_role\";b:1;}'),(102,7,'wp_user_level','3'),(103,7,'dismissed_wp_pointers','wp496_privacy'),(104,8,'nickname','pbgone'),(105,8,'first_name',''),(106,8,'last_name',''),(107,8,'description',''),(108,8,'rich_editing','true'),(109,8,'syntax_highlighting','true'),(110,8,'comment_shortcuts','false'),(111,8,'admin_color','fresh'),(112,8,'use_ssl','0'),(113,8,'show_admin_bar_front','true'),(114,8,'locale',''),(115,8,'wp_capabilities','a:1:{s:7:\"pb_gone\";b:1;}'),(116,8,'wp_user_level','0'),(117,8,'dismissed_wp_pointers','wp496_privacy'),(118,9,'nickname','pbassign'),(119,9,'first_name',''),(120,9,'last_name',''),(121,9,'description',''),(122,9,'rich_editing','true'),(123,9,'syntax_highlighting','true'),(124,9,'comment_shortcuts','false'),(125,9,'admin_color','fresh'),(126,9,'use_ssl','0'),(127,9,'show_admin_bar_front','true'),(128,9,'locale',''),(129,9,'wp_capabilities','a:2:{s:10:\"subscriber\";b:1;s:6:\"author\";b:1;}'),(130,9,'wp_user_level','2'),(131,9,'dismissed_wp_pointers','wp496_privacy'),(132,10,'nickname','pbassign_twin'),(133,10,'first_name',''),(134,10,'last_name',''),(135,10,'description',''),(136,10,'rich_editing','true'),(137,10,'syntax_highlighting','true'),(138,10,'comment_shortcuts','false'),(139,10,'admin_color','fresh'),(140,10,'use_ssl','0'),(141,10,'show_admin_bar_front','true'),(142,10,'locale',''),(143,10,'wp_capabilities','a:1:{s:10:\"subscriber\";b:1;}'),(144,10,'wp_user_level','0'),(145,10,'dismissed_wp_pointers','wp496_privacy'),(146,11,'nickname','pbremove'),(147,11,'first_name',''),(148,11,'last_name',''),(149,11,'description',''),(150,11,'rich_editing','true'),(151,11,'syntax_highlighting','true'),(152,11,'comment_shortcuts','false'),(153,11,'admin_color','fresh'),(154,11,'use_ssl','0'),(155,11,'show_admin_bar_front','true'),(156,11,'locale',''),(157,11,'wp_capabilities','a:1:{s:6:\"author\";b:1;}'),(158,11,'wp_user_level','2'),(159,11,'dismissed_wp_pointers','wp496_privacy'),(160,12,'nickname','pbremove_twin'),(161,12,'first_name',''),(162,12,'last_name',''),(163,12,'description',''),(164,12,'rich_editing','true'),(165,12,'syntax_highlighting','true'),(166,12,'comment_shortcuts','false'),(167,12,'admin_color','fresh'),(168,12,'use_ssl','0'),(169,12,'show_admin_bar_front','true'),(170,12,'locale',''),(171,12,'wp_capabilities','a:2:{s:6:\"editor\";b:1;s:6:\"author\";b:1;}'),(172,12,'wp_user_level','7'),(173,12,'dismissed_wp_pointers','wp496_privacy'),(174,13,'nickname','pblevel'),(175,13,'first_name',''),(176,13,'last_name',''),(177,13,'description',''),(178,13,'rich_editing','true'),(179,13,'syntax_highlighting','true'),(180,13,'comment_shortcuts','false'),(181,13,'admin_color','fresh'),(182,13,'use_ssl','0'),(183,13,'show_admin_bar_front','true'),(184,13,'locale',''),(185,13,'wp_capabilities','a:3:{s:10:\"subscriber\";b:1;s:7:\"level_8\";b:1;s:6:\"author\";b:1;}'),(186,13,'wp_user_level','8'),(187,13,'dismissed_wp_pointers','wp496_privacy'),(188,14,'nickname','pblevel_twin'),(189,14,'first_name',''),(190,14,'last_name',''),(191,14,'description',''),(192,14,'rich_editing','true'),(193,14,'syntax_highlighting','true'),(194,14,'comment_shortcuts','false'),(195,14,'admin_color','fresh'),(196,14,'use_ssl','0'),(197,14,'show_admin_bar_front','true'),(198,14,'locale',''),(199,14,'wp_capabilities','a:2:{s:10:\"subscriber\";b:1;s:7:\"level_8\";b:1;}'),(200,14,'wp_user_level','8'),(201,14,'dismissed_wp_pointers','wp496_privacy'),(202,15,'nickname','pbsiteadmin'),(203,15,'first_name',''),(204,15,'last_name',''),(205,15,'description',''),(206,15,'rich_editing','true'),(207,15,'syntax_highlighting','true'),(208,15,'comment_shortcuts','false'),(209,15,'admin_color','fresh'),(210,15,'use_ssl','0'),(211,15,'show_admin_bar_front','true'),(212,15,'locale',''),(213,15,'wp_capabilities','a:1:{s:13:\"administrator\";b:1;}'),(214,15,'wp_user_level','10'),(215,15,'dismissed_wp_pointers','wp496_privacy'),(216,16,'nickname','customer1'),(217,16,'first_name','Customer'),(218,16,'last_name','One'),(219,16,'description',''),(220,16,'rich_editing','true'),(221,16,'syntax_highlighting','true'),(222,16,'comment_shortcuts','false'),(223,16,'admin_color','fresh'),(224,16,'use_ssl','0'),(225,16,'show_admin_bar_front','true'),(226,16,'locale',''),(227,16,'wp_capabilities','a:1:{s:8:\"customer\";b:1;}'),(228,16,'wp_user_level','0'),(229,16,'dismissed_wp_pointers','wp496_privacy'),(230,16,'last_update','1767261600'),(231,16,'billing_first_name','Customer'),(232,16,'billing_last_name','One'),(233,16,'billing_company','PB Test Company'),(234,16,'billing_address_1','1 Fixture Street'),(235,16,'billing_address_2','Suite 2'),(236,16,'billing_city','San Francisco'),(237,16,'billing_state','CA'),(238,16,'billing_postcode','94103'),(239,16,'billing_country','US'),(240,16,'billing_email','customer1@pressbridge.test'),(241,16,'billing_phone','555-0100'),(242,16,'shipping_first_name','Customer'),(243,16,'shipping_last_name','One'),(244,16,'shipping_company','PB Test Company'),(245,16,'shipping_address_1','1 Fixture Street'),(246,16,'shipping_address_2','Suite 2'),(247,16,'shipping_city','San Francisco'),(248,16,'shipping_state','CA'),(249,16,'shipping_postcode','94103'),(250,16,'shipping_country','US'),(251,16,'wc_last_active','1767261600'),(252,16,'paying_customer','1');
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
INSERT INTO `wp_users` VALUES (1,'admin','$P$BjGJsko5BRvlqtpAtG/hEK.jZ5Jj4G/','admin','admin@pressbridge.test','','2025-12-31 10:01:00','',0,'admin'),(2,'editor1','$P$BdnGZct4uPJ3kV3G59Q86Zqiid9Oez1','editor1','editor1@pressbridge.test','','2025-12-31 10:02:00','',0,'Editor One'),(3,'author1','$P$Bbne3A.C/AMxvGb6Jz.JBq0CaRukZ1.','author1','author1@pressbridge.test','','2025-12-31 10:03:00','',0,'Author One'),(4,'subscriber1','$P$Bh4PGCvXma3h1Ig6x9sbfs..O6nzWd.','subscriber1','subscriber1@pressbridge.test','','2025-12-31 10:04:00','',0,'Subscriber One'),(5,'multi','$P$BRS2Gf0R5sR7RKD285CG.zBeiOu5oN0','multi','multi@pressbridge.test','','2025-12-31 10:05:00','',0,'Multi Role'),(6,'pbcaps','$P$BhB2BMR9qET7qNh/d7Y9UH.IByWYU2.','pbcaps','pbcaps@pressbridge.test','','2025-12-31 10:06:00','',0,'pbcaps'),(7,'pbcustom','$P$Bq31vxUM1LEUfl2Enc9AGo2114WJq10','pbcustom','pbcustom@pressbridge.test','','2025-12-31 10:07:00','',0,'pbcustom'),(8,'pbgone','$P$Bbn0bhRyXTQi.R4ujuemW2hvGPhunB.','pbgone','pbgone@pressbridge.test','','2025-12-31 10:08:00','',0,'pbgone'),(9,'pbassign','$P$BDvoLAOtpqm.kODdbn3kRpmuz0VMCA1','pbassign','pbassign@pressbridge.test','','2025-12-31 10:09:00','',0,'pbassign'),(10,'pbassign_twin','$P$BVJsugF4yFBQweOBhuP2V5dkPe4oYy0','pbassign_twin','pbassign_twin@pressbridge.test','','2025-12-31 10:10:00','',0,'pbassign_twin'),(11,'pbremove','$P$B9oCLlCL7zIZe7v3zldy8NY7pz7CAZ/','pbremove','pbremove@pressbridge.test','','2025-12-31 10:11:00','',0,'pbremove'),(12,'pbremove_twin','$P$BL8HoP988C2Aqdne9Sfd/9bEiWu7XG1','pbremove_twin','pbremove_twin@pressbridge.test','','2025-12-31 10:12:00','',0,'pbremove_twin'),(13,'pblevel','$P$BvVnd6wnP6OkrnsEb4ilychha7bz1f.','pblevel','pblevel@pressbridge.test','','2025-12-31 10:13:00','',0,'pblevel'),(14,'pblevel_twin','$P$BipNImtRAgSCICxBd95OxyVz25cvSq0','pblevel_twin','pblevel_twin@pressbridge.test','','2025-12-31 10:14:00','',0,'pblevel_twin'),(15,'pbsiteadmin','$P$B3FKzv0.wnpoZp.ZzT3leisiWrP2ij0','pbsiteadmin','pbsiteadmin@pressbridge.test','','2025-12-31 10:15:00','',0,'pbsiteadmin'),(16,'customer1','$P$BaA/Ca8UlBDipI5y82YgoqZSyx2TC8.','customer1','customer1@pressbridge.test','','2025-12-31 10:16:00','',0,'Customer One');
/*!40000 ALTER TABLE `wp_users` ENABLE KEYS */;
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
  KEY `timestamp` (`timestamp`),
  CONSTRAINT `fk_wp_wc_download_log_permission_id` FOREIGN KEY (`permission_id`) REFERENCES `wp_woocommerce_downloadable_product_permissions` (`permission_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_download_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_wc_download_log` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_wc_product_meta_lookup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_wc_product_meta_lookup` (
  `product_id` bigint(20) NOT NULL,
  `sku` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `virtual` tinyint(1) DEFAULT '0',
  `downloadable` tinyint(1) DEFAULT '0',
  `min_price` decimal(10,2) DEFAULT NULL,
  `max_price` decimal(10,2) DEFAULT NULL,
  `onsale` tinyint(1) DEFAULT '0',
  `stock_quantity` double DEFAULT NULL,
  `stock_status` varchar(100) COLLATE utf8mb4_unicode_520_ci DEFAULT 'instock',
  `rating_count` bigint(20) DEFAULT '0',
  `average_rating` decimal(3,2) DEFAULT '0.00',
  `total_sales` bigint(20) DEFAULT '0',
  PRIMARY KEY (`product_id`),
  KEY `virtual` (`virtual`),
  KEY `downloadable` (`downloadable`),
  KEY `stock_status` (`stock_status`),
  KEY `stock_quantity` (`stock_quantity`),
  KEY `onsale` (`onsale`),
  KEY `min_max_price` (`min_price`,`max_price`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_wc_product_meta_lookup` DISABLE KEYS */;
INSERT INTO `wp_wc_product_meta_lookup` VALUES (31,'PB-SIMPLE',0,0,15.00,15.00,1,48,'instock',0,0.00,2),(32,'PB-VARIABLE',0,0,25.00,27.00,0,NULL,'instock',0,0.00,2),(33,'PB-VARIABLE-RED',0,0,25.00,25.00,0,9,'instock',0,0.00,0),(34,'PB-VARIABLE-BLUE',0,0,27.00,27.00,0,4,'instock',0,0.00,0),(35,'PB-CHILD-1',0,0,10.00,10.00,0,NULL,'instock',0,0.00,1),(36,'PB-CHILD-2',0,0,12.00,12.00,0,NULL,'instock',0,0.00,0),(37,'PB-GROUPED',0,0,10.00,12.00,0,NULL,'instock',0,0.00,0),(38,'PB-EXTERNAL',0,0,30.00,30.00,0,NULL,'instock',0,0.00,0),(39,'PB-OOS',0,0,8.00,8.00,0,0,'outofstock',0,0.00,0),(45,'',0,0,5.00,5.00,0,NULL,'instock',0,0.00,0);
/*!40000 ALTER TABLE `wp_wc_product_meta_lookup` ENABLE KEYS */;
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
  KEY `user_order_remaining_expires` (`user_id`,`order_id`,`downloads_remaining`,`access_expires`)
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
) ENGINE=InnoDB AUTO_INCREMENT=64 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_woocommerce_order_itemmeta` DISABLE KEYS */;
INSERT INTO `wp_woocommerce_order_itemmeta` VALUES (1,1,'_product_id','31'),(2,1,'_variation_id','0'),(3,1,'_qty','2'),(4,1,'_tax_class',''),(5,1,'_line_subtotal','30'),(6,1,'_line_subtotal_tax','0'),(7,1,'_line_total','27'),(8,1,'_line_tax','0'),(9,1,'_line_tax_data','a:2:{s:5:\"total\";a:0:{}s:8:\"subtotal\";a:0:{}}'),(10,2,'_product_id','32'),(11,2,'_variation_id','33'),(12,2,'_qty','1'),(13,2,'_tax_class',''),(14,2,'_line_subtotal','25'),(15,2,'_line_subtotal_tax','0'),(16,2,'_line_total','22.5'),(17,2,'_line_tax','0'),(18,2,'_line_tax_data','a:2:{s:5:\"total\";a:0:{}s:8:\"subtotal\";a:0:{}}'),(19,2,'pa_color','red'),(20,3,'method_id','flat_rate'),(21,3,'instance_id',''),(22,3,'cost','5.00'),(23,3,'total_tax','0'),(24,3,'taxes','a:1:{s:5:\"total\";a:0:{}}'),(25,4,'_fee_amount','2.50'),(26,4,'_tax_class',''),(27,4,'_tax_status','none'),(28,4,'_line_total','2.50'),(29,4,'_line_tax','0'),(30,4,'_line_tax_data','a:1:{s:5:\"total\";a:0:{}}'),(31,5,'discount_amount','5.5'),(32,5,'discount_amount_tax','0'),(33,1,'_reduced_stock','2'),(34,2,'_reduced_stock','1'),(35,6,'_product_id','35'),(36,6,'_variation_id','0'),(37,6,'_qty','1'),(38,6,'_tax_class',''),(39,6,'_line_subtotal','10'),(40,6,'_line_subtotal_tax','0'),(41,6,'_line_total','10'),(42,6,'_line_tax','0'),(43,6,'_line_tax_data','a:2:{s:8:\"subtotal\";a:0:{}s:5:\"total\";a:0:{}}'),(44,7,'_product_id','32'),(45,7,'_variation_id','34'),(46,7,'_qty','1'),(47,7,'_tax_class',''),(48,7,'_line_subtotal','27'),(49,7,'_line_subtotal_tax','0'),(50,7,'_line_total','27'),(51,7,'_line_tax','0'),(52,7,'_line_tax_data','a:2:{s:8:\"subtotal\";a:0:{}s:5:\"total\";a:0:{}}'),(53,7,'pa_color','blue'),(54,7,'_reduced_stock','1'),(55,8,'_product_id','36'),(56,8,'_variation_id','0'),(57,8,'_qty','3'),(58,8,'_tax_class',''),(59,8,'_line_subtotal','36'),(60,8,'_line_subtotal_tax','0'),(61,8,'_line_total','36'),(62,8,'_line_tax','0'),(63,8,'_line_tax_data','a:2:{s:8:\"subtotal\";a:0:{}s:5:\"total\";a:0:{}}');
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
  UNIQUE KEY `session_key` (`session_key`)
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
  KEY `location_id` (`location_id`),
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
  PRIMARY KEY (`instance_id`)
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
  PRIMARY KEY (`zone_id`)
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

