# evidence-dalsich-ip Specification

## Purpose

Správci si mohou zapsat IP adresy serverů a služeb, které nepatří účastníkovi ani AP, spolu s jejich účelem. Každý přihlášený uživatel takovou adresu dohledá na stránce evidence i horním hledáním.

## Requirements

### Requirement: Stránka Evidence dalších IP adres

Systém MUST každému přihlášenému uživateli nabídnout v nabídce Nástroje stránku „Evidence dalších IP adres“. Stránka MUST u každého záznamu ukázat IP adresu, účel a kdo a kdy záznam naposledy změnil. Záznamy MUST řadit podle IP adresy číselně.

#### Scenario: Evidence se záznamy

- **WHEN** přihlášený uživatel otevře Evidenci dalších IP adres
- **THEN** vidí u každého záznamu IP adresu, účel, kdo ho naposledy změnil a kdy
- **AND** adresa `192.0.2.9` je v tabulce před adresou `192.0.2.10`

#### Scenario: Prázdná evidence

- **WHEN** přihlášený uživatel otevře evidenci bez záznamů
- **THEN** vidí hlášku „Zatím tu není žádná IP adresa.“

### Requirement: Oprávnění k úpravám evidence

Přidat, upravit a smazat záznam MUST smět uživatel s rolí SO nebo ZSO kterékoli oblasti, TECH nebo VV. Ostatním přihlášeným uživatelům MUST systém ovládací prvky úprav skrýt a pokus o úpravu odmítnout.

#### Scenario: Správce oblasti přidá záznam

- **WHEN** uživatel s rolí SO některé oblasti uloží novou adresu s účelem
- **THEN** ji vidí v evidenci se zprávou o uložení
- **AND** u záznamu je uveden jako ten, kdo ho naposledy změnil

#### Scenario: Zástupce správce, TECH a VV

- **WHEN** uživatel s rolí ZSO některé oblasti, TECH nebo VV otevře evidenci
- **THEN** vidí tlačítko pro přidání adresy a u záznamů úpravu a smazání

#### Scenario: Uživatel bez práva úprav

- **WHEN** uživatel jen s rolí KONTROLA nebo EXTSUPPORT otevře evidenci
- **THEN** vidí záznamy, ale nevidí tlačítko pro přidání, úpravu ani smazání

#### Scenario: Pokus o úpravu bez oprávnění

- **WHEN** uživatel bez práva úprav otevře formulář záznamu nebo odešle jeho uložení či smazání
- **THEN** systém odpoví chybou 403 a evidence se nezmění

### Requirement: Obsah záznamu

Záznam MUST obsahovat platnou IPv4 adresu a neprázdný účel o délce nejvýše 255 znaků. Systém MUST mezery na okrajích obou polí oříznout před validací a neplatný záznam neuložit. Účel MUST NOT obsahovat znak, který auditní log neuloží beze ztráty (například emoji).

#### Scenario: Neplatná IP adresa

- **WHEN** správce uloží záznam s adresou `192.0.2.999`
- **THEN** formulář ohlásí, že adresa není platná IPv4 adresa, a nic neuloží

#### Scenario: Chybějící účel

- **WHEN** správce uloží záznam bez účelu
- **THEN** formulář ohlásí, že je potřeba vyplnit účel, a nic neuloží

#### Scenario: Účel s emoji

- **WHEN** správce uloží záznam, jehož účel obsahuje emoji
- **THEN** formulář ohlásí, že účel obsahuje znak, který evidence neumí uložit, a nic neuloží

#### Scenario: Adresa vložená s mezerami

- **WHEN** správce uloží adresu ` 192.0.2.50 ` s mezerami na okrajích
- **THEN** se uloží adresa `192.0.2.50`

### Requirement: Adresa je zapsaná jen jednou

Stejná IP adresa MUST NOT být zapsaná dvakrát: ani dvakrát v evidenci, ani současně v evidenci a u účastníka nebo AP.

#### Scenario: Adresa už v evidenci je

- **WHEN** správce uloží do evidence adresu, kterou už evidence obsahuje
- **THEN** formulář ohlásí, že adresa v evidenci už je, a nic neuloží

#### Scenario: Adresa patří účastníkovi nebo AP

- **WHEN** správce uloží do evidence adresu zapsanou u účastníka nebo AP
- **THEN** formulář ohlásí, že adresa je už zapsaná u účastníka nebo AP, a nic neuloží

#### Scenario: Adresa z evidence ve formuláři účastníka nebo AP

- **WHEN** správce uloží u účastníka nebo AP adresu, která je v evidenci
- **THEN** formulář ohlásí, že adresa je v Evidenci dalších IP adres, a nic neuloží

