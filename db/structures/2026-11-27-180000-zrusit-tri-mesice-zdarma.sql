CREATE OR REPLACE SQL SECURITY INVOKER VIEW `cc` AS
SELECT DISTINCT
    U.id AS id,
    CASE WHEN CC.id IS NOT NULL THEN CC.plati_od ELSE U.zalozen END AS plati_od,
    CAST(
        CASE
            WHEN CC.id IS NOT NULL THEN
                COALESCE(DATE_FORMAT(CC.plati_do, '%Y-%m-%d 23:59:59'), '2100-12-31 23:59:59')
            WHEN MONTH(U.zalozen + INTERVAL 7 DAY) > MONTH(U.zalozen) THEN
                DATE_FORMAT(U.zalozen + INTERVAL 7 DAY, '%Y-%m-%d 23:59:59')
            ELSE DATE_FORMAT(LAST_DAY(CURDATE()), '%Y-%m-%d 23:59:59')
        END AS DATETIME
    ) AS plati_do
FROM Uzivatel U
LEFT JOIN CestneClenstviUzivatele CC ON CC.Uzivatel_id = U.id
WHERE (
    (
        CC.schvaleno = 1
        AND CC.plati_od < NOW()
        AND (CC.plati_do IS NULL OR CC.plati_do > NOW())
    )
    OR CASE
        WHEN U.zalozen >= CURDATE() - INTERVAL 7 DAY THEN
            U.zalozen BETWEEN CURDATE() - INTERVAL 7 DAY AND NOW()
        ELSE U.zalozen BETWEEN CAST(DATE_FORMAT(NOW(), '%Y-%m-01') AS DATE) AND NOW()
    END
);

CREATE OR REPLACE SQL SECURITY INVOKER VIEW `cc_nahled` AS
SELECT DISTINCT
    U.id AS id,
    CASE WHEN CC.id IS NOT NULL THEN CC.plati_od ELSE U.zalozen END AS plati_od,
    CASE
        WHEN CC.id IS NOT NULL THEN
            COALESCE(DATE_FORMAT(CC.plati_do, '%Y-%m-%d 23:59:59'), '2100-12-31 23:59:59')
        WHEN MONTH(U.zalozen + INTERVAL 7 DAY) > MONTH(U.zalozen) THEN
            DATE_FORMAT(U.zalozen + INTERVAL 7 DAY, '%Y-%m-%d 23:59:59')
        ELSE DATE_FORMAT(LAST_DAY(CURDATE()), '%Y-%m-%d 23:59:59')
    END AS plati_do,
    TCC.text AS typcc
FROM Uzivatel U
LEFT JOIN CestneClenstviUzivatele CC ON CC.Uzivatel_id = U.id
LEFT JOIN TypCestnehoClenstvi TCC ON TCC.id = CC.TypCestnehoClenstvi_id
WHERE (
    (
        CC.schvaleno = 1
        AND CC.plati_od < NOW()
        AND (CC.plati_do IS NULL OR CC.plati_do > NOW())
    )
    OR CASE
        WHEN U.zalozen >= CURDATE() - INTERVAL 7 DAY THEN
            U.zalozen BETWEEN CURDATE() - INTERVAL 7 DAY AND NOW()
        ELSE U.zalozen BETWEEN CAST(DATE_FORMAT(NOW(), '%Y-%m-01') AS DATE) AND NOW()
    END
);

CREATE OR REPLACE SQL SECURITY INVOKER VIEW `cc_druzstvo` AS
SELECT DISTINCT
    U.id AS id,
    CASE WHEN CC.id IS NOT NULL THEN CC.plati_od ELSE U.zalozen END AS plati_od,
    CAST(
        CASE
            WHEN CC.id IS NOT NULL THEN
                COALESCE(DATE_FORMAT(CC.plati_do, '%Y-%m-%d 23:59:59'), '2100-12-31 23:59:59')
            WHEN MONTH(U.zalozen + INTERVAL 7 DAY) > MONTH(U.zalozen) THEN
                DATE_FORMAT(U.zalozen + INTERVAL 7 DAY, '%Y-%m-%d 23:59:59')
            ELSE DATE_FORMAT(LAST_DAY(CURDATE()), '%Y-%m-%d 23:59:59')
        END AS DATETIME
    ) AS plati_do
FROM Uzivatel U
LEFT JOIN CestneClenstviUzivatele CC ON CC.Uzivatel_id = U.id
LEFT JOIN Smlouva SM ON SM.uzivatel_id = U.id AND SM.kdy_ukonceno IS NULL
LEFT JOIN PodpisSmlouvy PS ON PS.smlouva_id = SM.id
    AND PS.smluvni_strana = 'ucastnik'
    AND PS.kdy_podepsano IS NOT NULL
WHERE (
    (
        CC.schvaleno = 1
        AND CC.plati_od < NOW()
        AND (CC.plati_do IS NULL OR CC.plati_do > NOW())
    )
    OR CASE
        WHEN U.zalozen >= CURDATE() - INTERVAL 7 DAY THEN
            U.zalozen BETWEEN CURDATE() - INTERVAL 7 DAY AND NOW()
        ELSE U.zalozen BETWEEN CAST(DATE_FORMAT(NOW(), '%Y-%m-01') AS DATE) AND NOW()
    END
)
AND U.smazano = 0
AND ((PS.kdy_podepsano IS NOT NULL AND U.druzstvo = 1) OR CC.TypCestnehoClenstvi_id = 5);
