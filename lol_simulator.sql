-- =====================================================================
-- LOL SIMULATOR - Co so du lieu mo phong mua giai LMHT 2026
-- Chay trong phpMyAdmin (Laragon): tab SQL, hoac Import file nay.
-- Yeu cau: MySQL 5.7+ / MariaDB 10.3+
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `lol_simulator`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `lol_simulator`;

SET FOREIGN_KEY_CHECKS = 0;
DROP VIEW  IF EXISTS `v_match_history`;
DROP TABLE IF EXISTS `monte_carlo_results`;
DROP TABLE IF EXISTS `simulation_results`;
DROP TABLE IF EXISTS `match_games`;
DROP TABLE IF EXISTS `championship_point_rules`;
DROP TABLE IF EXISTS `championship_points`;
DROP TABLE IF EXISTS `players`;
DROP TABLE IF EXISTS `qualifications`;
DROP TABLE IF EXISTS `standings`;
DROP TABLE IF EXISTS `matches`;
DROP TABLE IF EXISTS `stage_teams`;
DROP TABLE IF EXISTS `stages`;
DROP TABLE IF EXISTS `simulations`;
DROP TABLE IF EXISTS `monte_carlo_runs`;
DROP TABLE IF EXISTS `teams`;
DROP TABLE IF EXISTS `regions`;
DROP TABLE IF EXISTS `tournaments`;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. regions: 6 khu vuc
-- ---------------------------------------------------------------------
CREATE TABLE `regions` (
  `id`     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`   VARCHAR(10)  NOT NULL,
  `name`   VARCHAR(60)  NOT NULL,
  `rating` INT          NOT NULL,
  `logo_path` VARCHAR(255) NULL COMMENT 'duong dan logo giai khu vuc, vd: logos/regions/LCK.png',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_regions_code` (`code`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 1b. tournaments: cac giai (First Stand, MSI, EWC, Worlds, DCGI, Split 1-3) + logo
--     code trung voi cot stages.tournament
-- ---------------------------------------------------------------------
CREATE TABLE `tournaments` (
  `id`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`      VARCHAR(20)  NOT NULL,
  `name`      VARCHAR(80)  NOT NULL,
  `is_international` TINYINT(1) NOT NULL DEFAULT 0,
  `logo_path` VARCHAR(255) NULL COMMENT 'vd: logos/tournaments/MSI.png',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tournaments_code` (`code`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. teams: 60 doi chinh (rating lay tu file luat) + 4 doi khach moi (is_guest = 1)
-- ---------------------------------------------------------------------
CREATE TABLE `teams` (
  `id`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `region_id` INT UNSIGNED NOT NULL,
  `code`      VARCHAR(10)  NOT NULL,
  `name`      VARCHAR(60)  NOT NULL,
  `rating`    INT          NOT NULL,
  `is_guest`  TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = doi khach moi, chi du Lock-in',
  `logo_path` VARCHAR(255) NULL COMMENT 'duong dan logo doi, vd: logos/teams/BLG.png',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_teams_code` (`code`),
  KEY `idx_teams_region` (`region_id`),
  CONSTRAINT `fk_teams_region` FOREIGN KEY (`region_id`) REFERENCES `regions` (`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2b. players: tuyen thu, nhap truc tiep tren web, CHI HIEN THI
--     (khong anh huong rating doi)
-- ---------------------------------------------------------------------
CREATE TABLE `players` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `team_id`    INT UNSIGNED NOT NULL,
  `nickname`   VARCHAR(40)  NOT NULL,
  `full_name`  VARCHAR(80)  NULL,
  `role`       ENUM('TOP','JUNGLE','MID','ADC','SUPPORT') NOT NULL,
  `is_starter` TINYINT(1)   NOT NULL DEFAULT 1,
  `photo_path` VARCHAR(255) NULL COMMENT 'vd: photos/players/xxx.png',
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_players_team_nick` (`team_id`,`nickname`),
  CONSTRAINT `fk_players_team` FOREIGN KEY (`team_id`) REFERENCES `teams` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2c. monte_carlo_runs: moi lan chay Monte Carlo (lap N mua giai)
--     Ket qua tong hop nam o bang monte_carlo_results.
-- ---------------------------------------------------------------------
CREATE TABLE `monte_carlo_runs` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `label`           VARCHAR(80)  NULL,
  `num_simulations` INT UNSIGNED NOT NULL COMMENT 'so mua giai can chay',
  `progress`        INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'so mua giai da chay xong (thanh tien do)',
  `base_seed`       BIGINT       NOT NULL COMMENT 'seed goc, moi mua giai dung seed = base_seed + so thu tu',
  `status`          ENUM('pending','running','finished','failed') NOT NULL DEFAULT 'pending',
  `config`          JSON         NULL COMMENT 'cau hinh khi chay (ghi chu, tuy chon)',
  `started_at`      TIMESTAMP    NULL DEFAULT NULL,
  `finished_at`     TIMESTAMP    NULL DEFAULT NULL,
  `created_at`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. simulations: moi lan chay mo phong (seed de tai hien ket qua)
-- ---------------------------------------------------------------------
CREATE TABLE `simulations` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `seed`       BIGINT       NOT NULL,
  `status`     ENUM('pending','running','finished','failed') NOT NULL DEFAULT 'pending',
  `monte_carlo_run_id` INT UNSIGNED NULL COMMENT 'NULL = lan chay don le; co gia tri = thuoc 1 lan Monte Carlo',
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sim_mc` (`monte_carlo_run_id`),
  CONSTRAINT `fk_sim_mc` FOREIGN KEY (`monte_carlo_run_id`) REFERENCES `monte_carlo_runs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. stages: tung giai doan cua mua giai
--    Thu tu giai: LI -> SPLIT1 -> FIRST_STAND -> SPLIT2 -> MSI -> EWC -> SPLIT3 -> WORLDS + DCGI (song song)
--    region_id = NULL neu la giai quoc te (Lock-in, First Stand, MSI, EWC, Worlds, DCGI)
-- ---------------------------------------------------------------------
CREATE TABLE `stages` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `simulation_id` INT UNSIGNED NOT NULL,
  `tournament`    ENUM('SPLIT1','FIRST_STAND','SPLIT2','MSI','SPLIT3','WORLDS','DCGI','EWC','LI') NOT NULL,
  `region_id`     INT UNSIGNED NULL,
  `name`          VARCHAR(80)  NOT NULL,
  `format`        VARCHAR(40)  NOT NULL COMMENT 'ROUND_ROBIN, DOUBLE_ELIM, PLAY_IN, SWISS, GROUP...',
  `stage_order`   INT          NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_stages_sim` (`simulation_id`),
  KEY `idx_stages_region` (`region_id`),
  CONSTRAINT `fk_stages_sim`    FOREIGN KEY (`simulation_id`) REFERENCES `simulations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_stages_region` FOREIGN KEY (`region_id`)     REFERENCES `regions` (`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. stage_teams: doi tham du, hat giong, nguon suat
-- ---------------------------------------------------------------------
CREATE TABLE `stage_teams` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `stage_id`   INT UNSIGNED NOT NULL,
  `team_id`    INT UNSIGNED NOT NULL,
  `seed`       TINYINT UNSIGNED NULL,
  `group_name` VARCHAR(30)  NULL,
  `source`     VARCHAR(80)  NULL COMMENT 'vi du: LCK Split 1 - Vo dich',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_stage_team` (`stage_id`,`team_id`),
  KEY `idx_stage_teams_team` (`team_id`),
  CONSTRAINT `fk_stage_teams_stage` FOREIGN KEY (`stage_id`) REFERENCES `stages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_stage_teams_team`  FOREIGN KEY (`team_id`)  REFERENCES `teams` (`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. matches: moi tran dau, kem lien ket toi tran ke tiep trong bracket
-- ---------------------------------------------------------------------
CREATE TABLE `matches` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `stage_id`         INT UNSIGNED NOT NULL,
  `round_name`       VARCHAR(40)  NOT NULL,
  `bracket_slot`     VARCHAR(20)  NULL,
  `team_a_id`        INT UNSIGNED NULL,
  `team_b_id`        INT UNSIGNED NULL,
  `best_of`          TINYINT UNSIGNED NOT NULL DEFAULT 3,
  `score_a`          TINYINT UNSIGNED NULL,
  `score_b`          TINYINT UNSIGNED NULL,
  `winner_id`        INT UNSIGNED NULL,
  `winner_next_slot` VARCHAR(20)  NULL,
  `loser_next_slot`  VARCHAR(20)  NULL,
  `sequence_no`      INT UNSIGNED NULL COMMENT 'thu tu tran trong giai (de phat lai lich su)',
  `rating_a`         INT          NULL COMMENT 'rating doi A luc dau (luu lai de truy vet)',
  `rating_b`         INT          NULL,
  `win_prob_a`       DECIMAL(6,5) NULL COMMENT 'xac suat doi A thang 1 van theo Elo',
  `created_at`       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_matches_stage` (`stage_id`),
  KEY `idx_matches_seq` (`stage_id`,`sequence_no`),
  KEY `idx_matches_a` (`team_a_id`),
  KEY `idx_matches_b` (`team_b_id`),
  KEY `idx_matches_winner` (`winner_id`),
  CONSTRAINT `fk_matches_stage`  FOREIGN KEY (`stage_id`)  REFERENCES `stages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_matches_a`      FOREIGN KEY (`team_a_id`) REFERENCES `teams` (`id`),
  CONSTRAINT `fk_matches_b`      FOREIGN KEY (`team_b_id`) REFERENCES `teams` (`id`),
  CONSTRAINT `fk_matches_winner` FOREIGN KEY (`winner_id`) REFERENCES `teams` (`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6b. match_games: ket qua tung van trong 1 tran Bo3/Bo5 (lich su chi tiet)
-- ---------------------------------------------------------------------
CREATE TABLE `match_games` (
  `id`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `match_id`  INT UNSIGNED NOT NULL,
  `game_no`   TINYINT UNSIGNED NOT NULL,
  `winner_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_match_game` (`match_id`,`game_no`),
  KEY `idx_games_winner` (`winner_id`),
  CONSTRAINT `fk_games_match`  FOREIGN KEY (`match_id`)  REFERENCES `matches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_games_winner` FOREIGN KEY (`winner_id`) REFERENCES `teams` (`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. standings: bang xep hang vong bang
-- ---------------------------------------------------------------------
CREATE TABLE `standings` (
  `stage_id`      INT UNSIGNED NOT NULL,
  `team_id`       INT UNSIGNED NOT NULL,
  `wins`          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `losses`        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `game_wins`     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `game_losses`   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `rank_position` TINYINT UNSIGNED NULL,
  PRIMARY KEY (`stage_id`,`team_id`),
  KEY `idx_standings_team` (`team_id`),
  CONSTRAINT `fk_standings_stage` FOREIGN KEY (`stage_id`) REFERENCES `stages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_standings_team`  FOREIGN KEY (`team_id`)  REFERENCES `teams` (`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. qualifications: suat di tiep (First Seed, Second Seed, Worlds seed...)
-- ---------------------------------------------------------------------
CREATE TABLE `qualifications` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `simulation_id` INT UNSIGNED NOT NULL,
  `team_id`       INT UNSIGNED NOT NULL,
  `from_stage_id` INT UNSIGNED NOT NULL,
  `to_tournament` ENUM('FIRST_STAND','MSI','EWC','WORLDS','DCGI','SPLIT2','SPLIT3') NOT NULL,
  `slot_label`    VARCHAR(40)  NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_qual_sim` (`simulation_id`),
  KEY `idx_qual_team` (`team_id`),
  KEY `idx_qual_stage` (`from_stage_id`),
  CONSTRAINT `fk_qual_sim`   FOREIGN KEY (`simulation_id`) REFERENCES `simulations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_qual_team`  FOREIGN KEY (`team_id`)       REFERENCES `teams` (`id`),
  CONSTRAINT `fk_qual_stage` FOREIGN KEY (`from_stage_id`) REFERENCES `stages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 9. championship_points: diem tung split cua moi doi (LPL, LCP, LEC, LCS, CBLOL)
--    Diem CONG DON Split 1 + 2 + 3 de xep seed Worlds.
--    Bang diem: xem bang championship_point_rules ben duoi.
-- ---------------------------------------------------------------------
CREATE TABLE `championship_points` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `simulation_id` INT UNSIGNED NOT NULL,
  `team_id`       INT UNSIGNED NOT NULL,
  `split`         ENUM('SPLIT1','SPLIT2','SPLIT3') NOT NULL,
  `points`        INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cp` (`simulation_id`,`team_id`,`split`),
  KEY `idx_cp_team` (`team_id`),
  CONSTRAINT `fk_cp_sim`  FOREIGN KEY (`simulation_id`) REFERENCES `simulations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cp_team` FOREIGN KEY (`team_id`)       REFERENCES `teams` (`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 10. championship_point_rules: bang diem theo hang cua tung khu vuc/split
--     phase: FINAL    = diem theo thu hang chung cuoc cua split (LPL, LEC, LCS, CBLOL)
--            REGULAR  = diem theo thu hang vong bang (LCP)
--            PLAYOFF  = diem theo thu hang Playoffs (LCP)
--     game_point_multiplier: he so nhan Game Point o phase REGULAR cua LCP
--            (Split 1 x1, Split 2 x2, Split 3 x3; 0 = khong cong Game Point)
--     is_aq = 1: hang nay duoc suat Worlds TU DONG (Automatic Qualification)
--     O trong / N/A trong bang goc = 0 diem.
-- ---------------------------------------------------------------------
CREATE TABLE `championship_point_rules` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `region_id`  INT UNSIGNED NOT NULL,
  `split`      ENUM('SPLIT1','SPLIT2','SPLIT3') NOT NULL,
  `phase`      ENUM('FINAL','REGULAR','PLAYOFF') NOT NULL DEFAULT 'FINAL',
  `place_from` TINYINT UNSIGNED NOT NULL,
  `place_to`   TINYINT UNSIGNED NOT NULL,
  `points`     INT NOT NULL DEFAULT 0,
  `game_point_multiplier` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `is_aq`      TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cpr` (`region_id`,`split`,`phase`,`place_from`),
  CONSTRAINT `fk_cpr_region` FOREIGN KEY (`region_id`) REFERENCES `regions` (`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 11. simulation_results: ket qua chung cuoc cua tung mua giai mo phong
--     (doi vo dich, a quan... moi giai). Chay Monte Carlo co the chi luu
--     hang 1-4 de bang khong qua lon.
-- ---------------------------------------------------------------------
CREATE TABLE `simulation_results` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `simulation_id` INT UNSIGNED NOT NULL,
  `tournament`    ENUM('SPLIT1','FIRST_STAND','SPLIT2','MSI','SPLIT3','WORLDS','DCGI','EWC','LI') NOT NULL,
  `team_id`       INT UNSIGNED NOT NULL,
  `final_place`   TINYINT UNSIGNED NOT NULL COMMENT '1 = vo dich, 2 = a quan...',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sim_result` (`simulation_id`,`tournament`,`team_id`),
  KEY `idx_sim_result_place` (`tournament`,`final_place`),
  KEY `idx_sim_result_team` (`team_id`),
  CONSTRAINT `fk_simres_sim`  FOREIGN KEY (`simulation_id`) REFERENCES `simulations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_simres_team` FOREIGN KEY (`team_id`)       REFERENCES `teams` (`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 12. monte_carlo_results: ket qua tong hop cua 1 lan Monte Carlo
--     Xac suat = so lan / monte_carlo_runs.num_simulations
--     Hang trung binh = placement_sum / appearances
-- ---------------------------------------------------------------------
CREATE TABLE `monte_carlo_results` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `run_id`         INT UNSIGNED NOT NULL,
  `team_id`        INT UNSIGNED NOT NULL,
  `tournament`     ENUM('SPLIT1','FIRST_STAND','SPLIT2','MSI','SPLIT3','WORLDS','DCGI','EWC','LI') NOT NULL,
  `appearances`    INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'so lan doi co mat o giai nay',
  `advanced_count` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'so lan vao Playoffs/Knockout',
  `finals_count`   INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'so lan vao chung ket',
  `titles`         INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'so lan vo dich',
  `placement_sum`  BIGINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mc_result` (`run_id`,`team_id`,`tournament`),
  KEY `idx_mc_team` (`team_id`),
  CONSTRAINT `fk_mcres_run`  FOREIGN KEY (`run_id`)  REFERENCES `monte_carlo_runs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mcres_team` FOREIGN KEY (`team_id`) REFERENCES `teams` (`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 13. v_match_history: view lich su tran (da gan ma doi, ten giai)
-- ---------------------------------------------------------------------
CREATE VIEW `v_match_history` AS
SELECT m.id AS match_id, s.simulation_id, s.tournament, s.name AS stage_name,
       m.round_name, m.sequence_no, m.best_of,
       ta.code AS team_a, tb.code AS team_b,
       m.score_a, m.score_b, tw.code AS winner,
       m.rating_a, m.rating_b, m.win_prob_a
FROM `matches` m
JOIN `stages` s ON s.id = m.stage_id
LEFT JOIN `teams` ta ON ta.id = m.team_a_id
LEFT JOIN `teams` tb ON tb.id = m.team_b_id
LEFT JOIN `teams` tw ON tw.id = m.winner_id;

-- =====================================================================
-- DU LIEU: 6 khu vuc
-- =====================================================================
INSERT INTO `regions` (`code`,`name`,`rating`) VALUES
('LPL',   'LPL (Trung Quoc)',        1431),
('LCK',   'LCK (Han Quoc)',          1394),
('LEC',   'LEC (Chau Au)',           1231),
('LCS',   'LCS (Bac My)',            1149),
('LCP',   'LCP (Chau A - Thai Binh Duong)', 1338),
('CBLOL', 'CBLOL (Brazil)',           959);

-- Cac giai
INSERT INTO `tournaments` (`code`,`name`,`is_international`) VALUES
('LI','Lock-in 2026',1),
('SPLIT1','Split 1',0),
('FIRST_STAND','First Stand 2026',1),
('SPLIT2','Split 2',0),
('MSI','MSI 2026',1),
('SPLIT3','Split 3',0),
('WORLDS','Worlds 2026',1),
('DCGI','Demacia Cup Global Invitational 2026',1),
('EWC','Esports World Cup 2026',1);

-- =====================================================================
-- DU LIEU: 60 doi (code + ten day du)
-- =====================================================================
-- LPL (14 doi)
INSERT INTO `teams` (`region_id`,`code`,`name`,`rating`) VALUES
((SELECT id FROM regions WHERE code='LPL'),'BLG','Bilibili Gaming',1611),
((SELECT id FROM regions WHERE code='LPL'),'IG','Invictus Gaming',1562),
((SELECT id FROM regions WHERE code='LPL'),'AL','Anyone''s Legend',1400),
((SELECT id FROM regions WHERE code='LPL'),'TES','Top Esports',1383),
((SELECT id FROM regions WHERE code='LPL'),'NIP','Ninjas in Pyjamas',1364),
((SELECT id FROM regions WHERE code='LPL'),'WBG','Weibo Gaming',1329),
((SELECT id FROM regions WHERE code='LPL'),'JDG','JD Gaming',1325),
((SELECT id FROM regions WHERE code='LPL'),'WE','Team WE',1297),
((SELECT id FROM regions WHERE code='LPL'),'LGD','LGD Gaming',1274),
((SELECT id FROM regions WHERE code='LPL'),'LNG','LNG Esports',1236),
((SELECT id FROM regions WHERE code='LPL'),'TT','TT Gaming',1208),
((SELECT id FROM regions WHERE code='LPL'),'EDG','EDward Gaming',1194),
((SELECT id FROM regions WHERE code='LPL'),'OMG','Oh My God',1147),
((SELECT id FROM regions WHERE code='LPL'),'UP','Ultra Prime',1137);

-- LCK (10 doi)
INSERT INTO `teams` (`region_id`,`code`,`name`,`rating`) VALUES
((SELECT id FROM regions WHERE code='LCK'),'GEN','Gen.G',1610),
((SELECT id FROM regions WHERE code='LCK'),'HLE','Hanwha Life Esports',1564),
((SELECT id FROM regions WHERE code='LCK'),'T1','T1',1596),
((SELECT id FROM regions WHERE code='LCK'),'DK','Dplus KIA',1427),
((SELECT id FROM regions WHERE code='LCK'),'KT','KT Rolster',1382),
((SELECT id FROM regions WHERE code='LCK'),'BFX','BNK FearX',1255),
((SELECT id FROM regions WHERE code='LCK'),'NS','NS RedForce',1216),
((SELECT id FROM regions WHERE code='LCK'),'BRO','Hanjin Brion',1210),
((SELECT id FROM regions WHERE code='LCK'),'KRX','Kiwoom DRX',1164),
((SELECT id FROM regions WHERE code='LCK'),'DNS','DN SOOPers',1140);

-- LEC (10 doi)
INSERT INTO `teams` (`region_id`,`code`,`name`,`rating`) VALUES
((SELECT id FROM regions WHERE code='LEC'),'G2','G2 Esports',1451),
((SELECT id FROM regions WHERE code='LEC'),'KC','Karmine Corp',1427),
((SELECT id FROM regions WHERE code='LEC'),'MKOI','Movistar KOI',1303),
((SELECT id FROM regions WHERE code='LEC'),'VIT','Team Vitality',1250),
((SELECT id FROM regions WHERE code='LEC'),'FNC','Fnatic',1211),
((SELECT id FROM regions WHERE code='LEC'),'GX','GIANTX',1204),
((SELECT id FROM regions WHERE code='LEC'),'NAVI','Natus Vincere',1198),
((SELECT id FROM regions WHERE code='LEC'),'SHFT','Shifters',1128),
((SELECT id FROM regions WHERE code='LEC'),'SK','SK Gaming',1115),
((SELECT id FROM regions WHERE code='LEC'),'TH','Team Heretics',1080);

-- LCS (8 doi)
INSERT INTO `teams` (`region_id`,`code`,`name`,`rating`) VALUES
((SELECT id FROM regions WHERE code='LCS'),'LYON','LYON',1414),
((SELECT id FROM regions WHERE code='LCS'),'TLAW','Team Liquid',1357),
((SELECT id FROM regions WHERE code='LCS'),'C9','Cloud9',1315),
((SELECT id FROM regions WHERE code='LCS'),'FLY','FlyQuest',1307),
((SELECT id FROM regions WHERE code='LCS'),'SEN','Sentinels',1191),
((SELECT id FROM regions WHERE code='LCS'),'SR','Shopify Rebellion',1178),
((SELECT id FROM regions WHERE code='LCS'),'DSG','Disguised',1145),
((SELECT id FROM regions WHERE code='LCS'),'DIG','Dignitas',1101);

-- LCP (10 doi)
INSERT INTO `teams` (`region_id`,`code`,`name`,`rating`) VALUES
((SELECT id FROM regions WHERE code='LCP'),'TSW','Team Secret Whales',1490),
((SELECT id FROM regions WHERE code='LCP'),'CFO','CTBC Flying Oyster',1324),
((SELECT id FROM regions WHERE code='LCP'),'GAM','GAM Esports',1354),
((SELECT id FROM regions WHERE code='LCP'),'MVK','MVK Esports',1310),
((SELECT id FROM regions WHERE code='LCP'),'DCG','Deep Cross Gaming',1240),
((SELECT id FROM regions WHERE code='LCP'),'SHG','Fukuoka SoftBank HAWKS gaming',1157),
((SELECT id FROM regions WHERE code='LCP'),'GZ','Ground Zero Gaming',1128),
((SELECT id FROM regions WHERE code='LCP'),'SGW','Saigon Warriors',1222),
((SELECT id FROM regions WHERE code='LCP'),'DFM','DetonatioN FocusMe',1074),
((SELECT id FROM regions WHERE code='LCP'),'FAK','Frank Esports',1120);

-- CBLOL (8 doi)
INSERT INTO `teams` (`region_id`,`code`,`name`,`rating`) VALUES
((SELECT id FROM regions WHERE code='CBLOL'),'LOS','LOS',1273),
((SELECT id FROM regions WHERE code='CBLOL'),'FUR','FURIA',1239),
((SELECT id FROM regions WHERE code='CBLOL'),'RED','RED Canids',1193),
((SELECT id FROM regions WHERE code='CBLOL'),'LOUD','LOUD',1189),
((SELECT id FROM regions WHERE code='CBLOL'),'VKS','Vivo Keyd Stars',1171),
((SELECT id FROM regions WHERE code='CBLOL'),'PAIN','paiN Gaming',1149),
((SELECT id FROM regions WHERE code='CBLOL'),'FX','Fluxo W7M',1094),
((SELECT id FROM regions WHERE code='CBLOL'),'LEV','Leviatan',1075);

-- DOI KHACH MOI (chi tham du Lock-in, is_guest = 1)
INSERT INTO `teams` (`region_id`,`code`,`name`,`rating`,`is_guest`) VALUES
((SELECT id FROM regions WHERE code='LEC'),'LR','Los Ratones',1110,1),
((SELECT id FROM regions WHERE code='LCP'),'NTH','Nothin’Here',1050,1),
((SELECT id FROM regions WHERE code='LCP'),'FL','FENNEL',1020,1),
((SELECT id FROM regions WHERE code='LCP'),'TGM','Team Gromp',1000,1);

-- =====================================================================
-- DU LIEU: bang Championship Points (LEC, LCS, CBLOL, LCK)
-- AQ: LCK, LEC, LCS = hang 1 va 2 Split 3; CBLOL = hang 1 Split 3
-- LPL va LCP nam o 2 khoi INSERT ben duoi (lay tu Phan I)
-- =====================================================================
INSERT INTO `championship_point_rules` (`region_id`,`split`,`place_from`,`place_to`,`points`,`is_aq`) VALUES
((SELECT id FROM regions WHERE code='LEC'),'SPLIT1',1,1,80,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT2',1,1,110,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT3',1,1,300,1),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT1',2,2,50,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT2',2,2,80,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT3',2,2,110,1),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT1',3,3,40,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT2',3,3,50,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT3',3,3,80,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT1',4,4,20,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT2',4,4,30,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT3',4,4,50,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT1',5,6,10,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT2',5,6,15,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT3',5,6,30,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT1',7,8,5,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT2',7,8,0,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT3',7,8,0,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT1',9,10,0,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT2',9,10,0,0),
((SELECT id FROM regions WHERE code='LEC'),'SPLIT3',9,10,0,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT1',1,1,80,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT2',1,1,110,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT3',1,1,300,1),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT1',2,2,50,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT2',2,2,80,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT3',2,2,110,1),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT1',3,3,40,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT2',3,3,50,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT3',3,3,80,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT1',4,4,20,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT2',4,4,30,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT3',4,4,50,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT1',5,6,10,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT2',5,6,15,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT3',5,6,30,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT1',7,8,0,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT2',7,8,0,0),
((SELECT id FROM regions WHERE code='LCS'),'SPLIT3',7,8,0,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT1',1,1,80,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT2',1,1,110,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT3',1,1,300,1),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT1',2,2,50,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT2',2,2,80,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT3',2,2,110,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT1',3,3,40,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT2',3,3,50,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT3',3,3,80,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT1',4,4,20,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT2',4,4,30,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT3',4,4,50,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT1',5,6,10,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT2',5,6,15,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT3',5,6,30,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT1',7,8,0,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT2',7,8,0,0),
((SELECT id FROM regions WHERE code='CBLOL'),'SPLIT3',7,8,0,0);

-- LCK: hang 1 va 2 Split 3 = AQ (Seed 1, Seed 2); Seed 3 va Seed 4 xet theo tong Championship Points
-- (khong tinh vo dich va a quan Split 3); bang diem thi xet thu hang Split 3.
INSERT INTO `championship_point_rules` (`region_id`,`split`,`place_from`,`place_to`,`points`,`is_aq`) VALUES
((SELECT id FROM regions WHERE code='LCK'),'SPLIT1',1,1,80,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT2',1,1,110,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT3',1,1,300,1),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT1',2,2,50,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT2',2,2,80,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT3',2,2,110,1),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT1',3,3,40,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT2',3,3,50,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT3',3,3,80,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT1',4,4,20,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT2',4,4,30,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT3',4,4,50,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT1',5,6,10,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT2',5,6,15,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT3',5,6,30,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT1',7,10,0,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT2',7,10,0,0),
((SELECT id FROM regions WHERE code='LCK'),'SPLIT3',7,10,0,0);

-- LPL: diem theo thu hang chung cuoc moi split (o trong = 0, N/A = 0). AQ: hang 1 Split 3
INSERT INTO `championship_point_rules` (`region_id`,`split`,`phase`,`place_from`,`place_to`,`points`,`game_point_multiplier`,`is_aq`) VALUES
((SELECT id FROM regions WHERE code='LPL'),'SPLIT1','FINAL',1,1,80,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT2','FINAL',1,1,110,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT3','FINAL',1,1,300,0,1),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT1','FINAL',2,2,50,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT2','FINAL',2,2,80,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT3','FINAL',2,2,110,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT1','FINAL',3,3,40,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT2','FINAL',3,3,50,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT3','FINAL',3,3,80,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT1','FINAL',4,4,20,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT2','FINAL',4,4,30,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT3','FINAL',4,4,50,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT1','FINAL',5,6,10,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT2','FINAL',5,6,15,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT3','FINAL',5,6,30,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT1','FINAL',7,8,5,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT2','FINAL',7,8,10,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT3','FINAL',7,8,15,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT1','FINAL',9,12,0,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT2','FINAL',9,12,0,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT3','FINAL',9,12,0,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT1','FINAL',13,14,0,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT2','FINAL',13,14,0,0,0),
((SELECT id FROM regions WHERE code='LPL'),'SPLIT3','FINAL',13,14,0,0,0);

-- LCP: diem vong bang (7..0 cho hang 1..8, 0 cho hang 9..10) + Game Point x he so (1/2/3) + diem Playoffs.
-- Split 3 Playoffs: hang 1 = 300 (AQ), hang 2 = 150 (AQ), is_aq = 1.
-- Game Point = so tran thang o vong bang (lay tu standings.wins).
-- Diem vong bang cua LCP = diem theo hang + Game Point x game_point_multiplier.
INSERT INTO `championship_point_rules` (`region_id`,`split`,`phase`,`place_from`,`place_to`,`points`,`game_point_multiplier`,`is_aq`) VALUES
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','REGULAR',1,1,7,1,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','REGULAR',1,1,7,2,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','REGULAR',1,1,7,3,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','PLAYOFF',1,1,20,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','PLAYOFF',1,1,20,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','PLAYOFF',1,1,300,0,1),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','REGULAR',2,2,6,1,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','REGULAR',2,2,6,2,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','REGULAR',2,2,6,3,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','PLAYOFF',2,2,15,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','PLAYOFF',2,2,15,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','PLAYOFF',2,2,150,0,1),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','REGULAR',3,3,5,1,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','REGULAR',3,3,5,2,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','REGULAR',3,3,5,3,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','PLAYOFF',3,3,10,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','PLAYOFF',3,3,10,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','PLAYOFF',3,3,50,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','REGULAR',4,4,4,1,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','REGULAR',4,4,4,2,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','REGULAR',4,4,4,3,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','PLAYOFF',4,4,5,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','PLAYOFF',4,4,5,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','PLAYOFF',4,4,40,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','REGULAR',5,5,3,1,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','REGULAR',5,5,3,2,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','REGULAR',5,5,3,3,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','PLAYOFF',5,5,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','PLAYOFF',5,5,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','PLAYOFF',5,5,30,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','REGULAR',6,6,2,1,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','REGULAR',6,6,2,2,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','REGULAR',6,6,2,3,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','PLAYOFF',6,6,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','PLAYOFF',6,6,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','PLAYOFF',6,6,15,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','REGULAR',7,7,1,1,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','REGULAR',7,7,1,2,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','REGULAR',7,7,1,3,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','PLAYOFF',7,7,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','PLAYOFF',7,7,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','PLAYOFF',7,7,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','REGULAR',8,8,0,1,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','REGULAR',8,8,0,2,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','REGULAR',8,8,0,3,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','PLAYOFF',8,8,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','PLAYOFF',8,8,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','PLAYOFF',8,8,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','REGULAR',9,9,0,1,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','REGULAR',9,9,0,2,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','REGULAR',9,9,0,3,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','PLAYOFF',9,9,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','PLAYOFF',9,9,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','PLAYOFF',9,9,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','REGULAR',10,10,0,1,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','REGULAR',10,10,0,2,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','REGULAR',10,10,0,3,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT1','PLAYOFF',10,10,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT2','PLAYOFF',10,10,0,0,0),
((SELECT id FROM regions WHERE code='LCP'),'SPLIT3','PLAYOFF',10,10,0,0,0);

-- =====================================================================
-- LOGO: dat file anh vao storage/app/public/logos/... roi chay 3 cau duoi
-- (Laravel: php artisan storage:link; hien thi bang asset('storage/'.$team->logo_path))
--   storage/app/public/logos/regions/LCK.png
--   storage/app/public/logos/teams/BLG.png
--   storage/app/public/logos/tournaments/MSI.png
-- =====================================================================
UPDATE `regions`     SET `logo_path` = CONCAT('logos/regions/', `code`, '.png');
UPDATE `teams`       SET `logo_path` = CONCAT('logos/teams/', `code`, '.png');
UPDATE `tournaments` SET `logo_path` = CONCAT('logos/tournaments/', `code`, '.png');

-- =====================================================================
-- KIEM TRA SAU KHI IMPORT (chay rieng tung cau)
-- =====================================================================
-- Moi khu vuc co bao nhieu doi (ky vong: LPL 14, LCK 10, LEC 10, LCS 8, LCP 10, CBLOL 8; tong 60)
-- SELECT r.code, COUNT(t.id) AS so_doi FROM regions r LEFT JOIN teams t ON t.region_id = r.id AND t.is_guest = 0 GROUP BY r.code;
-- SELECT COUNT(*) AS doi_chinh FROM teams WHERE is_guest = 0;   -- ky vong 60
-- SELECT COUNT(*) AS tong_doi_lock_in FROM teams;                -- ky vong 64 (60 + 4 khach moi)

-- Tong diem Championship Points cong don cua moi doi trong 1 lan mo phong (vd simulation_id = 1)
-- SELECT t.code, SUM(cp.points) AS tong_diem
-- FROM championship_points cp JOIN teams t ON t.id = cp.team_id
-- WHERE cp.simulation_id = 1 GROUP BY t.code ORDER BY tong_diem DESC;

-- Doi hinh 1 doi (vd T1), tuyen thu chinh truoc
-- SELECT p.nickname, p.role, p.is_starter FROM players p JOIN teams t ON t.id = p.team_id
-- WHERE t.code = 'T1' ORDER BY p.is_starter DESC, FIELD(p.role,'TOP','JUNGLE','MID','ADC','SUPPORT');

-- Xac suat vo dich Worlds trong 1 lan Monte Carlo (vd run_id = 1)
-- SELECT t.code, r.titles, ROUND(r.titles / run.num_simulations * 100, 2) AS pct_vo_dich,
--        ROUND(r.placement_sum / r.appearances, 2) AS hang_trung_binh
-- FROM monte_carlo_results r
-- JOIN teams t ON t.id = r.team_id
-- JOIN monte_carlo_runs run ON run.id = r.run_id
-- WHERE r.run_id = 1 AND r.tournament = 'WORLDS' ORDER BY r.titles DESC;

-- Lich su tran cua 1 doi trong 1 mua giai (vd T1, simulation_id = 1)
-- SELECT * FROM v_match_history
-- WHERE simulation_id = 1 AND (team_a = 'T1' OR team_b = 'T1') ORDER BY tournament, sequence_no;

-- Chi tiet tung van cua 1 tran (vd match_id = 10)
-- SELECT g.game_no, t.code AS doi_thang FROM match_games g JOIN teams t ON t.id = g.winner_id
-- WHERE g.match_id = 10 ORDER BY g.game_no;

-- Doi vo dich nhieu nhat 1 giai qua cac mua giai (vd Worlds)
-- SELECT t.code, COUNT(*) AS so_lan_vo_dich FROM simulation_results r JOIN teams t ON t.id = r.team_id
-- WHERE r.tournament = 'WORLDS' AND r.final_place = 1 GROUP BY t.code ORDER BY so_lan_vo_dich DESC;

-- Danh sach doi theo rating
-- SELECT r.code AS khu_vuc, t.code AS doi, t.rating FROM teams t JOIN regions r ON r.id = t.region_id ORDER BY t.rating DESC;

-- Xac suat doi A thang 1 van truoc doi B (Elo), vi du GEN vs BLG
-- SELECT 1 / (1 + POW(10, (b.rating - a.rating) / 400)) AS xac_suat_A_thang
-- FROM teams a, teams b WHERE a.code = 'GEN' AND b.code = 'BLG';