### Requirement: Smazání záznamu s potvrzením

Systém MUST záznam smazat až po potvrzení odeslaném formulářem. Samotné otevření odkazu MUST NOT nic smazat. Potvrzení MUST platit jen pro adresu a účel, které stránka smazání ukázala.

#### Scenario: Potvrzené smazání

- **WHEN** správce u záznamu zvolí smazání a potvrdí ho
- **THEN** záznam z evidence zmizí a správce vidí zprávu o smazání

#### Scenario: Otevření stránky smazání

- **WHEN** správce otevře stránku smazání a nepotvrdí ji
- **THEN** záznam v evidenci zůstane

#### Scenario: Záznam se před potvrzením změnil

- **WHEN** správce potvrdí smazání záznamu, kterému někdo mezitím změnil adresu nebo účel
- **THEN** záznam v evidenci zůstane
- **AND** správce vidí změněný záznam a výzvu potvrdit smazání znovu

### Requirement: Auditní záznam změn

Systém MUST vytvoření, úpravu a smazání záznamu zapsat do auditního logu aplikace s tím, kdo a kdy změnu provedl, a s původní i novou hodnotou.

#### Scenario: Úprava účelu

- **WHEN** správce změní účel záznamu
- **THEN** auditní log obsahuje původní i nový účel, autora a čas změny

#### Scenario: Smazání záznamu

- **WHEN** správce záznam smaže
- **THEN** auditní log uchová smazanou adresu a její účel

### Requirement: Hledání adresy z evidence

Horní hledání MUST po zadání IP adresy z evidence otevřít evidenci s tímto záznamem.

#### Scenario: Adresa z evidence

- **WHEN** přihlášený uživatel zadá do horního hledání adresu z evidence
- **THEN** se otevře Evidence dalších IP adres, kde vidí hledanou adresu a její účel
- **AND** stránka nabízí zrušení hledání a návrat k celé evidenci

### Requirement: Hledání adresy, která není evidovaná

Je-li hledaný text platná IPv4 adresa, která není zapsaná u účastníka, AP ani v evidenci, MUST výsledek hledání říct, že adresa evidovaná není, a ukázat subnet a AP, kam spadá. Uživateli s právem úprav evidence MUST nabídnout zapsání adresy do evidence.

#### Scenario: Adresa spadá do subnetu

- **WHEN** uživatel hledá nezapsanou adresu, která leží v subnetu některého AP
- **THEN** výsledek říká, že adresa není evidovaná, a ukazuje subnet s jeho popisem a odkazem na AP

#### Scenario: Adresa v subnetu s krátkou maskou

- **WHEN** uživatel hledá nezapsanou adresu, která leží v subnetu s maskou kratší než /16
- **THEN** výsledek tento subnet ukáže stejně jako subnet s delší maskou

#### Scenario: Adresa mimo všechny subnety

- **WHEN** uživatel hledá nezapsanou adresu, která neleží v žádném subnetu
- **THEN** výsledek říká, že adresa není evidovaná a nespadá do žádného subnetu

#### Scenario: Adresa ve více subnetech

- **WHEN** uživatel hledá nezapsanou adresu, která leží ve více překrývajících se subnetech
- **THEN** výsledek vyjmenuje všechny tyto subnety

#### Scenario: Nabídka zapsání

- **WHEN** nezapsanou adresu hledá uživatel s právem úprav evidence
- **THEN** výsledek nabízí zapsání do evidence a formulář se otevře s předvyplněnou adresou

#### Scenario: Bez práva úprav

- **WHEN** nezapsanou adresu hledá uživatel bez práva úprav evidence
- **THEN** výsledek zapsání nenabízí

#### Scenario: Adresa účastníka nebo AP

- **WHEN** uživatel hledá adresu zapsanou u účastníka nebo AP
- **THEN** hledání se chová jako dosud a hlášku o neevidované adrese neukáže

#### Scenario: Hledaný text není IP adresa

- **WHEN** uživatel hledá text, který není platná IPv4 adresa
- **THEN** výsledek hlášku o neevidované adrese neukáže

### Requirement: Adresa z evidence v přehledu IP subnetu

Stránka s detaily jednotlivých IP subnetu MUST adresu z evidence ukázat jako obsazenou, s jejím účelem a odkazem do evidence.

#### Scenario: Subnet s adresou z evidence

- **WHEN** přihlášený uživatel otevře detaily IP prefixu, ve kterém leží adresa z evidence
- **THEN** řádek této adresy uvádí, že jde o další IP adresu, její účel a odkaz do evidence
