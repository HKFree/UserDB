# Proposal

## Why

UserDB eviduje jen IPv4. Správce dnes nezjistí, které IPv6 rozsahy patří oblasti a AP, komu přidělil který prefix, ani čí je IPv6 adresa z hlášení o zneužití. Přidělování bez přehledu vede k překlepům a k tomu, že stejný rozsah dostanou dva členové. [Issue #376](https://github.com/HKFree/UserDB/issues/376)

## What Changes

- Nová ruční evidence IPv6 ve třech pevných úrovních podle [adresního plánu HKFree](https://wiki.hkfree.org/IPv6#Adresn.C3.AD_pl.C3.A1n): prefix oblasti `/40` nebo `/44` (správci si přidělený `/40` v praxi dělí na `/44` pro více oblastí), subnet AP `/48` uvnitř prefixu své oblasti, prefix člena `/56` uvnitř subnetu kteréhokoli AP. Prefixy oblastí se nesmějí překrývat.
- Adresní plán: tabulka bloků `/40` s rozlišením celých a dělených na `/44` a stránka s rozdělením jednoho `/40` na 16 dílků.
- Server zápis ořízne, ověří a uloží ve zkráceném tvaru. Odmítne jinou délku, adresu, která není adresou sítě, rozsah mimo povolené rozsahy z konfigurace, duplicitu a prefix bez nadřazeného záznamu.
- Obsazený prefix oblasti ani subnet AP nejde odebrat ani změnit.
- Přehled bloků ukáže u prefixu oblasti i u subnetu AP podřízené bloky (256, u prefixu `/44` 16), kdo je drží, a nejbližší volný. Formulář člena a AP umí volný blok rovnou doplnit.
- Horní hledání najde podle IPv6 adresy nebo prefixu člena, AP nebo oblast, případně řekne, že adresa v evidenci není.
- Změny se zapisují do historie AP a člena. Přidělení IPv6 nerozšiřuje okruh správců člena.
- Demo data pro všechny stavy a položka na stránce Novinky.

Mimo rozsah zůstává IPv4, API, smlouvy a registrační PDF, příznak příchozích spojení, vazba prefixu na zařízení, IPv6 adresy zařízení AP, import stávajících přídělů a stahování prefixů oblastí z evidence RIPE.

## Capabilities

### New Capabilities

- `evidence-ipv6`: evidence IPv6 prefixů oblastí, subnetů AP a prefixů členů, jejich validace, přehled obsazenosti, hledání a oprávnění.

### Modified Capabilities

## Impact

- Nová tabulka (migrace v `db/structures`), demo data v `db/dummy-data`, nový parametr konfigurace s povolenými rozsahy.
- Formuláře a detaily AP a člena, stránka oblasti, nová stránka přehledu bloků, horní hledání, historie změn.
- Styly ve `www/css/screen.css` a `www/css/theme.css`, čísla verzí souborů v šablonách.
- Bez nových závislostí. API a `swagger.yaml` se nemění.
