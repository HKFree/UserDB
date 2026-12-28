INSERT INTO IPv6Prefix (id, Oblast_id, prefix, popis) VALUES
(37601, 200, '2001:db8:900::/40', 'Malá oblast'),
(37602, 201, '2001:db8:a00::/40', 'Rozvětvená oblast'),
(37600, -20, '2001:db8:b00::/40', 'Technická oblast');

INSERT INTO IPv6Prefix (id, Ap_id, prefix, popis) VALUES
(37603, 200, '2001:db8:910::/48', 'Připojení členů'),
(37604, 200, '2001:db8:911::/48', 'Volný subnet'),
(37605, 201, '2001:db8:a10::/48', 'Všechny bloky obsazeny');

INSERT INTO IPv6Prefix (Uzivatel_id, prefix, popis) VALUES
(20002, '2001:db8:910:100::/56', 'Doma'),
(20002, '2001:db8:910:200::/56', 'Druhá přípojka'),
(20021, '2001:db8:910:300::/56', 'Připojení v jiné oblasti');

-- Plný subnet včetně ručně přiděleného prvního bloku.
INSERT INTO IPv6Prefix (Uzivatel_id, prefix, popis)
WITH RECURSIVE bloky AS (
    SELECT 0 AS cislo
    UNION ALL SELECT cislo + 1 FROM bloky WHERE cislo < 255
)
SELECT 20030 + MOD(cislo, 8),
       CONCAT('2001:db8:a10', IF(cislo = 0, '', CONCAT(':', LOWER(HEX(cislo)), '00')), '::/56'),
       CONCAT('Příděl ', cislo + 1)
FROM bloky;
