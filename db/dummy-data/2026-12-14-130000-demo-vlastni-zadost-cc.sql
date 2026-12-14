-- Vlastní žádosti o čestné členství s platnou a neplatnou adresou navrhovatele.
SET @demo_previous_sql_mode = @@SESSION.sql_mode;
SET SESSION sql_mode = 'TRADITIONAL,NO_AUTO_VALUE_ON_ZERO';

INSERT INTO CestneClenstviUzivatele (id, Uzivatel_id, plati_od, plati_do, schvaleno, poznamka, TypCestnehoClenstvi_id, zadost_podal, zadost_podana) VALUES
(20085, 20012, CURDATE() - INTERVAL 7 DAY, CURDATE() + INTERVAL 1 YEAR, 0, 'Demo vlastní žádost s platnou adresou', 0, 20012, CURDATE() - INTERVAL 7 DAY),
(20086, 20070, CURDATE() - INTERVAL 7 DAY, NULL, 0, 'Demo vlastní žádost bez platné adresy', 1, 20070, CURDATE() - INTERVAL 7 DAY);

SET SESSION sql_mode = @demo_previous_sql_mode;
