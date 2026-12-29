## ADDED Requirements

### Requirement: Obsah oznámení o změně hesla

Oznámení MUST uvést dostupnou IP adresu požadavku a pokyn pro případ nevyžádané změny. MUST vynechat zmínku o mobilní aplikaci.

#### Scenario: Oznámení po změně hesla

- **WHEN** uživatel změní heslo a systém mu odešle e-mail
- **THEN** zpráva obsahuje stejnou IP adresu jako záznam změny a větu „Pokud jste heslo neměnili, obraťte se ihned na představenstvo družstva.“
- **AND** neobsahuje zmínku o mobilní aplikaci
