-- ============================================================
-- InfinityFree 博客 MySQL 建表脚本
-- 字符集：utf8mb4 / 排序：utf8mb4_unicode_ci
-- 引擎：InnoDB
--
-- 使用方法：在 InfinityFree 控制台 → phpMyAdmin 中导入本文件，
--          或在 SQL 标签页逐段粘贴执行。
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------
-- 站点配置：key -> value（value 可为 JSON 字符串）
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `config` (
  `key_name` VARCHAR(255) NOT NULL,
  `value` TEXT NULL,
  PRIMARY KEY (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 文章
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `posts` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(255) NOT NULL,
  `title` VARCHAR(500) NOT NULL,
  `description` TEXT NULL,
  `content` LONGTEXT NULL,
  `tags` VARCHAR(500) NULL COMMENT 'JSON 数组字符串',
  `cover` VARCHAR(1000) NULL,
  `date` DATETIME NULL,
  `status` ENUM('published','draft') NOT NULL DEFAULT 'published',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_posts_slug` (`slug`),
  KEY `idx_posts_date` (`date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 杂谈
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `chatters` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(255) NOT NULL,
  `title` VARCHAR(500) NULL,
  `content` TEXT NULL,
  `tags` VARCHAR(500) NULL,
  `mood` VARCHAR(100) NULL,
  `cover` VARCHAR(1000) NULL,
  `date` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_chatters_slug` (`slug`),
  KEY `idx_chatters_date` (`date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 说说
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `moments` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `content` TEXT NULL,
  `location` VARCHAR(255) NULL,
  `images` TEXT NULL COMMENT 'JSON 数组字符串',
  `date` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_moments_date` (`date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 公告
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `announcements` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `content` TEXT NULL,
  `link` VARCHAR(1000) NULL,
  `style` VARCHAR(100) NULL DEFAULT 'plain',
  `color_from` VARCHAR(20) NULL,
  `color_to` VARCHAR(20) NULL,
  `scheduled_at` DATETIME NULL,
  `enabled` TINYINT NOT NULL DEFAULT 1,
  `updated_at` DATETIME NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 项目
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `projects` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NULL,
  `description` TEXT NULL,
  `icon` VARCHAR(1000) NULL,
  `github_url` VARCHAR(1000) NULL,
  `tags` VARCHAR(500) NULL COMMENT 'JSON 数组字符串',
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_projects_sort` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 催更计数
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `urge_server` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_fingerprint` VARCHAR(255) NULL,
  `created_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_urge_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 照片墙
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `photos` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `filename` VARCHAR(500) NULL,
  `type` ENUM('image','video') NOT NULL DEFAULT 'image',
  `created_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_photos_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 友链
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `friends` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NULL,
  `url` VARCHAR(1000) NULL,
  `avatar` VARCHAR(1000) NULL,
  `description` VARCHAR(500) NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_friends_sort` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
