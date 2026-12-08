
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
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`meta_id`),
  KEY `comment_id` (`comment_id`),
  KEY `meta_key` (`meta_key`(191))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_commentmeta` DISABLE KEYS */;
INSERT INTO `wp_commentmeta` VALUES (1,2,'pb_comment_note','pb comment meta value');
/*!40000 ALTER TABLE `wp_commentmeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_comments` (
  `comment_ID` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `comment_post_ID` bigint(20) unsigned NOT NULL DEFAULT '0',
  `comment_author` tinytext COLLATE utf8mb4_unicode_ci NOT NULL,
  `comment_author_email` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `comment_author_url` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `comment_author_IP` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `comment_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `comment_date_gmt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `comment_content` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `comment_karma` int(11) NOT NULL DEFAULT '0',
  `comment_approved` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1',
  `comment_agent` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `comment_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `comment_parent` bigint(20) unsigned NOT NULL DEFAULT '0',
  `user_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`comment_ID`),
  KEY `comment_post_ID` (`comment_post_ID`),
  KEY `comment_approved_date_gmt` (`comment_approved`,`comment_date_gmt`),
  KEY `comment_date_gmt` (`comment_date_gmt`),
  KEY `comment_parent` (`comment_parent`),
  KEY `comment_author_email` (`comment_author_email`(10))
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_comments` DISABLE KEYS */;
INSERT INTO `wp_comments` VALUES (2,3,'subscriber1','subscriber1@pressbridge.test','','127.0.0.1','2026-01-02 10:02:00','2026-01-02 10:02:00','An approved comment.',0,'1','pressbridge-fixture','',0,4),(3,3,'editor1','editor1@pressbridge.test','','127.0.0.1','2026-01-02 10:03:00','2026-01-02 10:03:00','An approved reply.',0,'1','pressbridge-fixture','',2,2),(4,3,'subscriber1','subscriber1@pressbridge.test','','127.0.0.1','2026-01-02 10:04:00','2026-01-02 10:04:00','A comment waiting for moderation.',0,'0','pressbridge-fixture','',0,4),(5,3,'PB Visitor','visitor@pressbridge.test','','127.0.0.1','2026-01-02 10:05:00','2026-01-02 10:05:00','A comment marked as spam.',0,'spam','pressbridge-fixture','',0,0),(6,27,'PB Guest','guest@pressbridge.test','','','2026-01-02 10:06:00','2026-01-02 10:06:00','PB evidence comment',0,'1','','',0,0),(7,27,'Editor One','editor1@pressbridge.test','','','2026-01-02 10:07:00','2026-01-02 10:07:00','PB evidence reply',0,'1','','',6,2),(8,27,'PB Pending','pending@pressbridge.test','','','2026-01-02 10:08:00','2026-01-02 10:08:00','PB pending comment',0,'0','','',0,0),(9,27,'PB Ping','','https://example.com/ping','','2026-01-02 10:09:00','2026-01-02 10:09:00','PB pingback',0,'1','','pingback',0,0),(10,27,'PB Note','','','','2026-01-02 10:10:00','2026-01-02 10:10:00','PB note',0,'1','','note',0,0);
/*!40000 ALTER TABLE `wp_comments` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_links` (
  `link_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `link_url` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `link_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `link_image` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `link_target` varchar(25) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `link_description` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `link_visible` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Y',
  `link_owner` bigint(20) unsigned NOT NULL DEFAULT '1',
  `link_rating` int(11) NOT NULL DEFAULT '0',
  `link_updated` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `link_rel` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `link_notes` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `link_rss` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`link_id`),
  KEY `link_visible` (`link_visible`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_links` DISABLE KEYS */;
