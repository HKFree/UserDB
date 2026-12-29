# Design

## Context

IP adresy jsou v tabulce `IPAdresa` a každá patří účastníkovi nebo AP. Horní hledání (`BasePresenter::searchFormSucceeded()`) zkusí přesnou shodu u AP a jinak přesměruje na výsledky hledání v seznamu účastníků. Duplicitní adresu hlídá `IPAdresa::getDuplicateIP()` ve formulářích účastníka a AP. Motivace je v proposal.md.

## Goals / Non-Goals

**Goals:**

- Evidence použitelná bez znalosti AP: adresa a účel.
- Každá adresa má v UserDB nejvýš jedno místo.
- Hledání IP adresy vždy odpoví: záznamem, nebo sdělením, že adresa evidovaná není, se subnetem a AP.

**Non-Goals:**

- API pro tyto adresy. Evidence slouží tomu, kdo adresu hledá v aplikaci.
- IPv6, hostname, typ zařízení a přihlašovací údaje.
- Hledání podle textu účelu z horního hledání. Na stránce evidence k tomu slouží filtr tabulky.
- Přesun adresy mezi evidencí a účastníkem nebo AP.

## Decisions

- **Vlastní tabulka `DalsiIPAdresa`** se sloupci `id`, `ip_adresa` (unikátní), `ucel`, `zmenil_Uzivatel_id` a `zmeneno`, založená novou migrací v `db/structures`. Řádek `IPAdresa` bez vlastníka jsme zamítli: místa, která vlastníka čekají, ho dnes hlásí jako „vlastník neznámý“, a evidence by nesla sloupce, které nepotřebuje.
- **Presenter `DalsiIp`** s akcemi `default` (tabulka), `edit` (přidání a úprava) a `delete` (potvrzení smazání). Tabulka je `AppGrid` s filtrem IP adresy a účelu a výchozím řazením podle číselné hodnoty adresy. `BasePresenter` má persistentní `id`, odkazy na seznam proto nesou `id => null`.
- **Oprávnění na jednom místě.** Jedna metoda modelu `DalsiIPAdresa` říká, zda má uživatel roli `TECH`, `VV` nebo roli začínající `SO-` či `ZSO-`. Stejnou hodnotu dostane šablona a každá obsluha úprav ji vynutí přes `vyzadujOpravneni()`.
- **Smazání potvrzovací stránkou s formulářem**, ne dialogem JavaScriptu. Funguje bez skriptu, formulář Nette nese ochranu proti CSRF a chování ověří presenter test. Formulář nese otisk adresy a účelu, které stránka ukázala; liší-li se při potvrzení od záznamu, systém nic nesmaže a ukáže záznam znovu.
- **Účel bez znaků mimo základní rovinu Unicode.** Sloupce tabulky `Log` jsou v `utf8` a emoji by v auditu nahradily otazníkem, v přísném režimu databáze by zápis skončil chybou. Formulář proto takový účel odmítne; převod tabulky `Log` do `utf8mb4` do této změny nepatří.
- **Kontrola duplicity na jednom místě.** `IPAdresa::getDuplicateIP()` začne hlídat i `DalsiIPAdresa`, takže ji dostane každé místo, které adresu zapisuje: formulář účastníka, generování rozsahu adres i formulář AP. Evidence se opačným směrem ptá tabulky `IPAdresa`. Hláška říká, kde adresa je, a že ji najde horní hledání.
- **Audit přes `Log`** (`logujInsert`, `logujUpdate`, `logujDelete` a `loguj('DalsiIPAdresa', id, ...)`) stejně jako u AP. Sloupce `zmenil_Uzivatel_id` a `zmeneno` slouží jen výpisu na stránce.
- **Hledání adresy z evidence.** `searchFormSucceeded()` po AP zkusí evidenci a přesměruje na `DalsiIp:default` s hledanou adresou v parametru akce. Stránka pak ukáže jen tento záznam a odkaz „Zrušit hledání“, stejně jako výsledky hledání účastníků.
- **Neevidovaná adresa.** Hlášku skládá `UzivatelListPresenter::renderListall()`: hledaný text je platná IPv4 adresa a není v `IPAdresa` ani v evidenci. Subnety zjistí nová `Subnet::getSubnetyObsahujiciIp()`: vrátí všechny, do kterých adresa spadá, s maskou /0 až /32. `getSubnetOfIP()` hledá jen /16 až /32 a zůstává beze změny. Nabídka zapsání vede na `DalsiIp:edit` s předvyplněnou adresou.
- **Přehled subnetu** (`Subnet:detail`). Záznamy evidence pro daný prefix se načtou jedním dotazem; řádek volné adresy, která je v evidenci, dostane text „Další IP adresa“, účel a odkaz do evidence.
- **Vzhled podle ostatních stránek Nástrojů.** Nadpis, věta o tom, k čemu evidence slouží, tlačítko přidání a tabulka; formulář v šířce přiměřené obsahu a s odstupem mezi uložením a návratem. Styly do `screen.css` s proměnnými `--udb-...` a zvýšené `?v`.

## Risks / Trade-offs

- [Adresa serveru je už zapsaná u AP jako náhradní řešení] → evidence ji odmítne a řekne, kde ji hledat; správce ji nejdřív odebere z AP.
- [Souběžné uložení téže adresy do evidence a k AP nebo účastníkovi] → unikátní index hlídá jen evidenci. Mezi tabulkami zůstává okno mezi kontrolou formuláře a zápisem, které kontrola nepokryje; přijímáme ho. Zavřel by ho společný zámek adresy ve všech formulářích, které adresy zapisují.
- [Starší řádky `IPAdresa` bez vlastníka] → hledání je bere jako zapsané a hlášku o neevidované adrese neukáže.

## Migration Plan

Migrace jen přidává tabulku a stávající data nemění. Návrat zpět znamená vrátit kód; tabulka může zůstat.
