CREATE TABLE Komunikace (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    Uzivatel_id INT NOT NULL,
    cas DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    kanal ENUM('email', 'sms') NOT NULL,
    smer ENUM('odchozi', 'prichozi') NOT NULL,
    odesilatel VARCHAR(320) NOT NULL,
    prijemce TEXT NOT NULL,
    predmet TEXT NULL,
    text MEDIUMTEXT NOT NULL,
    PRIMARY KEY (id),
    INDEX komunikace_clena (Uzivatel_id, cas, id),
    FOREIGN KEY (Uzivatel_id) REFERENCES Uzivatel(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
