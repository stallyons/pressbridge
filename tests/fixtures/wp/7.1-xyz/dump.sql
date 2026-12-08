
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
DROP TABLE IF EXISTS `xyz_commentmeta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xyz_commentmeta` (
  `meta_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `comment_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`meta_id`),
  KEY `comment_id` (`comment_id`),
  KEY `meta_key` (`meta_key`(191))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `xyz_commentmeta` DISABLE KEYS */;
INSERT INTO `xyz_commentmeta` VALUES (1,2,'pb_comment_note','pb comment meta value');
/*!40000 ALTER TABLE `xyz_commentmeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `xyz_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xyz_comments` (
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
  KEY `comment_author_email` (`comment_author_email`(10))
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `xyz_comments` DISABLE KEYS */;
INSERT INTO `xyz_comments` VALUES (2,4,'subscriber1','subscriber1@pressbridge.test','','127.0.0.1','2026-01-02 10:02:00','2026-01-02 10:02:00','An approved comment.',0,'1','pressbridge-fixture','comment',0,4),(3,4,'editor1','editor1@pressbridge.test','','127.0.0.1','2026-01-02 10:03:00','2026-01-02 10:03:00','An approved reply.',0,'1','pressbridge-fixture','comment',2,2),(4,4,'subscriber1','subscriber1@pressbridge.test','','127.0.0.1','2026-01-02 10:04:00','2026-01-02 10:04:00','A comment waiting for moderation.',0,'0','pressbridge-fixture','comment',0,4),(5,4,'PB Visitor','visitor@pressbridge.test','','127.0.0.1','2026-01-02 10:05:00','2026-01-02 10:05:00','A comment marked as spam.',0,'spam','pressbridge-fixture','comment',0,0);
/*!40000 ALTER TABLE `xyz_comments` ENABLE KEYS */;
DROP TABLE IF EXISTS `xyz_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xyz_links` (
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

/*!40000 ALTER TABLE `xyz_links` DISABLE KEYS */;
/*!40000 ALTER TABLE `xyz_links` ENABLE KEYS */;
DROP TABLE IF EXISTS `xyz_options`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xyz_options` (
  `option_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `option_name` varchar(191) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `option_value` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `autoload` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'yes',
  PRIMARY KEY (`option_id`),
  UNIQUE KEY `option_name` (`option_name`),
  KEY `autoload` (`autoload`)
) ENGINE=InnoDB AUTO_INCREMENT=145 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `xyz_options` DISABLE KEYS */;
INSERT INTO `xyz_options` VALUES (1,'cron','a:1:{s:7:\"version\";i:2;}','on'),(2,'siteurl','http://pressbridge.test','on'),(3,'home','http://pressbridge.test','on'),(4,'blogname','PressBridge Fixture','on'),(5,'blogdescription','','on'),(6,'users_can_register','0','on'),(7,'admin_email','admin@pressbridge.test','on'),(8,'start_of_week','1','on'),(9,'use_balanceTags','0','on'),(10,'use_smilies','1','on'),(11,'require_name_email','1','on'),(12,'comments_notify','1','on'),(13,'posts_per_rss','10','on'),(14,'rss_use_excerpt','0','on'),(15,'mailserver_url','mail.example.com','on'),(16,'mailserver_login','login@example.com','on'),(17,'mailserver_pass','','on'),(18,'mailserver_port','110','on'),(19,'default_category','1','on'),(20,'default_comment_status','open','on'),(21,'default_ping_status','open','on'),(22,'default_pingback_flag','1','on'),(23,'posts_per_page','10','on'),(24,'date_format','F j, Y','on'),(25,'time_format','g:i a','on'),(26,'links_updated_date_format','F j, Y g:i a','on'),(27,'comment_moderation','0','on'),(28,'moderation_notify','1','on'),(29,'permalink_structure','','on'),(30,'rewrite_rules','','on'),(31,'hack_file','0','on'),(32,'blog_charset','UTF-8','on'),(33,'moderation_keys','','off'),(34,'active_plugins','a:0:{}','on'),(35,'category_base','','on'),(36,'ping_sites','https://rpc.pingomatic.com/','on'),(37,'comment_max_links','2','on'),(38,'gmt_offset','0','on'),(39,'default_email_category','1','on'),(40,'recently_edited','','off'),(41,'template','twentytwentyfive','on'),(42,'stylesheet','twentytwentyfive','on'),(43,'comment_registration','0','on'),(44,'html_type','text/html','on'),(45,'use_trackback','0','on'),(46,'default_role','subscriber','on'),(47,'db_version','61833','on'),(48,'uploads_use_yearmonth_folders','0','on'),(49,'upload_path','','on'),(50,'blog_public','1','on'),(51,'default_link_category','2','on'),(52,'show_on_front','posts','on'),(53,'tag_base','','on'),(54,'show_avatars','1','on'),(55,'avatar_rating','G','on'),(56,'upload_url_path','','on'),(57,'thumbnail_size_w','150','on'),(58,'thumbnail_size_h','150','on'),(59,'thumbnail_crop','1','on'),(60,'medium_size_w','300','on'),(61,'medium_size_h','300','on'),(62,'avatar_default','mystery','on'),(63,'large_size_w','1024','on'),(64,'large_size_h','1024','on'),(65,'image_default_link_type','none','on'),(66,'image_default_size','','on'),(67,'image_default_align','','on'),(68,'close_comments_for_old_posts','0','on'),(69,'close_comments_days_old','14','on'),(70,'thread_comments','1','on'),(71,'thread_comments_depth','5','on'),(72,'page_comments','0','on'),(73,'comments_per_page','50','on'),(74,'default_comments_page','newest','on'),(75,'comment_order','asc','on'),(76,'sticky_posts','a:1:{i:0;i:6;}','on'),(77,'widget_categories','a:0:{}','on'),(78,'widget_text','a:0:{}','on'),(79,'widget_rss','a:0:{}','on'),(80,'uninstall_plugins','a:0:{}','off'),(81,'timezone_string','','on'),(82,'page_for_posts','0','on'),(83,'page_on_front','0','on'),(84,'default_post_format','0','on'),(85,'link_manager_enabled','0','on'),(86,'finished_splitting_shared_terms','1','on'),(87,'site_icon','0','on'),(88,'medium_large_size_w','768','on'),(89,'medium_large_size_h','0','on'),(90,'wp_page_for_privacy_policy','0','on'),(91,'show_comments_cookies_opt_in','1','on'),(92,'admin_email_lifespan','1767261600','on'),(93,'disallowed_keys','','off'),(94,'comment_previously_approved','1','on'),(95,'auto_plugin_theme_update_emails','a:0:{}','off'),(96,'auto_update_core_dev','enabled','on'),(97,'auto_update_core_minor','enabled','on'),(98,'auto_update_core_major','enabled','on'),(99,'wp_force_deactivated_plugins','a:0:{}','on'),(100,'wp_attachment_pages_enabled','0','on'),(101,'wp_notes_notify','1','on'),(102,'initial_db_version','61833','on'),(103,'xyz_user_roles','a:6:{s:13:\"administrator\";a:2:{s:4:\"name\";s:13:\"Administrator\";s:12:\"capabilities\";a:61:{s:13:\"switch_themes\";b:1;s:11:\"edit_themes\";b:1;s:16:\"activate_plugins\";b:1;s:12:\"edit_plugins\";b:1;s:10:\"edit_users\";b:1;s:10:\"edit_files\";b:1;s:14:\"manage_options\";b:1;s:17:\"moderate_comments\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:12:\"upload_files\";b:1;s:6:\"import\";b:1;s:15:\"unfiltered_html\";b:1;s:10:\"edit_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:10:\"edit_pages\";b:1;s:4:\"read\";b:1;s:8:\"level_10\";b:1;s:7:\"level_9\";b:1;s:7:\"level_8\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:17:\"edit_others_pages\";b:1;s:20:\"edit_published_pages\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_pages\";b:1;s:19:\"delete_others_pages\";b:1;s:22:\"delete_published_pages\";b:1;s:12:\"delete_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:22:\"delete_published_posts\";b:1;s:20:\"delete_private_posts\";b:1;s:18:\"edit_private_posts\";b:1;s:18:\"read_private_posts\";b:1;s:20:\"delete_private_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"read_private_pages\";b:1;s:12:\"delete_users\";b:1;s:12:\"create_users\";b:1;s:17:\"unfiltered_upload\";b:1;s:14:\"edit_dashboard\";b:1;s:14:\"update_plugins\";b:1;s:14:\"delete_plugins\";b:1;s:15:\"install_plugins\";b:1;s:13:\"update_themes\";b:1;s:14:\"install_themes\";b:1;s:11:\"update_core\";b:1;s:10:\"list_users\";b:1;s:12:\"remove_users\";b:1;s:13:\"promote_users\";b:1;s:18:\"edit_theme_options\";b:1;s:13:\"delete_themes\";b:1;s:6:\"export\";b:1;}}s:6:\"editor\";a:2:{s:4:\"name\";s:6:\"Editor\";s:12:\"capabilities\";a:34:{s:17:\"moderate_comments\";b:1;s:17:\"manage_categories\";b:1;s:12:\"manage_links\";b:1;s:12:\"upload_files\";b:1;s:15:\"unfiltered_html\";b:1;s:10:\"edit_posts\";b:1;s:17:\"edit_others_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:10:\"edit_pages\";b:1;s:4:\"read\";b:1;s:7:\"level_7\";b:1;s:7:\"level_6\";b:1;s:7:\"level_5\";b:1;s:7:\"level_4\";b:1;s:7:\"level_3\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:17:\"edit_others_pages\";b:1;s:20:\"edit_published_pages\";b:1;s:13:\"publish_pages\";b:1;s:12:\"delete_pages\";b:1;s:19:\"delete_others_pages\";b:1;s:22:\"delete_published_pages\";b:1;s:12:\"delete_posts\";b:1;s:19:\"delete_others_posts\";b:1;s:22:\"delete_published_posts\";b:1;s:20:\"delete_private_posts\";b:1;s:18:\"edit_private_posts\";b:1;s:18:\"read_private_posts\";b:1;s:20:\"delete_private_pages\";b:1;s:18:\"edit_private_pages\";b:1;s:18:\"read_private_pages\";b:1;}}s:6:\"author\";a:2:{s:4:\"name\";s:6:\"Author\";s:12:\"capabilities\";a:10:{s:12:\"upload_files\";b:1;s:10:\"edit_posts\";b:1;s:20:\"edit_published_posts\";b:1;s:13:\"publish_posts\";b:1;s:4:\"read\";b:1;s:7:\"level_2\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:12:\"delete_posts\";b:1;s:22:\"delete_published_posts\";b:1;}}s:11:\"contributor\";a:2:{s:4:\"name\";s:11:\"Contributor\";s:12:\"capabilities\";a:5:{s:10:\"edit_posts\";b:1;s:4:\"read\";b:1;s:7:\"level_1\";b:1;s:7:\"level_0\";b:1;s:12:\"delete_posts\";b:1;}}s:10:\"subscriber\";a:2:{s:4:\"name\";s:10:\"Subscriber\";s:12:\"capabilities\";a:2:{s:4:\"read\";b:1;s:7:\"level_0\";b:1;}}s:7:\"pb_role\";a:2:{s:4:\"name\";s:7:\"PB Role\";s:12:\"capabilities\";a:3:{s:4:\"read\";b:1;s:11:\"pb_role_cap\";b:1;s:7:\"level_3\";b:1;}}}','on'),(104,'fresh_site','0','off'),(105,'user_count','12','off'),(106,'widget_block','a:6:{i:2;a:1:{s:7:\"content\";s:19:\"<!-- wp:search /-->\";}i:3;a:1:{s:7:\"content\";s:154:\"<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:heading --><h2>Recent Posts</h2><!-- /wp:heading --><!-- wp:latest-posts /--></div><!-- /wp:group -->\";}i:4;a:1:{s:7:\"content\";s:227:\"<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:heading --><h2>Recent Comments</h2><!-- /wp:heading --><!-- wp:latest-comments {\"displayAvatar\":false,\"displayDate\":false,\"displayExcerpt\":false} /--></div><!-- /wp:group -->\";}i:5;a:1:{s:7:\"content\";s:146:\"<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:heading --><h2>Archives</h2><!-- /wp:heading --><!-- wp:archives /--></div><!-- /wp:group -->\";}i:6;a:1:{s:7:\"content\";s:150:\"<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:heading --><h2>Categories</h2><!-- /wp:heading --><!-- wp:categories /--></div><!-- /wp:group -->\";}s:12:\"_multiwidget\";i:1;}','auto'),(107,'sidebars_widgets','a:4:{s:19:\"wp_inactive_widgets\";a:0:{}s:9:\"sidebar-1\";a:3:{i:0;s:7:\"block-2\";i:1;s:7:\"block-3\";i:2;s:7:\"block-4\";}s:9:\"sidebar-2\";a:2:{i:0;s:7:\"block-5\";i:1;s:7:\"block-6\";}s:13:\"array_version\";i:3;}','auto'),(108,'widget_pages','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(109,'widget_calendar','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(110,'widget_archives','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(111,'widget_media_audio','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(112,'widget_media_image','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(113,'widget_media_gallery','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(114,'widget_media_video','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(115,'widget_meta','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(116,'widget_search','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(117,'widget_recent-posts','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(118,'widget_recent-comments','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(119,'widget_tag_cloud','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(120,'widget_nav_menu','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(121,'widget_custom_html','a:1:{s:12:\"_multiwidget\";i:1;}','auto'),(124,'wp_calendar_block_has_published_posts','1','auto'),(129,'genre_children','a:1:{i:7;a:1:{i:0;i:8;}}','auto'),(130,'pb_scalar_option','pb option value','auto'),(131,'pb_array_option','a:3:{s:7:\"enabled\";b:1;s:5:\"items\";a:2:{i:0;s:3:\"one\";i:1;s:3:\"two\";}s:5:\"count\";i:3;}','auto'),(132,'using_application_passwords','1','off'),(138,'pb_term_evidence','a:5:{s:28:\"PB Arts & Crafts <b>bold</b>\";i:11;s:15:\"PB Email @ Work\";i:12;s:9:\"PB خبر\";i:13;s:15:\"PB Café Crème\";i:14;s:16:\"PB \"Quoted\" Name\";i:15;}','auto'),(140,'category_children','a:2:{i:2;a:1:{i:0;i:3;}i:18;a:1:{i:0;i:19;}}','auto'),(141,'pb_tree_evidence','a:2:{s:6:\"parent\";i:18;s:5:\"child\";i:19;}','auto'),(142,'pb_cap_evidence','a:8:{s:5:\"admin\";a:13:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:1;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;}s:7:\"editor1\";a:13:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:1;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;}s:7:\"author1\";a:13:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;}s:11:\"subscriber1\";a:13:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;}s:5:\"multi\";a:13:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:1;s:13:\"publish_posts\";b:1;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:1;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:1;s:7:\"level_3\";b:1;s:6:\"editor\";b:1;s:6:\"author\";b:1;s:7:\"pb_gone\";b:0;}s:6:\"pbcaps\";a:13:{s:4:\"read\";b:0;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:1;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;}s:8:\"pbcustom\";a:13:{s:4:\"read\";b:1;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:1;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:1;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:0;}s:6:\"pbgone\";a:13:{s:4:\"read\";b:0;s:10:\"edit_posts\";b:0;s:13:\"publish_posts\";b:0;s:14:\"manage_options\";b:0;s:12:\"upload_files\";b:0;s:13:\"pb_custom_cap\";b:0;s:11:\"pb_role_cap\";b:0;s:11:\"pb_gone_cap\";b:0;s:7:\"level_7\";b:0;s:7:\"level_3\";b:0;s:6:\"editor\";b:0;s:6:\"author\";b:0;s:7:\"pb_gone\";b:1;}}','auto'),(143,'pb_user_ids','a:7:{s:6:\"pbcaps\";i:6;s:8:\"pbcustom\";i:7;s:6:\"pbgone\";i:8;s:8:\"pbassign\";i:9;s:13:\"pbassign_twin\";i:10;s:8:\"pbremove\";i:11;s:13:\"pbremove_twin\";i:12;}','auto');
/*!40000 ALTER TABLE `xyz_options` ENABLE KEYS */;
DROP TABLE IF EXISTS `xyz_postmeta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xyz_postmeta` (
  `meta_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `post_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`meta_id`),
  KEY `post_id` (`post_id`),
  KEY `meta_key` (`meta_key`(191))
) ENGINE=InnoDB AUTO_INCREMENT=69 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `xyz_postmeta` DISABLE KEYS */;
INSERT INTO `xyz_postmeta` VALUES (3,4,'_pingme','1'),(4,4,'_encloseme','1'),(5,4,'pb_scalar','pb post meta value'),(6,4,'pb_array','a:2:{s:4:\"size\";s:5:\"large\";s:5:\"flags\";a:3:{i:0;i:1;i:1;i:2;i:2;i:3;}}'),(7,4,'pb_multi','first'),(8,4,'pb_multi','second'),(9,5,'_wp_attached_file','pb-pixel.png'),(10,5,'_wp_attachment_metadata','a:6:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:8:\"filesize\";i:70;s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:13:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}s:3:\"alt\";s:0:\"\";}}'),(11,4,'_thumbnail_id','5'),(12,6,'_pingme','1'),(13,6,'_encloseme','1'),(14,7,'_pingme','1'),(15,7,'_encloseme','1'),(16,9,'_pingme','1'),(17,9,'_encloseme','1'),(18,10,'_pingme','1'),(19,10,'_encloseme','1'),(20,14,'_pingme','1'),(21,14,'_encloseme','1'),(22,14,'_wp_trash_meta_status','publish'),(23,14,'_wp_trash_meta_time','1767261600'),(24,14,'_wp_desired_post_slug','pb-trashed-post'),(25,21,'_menu_item_type','post_type'),(26,21,'_menu_item_menu_item_parent','0'),(27,21,'_menu_item_object_id','16'),(28,21,'_menu_item_object','page'),(29,21,'_menu_item_target',''),(30,21,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(31,21,'_menu_item_xfn',''),(32,21,'_menu_item_url',''),(33,22,'_menu_item_type','post_type'),(34,22,'_menu_item_menu_item_parent','21'),(35,22,'_menu_item_object_id','6'),(36,22,'_menu_item_object','post'),(37,22,'_menu_item_target',''),(38,22,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(39,22,'_menu_item_xfn',''),(40,22,'_menu_item_url',''),(41,23,'_menu_item_type','taxonomy'),(42,23,'_menu_item_menu_item_parent','0'),(43,23,'_menu_item_object_id','2'),(44,23,'_menu_item_object','category'),(45,23,'_menu_item_target',''),(46,23,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(47,23,'_menu_item_xfn',''),(48,23,'_menu_item_url',''),(49,24,'_menu_item_type','custom'),(50,24,'_menu_item_menu_item_parent','0'),(51,24,'_menu_item_object_id','24'),(52,24,'_menu_item_object','custom'),(53,24,'_menu_item_target',''),(54,24,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(55,24,'_menu_item_xfn',''),(56,24,'_menu_item_url','https://example.com/pressbridge'),(57,25,'_wp_attached_file','pb-pixel.png'),(58,25,'_wp_attachment_metadata','a:6:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:8:\"filesize\";i:70;s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:13:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}s:3:\"alt\";s:0:\"\";}}'),(59,26,'_wp_attached_file','pb-pixel.png'),(60,26,'_wp_attachment_metadata','a:6:{s:5:\"width\";i:1;s:6:\"height\";i:1;s:4:\"file\";s:12:\"pb-pixel.png\";s:8:\"filesize\";i:70;s:5:\"sizes\";a:0:{}s:10:\"image_meta\";a:13:{s:8:\"aperture\";s:1:\"0\";s:6:\"credit\";s:0:\"\";s:6:\"camera\";s:0:\"\";s:7:\"caption\";s:0:\"\";s:17:\"created_timestamp\";s:1:\"0\";s:9:\"copyright\";s:0:\"\";s:12:\"focal_length\";s:1:\"0\";s:3:\"iso\";s:1:\"0\";s:13:\"shutter_speed\";s:1:\"0\";s:5:\"title\";s:0:\"\";s:11:\"orientation\";s:1:\"0\";s:8:\"keywords\";a:0:{}s:3:\"alt\";s:0:\"\";}}'),(61,27,'_menu_item_type','custom'),(62,27,'_menu_item_menu_item_parent','0'),(63,27,'_menu_item_object_id','27'),(64,27,'_menu_item_object','custom'),(65,27,'_menu_item_target',''),(66,27,'_menu_item_classes','a:1:{i:0;s:0:\"\";}'),(67,27,'_menu_item_xfn',''),(68,27,'_menu_item_url','https://example.com/pressbridge-draft');
/*!40000 ALTER TABLE `xyz_postmeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `xyz_posts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xyz_posts` (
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
) ENGINE=InnoDB AUTO_INCREMENT=28 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `xyz_posts` DISABLE KEYS */;
INSERT INTO `xyz_posts` VALUES (4,2,'2026-01-01 10:04:00','2026-01-01 10:04:00','<p>A post with a featured image, meta and comments.</p>','PB Featured Post','','publish','open','closed','','pb-post-featured','','','2026-01-01 10:04:00','2026-01-01 10:04:00','',0,'http://pressbridge.test/?p=4',0,'post','',2),(5,2,'2026-01-01 10:05:00','2026-01-01 10:05:00','','PB Pixel','','inherit','open','closed','','pb-pixel','','','2026-01-01 10:05:00','2026-01-01 10:05:00','',4,'http://pressbridge.test/?attachment_id=5',0,'attachment','image/png',0),(6,2,'2026-01-01 10:06:00','2026-01-01 10:06:00','<p>This post is sticky.</p>','PB Sticky Post','','publish','open','closed','','pb-post-sticky','','','2026-01-01 10:06:00','2026-01-01 10:06:00','',0,'http://pressbridge.test/?p=6',0,'post','',0),(7,2,'2026-01-01 10:07:00','2026-01-01 10:07:00','<p>Second version of the text.</p>','PB Revised Post','','publish','open','closed','','pb-post-revised','','','2026-01-01 10:07:00','2026-01-01 10:07:00','',0,'http://pressbridge.test/?p=7',0,'post','',0),(8,1,'2026-01-01 10:08:00','2026-01-01 10:08:00','<p>Second version of the text.</p>','PB Revised Post','','inherit','closed','closed','','7-revision-v1','','','2026-01-01 10:08:00','2026-01-01 10:08:00','',7,'http://pressbridge.test/?p=8',0,'revision','',0),(9,2,'2026-01-01 10:09:00','2026-01-01 10:09:00','<p>Text before the shortcodes.</p>\n\n[gallery ids=\"5\"]\n\n[pb_note type=\"info\"]A note inside a shortcode.[/pb_note]','PB Shortcode Post','','publish','open','closed','','pb-post-shortcodes','','','2026-01-01 10:09:00','2026-01-01 10:09:00','',0,'http://pressbridge.test/?p=9',0,'post','',0),(10,2,'2026-01-01 10:10:00','2026-01-01 10:10:00','<!-- wp:paragraph -->\n<p>An opening paragraph block.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:group {\"className\":\"pb-group\"} -->\n<div class=\"wp-block-group pb-group\"><!-- wp:heading {\"level\":3} -->\n<h3>A heading inside a group</h3>\n<!-- /wp:heading -->\n\n<!-- wp:columns -->\n<div class=\"wp-block-columns\"><!-- wp:column -->\n<div class=\"wp-block-column\"><!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"has-text-align-center\">Left column.</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:column -->\n\n<!-- wp:column -->\n<div class=\"wp-block-column\"><!-- wp:paragraph -->\n<p>Right column.</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:column --></div>\n<!-- /wp:columns --></div>\n<!-- /wp:group -->\n\n<!-- wp:latest-posts {\"postsToShow\":2} /-->','PB Block Post','','publish','open','closed','','pb-post-blocks','','','2026-01-01 10:10:00','2026-01-01 10:10:00','',0,'http://pressbridge.test/?p=10',0,'post','',0),(11,2,'2026-01-01 10:11:00','2026-01-01 10:11:00','<p>A draft.</p>','PB Draft Post','','draft','open','closed','','pb-draft-post','','','2026-01-01 10:11:00','2026-01-01 10:11:00','',0,'http://pressbridge.test/?p=11',0,'post','',0),(12,2,'2036-01-01 10:00:00','2036-01-01 10:00:00','<p>A scheduled post.</p>','PB Future Post','','future','open','closed','','pb-future-post','','','2036-01-01 10:00:00','2036-01-01 10:00:00','',0,'http://pressbridge.test/?p=12',0,'post','',0),(13,2,'2026-01-01 10:13:00','2026-01-01 10:13:00','<p>A private post.</p>','PB Private Post','','private','open','closed','','pb-private-post','','','2026-01-01 10:13:00','2026-01-01 10:13:00','',0,'http://pressbridge.test/?p=13',0,'post','',0),(14,2,'2026-01-01 10:14:00','2026-01-01 10:14:00','<p>A post in the trash.</p>','PB Trashed Post','','trash','open','closed','','pb-trashed-post__trashed','','','2026-01-01 10:14:00','2026-01-01 10:14:00','',0,'http://pressbridge.test/?p=14',0,'post','',0),(15,1,'2026-01-01 10:15:00','2026-01-01 10:15:00','<p>A post in the trash.</p>','PB Trashed Post','','inherit','closed','closed','','14-revision-v1','','','2026-01-01 10:15:00','2026-01-01 10:15:00','',14,'http://pressbridge.test/?p=15',0,'revision','',0),(16,1,'2026-01-01 10:16:00','2026-01-01 10:16:00','<p>A parent page.</p>','PB Parent Page','','publish','closed','closed','','pb-parent-page','','','2026-01-01 10:16:00','2026-01-01 10:16:00','',0,'http://pressbridge.test/?page_id=16',0,'page','',0),(17,1,'2026-01-01 10:17:00','2026-01-01 10:17:00','<p>A child page.</p>','PB Child Page','','publish','closed','closed','','pb-child-page','','','2026-01-01 10:17:00','2026-01-01 10:17:00','',16,'http://pressbridge.test/?page_id=17',0,'page','',0),(18,3,'2026-01-01 10:18:00','2026-01-01 10:18:00','<p>A book entry.</p>','PB Book One','','publish','closed','closed','','pb-book-one','','','2026-01-01 10:18:00','2026-01-01 10:18:00','',0,'http://pressbridge.test/?book=pb-book-one',0,'book','',0),(19,3,'2026-01-01 10:19:00','2026-01-01 10:19:00','<p>A book entry.</p>','PB Book Two','','publish','closed','closed','','pb-book-two','','','2026-01-01 10:19:00','2026-01-01 10:19:00','',0,'http://pressbridge.test/?book=pb-book-two',0,'book','',0),(20,3,'2026-01-01 10:20:00','2026-01-01 10:20:00','<p>A book entry.</p>','PB Book Three','','publish','closed','closed','','pb-book-three','','','2026-01-01 10:20:00','2026-01-01 10:20:00','',0,'http://pressbridge.test/?book=pb-book-three',0,'book','',0),(21,1,'2026-01-01 10:21:00','2026-01-01 10:21:00',' ','','','publish','closed','closed','','21','','','2026-01-01 10:21:00','2026-01-01 10:21:00','',0,'http://pressbridge.test/?p=21',1,'nav_menu_item','',0),(22,1,'2026-01-01 10:22:00','2026-01-01 10:22:00',' ','','','publish','closed','closed','','22','','','2026-01-01 10:22:00','2026-01-01 10:22:00','',0,'http://pressbridge.test/?p=22',2,'nav_menu_item','',0),(23,1,'2026-01-01 10:23:00','2026-01-01 10:23:00',' ','','','publish','closed','closed','','23','','','2026-01-01 10:23:00','2026-01-01 10:23:00','',0,'http://pressbridge.test/?p=23',3,'nav_menu_item','',0),(24,1,'2026-01-01 10:24:00','2026-01-01 10:24:00','','PB Link','','publish','closed','closed','','pb-link','','','2026-01-01 10:24:00','2026-01-01 10:24:00','',0,'http://pressbridge.test/?p=24',4,'nav_menu_item','',0),(25,2,'2026-01-01 10:25:00','2026-01-01 10:25:00','','PB Media Published','','inherit','open','closed','','pb-media-published','','','2026-01-01 10:25:00','2026-01-01 10:25:00','',6,'http://pressbridge.test/?attachment_id=25',0,'attachment','image/png',0),(26,2,'2026-01-01 10:26:00','2026-01-01 10:26:00','','PB Media Draft','','inherit','open','closed','','pb-media-draft','','','2026-01-01 10:26:00','2026-01-01 10:26:00','',11,'http://pressbridge.test/?attachment_id=26',0,'attachment','image/png',0),(27,1,'2026-01-01 10:27:00','2026-01-01 10:27:00','','PB Draft Item','','draft','closed','closed','','','','','2026-01-01 10:27:00','2026-01-01 10:27:00','',0,'http://pressbridge.test/?p=27',5,'nav_menu_item','',0);
/*!40000 ALTER TABLE `xyz_posts` ENABLE KEYS */;
DROP TABLE IF EXISTS `xyz_term_relationships`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xyz_term_relationships` (
  `object_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `term_taxonomy_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `term_order` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`object_id`,`term_taxonomy_id`),
  KEY `term_taxonomy_id` (`term_taxonomy_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `xyz_term_relationships` DISABLE KEYS */;
INSERT INTO `xyz_term_relationships` VALUES (4,2,0),(4,4,0),(4,5,0),(6,3,0),(6,6,0),(7,1,0),(9,1,0),(10,1,0),(11,1,0),(12,1,0),(13,1,0),(14,1,0),(18,7,0),(19,8,0),(20,9,0),(21,10,0),(22,10,0),(23,10,0),(24,10,0),(25,16,0),(26,16,0),(27,10,0);
/*!40000 ALTER TABLE `xyz_term_relationships` ENABLE KEYS */;
DROP TABLE IF EXISTS `xyz_term_taxonomy`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xyz_term_taxonomy` (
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

/*!40000 ALTER TABLE `xyz_term_taxonomy` DISABLE KEYS */;
INSERT INTO `xyz_term_taxonomy` VALUES (1,1,'category','',0,3),(2,2,'category','',0,1),(3,3,'category','',2,1),(4,4,'post_tag','',0,1),(5,5,'post_tag','',0,1),(6,6,'post_tag','',0,1),(7,7,'genre','',0,1),(8,8,'genre','',7,1),(9,9,'genre','',0,1),(10,10,'nav_menu','',0,4),(11,11,'category','',0,0),(12,12,'category','',0,0),(13,13,'category','',0,0),(14,14,'category','',0,0),(15,15,'category','',0,0),(16,16,'post_tag','',0,0),(17,18,'category','',0,0),(18,19,'category','',18,0);
/*!40000 ALTER TABLE `xyz_term_taxonomy` ENABLE KEYS */;
DROP TABLE IF EXISTS `xyz_termmeta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xyz_termmeta` (
  `meta_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `term_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`meta_id`),
  KEY `term_id` (`term_id`),
  KEY `meta_key` (`meta_key`(191))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `xyz_termmeta` DISABLE KEYS */;
INSERT INTO `xyz_termmeta` VALUES (1,2,'pb_term_note','pb term meta value');
/*!40000 ALTER TABLE `xyz_termmeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `xyz_terms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xyz_terms` (
  `term_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `slug` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `term_group` bigint(10) NOT NULL DEFAULT '0',
  PRIMARY KEY (`term_id`),
  KEY `slug` (`slug`(191)),
  KEY `name` (`name`(191))
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `xyz_terms` DISABLE KEYS */;
INSERT INTO `xyz_terms` VALUES (1,'Uncategorized','uncategorized',0),(2,'PB News','pb-news',0),(3,'PB Local News','pb-local-news',0),(4,'PB Tag One','pb-tag-one',0),(5,'PB Tag Two','pb-tag-two',0),(6,'PB Tag Three','pb-tag-three',0),(7,'PB Fiction','pb-fiction',0),(8,'PB Fantasy','pb-fantasy',0),(9,'PB Non-fiction','pb-non-fiction',0),(10,'Main','main',0),(11,'PB Arts &amp; Crafts bold','pb-arts-crafts-bold',0),(12,'PB Email @ Work','pb-email-work',0),(13,'PB خبر','pb-%d8%ae%d8%a8%d8%b1',0),(14,'PB Café Crème','pb-cafe-creme',0),(15,'PB \"Quoted\" Name','pb-quoted-name',0),(16,'PB Media Tag','pb-media-tag',0),(18,'PB Tree Parent','pb-tree-parent',0),(19,'PB Tree Child','pb-tree-child',0);
/*!40000 ALTER TABLE `xyz_terms` ENABLE KEYS */;
DROP TABLE IF EXISTS `xyz_usermeta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xyz_usermeta` (
  `umeta_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `meta_key` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`umeta_id`),
  KEY `user_id` (`user_id`),
  KEY `meta_key` (`meta_key`(191))
) ENGINE=InnoDB AUTO_INCREMENT=185 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `xyz_usermeta` DISABLE KEYS */;
INSERT INTO `xyz_usermeta` VALUES (1,1,'nickname','admin'),(2,1,'first_name',''),(3,1,'last_name',''),(4,1,'description',''),(5,1,'rich_editing','true'),(6,1,'syntax_highlighting','true'),(7,1,'infinite_scrolling','true'),(8,1,'comment_shortcuts','false'),(9,1,'admin_color','modern'),(10,1,'use_ssl','0'),(11,1,'show_admin_bar_front','true'),(12,1,'locale',''),(13,1,'xyz_capabilities','a:1:{s:13:\"administrator\";b:1;}'),(14,1,'xyz_user_level','10'),(15,1,'dismissed_wp_pointers',''),(16,1,'show_welcome_panel','1'),(17,2,'nickname','editor1'),(18,2,'first_name','Ed'),(19,2,'last_name','One'),(20,2,'description','PB editor bio'),(21,2,'rich_editing','true'),(22,2,'syntax_highlighting','true'),(23,2,'infinite_scrolling','true'),(24,2,'comment_shortcuts','false'),(25,2,'admin_color','modern'),(26,2,'use_ssl','0'),(27,2,'show_admin_bar_front','true'),(28,2,'locale',''),(29,2,'xyz_capabilities','a:1:{s:6:\"editor\";b:1;}'),(30,2,'xyz_user_level','7'),(31,2,'dismissed_wp_pointers',''),(32,3,'nickname','author1'),(33,3,'first_name',''),(34,3,'last_name',''),(35,3,'description',''),(36,3,'rich_editing','true'),(37,3,'syntax_highlighting','true'),(38,3,'infinite_scrolling','true'),(39,3,'comment_shortcuts','false'),(40,3,'admin_color','modern'),(41,3,'use_ssl','0'),(42,3,'show_admin_bar_front','true'),(43,3,'locale',''),(44,3,'xyz_capabilities','a:1:{s:6:\"author\";b:1;}'),(45,3,'xyz_user_level','2'),(46,3,'dismissed_wp_pointers',''),(47,4,'nickname','subscriber1'),(48,4,'first_name',''),(49,4,'last_name',''),(50,4,'description',''),(51,4,'rich_editing','true'),(52,4,'syntax_highlighting','true'),(53,4,'infinite_scrolling','true'),(54,4,'comment_shortcuts','false'),(55,4,'admin_color','modern'),(56,4,'use_ssl','0'),(57,4,'show_admin_bar_front','true'),(58,4,'locale',''),(59,4,'xyz_capabilities','a:1:{s:10:\"subscriber\";b:1;}'),(60,4,'xyz_user_level','0'),(61,4,'dismissed_wp_pointers',''),(62,5,'nickname','multi'),(63,5,'first_name',''),(64,5,'last_name',''),(65,5,'description',''),(66,5,'rich_editing','true'),(67,5,'syntax_highlighting','true'),(68,5,'infinite_scrolling','true'),(69,5,'comment_shortcuts','false'),(70,5,'admin_color','modern'),(71,5,'use_ssl','0'),(72,5,'show_admin_bar_front','true'),(73,5,'locale',''),(74,5,'xyz_capabilities','a:2:{s:6:\"editor\";b:1;s:6:\"author\";b:1;}'),(75,5,'xyz_user_level','7'),(76,5,'dismissed_wp_pointers',''),(77,2,'pb_scalar','pb user meta value'),(78,2,'pb_array','a:2:{s:6:\"colour\";s:4:\"blue\";s:4:\"tags\";a:2:{i:0;s:3:\"one\";i:1;s:3:\"two\";}}'),(79,2,'_application_passwords','a:1:{i:0;a:7:{s:4:\"uuid\";s:36:\"0b1c5e2a-7f3d-4c1e-9a2b-5d6e7f8a9b0c\";s:6:\"app_id\";s:0:\"\";s:4:\"name\";s:19:\"PressBridge fixture\";s:8:\"password\";s:49:\"$generic$JyDvmYbKVNSU0kAtDPFX8iG_s9S77Vz8NCaU9GA7\";s:7:\"created\";i:1767265200;s:9:\"last_used\";N;s:7:\"last_ip\";N;}}'),(80,6,'nickname','pbcaps'),(81,6,'first_name',''),(82,6,'last_name',''),(83,6,'description',''),(84,6,'rich_editing','true'),(85,6,'syntax_highlighting','true'),(86,6,'infinite_scrolling','true'),(87,6,'comment_shortcuts','false'),(88,6,'admin_color','modern'),(89,6,'use_ssl','0'),(90,6,'show_admin_bar_front','true'),(91,6,'locale',''),(92,6,'xyz_capabilities','a:3:{s:10:\"subscriber\";b:1;s:13:\"pb_custom_cap\";b:1;s:4:\"read\";b:0;}'),(93,6,'xyz_user_level','0'),(94,6,'dismissed_wp_pointers',''),(95,7,'nickname','pbcustom'),(96,7,'first_name',''),(97,7,'last_name',''),(98,7,'description',''),(99,7,'rich_editing','true'),(100,7,'syntax_highlighting','true'),(101,7,'infinite_scrolling','true'),(102,7,'comment_shortcuts','false'),(103,7,'admin_color','modern'),(104,7,'use_ssl','0'),(105,7,'show_admin_bar_front','true'),(106,7,'locale',''),(107,7,'xyz_capabilities','a:1:{s:7:\"pb_role\";b:1;}'),(108,7,'xyz_user_level','3'),(109,7,'dismissed_wp_pointers',''),(110,8,'nickname','pbgone'),(111,8,'first_name',''),(112,8,'last_name',''),(113,8,'description',''),(114,8,'rich_editing','true'),(115,8,'syntax_highlighting','true'),(116,8,'infinite_scrolling','true'),(117,8,'comment_shortcuts','false'),(118,8,'admin_color','modern'),(119,8,'use_ssl','0'),(120,8,'show_admin_bar_front','true'),(121,8,'locale',''),(122,8,'xyz_capabilities','a:1:{s:7:\"pb_gone\";b:1;}'),(123,8,'xyz_user_level','0'),(124,8,'dismissed_wp_pointers',''),(125,9,'nickname','pbassign'),(126,9,'first_name',''),(127,9,'last_name',''),(128,9,'description',''),(129,9,'rich_editing','true'),(130,9,'syntax_highlighting','true'),(131,9,'infinite_scrolling','true'),(132,9,'comment_shortcuts','false'),(133,9,'admin_color','modern'),(134,9,'use_ssl','0'),(135,9,'show_admin_bar_front','true'),(136,9,'locale',''),(137,9,'xyz_capabilities','a:2:{s:10:\"subscriber\";b:1;s:6:\"author\";b:1;}'),(138,9,'xyz_user_level','2'),(139,9,'dismissed_wp_pointers',''),(140,10,'nickname','pbassign_twin'),(141,10,'first_name',''),(142,10,'last_name',''),(143,10,'description',''),(144,10,'rich_editing','true'),(145,10,'syntax_highlighting','true'),(146,10,'infinite_scrolling','true'),(147,10,'comment_shortcuts','false'),(148,10,'admin_color','modern'),(149,10,'use_ssl','0'),(150,10,'show_admin_bar_front','true'),(151,10,'locale',''),(152,10,'xyz_capabilities','a:1:{s:10:\"subscriber\";b:1;}'),(153,10,'xyz_user_level','0'),(154,10,'dismissed_wp_pointers',''),(155,11,'nickname','pbremove'),(156,11,'first_name',''),(157,11,'last_name',''),(158,11,'description',''),(159,11,'rich_editing','true'),(160,11,'syntax_highlighting','true'),(161,11,'infinite_scrolling','true'),(162,11,'comment_shortcuts','false'),(163,11,'admin_color','modern'),(164,11,'use_ssl','0'),(165,11,'show_admin_bar_front','true'),(166,11,'locale',''),(167,11,'xyz_capabilities','a:1:{s:6:\"author\";b:1;}'),(168,11,'xyz_user_level','2'),(169,11,'dismissed_wp_pointers',''),(170,12,'nickname','pbremove_twin'),(171,12,'first_name',''),(172,12,'last_name',''),(173,12,'description',''),(174,12,'rich_editing','true'),(175,12,'syntax_highlighting','true'),(176,12,'infinite_scrolling','true'),(177,12,'comment_shortcuts','false'),(178,12,'admin_color','modern'),(179,12,'use_ssl','0'),(180,12,'show_admin_bar_front','true'),(181,12,'locale',''),(182,12,'xyz_capabilities','a:2:{s:6:\"editor\";b:1;s:6:\"author\";b:1;}'),(183,12,'xyz_user_level','7'),(184,12,'dismissed_wp_pointers','');
/*!40000 ALTER TABLE `xyz_usermeta` ENABLE KEYS */;
DROP TABLE IF EXISTS `xyz_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `xyz_users` (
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
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `xyz_users` DISABLE KEYS */;
INSERT INTO `xyz_users` VALUES (1,'admin','$wp$2y$12$HN.bdRkyOg/TQAWWk.4eCOZSAoZgXVtjM2leckhKRWsm.xaFjuD.S','admin','admin@pressbridge.test','http://pressbridge.test','2025-12-31 10:01:00','',0,'admin'),(2,'editor1','$wp$2y$12$7ofByle3BSlXJJhfbnuLnedWZ9xPNkOjvQqT9A5qed58IfPM8jxpO','editor1','editor1@pressbridge.test','','2025-12-31 10:02:00','',0,'Editor One'),(3,'author1','$wp$2y$12$buNMYxfwZDC06KTC2Pv3JOYsZFEWbVZG/K0YZSQhyFFJroj9QRHxi','author1','author1@pressbridge.test','','2025-12-31 10:03:00','',0,'Author One'),(4,'subscriber1','$wp$2y$12$yX.UB.T79sdheWd67hF5He8lahQoqZqRInZDSUtohzbqDAeFm.8ae','subscriber1','subscriber1@pressbridge.test','','2025-12-31 10:04:00','',0,'Subscriber One'),(5,'multi','$wp$2y$12$r0zWmo4b8bZFUF37x/tEjejFDtTLgg1v0Mqhd/pt/r2Gevm2MeY0m','multi','multi@pressbridge.test','','2025-12-31 10:05:00','',0,'Multi Role'),(6,'pbcaps','$wp$2y$12$skba7Tc.YCCngReAko7d.eleZkIAFvy692m6vku2gGtWmX5vF5/Sy','pbcaps','pbcaps@pressbridge.test','','2025-12-31 10:06:00','',0,'pbcaps'),(7,'pbcustom','$wp$2y$12$S0f6.hk.YcZ36xUWx16SnO5HKf16aSB1P/SBaSQmXjhApzi07YJOy','pbcustom','pbcustom@pressbridge.test','','2025-12-31 10:07:00','',0,'pbcustom'),(8,'pbgone','$wp$2y$12$NlEQ4QeUB0KL.039P.G9hendZMKGfSNk6c4Wq9P6z0Op7/N6vWIny','pbgone','pbgone@pressbridge.test','','2025-12-31 10:08:00','',0,'pbgone'),(9,'pbassign','$wp$2y$12$FG9EN65WBAOZp2w498yKJuLmxQ.kUmypmXBh56HPk2tl7TLEhX98q','pbassign','pbassign@pressbridge.test','','2025-12-31 10:09:00','',0,'pbassign'),(10,'pbassign_twin','$wp$2y$12$.pfohteC4xW/NJEZqBJMKOssNmt3nFi6KMNcYz3/YiL0ecWaNGnqO','pbassign_twin','pbassign_twin@pressbridge.test','','2025-12-31 10:10:00','',0,'pbassign_twin'),(11,'pbremove','$wp$2y$12$3MIhfb3MggphTSX36sbDduadXEUqGcFjgNT0GGTpNEenR5tKdbxCu','pbremove','pbremove@pressbridge.test','','2025-12-31 10:11:00','',0,'pbremove'),(12,'pbremove_twin','$wp$2y$12$GjFVUvsWTRSfhJwI2jV.luNlWO1OCJ2HCwzKO5xVR2RlysLpDF3wG','pbremove_twin','pbremove_twin@pressbridge.test','','2025-12-31 10:12:00','',0,'pbremove_twin');
/*!40000 ALTER TABLE `xyz_users` ENABLE KEYS */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

