# Design

## Context

Motivaci a rozsah popisuje `proposal.md`, chování `specs/evidence-ipv6/spec.md`.

- IPv4 má subnety jen u AP (`Subnet.Ap_id`) a adresy u AP nebo člena (`IPAdresa`). Výpočty stojí na `ip2long`, pro IPv6 je použít nejde.
- Řádky subnetů a IP ve formulářích AP a člena staví `kdyby/forms-replicator`; nástrahy jsou v `docs/memory/userdb_form_replicator.md`.
- Oblast dnes upravuje jen VV a TECH formulářem se jménem (`SpravaOblasti:novaoblast`). Stránka oblasti je `Ap:list`.
- Detail IPv4 subnetu (`Subnet:detail`) ukazuje každému přihlášenému ID a přezdívku člena, odkaz jen tomu, kdo smí AP člena spravovat.
- Historii AP a člena vykresluje `LogTable` nad tabulkou `Log` (`logujInsert`, `logujUpdate`, `logujDelete`, `loguj`).
- Dva starší prototypy (`feature22-ipv6`, `feature22-ipv6-jednatabulka`) slouží jen jako podklad, kód se z nich nepřebírá.

## Goals / Non-Goals

**Goals:**

- Jedna pravidla pro všechny tři úrovně na jednom místě, formuláře a hledání je jen volají.
- Kolizi zachytí databáze, i když dva správci ukládají současně.
- Přehled 16 nebo 256 bloků bez průchodu celé tabulky.
- Adresní plán s celými i dělenými bloky a rozdělení jednoho bloku na dílky.

**Non-Goals:**

- Obecné délky prefixů a obecný strom CIDR. Oblast má `/40` nebo `/44`, AP má `/48` a člen `/56`. Správci tak mohou jeden `/40` rozdělit mezi více oblastí.
- Zobrazení historie změn u oblasti. Změny se zapisují, stránka je zatím neukazuje.
- Rezervace bloku pro něco jiného než AP nebo člena.

## Decisions

### Jedna tabulka `IPv6Prefix` se třemi vlastníky

Sloupce `id`, `Oblast_id`, `Ap_id`, `Uzivatel_id` (cizí klíče bez kaskádových akcí, právě jeden vyplněný), `prefix` (zkrácený zápis s délkou, `ascii`, unikátní index) a `popis` (do 200 znaků; u člena se v UI jmenuje Poznámka).

Proč ne tři tabulky: unikátní index nad jedním sloupcem hlídá kolize na všech úrovních najednou a hledání adresy je jeden dotaz. Úrovně se navzájem nepletou, protože délka je součástí textu.

„Právě jeden vlastník“ hlídá model a k tomu `CHECK`, pokud ho MariaDB s cizími klíči bez kaskádových akcí přijme. Chyba 1901 z `docs/memory/userdb_nette_database.md` se týkala sloupce s `ON DELETE SET NULL`. Když migrace ve Floxu neprojde, `CHECK` vypusť a zapiš to do paměti projektu.

### Text ve zkráceném tvaru místo binární adresy

Pevné délky dovolují u těchto dotazů přesnou shodu nad unikátním indexem.

- Při zápisu se rodič čte s `LOCK IN SHARE MODE`. Pro `/56` je to `/48`. Pro `/48` se hledají obě možnosti `/40` a `/44` a kontroluje se oblast AP.
- Pod `/40` je 256 subnetů `/48`, pod `/44` jich je 16 a pod `/48` je 256 prefixů `/56`. Stejný seznam v `IN (...)` slouží přehledu, návrhu volného bloku i kontrole před odebráním.
- Hledání zkouší `/56`, `/48`, `/44` a `/40` nejvýše do délky dotazu. Vyhrává nejdelší shoda. Přesná shoda s prefixem oblasti se pozná podle normalizovaného zápisu.

Zkrácený tvar dává `inet_ntop(inet_pton(...))`, který je jednoznačný. Binární sloupec s rozsahovým dotazem by byl potřeba až pro volné délky; tehdy ho doplní migrace.

### Hodnotový objekt pro prefix, služba pro pravidla

