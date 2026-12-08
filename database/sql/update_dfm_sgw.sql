-- DFM -> khach moi (chi tham du Lock-in 2026 / LI), SGW -> doi chinh thuc LCP thay DFM
UPDATE teams SET is_guest = 1 WHERE code = 'DFM';
UPDATE teams SET is_guest = 0 WHERE code = 'SGW';
SELECT id, code, name, rating, is_guest FROM teams WHERE code IN ('DFM','SGW');
