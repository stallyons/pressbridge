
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
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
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
  KEY `comment_author_email` (`comment_author_email`(10))
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_comments` DISABLE KEYS */;
INSERT INTO `wp_comments` VALUES (2,4,'subscriber1','subscriber1@pressbridge.test','','127.0.0.1','2026-01-02 10:02:00','2026-01-02 10:02:00','An approved comment.',0,'1','pressbridge-fixture','',0,4),(3,4,'editor1','editor1@pressbridge.test','','127.0.0.1','2026-01-02 10:03:00','2026-01-02 10:03:00','An approved reply.',0,'1','pressbridge-fixture','',2,2),(4,4,'subscriber1','subscriber1@pressbridge.test','','127.0.0.1','2026-01-02 10:04:00','2026-01-02 10:04:00','A comment waiting for moderation.',0,'0','pressbridge-fixture','',0,4),(5,4,'PB Visitor','visitor@pressbridge.test','','127.0.0.1','2026-01-02 10:05:00','2026-01-02 10:05:00','A comment marked as spam.',0,'spam','pressbridge-fixture','',0,0);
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
) ENGINE=InnoDB AUTO_INCREMENT=131 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_options` DISABLE KEYS */;
INSERT INTO `wp_options` VALUES (1,'siteurl','http://pressbridge.test','yes'),(2,'home','http://pressbridge.test','yes'),(3,'blogname','PressBridge Fixture','yes'),(4,'blogdescription','Just another WordPress site','yes'),(5,'users_can_register','0','yes'),(6,'admin_email','admin@pressbridge.test','yes'),(7,'start_of_week','1','yes'),(8,'use_balanceTags','0','yes'),(9,'use_smilies','1','yes'),(10,'require_name_email','1','yes'),(11,'comments_notify','1','yes'),(12,'posts_per_rss','10','yes'),(13,'rss_use_excerpt','0','yes'),(14,'mailserver_url','mail.example.com','yes'),(15,'mailserver_login','login@example.com','yes'),(16,'mailserver_pass','password','yes'),(17,'mailserver_port','110','yes'),(18,'default_category','1','yes'),(19,'default_comment_status','open','yes'),(20,'default_ping_status','open','yes'),(21,'default_pingback_flag','1','yes'),(22,'posts_per_page','10','yes'),(23,'date_format','F j, Y','yes'),(24,'time_format','g:i a','yes'),(25,'links_updated_date_format','F j, Y g:i a','yes'),(26,'comment_moderation','0','yes'),(27,'moderation_notify','1','yes'),(28,'permalink_structure','','yes'),(29,'rewrite_rules','','yes'),(30,'hack_file','0','yes'),(31,'blog_charset','UTF-8','yes'),(32,'moderation_keys','','no'),(33,'active_plugins','a:0:{}','yes'),(34,'category_base','','yes'),(35,'ping_sites','http://rpc.pingomatic.com/','yes'),(36,'comment_max_links','2','yes'),(37,'gmt_offset','0','yes'),(38,'default_email_category','1','yes'),(39,'recently_edited','','no'),(40,'template','twentyseventeen','yes'),(41,'stylesheet','twentyseventeen','yes'),(42,'comment_whitelist','1','yes'),(43,'blacklist_keys','','no'),(44,'comment_registration','0','yes'),(45,'html_type','text/html','yes'),(46,'use_trackback','0','yes'),(47,'default_role','subscriber','yes'),(48,'db_version','38590','yes'),(49,'uploads_use_yearmonth_folders','0','yes'),(50,'upload_path','','yes'),(51,'blog_public','1','yes'),(52,'default_link_category','2','yes'),(53,'show_on_front','posts','yes'),(54,'tag_base','','yes'),(55,'show_avatars','1','yes'),(56,'avatar_rating','G','yes'),(57,'upload_url_path','','yes'),(58,'thumbnail_size_w','150','yes'),(59,'thumbnail_size_h','150','yes'),(60,'thumbnail_crop','1','yes'),(61,'medium_size_w','300','yes'),(62,'medium_size_h','300','yes'),(63,'avatar_default','mystery','yes'),(64,'large_size_w','1024','yes'),(65,'large_size_h','1024','yes'),(66,'image_default_link_type','none','yes'),(67,'image_default_size','','yes'),(68,'image_default_align','','yes'),(69,'close_comments_for_old_posts','0','yes'),(70,'close_comments_days_old','14','yes'),(71,'thread_comments','1','yes'),(72,'thread_comments_depth','5','yes'),(73,'page_comments','0','yes'),(74,'comments_per_page','50','yes'),(75,'default_comments_page','newest','yes'),(76,'comment_order','asc','yes'),(77,'sticky_posts','a:1:{i:0;i:6;}','yes'),(78,'widget_categories','a:2:{i:2;a:4:{s:5:\"title\";s:0:\"\";s:5:\"count\";i:0;s:12:\"hierarchical\";i:0;s:8:\"dropdown\";i:0;}s:12:\"_multiwidget\";i:1;}','yes'),(79,'widget_text','a:0:{}','yes'),(80,'widget_rss','a:0:{}','yes'),(81,'uninstall_plugins','a:0:{}','no'),(82,'timezone_string','','yes'),(83,'page_for_posts','0','yes'),(84,'page_on_front','0','yes'),(85,'default_post_format','0','yes'),(86,'link_manager_enabled','0','yes'),(87,'finished_splitting_shared_terms','1','yes'),(88,'site_icon','0','yes'),(89,'medium_large_size_w','768','yes'),(90,'medium_large_size_h','0','yes'),(91,'wp_page_for_privacy_policy','0','yes'),(92,'show_comments_cookies_opt_in','0','yes'),(93,'initial_db_version','38590','yes'),(94,'wp_user_roles','a:6:{s:13:\"administrator\";a:2:{s:4:\"name\";s:13:\"Administrator\";s:12:\"capabilities\";a:61:{s:13:\"switch_themes\";b:1;s:11:\"edit_themes\";b:1;s:16:\"activate_plugins\";b:1;s:12:\"edit_plugins\";b:1;s:10:\"edit_users\";b:1;s:10:\"edit_files\";b:1;s:14:\"manage_options\";b:1;s:17:\"moderate_comments\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:12:\"upload_files\";b:1;s:6:\"import\";b:1;s:15:\"unfiltered_html\";b:1;s:10:\"edit_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:10:\"edit_pages\";b:1;s:4:\"read\";b:1;s:8:\"level_10\";b:1;s:7:\"level_9\";b:1;s:7:\"level_8\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:17:\"edit_others_pages\";b:1;s:20:\"edit_published_pages\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_pages\";b:1;s:19:\"delete_others_pages\";b:1;s:22:\"delete_published_pages\";b:1;s:12:\"delete_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:22:\"delete_published_posts\";b:1;s:20:\"delete_private_posts\";b:1;s:18:\"edit_private_posts\";b:1;s:18:\"read_private_posts\";b:1;s:20:\"delete_private_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"read_private_pages\";b:1;s:12:\"delete_users\";b:1;s:12:\"create_users\";b:1;s:17:\"unfiltered_upload\";b:1;s:14:\"edit_dashboard\";b:1;s:14:\"update_plugins\";b:1;s:14:\"delete_plugins\";b:1;s:15:\"install_plugins\";b:1;s:13:\"update_themes\";b:1;s:14:\"install_themes\";b:1;s:11:\"update_core\";b:1;s:10:\"list_users\";b:1;s:12:\"remove_users\";b:1;s:13:\"promote_users\";b:1;s:18:\"edit_theme_options\";b:1;s:13:\"delete_themes\";b:1;s:6:\"export\";b:1;}}s:6:\"editor\";a:2:{s:4:\"name\";s:6:\"Editor\";s:12:\"capabilities\";a:34:{s:17:\"moderate_comments\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:12:\"upload_files\";b:1;s:15:\"unfiltered_html\";b:1;s:10:\"edit_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:10:\"edit_pages\";b:1;s:4:\"read\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:17:\"edit_others_pages\";b:1;s:20:\"edit_published_pages\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_pages\";b:1;s:19:\"delete_others_pages\";b:1;s:22:\"delete_published_pages\";b:1;s:12:\"delete_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:22:\"delete_published_posts\";b:1;s:20:\"delete_private_posts\";b:1;s:18:\"edit_private_posts\";b:1;s:18:\"read_private_posts\";b:1;s:20:\"delete_private_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"read_private_pages\";b:1;}}s:6:\"author\";a:2:{s:4:\"name\";s:6:\"Author\";s:12:\"capabilities\";a:10:{s:12:\"upload_files\";b:1;s:10:\"edit_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:4:\"read\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:12:\"delete_posts\";b:1;s:22:\"delete_published_posts\";b:1;}}s:11:\"contributor\";a:2:{s:4:\"name\";s:11:\"Contributor\";s:12:\"capabilities\";a:5:{s:10:\"edit_posts\";b:1;s:4:\"read\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:12:\"delete_posts\";b:1;}}s:10:\"subscriber\";a:2:{s:4:\"name\";s:10:\"Subscriber\";s:12:\"capabilities\";a:2:{s:4:\"read\";b:1;s:7:\"level_0\";b:1;}}s:7:\"pb_role\";a:2:{s:4:\"name\";s:7:\"PB Role\";s:12:\"capabilities\";a:3:{s:4:\"read\";b:1;s:11:\"pb_role_cap\";b:1;s:7:\"level_3\";b:1;}}}','yes'),(95,'fresh_site','0','yes'),(96,'widget_search','a:2:{i:2;a:1:{s:5:\"title\";s:0:\"\";}s:12:\"_multiwidget\";i:1;}','yes'),(97,'widget_recent-posts','a:2:{i:2;a:2:{s:5:\"title\";s:0:\"\";s:6:\"number\";i:5;}s:12:\"_multiwidget\";i:1;}','yes'),(98,'widget_recent-comments','a:2:{i:2;a:2:{s:5:\"title\";s:0:\"\";s:6:\"number\";i:5;}s:12:\"_multiwidget\";i:1;}','yes'),(99,'widget_archives','a:2:{i:2;a:3:{s:5:\"title\";s:0:\"\";s:5:\"count\";i:0;s:8:\"dropdown\";i:0;}s:12:\"_multiwidget\";i:1;}','yes'),(100,'widget_meta','a:2:{i:2;a:1:{s:5:\"title\";s:0:\"\";}s:12:\"_multiwidget\";i:1;}','yes'),(101,'sidebars_widgets','a:5:{s:19:\"wp_inactive_widgets\";a:0:{}s:9:\"sidebar-1\";a:6:{i:0;s:8:\"search-2\";i:1;s:14:\"recent-posts-2\";i:2;s:17:\"recent-comments-2\";i:3;s:10:\"archives-2\";i:4;s:12:\"categories-2\";i:5;s:6:\"meta-2\";}s:9:\"sidebar-2\";a:0:{}s:9:\"sidebar-3\";a:0:{}s:13:\"array_version\";i:3;}','yes'),(102,'widget_pages','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(103,'widget_calendar','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(104,'widget_media_audio','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(105,'widget_media_image','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(106,'widget_media_gallery','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(107,'widget_media_video','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(108,'widget_tag_cloud','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(109,'widget_nav_menu','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(110,'widget_custom_html','a:1:{s:12:\"_multiwidget\";i:1;}','yes'),(111,'cron','a:1:{s:7:\"version\";i:2;}','yes'),(116,'genre_children','a:1:{i:7;a:1:{i:0;i:8;}}','yes'),(117,'pb_scalar_option','pb option value','yes'),(118,'pb_array_option','a:3:{s:7:\"enabled\";b:1;s:5:\"items\";a:2:{i:0;s:3:\"one\";i:1;s:3:\"two\";}s:5:\"count\";i:3;}','yes'),(124,'pb_term_evidence','a:5:{s:28:\"PB Arts & Crafts <b>bold</b>\";i:11;s:15:\"PB Email @ Work\";i:12;s:9:\"PB خبر\";i:13;s:15:\"PB Café Crème\";i:14;s:16:\"PB \"Quoted\" Name\";i:15;}','yes'),(126,'category_children','a:2:{i:2;a:1:{i:0;i:3;}i:18;a:1:{i:0;i:19;}}','yes'),(127,'pb_tree_evidence','a:2:{s:6:\"parent\";i:18;s:5:\"child\";i:19;}','yes'),(128,'pb_cap_evidence','a:15:{s:5:\"admin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:1;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:1;s:12:\"edit_plugins\";b:1;s:11:\"edit_themes\";b:1;s:15:\"install_plugins\";b:1;s:11:\"update_core\";b:1;s:10:\"edit_users\";b:1;s:12:\"create_users\";b:1;s:12:\"delete_users\";b:1;s:7:\"level_8\";b:1;s:8:\"level_10\";b:1;}s:7:\"editor1\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:1;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:7:\"author1\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:11:\"subscriber1\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:5:\"multi\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:1;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:6:\"pbcaps\";a:26:{s:4:\"read\";b:0;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:1;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:8:\"pbcustom\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:1;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:1;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:6:\"pbgone\";a:26:{s:4:\"read\";b:0;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:1;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:8:\"pbassign\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:13:\"pbassign_twin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:8:\"pbremove\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:13:\"pbremove_twin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:1;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:0;s:8:\"level_10\";b:0;}s:7:\"pblevel\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:1;s:8:\"level_10\";b:0;}s:12:\"pblevel_twin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:0;s:10:\"edit_files\";b:0;s:12:\"edit_plugins\";b:0;s:11:\"edit_themes\";b:0;s:15:\"install_plugins\";b:0;s:11:\"update_core\";b:0;s:10:\"edit_users\";b:0;s:12:\"create_users\";b:0;s:12:\"delete_users\";b:0;s:7:\"level_8\";b:1;s:8:\"level_10\";b:0;}s:11:\"pbsiteadmin\";a:26:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:1;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;s:12:\"do_not_allow\";b:0;s:17:\"unfiltered_upload\";b:0;s:15:\"unfiltered_html\";b:1;s:10:\"edit_files\";b:1;s:12:\"edit_plugins\";b:1;s:11:\"edit_themes\";b:1;s:15:\"install_plugins\";b:1;s:11:\"update_core\";b:1;s:10:\"edit_users\";b:1;s:12:\"create_users\";b:1;s:12:\"delete_users\";b:1;s:7:\"level_8\";b:1;s:8:\"level_10\";b:1;}}','yes'),(129,'pb_user_ids','a:10:{s:6:\"pbcaps\";i:6;s:8:\"pbcustom\";i:7;s:6:\"pbgone\";i:8;s:8:\"pbassign\";i:9;s:13:\"pbassign_twin\";i:10;s:8:\"pbremove\";i:11;s:13:\"pbremove_twin\";i:12;s:7:\"pblevel\";i:13;s:12:\"pblevel_twin\";i:14;s:11:\"pbsiteadmin\";i:15;}','yes');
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
) ENGINE=InnoDB AUTO_INCREMENT=71 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_postmeta` DISABLE KEYS */;
INSERT INTO `wp_postmeta` VALUES (3,4,'_pingme','1'),(4,4,'_encloseme','1'),(5,4,'pb_scalar','pb post meta value'),(6,4,'pb_array','a:2:{s:4:\"size\";s:5:\"large\";s:5:\"flags\";a:3:{i:0;i:1;i:1;i:2;i:2;i:3;}}'),(7,4,'pb_multi','first'),(8,4,'pb_multi','second'),(9,5,'_wp_attached_file','pb-pixel.png'),(10,5,'_wp_attachment_metadata','a:5:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:12:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}}}'),(11,4,'_thumbnail_id','5'),(12,6,'_pingme','1'),(13,6,'_encloseme','1'),(14,7,'_pingme','1'),(15,7,'_encloseme','1'),(16,7,'_pingme','1'),(17,7,'_encloseme','1'),(18,9,'_pingme','1'),(19,9,'_encloseme','1'),(20,10,'_pingme','1'),(21,10,'_encloseme','1'),(22,14,'_pingme','1'),(23,14,'_encloseme','1'),(24,14,'_wp_trash_meta_status','publish'),(25,14,'_wp_trash_meta_time','1767261600'),(26,14,'_wp_desired_post_slug','pb-trashed-post'),(27,21,'_menu_item_type','post_type'),(28,21,'_menu_item_menu_item_parent','0'),(29,21,'_menu_item_object_id','16'),(30,21,'_menu_item_object','page'),(31,21,'_menu_item_target',''),(32,21,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(33,21,'_menu_item_xfn',''),(34,21,'_menu_item_url',''),(35,22,'_menu_item_type','post_type'),(36,22,'_menu_item_menu_item_parent','21'),(37,22,'_menu_item_object_id','6'),(38,22,'_menu_item_object','post'),(39,22,'_menu_item_target',''),(40,22,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(41,22,'_menu_item_xfn',''),(42,22,'_menu_item_url',''),(43,23,'_menu_item_type','taxonomy'),(44,23,'_menu_item_menu_item_parent','0'),(45,23,'_menu_item_object_id','2'),(46,23,'_menu_item_object','category'),(47,23,'_menu_item_target',''),(48,23,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(49,23,'_menu_item_xfn',''),(50,23,'_menu_item_url',''),(51,24,'_menu_item_type','custom'),(52,24,'_menu_item_menu_item_parent','0'),(53,24,'_menu_item_object_id','24'),(54,24,'_menu_item_object','custom'),(55,24,'_menu_item_target',''),(56,24,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(57,24,'_menu_item_xfn',''),(58,24,'_menu_item_url','https://example.com/pressbridge'),(59,25,'_wp_attached_file','pb-pixel.png'),(60,25,'_wp_attachment_metadata','a:5:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:12:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}}}'),(61,26,'_wp_attached_file','pb-pixel.png'),(62,26,'_wp_attachment_metadata','a:5:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:12:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}}}'),(63,27,'_menu_item_type','custom'),(64,27,'_menu_item_menu_item_parent','0'),(65,27,'_menu_item_object_id','27'),(66,27,'_menu_item_object','custom'),(67,27,'_menu_item_target',''),(68,27,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(69,27,'_menu_item_xfn',''),(70,27,'_menu_item_url','https://example.com/pressbridge-draft');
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
) ENGINE=InnoDB AUTO_INCREMENT=28 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_posts` DISABLE KEYS */;
INSERT INTO `wp_posts` VALUES (4,2,'2026-01-01 10:04:00','2026-01-01 10:04:00','<p>A post with a featured image, meta and comments.</p>','PB Featured Post','','publish','open','closed','','pb-post-featured','','','2026-01-01 10:04:00','2026-01-01 10:04:00','',0,'http://pressbridge.test/?p=4',0,'post','',2),(5,2,'2026-01-01 10:05:00','2026-01-01 10:05:00','','PB Pixel','','inherit','open','closed','','pb-pixel','','','2026-01-01 10:05:00','2026-01-01 10:05:00','',4,'http://pressbridge.test/?attachment_id=5',0,'attachment','image/png',0),(6,2,'2026-01-01 10:06:00','2026-01-01 10:06:00','<p>This post is sticky.</p>','PB Sticky Post','','publish','open','closed','','pb-post-sticky','','','2026-01-01 10:06:00','2026-01-01 10:06:00','',0,'http://pressbridge.test/?p=6',0,'post','',0),(7,2,'2026-01-01 10:07:00','2026-01-01 10:07:00','<p>Second version of the text.</p>','PB Revised Post','','publish','open','closed','','pb-post-revised','','','2026-01-01 10:07:00','2026-01-01 10:07:00','',0,'http://pressbridge.test/?p=7',0,'post','',0),(8,1,'2026-01-01 10:08:00','2026-01-01 10:08:00','<p>Second version of the text.</p>','PB Revised Post','','inherit','closed','closed','','7-revision-v1','','','2026-01-01 10:08:00','2026-01-01 10:08:00','',7,'http://pressbridge.test/?p=8',0,'revision','',0),(9,2,'2026-01-01 10:09:00','2026-01-01 10:09:00','<p>Text before the shortcodes.</p>\n\n[gallery ids=\"5\"]\n\n[pb_note type=\"info\"]A note inside a shortcode.[/pb_note]','PB Shortcode Post','','publish','open','closed','','pb-post-shortcodes','','','2026-01-01 10:09:00','2026-01-01 10:09:00','',0,'http://pressbridge.test/?p=9',0,'post','',0),(10,2,'2026-01-01 10:10:00','2026-01-01 10:10:00','<p>Classic content: this WordPress version has no blocks.</p>','PB Block Post','','publish','open','closed','','pb-post-blocks','','','2026-01-01 10:10:00','2026-01-01 10:10:00','',0,'http://pressbridge.test/?p=10',0,'post','',0),(11,2,'2026-01-01 10:11:00','2026-01-01 10:11:00','<p>A draft.</p>','PB Draft Post','','draft','open','closed','','pb-draft-post','','','2026-01-01 10:11:00','2026-01-01 10:11:00','',0,'http://pressbridge.test/?p=11',0,'post','',0),(12,2,'2036-01-01 10:00:00','2036-01-01 10:00:00','<p>A scheduled post.</p>','PB Future Post','','future','open','closed','','pb-future-post','','','2036-01-01 10:00:00','2036-01-01 10:00:00','',0,'http://pressbridge.test/?p=12',0,'post','',0),(13,2,'2026-01-01 10:13:00','2026-01-01 10:13:00','<p>A private post.</p>','PB Private Post','','private','open','closed','','pb-private-post','','','2026-01-01 10:13:00','2026-01-01 10:13:00','',0,'http://pressbridge.test/?p=13',0,'post','',0),(14,2,'2026-01-01 10:14:00','2026-01-01 10:14:00','<p>A post in the trash.</p>','PB Trashed Post','','trash','open','closed','','pb-trashed-post__trashed','','','2026-01-01 10:14:00','2026-01-01 10:14:00','',0,'http://pressbridge.test/?p=14',0,'post','',0),(15,1,'2026-01-01 10:15:00','2026-01-01 10:15:00','<p>A post in the trash.</p>','PB Trashed Post','','inherit','closed','closed','','14-revision-v1','','','2026-01-01 10:15:00','2026-01-01 10:15:00','',14,'http://pressbridge.test/?p=15',0,'revision','',0),(16,1,'2026-01-01 10:16:00','2026-01-01 10:16:00','<p>A parent page.</p>','PB Parent Page','','publish','closed','closed','','pb-parent-page','','','2026-01-01 10:16:00','2026-01-01 10:16:00','',0,'http://pressbridge.test/?page_id=16',0,'page','',0),(17,1,'2026-01-01 10:17:00','2026-01-01 10:17:00','<p>A child page.</p>','PB Child Page','','publish','closed','closed','','pb-child-page','','','2026-01-01 10:17:00','2026-01-01 10:17:00','',16,'http://pressbridge.test/?page_id=17',0,'page','',0),(18,3,'2026-01-01 10:18:00','2026-01-01 10:18:00','<p>A book entry.</p>','PB Book One','','publish','closed','closed','','pb-book-one','','','2026-01-01 10:18:00','2026-01-01 10:18:00','',0,'http://pressbridge.test/?book=pb-book-one',0,'book','',0),(19,3,'2026-01-01 10:19:00','2026-01-01 10:19:00','<p>A book entry.</p>','PB Book Two','','publish','closed','closed','','pb-book-two','','','2026-01-01 10:19:00','2026-01-01 10:19:00','',0,'http://pressbridge.test/?book=pb-book-two',0,'book','',0),(20,3,'2026-01-01 10:20:00','2026-01-01 10:20:00','<p>A book entry.</p>','PB Book Three','','publish','closed','closed','','pb-book-three','','','2026-01-01 10:20:00','2026-01-01 10:20:00','',0,'http://pressbridge.test/?book=pb-book-three',0,'book','',0),(21,1,'2026-01-01 10:21:00','2026-01-01 10:21:00',' ','','','publish','closed','closed','','21','','','2026-01-01 10:21:00','2026-01-01 10:21:00','',0,'http://pressbridge.test/?p=21',1,'nav_menu_item','',0),(22,1,'2026-01-01 10:22:00','2026-01-01 10:22:00',' ','','','publish','closed','closed','','22','','','2026-01-01 10:22:00','2026-01-01 10:22:00','',0,'http://pressbridge.test/?p=22',2,'nav_menu_item','',0),(23,1,'2026-01-01 10:23:00','2026-01-01 10:23:00',' ','','','publish','closed','closed','','23','','','2026-01-01 10:23:00','2026-01-01 10:23:00','',0,'http://pressbridge.test/?p=23',3,'nav_menu_item','',0),(24,1,'2026-01-01 10:24:00','2026-01-01 10:24:00','','PB Link','','publish','closed','closed','','pb-link','','','2026-01-01 10:24:00','2026-01-01 10:24:00','',0,'http://pressbridge.test/?p=24',4,'nav_menu_item','',0),(25,2,'2026-01-01 10:25:00','2026-01-01 10:25:00','','PB Media Published','','inherit','open','closed','','pb-media-published','','','2026-01-01 10:25:00','2026-01-01 10:25:00','',6,'http://pressbridge.test/?attachment_id=25',0,'attachment','image/png',0),(26,2,'2026-01-01 10:26:00','2026-01-01 10:26:00','','PB Media Draft','','inherit','open','closed','','pb-media-draft','','','2026-01-01 10:26:00','2026-01-01 10:26:00','',11,'http://pressbridge.test/?attachment_id=26',0,'attachment','image/png',0),(27,1,'2026-01-01 10:27:00','2026-01-01 10:27:00','','PB Draft Item','','draft','closed','closed','','','','','2026-01-01 10:27:00','2026-01-01 10:27:00','',0,'http://pressbridge.test/?p=27',5,'nav_menu_item','',0);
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
INSERT INTO `wp_term_relationships` VALUES (4,2,0),(4,4,0),(4,5,0),(6,3,0),(6,6,0),(7,1,0),(9,1,0),(10,1,0),(11,1,0),(12,1,0),(13,1,0),(14,1,0),(18,7,0),(19,8,0),(20,9,0),(21,10,0),(22,10,0),(23,10,0),(24,10,0),(25,16,0),(26,16,0),(27,10,0);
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
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_term_taxonomy` DISABLE KEYS */;
INSERT INTO `wp_term_taxonomy` VALUES (1,1,'category','',0,3),(2,2,'category','',0,1),(3,3,'category','',2,1),(4,4,'post_tag','',0,1),(5,5,'post_tag','',0,1),(6,6,'post_tag','',0,1),(7,7,'genre','',0,1),(8,8,'genre','',7,1),(9,9,'genre','',0,1),(10,10,'nav_menu','',0,4),(11,11,'category','',0,0),(12,12,'category','',0,0),(13,13,'category','',0,0),(14,14,'category','',0,0),(15,15,'category','',0,0),(16,16,'post_tag','',0,0),(17,18,'category','',0,0),(18,19,'category','',18,0);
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
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_termmeta` DISABLE KEYS */;
INSERT INTO `wp_termmeta` VALUES (1,2,'pb_term_note','pb term meta value');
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
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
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
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`umeta_id`),
  KEY `user_id` (`user_id`),
  KEY `meta_key` (`meta_key`(191))
) ENGINE=InnoDB AUTO_INCREMENT=214 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_usermeta` DISABLE KEYS */;
INSERT INTO `wp_usermeta` VALUES (1,1,'nickname','admin'),(2,1,'first_name',''),(3,1,'last_name',''),(4,1,'description',''),(5,1,'rich_editing','true'),(6,1,'syntax_highlighting','true'),(7,1,'comment_shortcuts','false'),(8,1,'admin_color','fresh'),(9,1,'use_ssl','0'),(10,1,'show_admin_bar_front','true'),(11,1,'locale',''),(12,1,'wp_capabilities','a:1:{s:13:\"administrator\";b:1;}'),(13,1,'wp_user_level','10'),(14,1,'dismissed_wp_pointers','wp496_privacy'),(15,1,'show_welcome_panel','1'),(16,2,'nickname','editor1'),(17,2,'first_name','Ed'),(18,2,'last_name','One'),(19,2,'description','PB editor bio'),(20,2,'rich_editing','true'),(21,2,'syntax_highlighting','true'),(22,2,'comment_shortcuts','false'),(23,2,'admin_color','fresh'),(24,2,'use_ssl','0'),(25,2,'show_admin_bar_front','true'),(26,2,'locale',''),(27,2,'wp_capabilities','a:1:{s:6:\"editor\";b:1;}'),(28,2,'wp_user_level','7'),(29,2,'dismissed_wp_pointers','wp496_privacy'),(30,3,'nickname','author1'),(31,3,'first_name',''),(32,3,'last_name',''),(33,3,'description',''),(34,3,'rich_editing','true'),(35,3,'syntax_highlighting','true'),(36,3,'comment_shortcuts','false'),(37,3,'admin_color','fresh'),(38,3,'use_ssl','0'),(39,3,'show_admin_bar_front','true'),(40,3,'locale',''),(41,3,'wp_capabilities','a:1:{s:6:\"author\";b:1;}'),(42,3,'wp_user_level','2'),(43,3,'dismissed_wp_pointers','wp496_privacy'),(44,4,'nickname','subscriber1'),(45,4,'first_name',''),(46,4,'last_name',''),(47,4,'description',''),(48,4,'rich_editing','true'),(49,4,'syntax_highlighting','true'),(50,4,'comment_shortcuts','false'),(51,4,'admin_color','fresh'),(52,4,'use_ssl','0'),(53,4,'show_admin_bar_front','true'),(54,4,'locale',''),(55,4,'wp_capabilities','a:1:{s:10:\"subscriber\";b:1;}'),(56,4,'wp_user_level','0'),(57,4,'dismissed_wp_pointers','wp496_privacy'),(58,5,'nickname','multi'),(59,5,'first_name',''),(60,5,'last_name',''),(61,5,'description',''),(62,5,'rich_editing','true'),(63,5,'syntax_highlighting','true'),(64,5,'comment_shortcuts','false'),(65,5,'admin_color','fresh'),(66,5,'use_ssl','0'),(67,5,'show_admin_bar_front','true'),(68,5,'locale',''),(69,5,'wp_capabilities','a:2:{s:6:\"editor\";b:1;s:6:\"author\";b:1;}'),(70,5,'wp_user_level','7'),(71,5,'dismissed_wp_pointers','wp496_privacy'),(72,2,'pb_scalar','pb user meta value'),(73,2,'pb_array','a:2:{s:6:\"colour\";s:4:\"blue\";s:4:\"tags\";a:2:{i:0;s:3:\"one\";i:1;s:3:\"two\";}}'),(74,6,'nickname','pbcaps'),(75,6,'first_name',''),(76,6,'last_name',''),(77,6,'description',''),(78,6,'rich_editing','true'),(79,6,'syntax_highlighting','true'),(80,6,'comment_shortcuts','false'),(81,6,'admin_color','fresh'),(82,6,'use_ssl','0'),(83,6,'show_admin_bar_front','true'),(84,6,'locale',''),(85,6,'wp_capabilities','a:3:{s:10:\"subscriber\";b:1;s:13:\"pb_custom_cap\";b:1;s:4:\"read\";b:0;}'),(86,6,'wp_user_level','0'),(87,6,'dismissed_wp_pointers','wp496_privacy'),(88,7,'nickname','pbcustom'),(89,7,'first_name',''),(90,7,'last_name',''),(91,7,'description',''),(92,7,'rich_editing','true'),(93,7,'syntax_highlighting','true'),(94,7,'comment_shortcuts','false'),(95,7,'admin_color','fresh'),(96,7,'use_ssl','0'),(97,7,'show_admin_bar_front','true'),(98,7,'locale',''),(99,7,'wp_capabilities','a:1:{s:7:\"pb_role\";b:1;}'),(100,7,'wp_user_level','3'),(101,7,'dismissed_wp_pointers','wp496_privacy'),(102,8,'nickname','pbgone'),(103,8,'first_name',''),(104,8,'last_name',''),(105,8,'description',''),(106,8,'rich_editing','true'),(107,8,'syntax_highlighting','true'),(108,8,'comment_shortcuts','false'),(109,8,'admin_color','fresh'),(110,8,'use_ssl','0'),(111,8,'show_admin_bar_front','true'),(112,8,'locale',''),(113,8,'wp_capabilities','a:1:{s:7:\"pb_gone\";b:1;}'),(114,8,'wp_user_level','0'),(115,8,'dismissed_wp_pointers','wp496_privacy'),(116,9,'nickname','pbassign'),(117,9,'first_name',''),(118,9,'last_name',''),(119,9,'description',''),(120,9,'rich_editing','true'),(121,9,'syntax_highlighting','true'),(122,9,'comment_shortcuts','false'),(123,9,'admin_color','fresh'),(124,9,'use_ssl','0'),(125,9,'show_admin_bar_front','true'),(126,9,'locale',''),(127,9,'wp_capabilities','a:2:{s:10:\"subscriber\";b:1;s:6:\"author\";b:1;}'),(128,9,'wp_user_level','2'),(129,9,'dismissed_wp_pointers','wp496_privacy'),(130,10,'nickname','pbassign_twin'),(131,10,'first_name',''),(132,10,'last_name',''),(133,10,'description',''),(134,10,'rich_editing','true'),(135,10,'syntax_highlighting','true'),(136,10,'comment_shortcuts','false'),(137,10,'admin_color','fresh'),(138,10,'use_ssl','0'),(139,10,'show_admin_bar_front','true'),(140,10,'locale',''),(141,10,'wp_capabilities','a:1:{s:10:\"subscriber\";b:1;}'),(142,10,'wp_user_level','0'),(143,10,'dismissed_wp_pointers','wp496_privacy'),(144,11,'nickname','pbremove'),(145,11,'first_name',''),(146,11,'last_name',''),(147,11,'description',''),(148,11,'rich_editing','true'),(149,11,'syntax_highlighting','true'),(150,11,'comment_shortcuts','false'),(151,11,'admin_color','fresh'),(152,11,'use_ssl','0'),(153,11,'show_admin_bar_front','true'),(154,11,'locale',''),(155,11,'wp_capabilities','a:1:{s:6:\"author\";b:1;}'),(156,11,'wp_user_level','2'),(157,11,'dismissed_wp_pointers','wp496_privacy'),(158,12,'nickname','pbremove_twin'),(159,12,'first_name',''),(160,12,'last_name',''),(161,12,'description',''),(162,12,'rich_editing','true'),(163,12,'syntax_highlighting','true'),(164,12,'comment_shortcuts','false'),(165,12,'admin_color','fresh'),(166,12,'use_ssl','0'),(167,12,'show_admin_bar_front','true'),(168,12,'locale',''),(169,12,'wp_capabilities','a:2:{s:6:\"editor\";b:1;s:6:\"author\";b:1;}'),(170,12,'wp_user_level','7'),(171,12,'dismissed_wp_pointers','wp496_privacy'),(172,13,'nickname','pblevel'),(173,13,'first_name',''),(174,13,'last_name',''),(175,13,'description',''),(176,13,'rich_editing','true'),(177,13,'syntax_highlighting','true'),(178,13,'comment_shortcuts','false'),(179,13,'admin_color','fresh'),(180,13,'use_ssl','0'),(181,13,'show_admin_bar_front','true'),(182,13,'locale',''),(183,13,'wp_capabilities','a:3:{s:10:\"subscriber\";b:1;s:7:\"level_8\";b:1;s:6:\"author\";b:1;}'),(184,13,'wp_user_level','8'),(185,13,'dismissed_wp_pointers','wp496_privacy'),(186,14,'nickname','pblevel_twin'),(187,14,'first_name',''),(188,14,'last_name',''),(189,14,'description',''),(190,14,'rich_editing','true'),(191,14,'syntax_highlighting','true'),(192,14,'comment_shortcuts','false'),(193,14,'admin_color','fresh'),(194,14,'use_ssl','0'),(195,14,'show_admin_bar_front','true'),(196,14,'locale',''),(197,14,'wp_capabilities','a:2:{s:10:\"subscriber\";b:1;s:7:\"level_8\";b:1;}'),(198,14,'wp_user_level','8'),(199,14,'dismissed_wp_pointers','wp496_privacy'),(200,15,'nickname','pbsiteadmin'),(201,15,'first_name',''),(202,15,'last_name',''),(203,15,'description',''),(204,15,'rich_editing','true'),(205,15,'syntax_highlighting','true'),(206,15,'comment_shortcuts','false'),(207,15,'admin_color','fresh'),(208,15,'use_ssl','0'),(209,15,'show_admin_bar_front','true'),(210,15,'locale',''),(211,15,'wp_capabilities','a:1:{s:13:\"administrator\";b:1;}'),(212,15,'wp_user_level','10'),(213,15,'dismissed_wp_pointers','wp496_privacy');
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
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `wp_users` DISABLE KEYS */;
INSERT INTO `wp_users` VALUES (1,'admin','$P$BDBZteIPnon2MdbVsYWSh/EuCSCLCJ1','admin','admin@pressbridge.test','','2025-12-31 10:01:00','',0,'admin'),(2,'editor1','$P$BlDSoQ45BtLeIZhxoT6UN.F.H.sEAE/','editor1','editor1@pressbridge.test','','2025-12-31 10:02:00','',0,'Editor One'),(3,'author1','$P$BTjCPRsl8sCyND0fml4e.oJDoFvPTs.','author1','author1@pressbridge.test','','2025-12-31 10:03:00','',0,'Author One'),(4,'subscriber1','$P$BGLKb.cRs93lD/63RHTM3IcB8V2aUH.','subscriber1','subscriber1@pressbridge.test','','2025-12-31 10:04:00','',0,'Subscriber One'),(5,'multi','$P$B70J85XFJ1o0/IXKZk9D/TplQ8lqVx/','multi','multi@pressbridge.test','','2025-12-31 10:05:00','',0,'Multi Role'),(6,'pbcaps','$P$BqsJN9rLwmTyJCj5bCofGCfITlvE0S1','pbcaps','pbcaps@pressbridge.test','','2025-12-31 10:06:00','',0,'pbcaps'),(7,'pbcustom','$P$B9WTVoo4CDnlyzJ/Ybscd74piRv0ua1','pbcustom','pbcustom@pressbridge.test','','2025-12-31 10:07:00','',0,'pbcustom'),(8,'pbgone','$P$BBf9I8RZaAptfDo3sspXWrBQdy5bIR/','pbgone','pbgone@pressbridge.test','','2025-12-31 10:08:00','',0,'pbgone'),(9,'pbassign','$P$BBuqGH8uUCaBxlcEQTAgKpLTRERfSf/','pbassign','pbassign@pressbridge.test','','2025-12-31 10:09:00','',0,'pbassign'),(10,'pbassign_twin','$P$B4jlQoEqp0UpoDTjBZ8/NhbYBHWVDz1','pbassign_twin','pbassign_twin@pressbridge.test','','2025-12-31 10:10:00','',0,'pbassign_twin'),(11,'pbremove','$P$B/kix/JMl4geEHE6oxVJ7zpc8LEEu50','pbremove','pbremove@pressbridge.test','','2025-12-31 10:11:00','',0,'pbremove'),(12,'pbremove_twin','$P$BLRRDoyKxJRUWjtd50sveMzXLCki6x1','pbremove_twin','pbremove_twin@pressbridge.test','','2025-12-31 10:12:00','',0,'pbremove_twin'),(13,'pblevel','$P$BBmI9Zzj2Y1FNf/N32f8W8LJmK1wuB0','pblevel','pblevel@pressbridge.test','','2025-12-31 10:13:00','',0,'pblevel'),(14,'pblevel_twin','$P$BngBqyT0SAgiOgQYQPhQ915IsCUEoX/','pblevel_twin','pblevel_twin@pressbridge.test','','2025-12-31 10:14:00','',0,'pblevel_twin'),(15,'pbsiteadmin','$P$BdGsx1WLJSBFgqNda.ddtIqhlku/4c/','pbsiteadmin','pbsiteadmin@pressbridge.test','','2025-12-31 10:15:00','',0,'pbsiteadmin');
/*!40000 ALTER TABLE `wp_users` ENABLE KEYS */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

