# vlastni-heslo Specification

## Purpose

Přihlášený uživatel může v UserDB změnit vlastní heslo bez zásahu správce. Změna zachová přihlášení na webu a ukončí dosavadní přístupy v mobilní aplikaci.

## Requirements

### Requirement: Přístup k vlastnímu účtu

Systém MUST nabídnout všem přihlášeným rolím změnu vlastního hesla a přijmout ji pouze chráněným formulářem POST. Cílové UID MUST pocházet výhradně z přihlášené identity.

#### Scenario: Otevření a zrušení

- **WHEN** uživatel zvolí položku s klíčem Změnit heslo přímo nad Odhlášením
- **THEN** vidí vlastní přezdívku a UID, současné heslo a dvě zadání nového hesla s nápovědou k délce
- **AND** může každé pole zobrazit a skrýt klávesnicí i dotykem, vložit heslo nebo použít správce hesel
- **AND** Zrušit opustí stránku bez uložení

#### Scenario: Správce na cizím detailu

- **WHEN** správce otevře formulář z detailu jiného člena nebo předá cizí UID v URL či formuláři
- **THEN** zobrazí se a může se změnit pouze jeho vlastní účet

#### Scenario: Nepovolená změna

- **WHEN** požadavek neprojde přihlášením, použije GET nebo neprojde ochranou proti CSRF
- **THEN** systém heslo nezmění ani neodešle oznámení

### Requirement: Ověření a změna hesla

Systém MUST ověřit současné heslo podle aktuálních údajů UserDB bez omezení délky a vyžadovat dvě shodná zadání nového hesla o 12 až 50 znacích včetně. MUST zachovat celé zadání bez zkrácení, nepředepisovat složení a nezavádět limit pokusů.

#### Scenario: Chyba zadání

- **WHEN** současné heslo nesouhlasí, nové má méně než 12 nebo více než 50 znaků nebo se zadání liší
- **THEN** uživatel vidí, co opravit, a údaje, mobilní tokeny i historie zůstanou beze změny
- **AND** neodejde oznámení

#### Scenario: Platná změna včetně stejného hesla

- **WHEN** uživatel správně zadá současné heslo a dvakrát stejné platné nové heslo, třeba i shodné se současným
- **THEN** systém v jedné transakci uloží všechny tři podoby jako při registraci, odebere jen jeho mobilní tokeny a zapíše událost do historie
- **AND** registrační příznak se nezmění a oznámení odejde pouze na hlavní e-mail
- **AND** historie ani oznámení neobsahují hesla ani hashe
- **AND** uživatel zůstane přihlášen a uvidí „Heslo bylo úspěšně změněno. Změna se do ostatních služeb HKFree promítne s krátkým zpožděním.“

#### Scenario: Oznámení nelze odeslat

- **WHEN** po uložení není hlavní adresa platná nebo odeslání selže
- **THEN** uživatel vidí vedle potvrzení změny i upozornění na neodeslané oznámení

### Requirement: Obsah oznámení o změně hesla

Oznámení MUST uvést dostupnou IP adresu požadavku a pokyn pro případ nevyžádané změny. MUST vynechat zmínku o mobilní aplikaci.

#### Scenario: Oznámení po změně hesla

- **WHEN** uživatel změní heslo a systém mu odešle e-mail
- **THEN** zpráva obsahuje stejnou IP adresu jako záznam změny a větu „Pokud jste heslo neměnili, obraťte se ihned na představenstvo družstva.“
- **AND** neobsahuje zmínku o mobilní aplikaci