/*!40000 ALTER TABLE `wp_links` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_options`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_options` (
  `option_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `option_name` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `option_value` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `autoload` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'yes',
  PRIMARY KEY (`option_id`),
  UNIQUE KEY `option_name` (`option_name`)
) ENGINE=InnoDB AUTO_INCREMENT=125 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_options` DISABLE KEYS */;
INSERT INTO `wp_options` VALUES (1,'siteurl','http://pressbridge.test','yes'),(2,'home','http://pressbridge.test','yes'),(3,'blogname','PressBridge Fixture','yes'),(4,'blogdescription','Just another WordPress site','yes'),(5,'users_can_register','0','yes'),(6,'admin_email','admin@pressbridge.test','yes'),(7,'start_of_week','1','yes'),(8,'use_balanceTags','0','yes'),(9,'use_smilies','1','yes'),(10,'require_name_email','1','yes'),(11,'comments_notify','1','yes'),(12,'posts_per_rss','10','yes'),(13,'rss_use_excerpt','0','yes'),(14,'mailserver_url','mail.example.com','yes'),(15,'mailserver_login','login@example.com','yes'),(16,'mailserver_pass','password','yes'),(17,'mailserver_port','110','yes'),(18,'default_category','1','yes'),(19,'default_comment_status','open','yes'),(20,'default_ping_status','open','yes'),(21,'default_pingback_flag','1','yes'),(22,'posts_per_page','10','yes'),(23,'date_format','F j, Y','yes'),(24,'time_format','g:i a','yes'),(25,'links_updated_date_format','F j, Y g:i a','yes'),(26,'comment_moderation','0','yes'),(27,'moderation_notify','1','yes'),(28,'permalink_structure','','yes'),(29,'hack_file','0','yes'),(30,'blog_charset','UTF-8','yes'),(31,'moderation_keys','','no'),(32,'active_plugins','a:0:{}','yes'),(33,'category_base','','yes'),(34,'ping_sites','http://rpc.pingomatic.com/','yes'),(35,'comment_max_links','2','yes'),(36,'gmt_offset','0','yes'),(37,'default_email_category','1','yes'),(38,'recently_edited','','no'),(39,'template','twentysixteen','yes'),(40,'stylesheet','twentysixteen','yes'),(41,'comment_whitelist','1','yes'),(42,'blacklist_keys','','no'),(43,'comment_registration','0','yes'),(44,'html_type','text/html','yes'),(45,'use_trackback','0','yes'),(46,'default_role','subscriber','yes'),(47,'db_version','35700','yes'),(48,'uploads_use_yearmonth_folders','0','yes'),(49,'upload_path','','yes'),(50,'blog_public','1','yes'),(51,'default_link_category','2','yes'),(52,'show_on_front','posts','yes'),(53,'tag_base','','yes'),(54,'show_avatars','1','yes'),(55,'avatar_rating','G','yes'),(56,'upload_url_path','','yes'),(57,'thumbnail_size_w','150','yes'),(58,'thumbnail_size_h','150','yes'),(59,'thumbnail_crop','1','yes'),(60,'medium_size_w','300','yes'),(61,'medium_size_h','300','yes'),(62,'avatar_default','mystery','yes'),(63,'large_size_w','1024','yes'),(64,'large_size_h','1024','yes'),(65,'image_default_link_type','none','yes'),(66,'image_default_size','','yes'),(67,'image_default_align','','yes'),(68,'close_comments_for_old_posts','0','yes'),(69,'close_comments_days_old','14','yes'),(70,'thread_comments','1','yes'),(71,'thread_comments_depth','5','yes'),(72,'page_comments','0','yes'),(73,'comments_per_page','50','yes'),(74,'default_comments_page','newest','yes'),(75,'comment_order','asc','yes'),(76,'sticky_posts','a:1:{i:0;i:5;}','yes'),(77,'widget_categories','a:2:{i:2;a:4:{s:5:\"title\";s:0:\"\";s:5:\"count\";i:0;s:12:\"hierarchical\";i:0;s:8:\"dropdown\";i:0;}s:12:\"_multiwidget\";i:1;}','yes'),(78,'widget_text','a:0:{}','yes'),(79,'widget_rss','a:0:{}','yes'),(80,'uninstall_plugins','a:0:{}','no'),(81,'timezone_string','','yes'),(82,'page_for_posts','0','yes'),(83,'page_on_front','0','yes'),(84,'default_post_format','0','yes'),(85,'link_manager_enabled','0','yes'),(86,'finished_splitting_shared_terms','1','yes'),(87,'site_icon','0','yes'),(88,'medium_large_size_w','768','yes'),(89,'medium_large_size_h','0','yes'),(90,'initial_db_version','35700','yes'),(91,'wp_user_roles','a:6:{s:13:\"administrator\";a:2:{s:4:\"name\";s:13:\"Administrator\";s:12:\"capabilities\";a:61:{s:13:\"switch_themes\";b:1;s:11:\"edit_themes\";b:1;s:16:\"activate_plugins\";b:1;s:12:\"edit_plugins\";b:1;s:10:\"edit_users\";b:1;s:10:\"edit_files\";b:1;s:14:\"manage_options\";b:1;s:17:\"moderate_comments\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:12:\"upload_files\";b:1;s:6:\"import\";b:1;s:15:\"unfiltered_html\";b:1;s:10:\"edit_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:10:\"edit_pages\";b:1;s:4:\"read\";b:1;s:8:\"level_10\";b:1;s:7:\"level_9\";b:1;s:7:\"level_8\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:17:\"edit_others_pages\";b:1;s:20:\"edit_published_pages\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_pages\";b:1;s:19:\"delete_others_pages\";b:1;s:22:\"delete_published_pages\";b:1;s:12:\"delete_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:22:\"delete_published_posts\";b:1;s:20:\"delete_private_posts\";b:1;s:18:\"edit_private_posts\";b:1;s:18:\"read_private_posts\";b:1;s:20:\"delete_private_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"read_private_pages\";b:1;s:12:\"delete_users\";b:1;s:12:\"create_users\";b:1;s:17:\"unfiltered_upload\";b:1;s:14:\"edit_dashboard\";b:1;s:14:\"update_plugins\";b:1;s:14:\"delete_plugins\";b:1;s:15:\"install_plugins\";b:1;s:13:\"update_themes\";b:1;s:14:\"install_themes\";b:1;s:11:\"update_core\";b:1;s:10:\"list_users\";b:1;s:12:\"remove_users\";b:1;s:13:\"promote_users\";b:1;s:18:\"edit_theme_options\";b:1;s:13:\"delete_themes\";b:1;s:6:\"export\";b:1;}}s:6:\"editor\";a:2:{s:4:\"name\";s:6:\"Editor\";s:12:\"capabilities\";a:34:{s:17:\"moderate_comments\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:12:\"upload_files\";b:1;s:15:\"unfiltered_html\";b:1;s:10:\"edit_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:10:\"edit_pages\";b:1;s:4:\"read\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:17:\"edit_others_pages\";b:1;s:20:\"edit_published_pages\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_pages\";b:1;s:19:\"delete_others_pages\";b:1;s:22:\"delete_published_pages\";b:1;s:12:\"delete_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:22:\"delete_published_posts\";b:1;s:20:\"delete_private_posts\";b:1;s:18:\"edit_private_posts\";b:1;s:18:\"read_private_posts\";b:1;s:20:\"delete_private_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"read_private_pages\";b:1;}}s:6:\"author\";a:2:{s:4:\"name\";s:6:\"Author\";s:12:\"capabilities\";a:10:{s:12:\"upload_files\";b:1;s:10:\"edit_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:4:\"read\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:12:\"delete_posts\";b:1;s:22:\"delete_published_posts\";b:1;}}s:11:\"contributor\";a:2:{s:4:\"name\";s:11:\"Contributor\";s:12:\"capabilities\";a:5:{s:10:\"edit_posts\";b:1;s:4:\"read\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:12:\"delete_posts\";b:1;}}s:10:\"subscriber\";a:2:{s:4:\"name\";s:10:\"Subscriber\";s:12:\"capabilities\";a:2:{s:4:\"read\";b:1;s:7:\"level_0\";b:1;}}s:7:\"pb_role\";a:2:{s:4:\"name\";s:7:\"PB Role\";s:12:\"capabilities\";a:3:{s:4:\"read\";b:1;s:11:\"pb_role_cap\";b:1;s:7:\"level_3\";b:1;}}}','yes'),(92,'widget_search','a:2:{i:2;a:1:{s:5:\"title\";s:0:\"\";}s:12:\"_multiwidget\";i:1;}','yes'),(93,'widget_recent-posts','a:2:{i:2;a:2:{s:5:\"title\";s:0:\"\";s:6:\"number\";i:5;}s:12:\"_multiwidget\";i:1;}','yes'),(94,'widget_recent-comments','a:2:{i:2;a:2:{s:5:\"title\";s:0:\"\";s:6:\"number\";i:5;}s:12:\"_multiwidget\";i:1;}','yes'),(95,'widget_archives','a:2:{i:2;a:3:{s:5:\"title\";s:0:\"\";s:5:\"count\";i:0;s:8:\"dropdown\";i:0;}s:12:\"_multiwidget\";i:1;}','yes'),(96,'widget_meta','a:2:{i:2;a:1:{s:5:\"title\";s:0:\"\";}s:12:\"_multiwidget\";i:1;}','yes'),(97,'sidebars_widgets','a:3:{s:19:\"wp_inactive_widgets\";a:0:{}s:9:\"sidebar-1\";a:6:{i:0;s:8:\"search-2\";i:1;s:14:\"recent-posts-2\";i:2;s:17:\"recent-comments-2\";i:3;s:10:\"archives-2\";i:4;s:12:\"categories-2\";i:5;s:6:\"meta-2\";}s:13:\"array_version\";i:3;}','yes'),(100,'widget_pages','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(101,'widget_calendar','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(102,'widget_tag_cloud','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(103,'widget_nav_menu','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(104,'cron','a:1:{s:7:\"version\";i:2;}','yes'),(109,'genre_children','a:1:{i:7;a:1:{i:0;i:8;}}','yes'),(110,'pb_scalar_option','pb option value','yes'),(111,'pb_array_option','a:3:{s:7:\"enabled\";b:1;s:5:\"items\";a:2:{i:0;s:3:\"one\";i:1;s:3:\"two\";}s:5:\"count\";i:3;}','yes'),(117,'pb_term_evidence','a:5:{s:28:\"PB Arts & Crafts <b>bold</b>\";i:11;s:15:\"PB Email @ Work\";i:12;s:9:\"PB خبر\";i:13;s:15:\"PB Café Crème\";i:14;s:16:\"PB \"Quoted\" Name\";i:15;}','yes'),(119,'category_children','a:2:{i:2;a:1:{i:0;i:3;}i:18;a:1:{i:0;i:19;}}','yes'),(120,'pb_tree_evidence','a:2:{s:6:\"parent\";i:18;s:5:\"child\";i:19;}','yes'),(121,'pb_cap_evidence','a:15:{s:5:\"admin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:1;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:1;s:12:\"edit_plugins\";b:1;s:11:\"edit_themes\";b:1;s:15:\"install_plugins\";b:1;s:11:\"update_core\";b:1;s:10:\"edit_users\";b:1;s:12:\"create_users\";b:1;s:12:\"delete_users\";b:1;s:7:\"level_8\";b:1;s:8:\"level_10\";b:1;}s:7:\"editor1\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:1;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:7:\"author1\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:11:\"subscriber1\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:5:\"multi\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:1;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:6:\"pbcaps\";a:26:{s:4:\"read\";b:0;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:1;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:8:\"pbcustom\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:1;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:1;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:6:\"pbgone\";a:26:{s:4:\"read\";b:0;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:1;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:8:\"pbassign\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:13:\"pbassign_twin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:8:\"pbremove\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:13:\"pbremove_twin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:1;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:7:\"pblevel\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:1;s:8:\"level_10\";b:0;}s:12:\"pblevel_twin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:1;s:8:\"level_10\";b:0;}s:11:\"pbsiteadmin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:1;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:1;s:12:\"edit_plugins\";b:1;s:11:\"edit_themes\";b:1;s:15:\"install_plugins\";b:1;s:11:\"update_core\";b:1;s:10:\"edit_users\";b:1;s:12:\"create_users\";b:1;s:12:\"delete_users\";b:1;s:7:\"level_8\";b:1;s:8:\"level_10\";b:1;}}','yes'),(122,'pb_user_ids','a:10:{s:6:\"pbcaps\";i:6;s:8:\"pbcustom\";i:7;s:6:\"pbgone\";i:8;s:8:\"pbassign\";i:9;s:13:\"pbassign_twin\";i:10;s:8:\"pbremove\";i:11;s:13:\"pbremove_twin\";i:12;s:7:\"pblevel\";i:13;s:12:\"pblevel_twin\";i:14;s:11:\"pbsiteadmin\";i:15;}','yes'),(123,'pb_comment_evidence','a:5:{s:4:\"post\";i:27;s:4:\"twin\";i:28;s:3:\"ids\";a:5:{s:5:\"guest\";i:6;s:5:\"reply\";i:7;s:7:\"pending\";i:8;s:8:\"pingback\";i:9;s:4:\"note\";i:10;}s:5:\"count\";i:4;s:6:\"stored\";i:4;}','yes');
/*!40000 ALTER TABLE `wp_options` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_postmeta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_postmeta` (
  `meta_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `post_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`meta_id`),
  KEY `post_id` (`post_id`),
  KEY `meta_key` (`meta_key`(191))
) ENGINE=InnoDB AUTO_INCREMENT=73 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_postmeta` DISABLE KEYS */;
INSERT INTO `wp_postmeta` VALUES (2,3,'_pingme','1'),(3,3,'_encloseme','1'),(4,3,'pb_scalar','pb post meta value'),(5,3,'pb_array','a:2:{s:4:\"size\";s:5:\"large\";s:5:\"flags\";a:3:{i:0;i:1;i:1;i:2;i:2;i:3;}}'),(6,3,'pb_multi','first'),(7,3,'pb_multi','second'),(8,4,'_wp_attached_file','pb-pixel.png'),(9,4,'_wp_attachment_metadata','a:5:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:12:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}}}'),(10,3,'_thumbnail_id','4'),(11,5,'_pingme','1'),(12,5,'_encloseme','1'),(13,6,'_pingme','1'),(14,6,'_encloseme','1'),(15,6,'_pingme','1'),(16,6,'_encloseme','1'),(17,8,'_pingme','1'),(18,8,'_encloseme','1'),(19,9,'_pingme','1'),(20,9,'_encloseme','1'),(21,13,'_pingme','1'),(22,13,'_encloseme','1'),(23,13,'_wp_trash_meta_status','publish'),(24,13,'_wp_trash_meta_time','1767261600'),(25,20,'_menu_item_type','post_type'),(26,20,'_menu_item_menu_item_parent','0'),(27,20,'_menu_item_object_id','15'),(28,20,'_menu_item_object','page'),(29,20,'_menu_item_target',''),(30,20,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(31,20,'_menu_item_xfn',''),(32,20,'_menu_item_url',''),(33,21,'_menu_item_type','post_type'),(34,21,'_menu_item_menu_item_parent','20'),(35,21,'_menu_item_object_id','5'),(36,21,'_menu_item_object','post'),(37,21,'_menu_item_target',''),(38,21,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(39,21,'_menu_item_xfn',''),(40,21,'_menu_item_url',''),(41,22,'_menu_item_type','taxonomy'),(42,22,'_menu_item_menu_item_parent','0'),(43,22,'_menu_item_object_id','2'),(44,22,'_menu_item_object','category'),(45,22,'_menu_item_target',''),(46,22,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(47,22,'_menu_item_xfn',''),(48,22,'_menu_item_url',''),(49,23,'_menu_item_type','custom'),(50,23,'_menu_item_menu_item_parent','0'),(51,23,'_menu_item_object_id','23'),(52,23,'_menu_item_object','custom'),(53,23,'_menu_item_target',''),(54,23,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(55,23,'_menu_item_xfn',''),(56,23,'_menu_item_url','https://example.com/pressbridge'),(57,24,'_wp_attached_file','pb-pixel.png'),(58,24,'_wp_attachment_metadata','a:5:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:12:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}}}'),(59,25,'_wp_attached_file','pb-pixel.png'),(60,25,'_wp_attachment_metadata','a:5:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:12:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}}}'),(61,26,'_menu_item_type','custom'),(62,26,'_menu_item_menu_item_parent','0'),(63,26,'_menu_item_object_id','26'),(64,26,'_menu_item_object','custom'),(65,26,'_menu_item_target',''),(66,26,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(67,26,'_menu_item_xfn',''),(68,26,'_menu_item_url','https://example.com/pressbridge-draft'),(69,27,'_pingme','1'),(70,27,'_encloseme','1'),(71,28,'_pingme','1'),(72,28,'_encloseme','1');
/*!40000 ALTER TABLE `wp_postmeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_posts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_posts` (
  `ID` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `post_author` bigint(20) unsigned NOT NULL DEFAULT '0',
  `post_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `post_date_gmt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `post_content` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `post_title` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `post_excerpt` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `post_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'publish',
  `comment_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `ping_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `post_password` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `post_name` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `to_ping` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `pinged` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `post_modified` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `post_modified_gmt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `post_content_filtered` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `post_parent` bigint(20) unsigned NOT NULL DEFAULT '0',
  `guid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `menu_order` int(11) NOT NULL DEFAULT '0',
  `post_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'post',
  `post_mime_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `comment_count` bigint(20) NOT NULL DEFAULT '0',
  PRIMARY KEY (`ID`),
  KEY `post_name` (`post_name`(191)),
  KEY `type_status_date` (`post_type`,`post_status`,`post_date`,`ID`),
  KEY `post_parent` (`post_parent`),
  KEY `post_author` (`post_author`)
) ENGINE=InnoDB AUTO_INCREMENT=29 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_posts` DISABLE KEYS */;
INSERT INTO `wp_posts` VALUES (3,2,'2026-01-01 10:03:00','2026-01-01 10:03:00','<p>A post with a featured image, meta and comments.</p>','PB Featured Post','','publish','open','closed','','pb-post-featured','','','2026-01-01 10:03:00','2026-01-01 10:03:00','',0,'http://pressbridge.test/?p=3',0,'post','',2),(4,2,'2026-01-01 10:04:00','2026-01-01 10:04:00','','PB Pixel','','inherit','open','closed','','pb-pixel','','','2026-01-01 10:04:00','2026-01-01 10:04:00','',3,'http://pressbridge.test/?attachment_id=4',0,'attachment','image/png',0),(5,2,'2026-01-01 10:05:00','2026-01-01 10:05:00','<p>This post is sticky.</p>','PB Sticky Post','','publish','open','closed','','pb-post-sticky','','','2026-01-01 10:05:00','2026-01-01 10:05:00','',0,'http://pressbridge.test/?p=5',0,'post','',0),(6,2,'2026-01-01 10:06:00','2026-01-01 10:06:00','<p>Second version of the text.</p>','PB Revised Post','','publish','open','closed','','pb-post-revised','','','2026-01-01 10:06:00','2026-01-01 10:06:00','',0,'http://pressbridge.test/?p=6',0,'post','',0),(7,1,'2026-01-01 10:07:00','2026-01-01 10:07:00','<p>Second version of the text.</p>','PB Revised Post','','inherit','closed','closed','','6-revision-v1','','','2026-01-01 10:07:00','2026-01-01 10:07:00','',6,'http://pressbridge.test/?p=7',0,'revision','',0),(8,2,'2026-01-01 10:08:00','2026-01-01 10:08:00','<p>Text before the shortcodes.</p>\n\n[gallery ids=\"4\"]\n\n[pb_note type=\"info\"]A note inside a shortcode.[/pb_note]','PB Shortcode Post','','publish','open','closed','','pb-post-shortcodes','','','2026-01-01 10:08:00','2026-01-01 10:08:00','',0,'http://pressbridge.test/?p=8',0,'post','',0),(9,2,'2026-01-01 10:09:00','2026-01-01 10:09:00','<p>Classic content: this WordPress version has no blocks.</p>','PB Block Post','','publish','open','closed','','pb-post-blocks','','','2026-01-01 10:09:00','2026-01-01 10:09:00','',0,'http://pressbridge.test/?p=9',0,'post','',0),(10,2,'2026-01-01 10:10:00','2026-01-01 10:10:00','<p>A draft.</p>','PB Draft Post','','draft','open','closed','','pb-draft-post','','','2026-01-01 10:10:00','2026-01-01 10:10:00','',0,'http://pressbridge.test/?p=10',0,'post','',0),(11,2,'2036-01-01 10:00:00','2036-01-01 10:00:00','<p>A scheduled post.</p>','PB Future Post','','future','open','closed','','pb-future-post','','','2036-01-01 10:00:00','2036-01-01 10:00:00','',0,'http://pressbridge.test/?p=11',0,'post','',0),(12,2,'2026-01-01 10:12:00','2026-01-01 10:12:00','<p>A private post.</p>','PB Private Post','','private','open','closed','','pb-private-post','','','2026-01-01 10:12:00','2026-01-01 10:12:00','',0,'http://pressbridge.test/?p=12',0,'post','',0),(13,2,'2026-01-01 10:13:00','2026-01-01 10:13:00','<p>A post in the trash.</p>','PB Trashed Post','','trash','open','closed','','pb-trashed-post','','','2026-01-01 10:13:00','2026-01-01 10:13:00','',0,'http://pressbridge.test/?p=13',0,'post','',0),(14,1,'2026-01-01 10:14:00','2026-01-01 10:14:00','<p>A post in the trash.</p>','PB Trashed Post','','inherit','closed','closed','','13-revision-v1','','','2026-01-01 10:14:00','2026-01-01 10:14:00','',13,'http://pressbridge.test/?p=14',0,'revision','',0),(15,1,'2026-01-01 10:15:00','2026-01-01 10:15:00','<p>A parent page.</p>','PB Parent Page','','publish','closed','closed','','pb-parent-page','','','2026-01-01 10:15:00','2026-01-01 10:15:00','',0,'http://pressbridge.test/?page_id=15',0,'page','',0),(16,1,'2026-01-01 10:16:00','2026-01-01 10:16:00','<p>A child page.</p>','PB Child Page','','publish','closed','closed','','pb-child-page','','','2026-01-01 10:16:00','2026-01-01 10:16:00','',15,'http://pressbridge.test/?page_id=16',0,'page','',0),(17,3,'2026-01-01 10:17:00','2026-01-01 10:17:00','<p>A book entry.</p>','PB Book One','','publish','closed','closed','','pb-book-one','','','2026-01-01 10:17:00','2026-01-01 10:17:00','',0,'http://pressbridge.test/?book=pb-book-one',0,'book','',0),(18,3,'2026-01-01 10:18:00','2026-01-01 10:18:00','<p>A book entry.</p>','PB Book Two','','publish','closed','closed','','pb-book-two','','','2026-01-01 10:18:00','2026-01-01 10:18:00','',0,'http://pressbridge.test/?book=pb-book-two',0,'book','',0),(19,3,'2026-01-01 10:19:00','2026-01-01 10:19:00','<p>A book entry.</p>','PB Book Three','','publish','closed','closed','','pb-book-three','','','2026-01-01 10:19:00','2026-01-01 10:19:00','',0,'http://pressbridge.test/?book=pb-book-three',0,'book','',0),(20,1,'2026-01-01 10:20:00','2026-01-01 10:20:00',' ','','','publish','closed','closed','','20','','','2026-01-01 10:20:00','2026-01-01 10:20:00','',0,'http://pressbridge.test/?p=20',1,'nav_menu_item','',0),(21,1,'2026-01-01 10:21:00','2026-01-01 10:21:00',' ','','','publish','closed','closed','','21','','','2026-01-01 10:21:00','2026-01-01 10:21:00','',0,'http://pressbridge.test/?p=21',2,'nav_menu_item','',0),(22,1,'2026-01-01 10:22:00','2026-01-01 10:22:00',' ','','','publish','closed','closed','','22','','','2026-01-01 10:22:00','2026-01-01 10:22:00','',0,'http://pressbridge.test/?p=22',3,'nav_menu_item','',0),(23,1,'2026-01-01 10:23:00','2026-01-01 10:23:00','','PB Link','','publish','closed','closed','','pb-link','','','2026-01-01 10:23:00','2026-01-01 10:23:00','',0,'http://pressbridge.test/?p=23',4,'nav_menu_item','',0),(24,2,'2026-01-01 10:24:00','2026-01-01 10:24:00','','PB Media Published','','inherit','open','closed','','pb-media-published','','','2026-01-01 10:24:00','2026-01-01 10:24:00','',5,'http://pressbridge.test/?attachment_id=24',0,'attachment','image/png',0),(25,2,'2026-01-01 10:25:00','2026-01-01 10:25:00','','PB Media Draft','','inherit','open','closed','','pb-media-draft','','','2026-01-01 10:25:00','2026-01-01 10:25:00','',10,'http://pressbridge.test/?attachment_id=25',0,'attachment','image/png',0),(26,1,'2026-01-01 10:26:00','2026-01-01 10:26:00','','PB Draft Item','','draft','closed','closed','','','','','2026-01-01 10:26:00','2026-01-01 10:26:00','',0,'http://pressbridge.test/?p=26',5,'nav_menu_item','',0),(27,1,'2026-01-01 10:27:00','2026-01-01 10:27:00','<p>Comment evidence.</p>','PB Comment Evidence','','publish','open','closed','','pb-comment-evidence','','','2026-01-01 10:27:00','2026-01-01 10:27:00','',0,'http://pressbridge.test/?p=27',0,'post','',4),(28,1,'2026-01-01 10:28:00','2026-01-01 10:28:00','<p>Comment evidence twin.</p>','PB Comment Evidence Twin','','publish','open','closed','','pb-comment-evidence-twin','','','2026-01-01 10:28:00','2026-01-01 10:28:00','',0,'http://pressbridge.test/?p=28',0,'post','',0);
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_term_relationships` DISABLE KEYS */;
INSERT INTO `wp_term_relationships` VALUES (3,2,0),(3,4,0),(3,5,0),(5,3,0),(5,6,0),(6,1,0),(8,1,0),(9,1,0),(10,1,0),(11,1,0),(12,1,0),(13,1,0),(17,7,0),(18,8,0),(19,9,0),(20,10,0),(21,10,0),(22,10,0),(23,10,0),(24,16,0),(25,16,0),(26,10,0),(27,1,0),(28,1,0);
/*!40000 ALTER TABLE `wp_term_relationships` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_term_taxonomy`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_term_taxonomy` (
  `term_taxonomy_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `term_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `taxonomy` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `description` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `parent` bigint(20) unsigned NOT NULL DEFAULT '0',
  `count` bigint(20) NOT NULL DEFAULT '0',
  PRIMARY KEY (`term_taxonomy_id`),
  UNIQUE KEY `term_id_taxonomy` (`term_id`,`taxonomy`),
  KEY `taxonomy` (`taxonomy`)
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_term_taxonomy` DISABLE KEYS */;
INSERT INTO `wp_term_taxonomy` VALUES (1,1,'category','',0,5),(2,2,'category','',0,1),(3,3,'category','',2,1),(4,4,'post_tag','',0,1),(5,5,'post_tag','',0,1),(6,6,'post_tag','',0,1),(7,7,'genre','',0,1),(8,8,'genre','',7,1),(9,9,'genre','',0,1),(10,10,'nav_menu','',0,4),(11,11,'category','',0,0),(12,12,'category','',0,0),(13,13,'category','',0,0),(14,14,'category','',0,0),(15,15,'category','',0,0),(16,16,'post_tag','',0,0),(17,18,'category','',0,0),(18,19,'category','',18,0);
/*!40000 ALTER TABLE `wp_term_taxonomy` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_termmeta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_termmeta` (
  `meta_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `term_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`meta_id`),
  KEY `term_id` (`term_id`),
  KEY `meta_key` (`meta_key`(191))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_termmeta` DISABLE KEYS */;
INSERT INTO `wp_termmeta` VALUES (1,2,'pb_term_note','pb term meta value');
/*!40000 ALTER TABLE `wp_termmeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_terms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_terms` (
  `term_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `slug` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `term_group` bigint(10) NOT NULL DEFAULT '0',
  PRIMARY KEY (`term_id`),
  KEY `slug` (`slug`(191)),
  KEY `name` (`name`(191))
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_terms` DISABLE KEYS */;
INSERT INTO `wp_terms` VALUES (1,'Uncategorized','uncategorized',0),(2,'PB News','pb-news',0),(3,'PB Local News','pb-local-news',0),(4,'PB Tag One','pb-tag-one',0),(5,'PB Tag Two','pb-tag-two',0),(6,'PB Tag Three','pb-tag-three',0),(7,'PB Fiction','pb-fiction',0),(8,'PB Fantasy','pb-fantasy',0),(9,'PB Non-fiction','pb-non-fiction',0),(10,'Main','main',0),(11,'PB Arts &amp; Crafts bold','pb-arts-crafts-bold',0),(12,'PB Email @ Work','pb-email-work',0),(13,'PB خبر','pb-%d8%ae%d8%a8%d8%b1',0),(14,'PB Café Crème','pb-cafe-creme',0),(15,'PB \"Quoted\" Name','pb-quoted-name',0),(16,'PB Media Tag','pb-media-tag',0),(18,'PB Tree Parent','pb-tree-parent',0),(19,'PB Tree Child','pb-tree-child',0);
/*!40000 ALTER TABLE `wp_terms` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_usermeta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_usermeta` (
  `umeta_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`umeta_id`),
  KEY `user_id` (`user_id`),
  KEY `meta_key` (`meta_key`(191))
) ENGINE=InnoDB AUTO_INCREMENT=184 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_usermeta` DISABLE KEYS */;
INSERT INTO `wp_usermeta` VALUES (1,1,'nickname','admin'),(2,1,'first_name',''),(3,1,'last_name',''),(4,1,'description',''),(5,1,'rich_editing','true'),(6,1,'comment_shortcuts','false'),(7,1,'admin_color','fresh'),(8,1,'use_ssl','0'),(9,1,'show_admin_bar_front','true'),(10,1,'wp_capabilities','a:1:{s:13:\"administrator\";b:1;}'),(11,1,'wp_user_level','10'),(12,1,'dismissed_wp_pointers',''),(13,1,'show_welcome_panel','1'),(14,2,'nickname','editor1'),(15,2,'first_name','Ed'),(16,2,'last_name','One'),(17,2,'description','PB editor bio'),(18,2,'rich_editing','true'),(19,2,'comment_shortcuts','false'),(20,2,'admin_color','fresh'),(21,2,'use_ssl','0'),(22,2,'show_admin_bar_front','true'),(23,2,'wp_capabilities','a:1:{s:6:\"editor\";b:1;}'),(24,2,'wp_user_level','7'),(25,2,'dismissed_wp_pointers',''),(26,3,'nickname','author1'),(27,3,'first_name',''),(28,3,'last_name',''),(29,3,'description',''),(30,3,'rich_editing','true'),(31,3,'comment_shortcuts','false'),(32,3,'admin_color','fresh'),(33,3,'use_ssl','0'),(34,3,'show_admin_bar_front','true'),(35,3,'wp_capabilities','a:1:{s:6:\"author\";b:1;}'),(36,3,'wp_user_level','2'),(37,3,'dismissed_wp_pointers',''),(38,4,'nickname','subscriber1'),(39,4,'first_name',''),(40,4,'last_name',''),(41,4,'description',''),(42,4,'rich_editing','true'),(43,4,'comment_shortcuts','false'),(44,4,'admin_color','fresh'),(45,4,'use_ssl','0'),(46,4,'show_admin_bar_front','true'),(47,4,'wp_capabilities','a:1:{s:10:\"subscriber\";b:1;}'),(48,4,'wp_user_level','0'),(49,4,'dismissed_wp_pointers',''),(50,5,'nickname','multi'),(51,5,'first_name',''),(52,5,'last_name',''),(53,5,'description',''),(54,5,'rich_editing','true'),(55,5,'comment_shortcuts','false'),(56,5,'admin_color','fresh'),(57,5,'use_ssl','0'),(58,5,'show_admin_bar_front','true'),(59,5,'wp_capabilities','a:2:{s:6:\"editor\";b:1;s:6:\"author\";b:1;}'),(60,5,'wp_user_level','7'),(61,5,'dismissed_wp_pointers',''),(62,2,'pb_scalar','pb user meta value'),(63,2,'pb_array','a:2:{s:6:\"colour\";s:4:\"blue\";s:4:\"tags\";a:2:{i:0;s:3:\"one\";i:1;s:3:\"two\";}}'),(64,6,'nickname','pbcaps'),(65,6,'first_name',''),(66,6,'last_name',''),(67,6,'description',''),(68,6,'rich_editing','true'),(69,6,'comment_shortcuts','false'),(70,6,'admin_color','fresh'),(71,6,'use_ssl','0'),(72,6,'show_admin_bar_front','true'),(73,6,'wp_capabilities','a:3:{s:10:\"subscriber\";b:1;s:13:\"pb_custom_cap\";b:1;s:4:\"read\";b:0;}'),(74,6,'wp_user_level','0'),(75,6,'dismissed_wp_pointers',''),(76,7,'nickname','pbcustom'),(77,7,'first_name',''),(78,7,'last_name',''),(79,7,'description',''),(80,7,'rich_editing','true'),(81,7,'comment_shortcuts','false'),(82,7,'admin_color','fresh'),(83,7,'use_ssl','0'),(84,7,'show_admin_bar_front','true'),(85,7,'wp_capabilities','a:1:{s:7:\"pb_role\";b:1;}'),(86,7,'wp_user_level','3'),(87,7,'dismissed_wp_pointers',''),(88,8,'nickname','pbgone'),(89,8,'first_name',''),(90,8,'last_name',''),(91,8,'description',''),(92,8,'rich_editing','true'),(93,8,'comment_shortcuts','false'),(94,8,'admin_color','fresh'),(95,8,'use_ssl','0'),(96,8,'show_admin_bar_front','true'),(97,8,'wp_capabilities','a:1:{s:7:\"pb_gone\";b:1;}'),(98,8,'wp_user_level','0'),(99,8,'dismissed_wp_pointers',''),(100,9,'nickname','pbassign'),(101,9,'first_name',''),(102,9,'last_name',''),(103,9,'description',''),(104,9,'rich_editing','true'),(105,9,'comment_shortcuts','false'),(106,9,'admin_color','fresh'),(107,9,'use_ssl','0'),(108,9,'show_admin_bar_front','true'),(109,9,'wp_capabilities','a:2:{s:10:\"subscriber\";b:1;s:6:\"author\";b:1;}'),(110,9,'wp_user_level','2'),(111,9,'dismissed_wp_pointers',''),(112,10,'nickname','pbassign_twin'),(113,10,'first_name',''),(114,10,'last_name',''),(115,10,'description',''),(116,10,'rich_editing','true'),(117,10,'comment_shortcuts','false'),(118,10,'admin_color','fresh'),(119,10,'use_ssl','0'),(120,10,'show_admin_bar_front','true'),(121,10,'wp_capabilities','a:1:{s:10:\"subscriber\";b:1;}'),(122,10,'wp_user_level','0'),(123,10,'dismissed_wp_pointers',''),(124,11,'nickname','pbremove'),(125,11,'first_name',''),(126,11,'last_name',''),(127,11,'description',''),(128,11,'rich_editing','true'),(129,11,'comment_shortcuts','false'),(130,11,'admin_color','fresh'),(131,11,'use_ssl','0'),(132,11,'show_admin_bar_front','true'),(133,11,'wp_capabilities','a:1:{s:6:\"author\";b:1;}'),(134,11,'wp_user_level','2'),(135,11,'dismissed_wp_pointers',''),(136,12,'nickname','pbremove_twin'),(137,12,'first_name',''),(138,12,'last_name',''),(139,12,'description',''),(140,12,'rich_editing','true'),(141,12,'comment_shortcuts','false'),(142,12,'admin_color','fresh'),(143,12,'use_ssl','0'),(144,12,'show_admin_bar_front','true'),(145,12,'wp_capabilities','a:2:{s:6:\"editor\";b:1;s:6:\"author\";b:1;}'),(146,12,'wp_user_level','7'),(147,12,'dismissed_wp_pointers',''),(148,13,'nickname','pblevel'),(149,13,'first_name',''),(150,13,'last_name',''),(151,13,'description',''),(152,13,'rich_editing','true'),(153,13,'comment_shortcuts','false'),(154,13,'admin_color','fresh'),(155,13,'use_ssl','0'),(156,13,'show_admin_bar_front','true'),(157,13,'wp_capabilities','a:3:{s:10:\"subscriber\";b:1;s:7:\"level_8\";b:1;s:6:\"author\";b:1;}'),(158,13,'wp_user_level','8'),(159,13,'dismissed_wp_pointers',''),(160,14,'nickname','pblevel_twin'),(161,14,'first_name',''),(162,14,'last_name',''),(163,14,'description',''),(164,14,'rich_editing','true'),(165,14,'comment_shortcuts','false'),(166,14,'admin_color','fresh'),(167,14,'use_ssl','0'),(168,14,'show_admin_bar_front','true'),(169,14,'wp_capabilities','a:2:{s:10:\"subscriber\";b:1;s:7:\"level_8\";b:1;}'),(170,14,'wp_user_level','8'),(171,14,'dismissed_wp_pointers',''),(172,15,'nickname','pbsiteadmin'),(173,15,'first_name',''),(174,15,'last_name',''),(175,15,'description',''),(176,15,'rich_editing','true'),(177,15,'comment_shortcuts','false'),(178,15,'admin_color','fresh'),(179,15,'use_ssl','0'),(180,15,'show_admin_bar_front','true'),(181,15,'wp_capabilities','a:1:{s:13:\"administrator\";b:1;}'),(182,15,'wp_user_level','10'),(183,15,'dismissed_wp_pointers','');
/*!40000 ALTER TABLE `wp_usermeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `wp_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wp_users` (
  `ID` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_login` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `user_pass` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `user_nicename` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `user_email` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `user_url` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `user_registered` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `user_activation_key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `user_status` int(11) NOT NULL DEFAULT '0',
  `display_name` varchar(250) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`ID`),
  KEY `user_login_key` (`user_login`),
  KEY `user_nicename` (`user_nicename`)
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_users` DISABLE KEYS */;
INSERT INTO `wp_users` VALUES (1,'admin','$P$ByEHdUvg0OjS/M4PpMf1XEnAwHAG4q1','admin','admin@pressbridge.test','','2025-12-31 10:01:00','',0,'admin'),(2,'editor1','$P$BroLfUTRGE1NkAKRMLK/4ga5JgiRhO/','editor1','editor1@pressbridge.test','','2025-12-31 10:02:00','',0,'Editor One'),(3,'author1','$P$Bc0ox7vInyJmRMBIUpqLMVkJCcDL/n0','author1','author1@pressbridge.test','','2025-12-31 10:03:00','',0,'Author One'),(4,'subscriber1','$P$BNK/M/br8AVdNyVTUYbrNVaOdzY7km/','subscriber1','subscriber1@pressbridge.test','','2025-12-31 10:04:00','',0,'Subscriber One'),(5,'multi','$P$B9U6yT0.5K9jX/fKbBO6EyiNU/LeDe.','multi','multi@pressbridge.test','','2025-12-31 10:05:00','',0,'Multi Role'),(6,'pbcaps','$P$B9BpYrMbpPu/opcvoaE8AMgqcZqiy/1','pbcaps','pbcaps@pressbridge.test','','2025-12-31 10:06:00','',0,'pbcaps'),(7,'pbcustom','$P$BY7Vikrdn3PJRE86F5u01lYXMqC2Wm/','pbcustom','pbcustom@pressbridge.test','','2025-12-31 10:07:00','',0,'pbcustom'),(8,'pbgone','$P$BZac9WaSSL28UL307EqkjZadxbgr1P.','pbgone','pbgone@pressbridge.test','','2025-12-31 10:08:00','',0,'pbgone'),(9,'pbassign','$P$BWJ.Ys1Yrliz0DUU4ood.9jdT1Ce2T0','pbassign','pbassign@pressbridge.test','','2025-12-31 10:09:00','',0,'pbassign'),(10,'pbassign_twin','$P$BW7mXDWvDiYSgOvWPVIIXGqhUNH01z.','pbassign_twin','pbassign_twin@pressbridge.test','','2025-12-31 10:10:00','',0,'pbassign_twin'),(11,'pbremove','$P$BIAkarDE78yPOKVfUB..LodJEWU.JJ/','pbremove','pbremove@pressbridge.test','','2025-12-31 10:11:00','',0,'pbremove'),(12,'pbremove_twin','$P$BfFBqMKlJ9WDaP8CmMm7zsm3KR.e7I/','pbremove_twin','pbremove_twin@pressbridge.test','','2025-12-31 10:12:00','',0,'pbremove_twin'),(13,'pblevel','$P$BZCkFgDVZ/nv.QC.cECGtRwm2hVDdy/','pblevel','pblevel@pressbridge.test','','2025-12-31 10:13:00','',0,'pblevel'),(14,'pblevel_twin','$P$BHmqOqmI44sdbZXx8Ev.S16s9.Y3bZ1','pblevel_twin','pblevel_twin@pressbridge.test','','2025-12-31 10:14:00','',0,'pblevel_twin'),(15,'pbsiteadmin','$P$B513KuGK/PmCszuVDIxBMx8znSvfml.','pbsiteadmin','pbsiteadmin@pressbridge.test','','2025-12-31 10:15:00','',0,'pbsiteadmin');
/*!40000 ALTER TABLE `wp_users` ENABLE KEYS */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

