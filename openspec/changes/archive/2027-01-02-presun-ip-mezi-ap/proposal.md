# Proposal

## Why

Přesun IP k jinému účastníkovi nabízí jen účastníky stejného AP jako původní účastník. Správce, který předává zařízení účastníkovi na jiném AP ve své oblasti, proto přesun provést nemůže, i když smí upravovat oba účastníky.

## What Changes

- Přesun IP přijme jako nového účastníka kohokoli, koho přihlášený správce smí upravovat, bez ohledu na AP.
- Nabídka nových účastníků je jeden seznam seskupený podle AP. Skupina AP původního účastníka je první.
- Ostatní pravidla přesunu se nemění: oprávnění k oběma účastníkům, zákaz zrušených a systémových účastníků, adres AP a adres v NAT 1:1, audit u obou účastníků.

## Capabilities

### New Capabilities

- `presun-ip` popisuje přesun IP adresy k jinému účastníkovi včetně oprávnění a nabídky cílů.

### Modified Capabilities

## Impact

Změna se týká potvrzovací stránky přesunu IP, služby `PresunIpSluzba` a dotazu na účastníky, které správce smí upravovat. Databázová migrace není potřeba.
