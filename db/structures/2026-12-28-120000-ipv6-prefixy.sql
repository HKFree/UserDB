CREATE TABLE IPv6Prefix (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    Oblast_id INT NULL,
    Ap_id INT NULL,
    Uzivatel_id INT NULL,
    prefix VARCHAR(43) CHARACTER SET ascii NOT NULL UNIQUE,
    popis VARCHAR(200) NOT NULL DEFAULT '',
    FOREIGN KEY (Oblast_id) REFERENCES Oblast (id),
    FOREIGN KEY (Ap_id) REFERENCES Ap (id),
    FOREIGN KEY (Uzivatel_id) REFERENCES Uzivatel (id),
    CONSTRAINT IPv6Prefix_vlastnik CHECK (
        (Oblast_id IS NOT NULL) + (Ap_id IS NOT NULL) + (Uzivatel_id IS NOT NULL) = 1
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
