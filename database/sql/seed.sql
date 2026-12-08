-- =====================================================================
-- LOL SIMULATOR - Du lieu khoi tao (Seed data)
-- Chay sau khi da import database/sql/schema.sql
-- =====================================================================

USE lol_simulator;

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
((SELECT id FROM regions WHERE code='LCP'),'SGW','Saigon Warriors',1232),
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
