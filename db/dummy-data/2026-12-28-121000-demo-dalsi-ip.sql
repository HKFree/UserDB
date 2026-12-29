-- Evidence dalších IP adres (#387): záznam v subnetu AP 200 a AP 201, záznam mimo všechny subnety a dlouhý účel.
-- Záznam 20003 nemá autora: účet toho, kdo ho zapsal, už neexistuje.
-- Adresy 192.0.2.50 a 192.0.2.100 ukazují číselné řazení; textové by dalo 192.0.2.100 napřed.
SET @demo_previous_sql_mode = @@SESSION.sql_mode;
SET SESSION sql_mode = 'TRADITIONAL,NO_AUTO_VALUE_ON_ZERO';

INSERT INTO DalsiIPAdresa (id, ip_adresa, ucel, zmenil_Uzivatel_id, zmeneno) VALUES
(20000, '192.0.2.100', 'Zálohovací server', 20000, '2026-12-19 14:05:00'),
(20001, '192.0.2.50', 'Server dohledu sítě', 20002, '2026-12-18 09:15:00'),
(20002, '198.51.100.60', 'Demo dlouhý účel: virtualizační server pro testovací prostředí síťových služeb spolku, na kterém běží zkušební instance monitoringu, sběru logů a zálohování konfigurací; název stroje je demo-virtualizace-testovaci-prostredi-sitovych-sluzeb.example.invalid', 1, '2026-12-20 18:40:00'),
(20003, '198.51.100.254', 'Demo adresa mimo subnety: tiskový server v kanceláři', NULL, '2026-12-21 08:00:00');

SET SESSION sql_mode = @demo_previous_sql_mode;
