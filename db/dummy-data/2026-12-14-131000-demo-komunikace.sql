-- Detail 20021 má čtyři stránky, obě adresy, oba směry a skrytý odkaz.
INSERT INTO Komunikace (Uzivatel_id, cas, kanal, smer, odesilatel, prijemce, predmet, text) VALUES
(20021, '2026-12-14 10:42:00', 'email', 'odchozi', 'oblast201@hkfree.org',
 'demo20021@example.invalid, druha20021@example.invalid', 'Termín výměny antény',
 'Dobrý den,\nve středu 16. prosince mezi 16. a 17. hodinou se u vás zastaví technik. Výměna antény zabere přibližně půl hodiny. Prosím, zajistěte přístup na střechu.\n\nDěkuji, správce oblasti'),
(20021, '2026-12-14 09:18:00', 'sms', 'prichozi', '000020021', '000000201', NULL,
 'Ve středu budu doma od čtyř. Klíče od střechy mám.'),
(20021, '2026-12-13 15:06:00', 'sms', 'odchozi', 'hkfree.org', '000020021', NULL,
 'Může technik ve středu odpoledne vyměnit anténu? Napište na 000 000 201.'),
(20021, '2026-12-12 18:34:00', 'email', 'prichozi', 'demo20021@example.invalid',
 'oblast201@hkfree.org', 'Výpadky připojení večer',
 'Dobrý den,\nposlední dva večery mi několikrát vypadlo připojení. Výpadky trvají asi pět minut. Můžete prosím zkontrolovat spoj?'),
(20021, '2026-12-10 08:15:00', 'email', 'odchozi', 'oblast201@hkfree.org',
 'demo20021@example.invalid', 'Ověření e-mailové adresy',
 'Dobrý den,\npro ověření platnosti vaší e-mailové adresy klikněte na následující odkaz.\n\n[Potvrzovací odkaz skryt]'),
(20017, '2026-12-11 13:15:00', 'email', 'odchozi', 'oblast202@hkfree.org',
 'demo20017@example.invalid', 'Kontrola připojení v domě po opakovaných výpadcích ve večerních hodinách',
 CONCAT('Dobrý den,\npři zásahu ověříme sílu signálu a stav kabeláže. Po dokončení společně vyzkoušíme připojení na vašem zařízení.\n\nČíslo servisního záznamu\n', REPEAT('1234567890', 14)));

INSERT INTO Komunikace (Uzivatel_id, cas, kanal, smer, odesilatel, prijemce, predmet, text)
WITH RECURSIVE mesice AS (
    SELECT TIMESTAMP('2026-12-01 09:00:00') AS datum
    UNION ALL
    SELECT datum - INTERVAL 1 MONTH FROM mesice WHERE datum > '2024-06-01 09:00:00'
)
SELECT 20021, datum, 'email', 'odchozi', 'oblast201@hkfree.org', 'demo20021@example.invalid',
    CONCAT('Rozpis plateb na ', DATE_FORMAT(datum, '%m/%Y')),
    'Dobrý den, zasíláme vám rozpis plateb na další měsíc. Variabilní symbol je 20021.'
FROM mesice;
