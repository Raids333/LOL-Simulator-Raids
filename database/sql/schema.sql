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

