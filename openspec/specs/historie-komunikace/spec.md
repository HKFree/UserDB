# historie-komunikace Specification

## Purpose

Oprávnění uživatelé si mohou na detailu účastníka otevřít historii komunikace, procházet starší záznamy a zapsat kontakt.

## Requirements

### Requirement: Sbalená komunikace na detailu účastníka

Systém MUST zobrazit oprávněnému uživateli komunikaci na detailu účastníka ve výchozím stavu sbalenou. Ovládání panelu MUST fungovat klávesnicí. Tlačítko Zapsat kontakt MUST být dostupné při sbaleném panelu.

#### Scenario: Detail s historií komunikace

- **WHEN** oprávněný uživatel otevře detail účastníka s historií bez odkazu na komunikaci
- **THEN** vidí sbalené záhlaví s celkovým počtem záznamů a samostatné tlačítko Zapsat kontakt
- **AND** při rozbalení panelu klávesnicí jsou všechny zprávy sbalené

#### Scenario: Prázdná historie

- **WHEN** oprávněný uživatel otevře detail účastníka bez záznamů
- **THEN** vidí ve sbaleném záhlaví „0 záznamů“
- **AND** po rozbalení panelu vidí hlášku „Zatím žádná komunikace.“

#### Scenario: Detail bez oprávnění ke komunikaci

- **WHEN** uživatel bez oprávnění ke komunikaci otevře dostupný detail účastníka
- **THEN** systém skryje panel i tlačítko Zapsat kontakt

### Requirement: Otevření komunikace odkazem

Systém MUST rozbalit panel, když na něj nebo na záznam v něm míří odkaz.

#### Scenario: Přechod mezi stránkami historie

- **WHEN** uživatel přejde odkazem Starší nebo Novější na další stránku komunikace
- **THEN** vidí otevřený panel u cíle odkazu a všechny zprávy sbalené

#### Scenario: Návrat po zápisu kontaktu

- **WHEN** uživatel uloží ruční kontakt i s datem, které patří na starší stránku
- **THEN** vidí otevřený panel na příslušné stránce a otevřený cílový záznam
