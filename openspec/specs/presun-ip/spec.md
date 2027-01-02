# presun-ip Specification

## Purpose

Správce může při předání zařízení přesunout IP adresu účastníka k jinému účastníkovi, kterého smí upravovat, bez ohledu na AP. Přesun zachová IP adresu, její konfiguraci a AP obou účastníků.

## Requirements

### Requirement: Přesun IP k účastníkovi libovolného AP

Systém MUST dovolit přesun IP adresy účastníka k jinému nezrušenému a nesystémovému účastníkovi bez ohledu na AP, pokud přihlášený správce smí upravovat původního i nového účastníka. Přesun MUST zachovat IP adresu, její konfiguraci a AP obou účastníků a zapsat audit k oběma účastníkům.

#### Scenario: Přesun na jiné AP spravované oblasti

- **WHEN** správce oblasti přesune IP účastníka k účastníkovi jiného AP, které také spravuje
- **THEN** IP adresa patří novému účastníkovi a její konfigurace se nezmění
- **AND** AP obou účastníků zůstane beze změny
- **AND** historie obou účastníků obsahuje záznam o přesunu

#### Scenario: Nový účastník mimo oprávnění správce

- **WHEN** správce oblasti odešle přesun k účastníkovi AP, které nespravuje, a nový účastník nemá IP adresu v subnetu jeho oblasti
- **THEN** systém přesun odmítne a nic nezapíše

#### Scenario: Nepovolený cíl nebo adresa

- **WHEN** je nový účastník zrušený, systémový nebo shodný s původním, nebo je IP adresa adresou AP či součástí NAT 1:1
- **THEN** systém přesun odmítne a nic nezapíše

### Requirement: Nabídka nových účastníků

Systém MUST na potvrzovací stránce nabídnout všechny vhodné účastníky, které přihlášený správce smí upravovat, v jednom seznamu seskupeném podle AP. Skupina AP původního účastníka MUST být první, pokud obsahuje vhodného účastníka. Sestavení nabídky MUST NOT zvyšovat počet databázových dotazů s počtem kandidátů.

#### Scenario: Správce oblasti s více AP

- **WHEN** správce oblasti otevře přesun IP účastníka
- **THEN** vidí účastníky všech AP své oblasti ve skupinách nadepsaných oblastí a AP
- **AND** první skupina je AP původního účastníka
- **AND** účastníky AP, které nespravuje, nevidí, pokud k nim nemá oprávnění přes subnet

#### Scenario: Role se zápisem ke všem AP

- **WHEN** přesun otevře uživatel s rolí, která smí upravovat účastníky všech AP
- **THEN** vidí vhodné účastníky všech AP

#### Scenario: Oprávnění přes subnet

- **WHEN** správce oblasti otevře přesun a účastník cizího AP má IP adresu v subnetu AP jeho oblasti
- **THEN** nabídka tohoto účastníka obsahuje ve skupině jeho AP

#### Scenario: Žádný vhodný účastník

- **WHEN** správce nesmí upravovat žádného jiného vhodného účastníka
- **THEN** stránka to oznámí a nezobrazí výběr ani tlačítko přesunu
