-- Evidence dalších IP adres (#387): adresy serverů a služeb, které nepatří účastníkovi ani AP.
-- zmenil_Uzivatel_id a zmeneno slouží výpisu v evidenci; historii změn drží tabulka Log.
CREATE TABLE DalsiIPAdresa (
    id INT NOT NULL AUTO_INCREMENT,
    ip_adresa VARCHAR(20) NOT NULL,
    ucel VARCHAR(255) NOT NULL,
    zmenil_Uzivatel_id INT NULL,
    zmeneno DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE INDEX dalsi_ip_adresa_jednou (ip_adresa),
    FOREIGN KEY (zmenil_Uzivatel_id) REFERENCES Uzivatel(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
