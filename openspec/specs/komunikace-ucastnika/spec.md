# komunikace-ucastnika Specification

## Purpose

Správce s přístupem ke komunikaci účastníka vidí na jeho detailu sekci
Komunikace s odeslanými zprávami a ručně zapsanými kontakty a může do ní zapsat
další kontakt, aniž by sekce překážela, když ji nepotřebuje.

## Requirements

### Requirement: Sekce Komunikace je po načtení sbalená

Detail účastníka otevřený bez odkazu na sekci Komunikace musí (MUST) zobrazit
sekci sbalenou. Rozbaluje a sbaluje se kliknutím na hlavičku i z klávesnice,
stejně jako panel Historie změn.

#### Scenario: Správce otevře detail účastníka s komunikací

- **WHEN** správce s přístupem ke komunikaci otevře detail účastníka bez kotvy v adrese
- **THEN** sekce Komunikace je sbalená a žádná zpráva z ní není vidět
- **AND** hlavička sekce oznamuje, že jde rozbalit

#### Scenario: Správce sekci rozbalí a zase sbalí

- **WHEN** správce klikne na hlavičku sbalené sekce Komunikace
- **THEN** sekce se rozbalí a ukáže zprávy první stránky
- **AND** další klik na hlavičku sekci znovu sbalí

#### Scenario: Správce ovládá sekci klávesnicí

- **WHEN** správce přejde klávesou Tab na hlavičku sekce a stiskne Enter nebo mezerník
- **THEN** sekce se rozbalí, opakovaný stisk ji sbalí
- **AND** zaměření klávesnice je na hlavičce vidět

### Requirement: Hlavička sbalené sekce ukazuje počet záznamů

Hlavička sekce Komunikace musí (MUST) i ve sbaleném stavu ukazovat celkový
počet záznamů komunikace účastníka. Účastník bez komunikace má v hlavičce jen
nadpis sekce.

#### Scenario: Účastník má komunikaci

- **WHEN** správce otevře detail účastníka, který má 21 záznamů komunikace
- **THEN** hlavička sbalené sekce ukazuje text „21 záznamů“

#### Scenario: Účastník nemá žádnou komunikaci

- **WHEN** správce otevře detail účastníka bez komunikace
- **THEN** hlavička sbalené sekce ukazuje jen nadpis Komunikace bez počtu
- **AND** po rozbalení sekce ukáže text „Zatím žádná komunikace.“

### Requirement: Zprávy jsou po rozbalení sekce sbalené

Po rozbalení sekce Komunikace musí (MUST) být všechny zprávy sbalené, včetně
nejnovější. Obsah zprávy se ukáže až po rozbalení konkrétní zprávy.

#### Scenario: Správce rozbalí sekci

- **WHEN** správce rozbalí sbalenou sekci Komunikace
- **THEN** u žádné zprávy není vidět její obsah ani adresy
- **AND** každá zpráva ukazuje jen řádek s časem, kanálem, směrem a názvem nebo začátkem textu

#### Scenario: Správce sekci po přečtení zprávy sbalí a znovu rozbalí

- **WHEN** správce v rozbalené sekci rozbalí zprávu, sekci sbalí a znovu ji rozbalí
- **THEN** všechny zprávy jsou opět sbalené

### Requirement: Zápis kontaktu je dostupný i u sbalené sekce

Správce, který smí upravit účastníka, musí (MUST) mít tlačítko Zapsat kontakt
u sekce Komunikace dostupné myší i klávesnicí bez ohledu na to, zda je sekce
sbalená. Tlačítko nesmí (MUST NOT) být součástí ovládacího prvku, který sekci
rozbaluje. Správce bez přístupu sekci ani tlačítko nevidí.

#### Scenario: Správce zapíše kontakt u sbalené sekce

- **WHEN** správce u sbalené sekce Komunikace klikne na Zapsat kontakt
- **THEN** otevře se okno pro zápis kontaktu a sekce zůstane sbalená

#### Scenario: Správce dojde na tlačítko klávesnicí

- **WHEN** správce prochází detail klávesou Tab a sekce Komunikace je sbalená
- **THEN** zaměření se dostane na hlavičku sekce i na tlačítko Zapsat kontakt
- **AND** stisk Enter na tlačítku otevře okno pro zápis kontaktu, nikoli rozbalení sekce

#### Scenario: Chyba v zápisu kontaktu

- **WHEN** správce odešle zápis kontaktu s časem v budoucnosti
- **THEN** stránka znovu ukáže okno pro zápis kontaktu s chybovou hláškou

#### Scenario: Správce bez přístupu ke komunikaci účastníka

- **WHEN** správce oblasti otevře detail účastníka mimo své oblasti
- **THEN** detail neukáže sekci Komunikace ani tlačítko Zapsat kontakt

### Requirement: Odkaz na sekci nebo záznam sekci otevře

Když adresa detailu míří kotvou na sekci Komunikace nebo na záznam v ní, musí
(MUST) se sekce po načtení zobrazit rozbalená a stránka musí (MUST) ukázat
cíl odkazu. Míří-li odkaz na záznam, je rozbalený právě tento záznam.

#### Scenario: Správce přejde na starší stránku komunikace

- **WHEN** správce v rozbalené sekci klikne na Starší nebo Novější
- **THEN** načtená stránka ukáže sekci Komunikace rozbalenou se zprávami zvolené stránky
- **AND** všechny zprávy na ní jsou sbalené a sekce je vidět bez posouvání

#### Scenario: Správce uloží ručně zapsaný kontakt

- **WHEN** správce uloží zápis kontaktu a aplikace ho vrátí na detail s odkazem na uložený záznam
- **THEN** sekce Komunikace je rozbalená na stránce s uloženým záznamem
- **AND** uložený záznam je rozbalený a vidět, ostatní zprávy jsou sbalené
