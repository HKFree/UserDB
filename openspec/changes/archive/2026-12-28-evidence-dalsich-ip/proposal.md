# Proposal

## Why

Hledání IP adresy serveru nebo služby sítě dnes neukáže nic. UserDB eviduje IP jen u účastníka nebo AP a u neznámé adresy neřekne ani to, že ji nezná. [Issue #387](https://github.com/HKFree/UserDB/issues/387)

## What Changes

- Nová stránka „Evidence dalších IP adres“ v nabídce Nástroje: IP adresa a její účel volným textem, bez vazby na účastníka a AP.
- Evidenci vidí každý přihlášený uživatel. Přidávat, upravovat a mazat smějí SO a ZSO kterékoli oblasti, TECH a VV.
- Jedna adresa je zapsaná jen jednou: evidence odmítne adresu účastníka nebo AP, formuláře účastníka a AP odmítnou adresu z evidence.
- Horní hledání otevře u adresy z evidence její záznam. U adresy, která není zapsaná nikde, výsledek hledání řekne, že evidovaná není, a ukáže subnet a AP, kam spadá.
- Stránka s detaily IP v subnetu ukáže adresu z evidence jako obsazenou, s účelem.
- Změny evidence se zapisují do auditního logu.

## Capabilities

### New Capabilities

- `evidence-dalsich-ip` popisuje evidenci IP adres mimo účastníky a AP, oprávnění k ní a její dohledání.

### Modified Capabilities

## Impact

Nová tabulka (migrace), model, presenter se šablonami a položka nabídky Nástroje. Mění se horní hledání, výsledky hledání v seznamu účastníků, kontrola duplicitní IP ve formulářích účastníka a AP a stránka detailů IP v subnetu. API se nemění.