- Neměnný objekt (pracovně `App\Model\IPv6Rozsah`): rozbor zápisu, zkrácený tvar, délka, test adresy sítě s nabídkou správné adresy, `obsahuje()`, nadřazený rozsah dané délky, 16 nebo 256 podřízených rozsahů. Bez databáze, testovaný samostatně. Maska se počítá nad bajty z `inet_pton`, ne nad čísly.
- Rozbor odmítne vše kromě `adresa/délka` s jedním lomítkem: adresu se zónou (`%`), délku s úvodní nulou, znaménkem nebo mimo `0` až `128`. Přijme i zápis s vloženou IPv4 (`::ffff:192.0.2.1`), protože ho `inet_pton` zná; povolené rozsahy ho stejně vyřadí.
- Model `App\Model\IPv6Prefix` nad tabulkou a jedna služba s pravidly (délka úrovně, povolené rozsahy, nadřazený záznam, duplicita v databázi i ve formuláři, obsazenost, nejbližší volný blok). Vrací české chybové hlášky; presentery je jen předají formuláři.
- Jména tříd a metod dolaď podle okolního kódu. Model i službu zaregistruj v `config.neon`.

### Povolené rozsahy v konfiguraci

Parametr `ipv6PovoleneRozsahy` (seznam CIDR): v `config.neon` `2a01:168::/29`, v `config.local.DIST.neon` a `tests/config.test.neon` `2001:db8::/32`. Flox a náhled PR načítají vývojovou šablonu přes `config.flox.neon`. Demo data používají jen dokumentační rozsah. Prázdný seznam znamená, že neprojde nic.

### Oprávnění

- Prefixy oblasti: kdo smí upravit AP dané oblasti, tedy `AP::canViewOrEditAll()` nebo role `SO-<id>` a `ZSO-<id>`. Důvod: prefix oblasti si podle wiki vyřizuje správce oblasti sám, čekání na VV nebo TECH by evidenci brzdilo.
- Subnety AP a prefixy člena jsou součást stávajících formulářů a přebírají jejich kontrolu (`smiUpravitAp`, `smiUpravitUzivatele`).
- Při založení AP nebo přesunu AP bez subnetů smí správce přidat subnet jen s oprávněním k cílové oblasti (`smiUpravitPrefixyOblasti`). AP s evidovanými subnety nelze přesunout.
- Novému členovi smí přidělit prefix jen EXTSUPPORT nebo správce AP vybraného ve formuláři (`canViewOrEditAP`). Kontrola platí i pro přidávání, návrh a odebírání řádků. Založení bez IPv6 se nemění. Registrační e-maily se odesílají až po potvrzení transakce.
- Přidělení IPv6 nemění okruh správců člena. Přehled ověří práva hromadně včetně členů s IPv4 adresou v subnetu cizího AP.
- Přehled bloků vidí každý přihlášený, stejně jako `Subnet:detail`. Odkaz na držitele se vykreslí jen při `smiUpravitUzivatele` nebo `canViewOrEditAP`. Poznámku u prefixu člena vidí v přehledu i na detailu jen ten, kdo smí člena upravit. Popis subnetu AP vidí všichni přihlášení.

### Stránky

- Nový presenter (pracovně `Ipv6Presenter`): `oblast/<id>` s formulářem prefixů oblasti a `prehled/<id>` s přehledem bloků pro záznam oblasti nebo AP. Stránka oblasti (`Ap:list`) dostane oddíl s prefixy a odkazy na obě akce.
- Přehled je jedna šablona pro obě úrovně: tabulka 16 řádků pro `/44` nebo 256 pro `/40` a `/48` (blok, stav, držitel, popis) ve vlastním posuvném rámu, nahoře souhrn obsazenosti a nejbližší volný blok s tlačítkem pro kopírování (stávající mechanismus kopírování hodnot v `main.js`). Stav je text, barva jen doplňuje.
- Formuláře AP a člena dostanou další `addDynamic` kontejner s tlačítky Přidat, Odstranit a „Přidat volný“. Tlačítko návrhu má rozsah validace `[]` a AP čte z pole formuláře (`getValue()`), ne z `getValues()`.
- Hledání: větev pro IPv6 na začátku `searchFormSucceeded()`, která rozhodne jen tehdy, když jde o platnou IPv6 adresu nebo prefix. Člena ukáže stejnou cestou jako dnešní přesná shoda IPv4 (seznam účastníků s jedním výsledkem), AP přesměruje na `Ap:show`, oblast na přehled jejího prefixu. Adresu s délkou a hostitelskou částí hledá jako `/128`. U přesné shody pojmenuje subnet nebo prefix oblasti. Nepřidělení členovi hlásí od `/56`, nepřidělení AP od `/48`. Našeptávač hledání se nemění.

