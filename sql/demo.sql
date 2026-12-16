-- ============================================================
--  DADES DE DEMOSTRACIÓ (fictícies)
--  Executa-ho després de schema.sql per provar el portal.
--
--  Accessos:
--    Equip  (admin.html):  usuari anna     · contrasenya demo-equip
--    Client (portal.html): usuari vilademo · contrasenya demo-client
--
--  ⚠️ No ho facis servir en una instal·lació real, o esborra aquestes
--     files abans de donar accés a ningú.
-- ============================================================

SET NAMES utf8mb4;

INSERT IGNORE INTO usuaris (id, nom, password_hash, rol, color) VALUES
  ('anna',  'Anna',  '$2y$12$X4ZAYQSfNld7s7aThEZMxuYbqXnRRmzEzKji6hiBeWPC21FkkwEVu', 'admin',  '#3b82f6'),
  ('pere',  'Pere',  '!sense-accés', 'tecnic', '#a855f7');

INSERT IGNORE INTO clients (id, nom, municipi, password_hash, tasques, enllacos, hores_bossa) VALUES
  ('vilademo', 'Ajuntament de Vilademo', 'Vilademo',
   '$2y$12$h1q849r7AB7m3nxG36BhbuMnzDtPOGc4swgHnHTNdOqTkkA.M.3a6',
   '[
     {"id":"t1","estat":"roig","titol":"Fuita a la xarxa d''aigua del carrer Major","descripcio":"Pendent de localitzar el punt exacte.","cos":"<ul><li>Lectura de cabals nocturns</li><li>Revisar vàlvula del dipòsit</li></ul>","responsable":"anna","fet":false,"autor":"client","ordre":0,"ts":"2026-01-10T09:00:00+01:00"},
     {"id":"t2","estat":"ambar","titol":"Memòria per a la subvenció de camins","descripcio":"","cos":"Esborrany enviat; falta el pressupost.","responsable":"pere","fet":false,"autor":"admin","ordre":1,"ts":"2026-01-12T12:00:00+01:00"},
     {"id":"t3","estat":"verd","titol":"Inventari d''enllumenat públic","descripcio":"","cos":"","responsable":"","fet":true,"autor":"admin","ordre":2,"ts":"2026-01-05T10:00:00+01:00"}
   ]',
   '[
     {"id":"e1","nom":"Visor de mapes","url":"https://example.org/mapa","tipus":"mapa","ordre":0},
     {"id":"e2","nom":"Documents compartits","url":"https://example.org/arxius","tipus":"arxius","ordre":1}
   ]',
   '{"actiu":true,"projectes":["2026-001"],"hores_mensuals":20,"saldo_inicial":0,"reset_data":"2026-01-01"}'
  );

INSERT IGNORE INTO projectes (id, nom, estat, client_id) VALUES
  ('2026-001', 'Serveis tècnics Vilademo 2026', 'actiu', 'vilademo'),
  ('2026-002', 'Projecte de pavimentació', 'pendent', 'vilademo');

INSERT INTO fitxatges (usuari_id, projecte_id, data, h_productives, h_reproductives, comentari) VALUES
  ('anna', '2026-001', '2026-01-08', 3.00, 0, 'Visita a la xarxa d''aigua'),
  ('pere', '2026-001', '2026-01-15', 2.50, 0, 'Redacció de la memòria'),
  ('anna', '2026-001', '2026-02-03', 4.00, 0, 'Reunió amb l''alcaldia');
