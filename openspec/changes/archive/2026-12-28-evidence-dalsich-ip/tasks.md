# Tasks

## 1. Evidence a oprávnění

- [x] 1.1 Napsat presenter testy stránky evidence: číselné řazení, prázdný stav, kdo a kdy záznam změnil, ovládací prvky pro SO, ZSO, TECH a VV proti KONTROLA a EXTSUPPORT, chyba 403 u formuláře, uložení i smazání. Ověřit, že bez implementace padají.
- [x] 1.2 Přidat migraci tabulky `DalsiIPAdresa`, model a jeho registraci v `config.neon`. Ověřit `MigrationsDatabaseTest` a `ContainerTest`.
- [x] 1.3 Přidat presenter `DalsiIp` se seznamem, formulářem a potvrzením smazání, šablony a položku nabídky Nástroje. Ověřit testy z 1.1.
- [x] 1.4 Doplnit validaci: platná IPv4 adresa, povinný účel do 255 znaků, oříznutí okrajů, duplicita v evidenci i proti `IPAdresa`. Ověřit testem každý scénář požadavků Obsah záznamu a Adresa je zapsaná jen jednou, které se týkají evidence.
- [x] 1.5 Zapisovat vytvoření, úpravu a smazání do `Log`. Ověřit databázovým testem obsah logu po každé z akcí.
- [x] 1.6 Přidat demo data do `db/dummy-data`: záznam v subnetu AP, záznam mimo subnety, dlouhý účel. Doplnit `docs/userdb_demo_data.md` a ověřit `DemoDataPresenterTest`.
- [x] 1.7 Přidat položku Novinek k issue #387 do `app/novinky/`. Ověřit `NovinkyFilesTest`.

## 2. Adresa z evidence jinde v aplikaci

- [x] 2.1 Formuláře účastníka a AP odmítnou adresu z evidence. Začít testem, který bez změny padá, a ověřit jím oba formuláře.
- [x] 2.2 Přehled IP subnetu ukáže adresu z evidence s účelem a odkazem. Začít presenter testem, který bez změny padá.

## 3. Hledání

- [x] 3.1 Horní hledání otevře u adresy z evidence její záznam se zrušením hledání. Začít presenter testem přesměrování a obsahu stránky, který bez změny padá.
- [x] 3.2 Výsledky hledání ohlásí neevidovanou adresu: subnet a AP, žádný subnet, více subnetů, nabídka zapsání podle oprávnění, beze změny u adresy účastníka nebo AP a u textu, který IP adresa není. Začít presenter testy, jeden na scénář, které bez změny padají.
- [x] 3.3 Napsat test v prohlížeči `tests/e2e/specs/dalsi-ip.spec.mjs`: hledání neevidované adresy, zapsání z nabídky s předvyplněnou adresou, opakované hledání najde záznam, smazání. Ověřit `scripts/userdb_e2e.sh specs/dalsi-ip.spec.mjs`.

## 4. Kontroly

- [x] 4.1 Spustit čtyři kontroly projektu a všechny testy v prohlížeči.
- [x] 4.2 Prohlédnout evidenci, formulář, potvrzení smazání, výsledek hledání a přehled subnetu při 1280 a 375 px ve světlém i tmavém vzhledu, jako SO, ZSO a KONTROLA.

## Workflow follow-up

- Po review druhým modelem změnu archivovat příkazem `openspec archive evidence-dalsich-ip`.
- Ověřit `openspec validate --all --strict` a `openspec validate --archived --strict`.
