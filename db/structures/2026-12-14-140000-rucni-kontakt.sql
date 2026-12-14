-- Ruční zápis popisuje kontakt mimo UserDB. Nemá adresáta ani směr převzatý z brány.
ALTER TABLE Komunikace
    MODIFY kanal ENUM('email', 'sms', 'telefon', 'chat', 'osobne', 'jine') NOT NULL,
    MODIFY smer ENUM('odchozi', 'prichozi') NULL,
    MODIFY odesilatel VARCHAR(320) NULL,
    MODIFY prijemce TEXT NULL,
    ADD zapsano DATETIME NULL,
    ADD zapsal_id INT NULL,
    ADD FOREIGN KEY (zapsal_id) REFERENCES Uzivatel(id) ON UPDATE CASCADE ON DELETE SET NULL,
    ADD CONSTRAINT komunikace_typ_zaznamu CHECK (
        (zapsano IS NOT NULL AND smer IS NULL AND odesilatel IS NULL AND prijemce IS NULL)
        OR (zapsano IS NULL AND kanal IN ('email', 'sms')
            AND smer IS NOT NULL AND odesilatel IS NOT NULL AND prijemce IS NOT NULL)
    );