### Adresní plán a rozdělení bloku

Obě stránky vidí každý přihlášený. Z oblasti a z přehledu bloků se dostane na plán, u `/44` také přímo na rozdělení jeho `/40`.

- `Ipv6:plan` načte prefixy oblastí, názvy oblastí a subnety AP jedním dotazem v pořadí podle `INET6_ATON`. PHP započte každý subnet oběma možným rodičům a zobrazí jen evidované příděly. Celý blok má souvislý pruh. Dělený má 16 dílků, text s počtem obsazených a odsazené řádky přidělených `/44`.
- Souhrn počítá bloky `/40` ze sjednocení povolených rozsahů o délce nejvýše 40. Prvních pět bajtů adresy určuje číslo bloku. Pro nejbližší volný stačí od začátku intervalu přeskakovat obsazená čísla.
- `Ipv6:blok` přijímá v parametru `prefix` síť `/40` z povoleného rozsahu, jinak vrací 404. U celého bloku odkáže na jeho přehled. Jinak ukáže vždy 16 karet od 0 do f ve čtyřech sloupcích, na telefonu ve dvou. Obsazený dílek vede na oblast a přehled. Volné prefixy včetně nejbližšího lze zkopírovat.

### Překryvy a souběh

U `/44` se kontroluje přesná shoda nadřazeného `/40`, u `/40` všech 16 podřízených `/44` přes `IN`. Pro vlastní oblast rozhodují výsledné řádky formuláře, takže prázdný blok lze nahradit dílky v jediném uložení. Jakmile v něm leží subnet AP, změna, rozdělení i odebrání jsou zakázané. Popis upravit lze.

Unikátní index nerozpozná překryv různých délek. Proto se před zahájením transakce oblasti získá přes `GET_LOCK` společný zámek pro danou databázi. Po potvrzení nebo vrácení transakce se v `finally` uvolní přes `RELEASE_LOCK`. Po sekundě marného čekání se formulář vrátí s výzvou k opakování bez jediného zápisu.

Uložení duplicitního prefixu skončí výjimkou unikátního indexu. Presenter ji převede na stejnou chybu formuláře jako běžnou kolizi, bez chyby 500.

### Historie

Řádky se logují s předponou `IPv6Prefix[<id>]` do historie AP nebo člena. `LogTable` dostane české názvy sloupců. Změny prefixů oblasti jdou do `Log` s `tabulka = 'Oblast'`.

## Risks / Trade-offs

- [Skutečné příděly neodpovídají plánu, například `/64` nebo `/60`] → nepůjdou zapsat. Je to vědomé rozhodnutí; správci to ověří na náhledu PR před sloučením.
- [Evidence se rozejde s nastavením routerů] → v první verzi ruční, bez API. Zdroj pravdy určí provozní dohoda mimo tuto změnu.
- [Přehled ukazuje přezdívku člena každému přihlášenému] → stejné jako dnes u IPv4 subnetu; nic nového se nezveřejňuje.
- [256 hodnot v `IN`] → jeden dotaz nad unikátním indexem; na detailu AP jeden dotaz na subnet.
- [Souběžná práce na hledání IPv4 adres serverů] → větev IPv6 je samostatná podmínka na začátku obsluhy, aby se změny daly sloučit.

## Migration Plan

Nová tabulka je prázdná, stávající data se nemění. Před nasazením je potřeba mít v produkční konfiguraci parametr `ipv6PovoleneRozsahy` (výchozí hodnota je v `config.neon`). Návrat zpět: odebrat kód, tabulku lze ponechat.

## Open Questions

- Import stávajících přídělů a automatické stahování prefixů oblastí z evidence RIPE půjdou do samostatných issue, až bude jasné, kde dnešní data jsou a jaký výstup evidence nabízí.
