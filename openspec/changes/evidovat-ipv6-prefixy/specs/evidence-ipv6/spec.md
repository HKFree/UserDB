## Purpose

Evidence IPv6 říká, které prefixy patří oblasti, které subnety AP a které prefixy mají přidělené členové. Hlídá, aby se příděly nepřekrývaly, a ukazuje správci volné bloky.

## ADDED Requirements

### Requirement: Zápis a tvar prefixu

Systém MUST přijmout prefix v zápisu CIDR, oříznout mezery a konce řádků na okrajích a uložit i zobrazit ho ve zkráceném tvaru malými písmeny. Systém MUST odmítnout zápis, který není IPv6 prefix, jehož délka neodpovídá úrovni (oblast `/40` nebo `/44`, AP `/48`, člen `/56`), jehož adresa není adresou sítě pro danou délku nebo který neleží celý v některém z povolených rozsahů z konfigurace. Chybová hláška MUST říct, co je špatně a jak zápis opravit.

#### Scenario: Rozepsaný zápis s mezerami

- **WHEN** správce uloží u člena prefix ` 2001:0DB8:0910:0200:0000:0000:0000:0000/56 ` a ostatní podmínky jsou splněné
- **THEN** systém uloží a zobrazí `2001:db8:910:200::/56`

#### Scenario: Adresa není adresou sítě

- **WHEN** správce uloží u člena `2001:db8:910:180::/56`
- **THEN** systém nic neuloží a oznámí, že nejde o adresu sítě, s nabídkou `2001:db8:910:100::/56`

#### Scenario: Délka neodpovídá úrovni

- **WHEN** správce uloží u člena `2001:db8:910::/48`, u AP `2001:db8:910::/44` nebo u oblasti `2001:db8:900::/42`
- **THEN** systém nic neuloží a oznámí, jakou délku daná úroveň vyžaduje

#### Scenario: Rozsah mimo povolené rozsahy

- **WHEN** správce uloží u oblasti `2a01:168:900::/40` a konfigurace povoluje jen `2001:db8::/32`
- **THEN** systém nic neuloží a oznámí, do kterých rozsahů prefix patřit musí

#### Scenario: Zápis není IPv6 prefix

- **WHEN** správce uloží `10.0.0.0/24`, `2001:db8:910::`, `2001:db8:910::/x` nebo `2001:db8:910::/056`
- **THEN** systém nic neuloží a oznámí očekávaný tvar zápisu

### Requirement: Prefixy oblasti

Systém MUST umožnit evidovat u oblasti více prefixů s popisem, každý o délce `/40` nebo `/44`. Stránka oblasti MUST prefixy ukázat každému, kdo ji vidí. Upravit je smí jen ten, kdo smí upravit AP dané oblasti (VV, TECH, KONTROLA, SO a ZSO té oblasti). Systém MUST odmítnout prefix, který už eviduje jiná oblast nebo je ve formuláři dvakrát, a prefix, který se překrývá s jiným prefixem oblasti (`/44` uvnitř evidovaného `/40` nebo `/40` nad evidovaným `/44`), ať ho drží jiná oblast, nebo tatáž.

#### Scenario: Správce oblasti přidá prefix

- **WHEN** SO oblasti uloží u své oblasti `2001:db8:900::/40` s popisem
- **THEN** stránka oblasti prefix s popisem ukáže

#### Scenario: Cizí správce nesmí upravit

- **WHEN** SO jiné oblasti otevře úpravu prefixů oblasti nebo odešle její formulář
- **THEN** systém formulář nenabídne a odeslání odmítne s HTTP 403 beze změny dat

#### Scenario: Prefix už má jiná oblast

- **WHEN** správce uloží u oblasti prefix, který eviduje jiná oblast
- **THEN** systém nic neuloží a oznámí, která oblast prefix drží

#### Scenario: Oblast s prefixy /44

- **WHEN** správce uloží u jedné oblasti `2001:db8:c00::/44` a u druhé `2001:db8:c10::/44`
- **THEN** systém oba prefixy uloží a stránky obou oblastí je ukážou

#### Scenario: /44 uvnitř cizího /40

- **WHEN** jedna oblast eviduje `2001:db8:900::/40` a správce uloží u jiné oblasti `2001:db8:910::/44`
- **THEN** systém nic neuloží a oznámí, že prefix leží v prefixu `2001:db8:900::/40`, a která oblast ho drží

#### Scenario: /40 nad cizím /44

- **WHEN** jedna oblast eviduje `2001:db8:c10::/44` a správce uloží u jiné oblasti `2001:db8:c00::/40`
- **THEN** systém nic neuloží a oznámí, který evidovaný prefix by nový prefix překryl a která oblast ho drží

#### Scenario: Překryv ve vlastním formuláři

- **WHEN** správce odešle formulář oblasti s řádky `2001:db8:c00::/40` a `2001:db8:c10::/44`
- **THEN** systém nic neuloží a oznámí, že se řádky překrývají

#### Scenario: Oblast bez prefixu

- **WHEN** uživatel otevře stránku oblasti bez evidovaného prefixu
- **THEN** vidí sdělení, že oblast žádný IPv6 prefix evidovaný nemá

### Requirement: Subnety AP

Systém MUST umožnit ve formuláři AP přidat, upravit a odebrat více subnetů `/48` s popisem, se stejným oprávněním jako zbytek formuláře AP. Subnet MUST ležet v prefixu oblasti, do které AP patří. Systém MUST odmítnout subnet, který už eviduje jiné AP nebo je ve formuláři dvakrát. Mění-li se ve stejném uložení oblast AP, MUST systém subnety přijmout jen od toho, kdo smí upravit AP cílové oblasti. Detail AP MUST subnety ukázat s popisem, počtem obsazených bloků a odkazem na přehled.

#### Scenario: Subnet v prefixu vlastní oblasti

- **WHEN** správce uloží u AP `2001:db8:910::/48` a oblast AP eviduje `2001:db8:900::/40`
- **THEN** detail AP subnet ukáže s popisem a počtem obsazených bloků

#### Scenario: Subnet v prefixu /44

- **WHEN** správce uloží u AP `2001:db8:c13::/48` a oblast AP eviduje `2001:db8:c10::/44`
- **THEN** systém subnet uloží; `2001:db8:c23::/48` ze sousedního `/44` jiné oblasti odmítne

#### Scenario: Subnet mimo prefix oblasti

- **WHEN** správce uloží u AP subnet, který neleží v žádném prefixu jeho oblasti, nebo oblast žádný prefix nemá
- **THEN** systém nic neuloží a oznámí, které prefixy oblast eviduje nebo že nejdřív je potřeba prefix oblasti zapsat

#### Scenario: Subnet už má jiné AP

- **WHEN** správce uloží u AP subnet, který eviduje jiné AP, nebo stejný subnet do dvou řádků formuláře
- **THEN** systém nic neuloží a oznámí kolizi i s názvem AP, které subnet drží

#### Scenario: AP bez IPv6

- **WHEN** uživatel otevře detail AP bez subnetů
- **THEN** vidí sdělení, že AP žádný IPv6 subnet evidovaný nemá, a formulář AP jde uložit bez nich

#### Scenario: Přesun AP do cizí oblasti se subnetem

- **WHEN** správce oblasti ve formuláři svého AP bez subnetů změní oblast na cizí a zároveň přidá subnet z jejího prefixu
- **THEN** systém nic neuloží a oznámí, že subnet smí přidat jen správce cílové oblasti

#### Scenario: Uživatel bez práva k AP

- **WHEN** uživatel, který nesmí AP upravit, odešle formulář AP se subnetem
- **THEN** systém odeslání odmítne s HTTP 403 beze změny dat

### Requirement: Prefixy člena

Systém MUST umožnit ve formuláři člena přidat, upravit a odebrat více prefixů `/56` s poznámkou tomu, kdo smí člena upravit. Prefix MUST ležet v evidovaném subnetu některého AP, ne nutně AP člena. Systém MUST odmítnout prefix, který už má jiný člen nebo je ve formuláři dvakrát. Detail člena MUST prefixy ukázat s AP jejich subnetu stejnému okruhu lidí jako IPv4 adresy, poznámku jen tomu, kdo smí člena upravit. U nového člena MUST systém přijmout prefixy jen od toho, kdo smí upravit jeho AP.

#### Scenario: Sousední prefix

- **WHEN** první člen má `2001:db8:910:100::/56` a správce uloží druhému členovi `2001:db8:910:200::/56`
- **THEN** systém prefix uloží a detail druhého člena ho ukáže

#### Scenario: Prefix už má jiný člen

- **WHEN** první člen má `2001:db8:910:100::/56` a správce uloží druhému členovi `2001:0db8:0910:0100:0000:0000:0000:0000/56`
- **THEN** systém nic neuloží a oznámí, že prefix už je přidělený, s ID člena, který ho drží

#### Scenario: Prefix v subnetu jiného AP

- **WHEN** správce uloží členovi prefix ze subnetu AP, pod které člen nepatří
- **THEN** systém prefix uloží a detail člena u něj ukáže název toho AP

#### Scenario: Prefix mimo subnety AP

- **WHEN** správce uloží členovi `/56`, který neleží v žádném evidovaném subnetu AP
- **THEN** systém nic neuloží a oznámí, že nejdřív je potřeba zapsat subnet u AP

#### Scenario: Člen bez IPv6

- **WHEN** uživatel otevře detail člena bez prefixů
- **THEN** vidí sdělení, že člen žádný IPv6 prefix přidělený nemá, a formulář člena jde uložit bez nich

#### Scenario: Uživatel bez práva ke členovi

- **WHEN** uživatel, který nesmí člena upravit, odešle jeho formulář s prefixem
- **THEN** systém odeslání odmítne s HTTP 403 beze změny dat

#### Scenario: Poznámka jen pro toho, kdo smí člena upravit

- **WHEN** detail člena s prefixem a poznámkou otevře uživatel, který člena upravit nesmí
- **THEN** vidí prefix a název AP, ale poznámku ne

#### Scenario: Nový člen s prefixem

- **WHEN** správce AP založí nového člena pod svým AP a zadá mu volný `/56`
- **THEN** systém člena i prefix uloží

#### Scenario: Nový člen s prefixem bez práva k AP

- **WHEN** uživatel, který smí založit člena, ale nesmí upravit jeho AP, odešle formulář nového člena s prefixem
- **THEN** systém nic neuloží, neodešle žádný e-mail a oznámí, že prefix smí přidělit jen správce AP

### Requirement: IPv6 nerozšiřuje oprávnění

Přidělení IPv6 prefixu MUST NOT změnit, kdo smí člena zobrazit nebo upravit. Správce AP, v jehož subnetu má prefix člen jiné oblasti, k němu tím oprávnění nezíská.

#### Scenario: Člen cizí oblasti s prefixem v mém subnetu

- **WHEN** člen jiné oblasti bez IPv4 adresy v subnetech správce má prefix v subnetu AP tohoto správce
- **THEN** správce nesmí člena upravit a odeslání jeho formuláře skončí HTTP 403

### Requirement: Obsazený rozsah nejde odebrat

Systém MUST odmítnout odebrání nebo změnu prefixu oblasti, ve kterém leží subnet AP, a subnetu AP, ve kterém leží prefix člena. Systém MUST odmítnout přesun AP do jiné oblasti, dokud má AP evidované IPv6 subnety. Hláška MUST říct, co rozsah obsazuje.

#### Scenario: Subnet s přidělenými prefixy

- **WHEN** správce ve formuláři AP odebere nebo přepíše subnet, ve kterém mají členové prefixy
- **THEN** systém nic neuloží a oznámí počet přidělených prefixů s odkazem na přehled

#### Scenario: Prefix oblasti se subnety

- **WHEN** správce odebere nebo přepíše prefix oblasti, ve kterém leží subnet AP
- **THEN** systém nic neuloží a oznámí, která AP v něm subnet mají

#### Scenario: Prázdný subnet

- **WHEN** správce odebere subnet, ve kterém žádný prefix člena neleží
- **THEN** systém subnet odebere

#### Scenario: Přesun AP se subnety

- **WHEN** VV nebo TECH změní oblast u AP, které má IPv6 subnety
- **THEN** systém změnu neuloží a oznámí, že nejdřív je potřeba subnety odebrat

### Requirement: Přehled bloků

Systém MUST každému přihlášenému ukázat pro prefix oblasti a subnet AP přehled podřízených bloků (256, u prefixu `/44` 16): volné a obsazené s držitelem (AP názvem, člen ID a přezdívkou). Odkaz na držitele a poznámku u prefixu člena MUST ukázat jen tomu, kdo smí držitele upravit. Přehled MUST ukázat nejbližší volný blok, stav MUST být čitelný i bez barev a první blok subnetu AP MUST být označený jako obvyklá síť zařízení AP.

#### Scenario: Subnet s několika prefixy

- **WHEN** uživatel otevře přehled subnetu `2001:db8:910::/48`, ve kterém mají dva členové prefix
- **THEN** vidí 256 bloků, u dvou z nich ID a přezdívku člena, u ostatních stav „volný“ a nahoře nejbližší volný blok

#### Scenario: Prefix oblasti /44

- **WHEN** uživatel otevře přehled prefixu oblasti `2001:db8:c10::/44`, ve kterém má jedno AP subnet
- **THEN** vidí 16 bloků `/48`, jeden obsazený s názvem AP, a souhrn obsazenosti počítaný ze 16

#### Scenario: Člen, kterého nesmím upravit

- **WHEN** blok drží člen, kterého uživatel upravit nesmí
- **THEN** uživatel vidí jeho ID a přezdívku bez odkazu na detail a bez poznámky

#### Scenario: Prázdný a plný subnet

- **WHEN** uživatel otevře přehled subnetu bez přidělených prefixů nebo subnetu, kde je všech 256 bloků obsazených
- **THEN** u prázdného vidí 256 volných bloků a u plného sdělení, že volný blok není

#### Scenario: Neexistující záznam

- **WHEN** uživatel otevře přehled záznamu, který neexistuje nebo je prefixem člena
- **THEN** systém odpoví HTTP 404

### Requirement: Návrh volného bloku

Formulář člena MUST nabídnout tlačítko, které přidá řádek s nejnižším volným `/56` ze subnetů AP vybraného ve formuláři. Formulář AP MUST stejně nabídnout nejnižší volný `/48` z prefixů oblasti AP. Návrh MUST vynechat bloky už zapsané v neuložených řádcích formuláře a u člena první blok každého subnetu. Tlačítko MUST fungovat i v nevyplněném formuláři a nic neukládat.

#### Scenario: První volný blok

- **WHEN** AP člena má subnet `2001:db8:910::/48`, obsazené jsou `2001:db8:910:100::/56` a `2001:db8:910:200::/56` a správce stiskne tlačítko návrhu
- **THEN** formulář dostane nový řádek s `2001:db8:910:300::/56` a do databáze se nic nezapíše

#### Scenario: Dva návrhy po sobě

- **WHEN** správce stiskne tlačítko návrhu dvakrát bez uložení
- **THEN** druhý řádek obsahuje jiný blok než první

#### Scenario: Není z čeho navrhnout

- **WHEN** AP nemá žádný subnet nebo jsou všechny jeho subnety plné
- **THEN** formulář řádek nepřidá a oznámí důvod

#### Scenario: Návrh z prefixu /44

- **WHEN** oblast AP eviduje jen `2001:db8:c10::/44`, ve kterém je obsazený `2001:db8:c10::/48`, a správce stiskne tlačítko návrhu ve formuláři AP
- **THEN** formulář dostane nový řádek s `2001:db8:c11::/48`

### Requirement: Hledání podle IPv6

Horní hledání MUST pro IPv6 adresu nebo prefix najít nejkonkrétnější záznam, který adresu obsahuje: člena s prefixem, jinak AP se subnetem, jinak oblast s prefixem. Adresu s délkou a hostitelskou částí MUST hledat jako samotnou adresu. U AP a oblasti MUST hlášení říct, kam výraz spadá; že není přidělený níž, MUST tvrdit jen u dotazu dlouhého aspoň jako podřízená úroveň. Není-li adresa v evidenci, systém MUST to oznámit. Hledání jiných výrazů se nemění.

#### Scenario: Adresa člena

- **WHEN** uživatel hledá `2001:db8:910:1ab::1` a člen má `2001:db8:910:100::/56`
- **THEN** výsledek hledání ukáže tohoto člena

#### Scenario: Adresa s délkou a hostitelskou částí

- **WHEN** uživatel hledá `2001:db8:910:1ab::1/64` a člen má `2001:db8:910:100::/56`
- **THEN** výsledek hledání ukáže tohoto člena

#### Scenario: Hledání samotného subnetu AP

- **WHEN** uživatel hledá přesně subnet AP `2001:db8:910::/48`, ve kterém mají členové prefixy
- **THEN** systém otevře detail AP a hlášení netvrdí, že subnet není přidělený členovi

#### Scenario: Adresa v subnetu AP

- **WHEN** uživatel hledá adresu ze subnetu AP, kterou žádný člen přidělenou nemá
- **THEN** systém otevře detail AP s hlášením, do kterého subnetu adresa spadá a že není přidělená členovi

#### Scenario: Adresa jen v prefixu oblasti

- **WHEN** uživatel hledá adresu z prefixu oblasti mimo subnety AP
- **THEN** systém otevře přehled prefixu oblasti s hlášením, že adresa není přidělená žádnému AP

#### Scenario: Adresa v prefixu oblasti /44

- **WHEN** uživatel hledá adresu z prefixu oblasti `2001:db8:c10::/44` mimo subnety AP
- **THEN** systém otevře přehled tohoto prefixu s hlášením, kam adresa spadá

#### Scenario: Adresa mimo evidenci

- **WHEN** uživatel hledá `2001:db8:ffff::1` a žádný záznam ji neobsahuje
- **THEN** systém oznámí, že adresa v evidenci IPv6 není

### Requirement: Adresní plán

Systém MUST každému přihlášenému ukázat adresní plán: tabulku bloků `/40` s evidovaným prefixem oblasti. Celý blok MUST mít souvislý pruh, oblast a počet obsazených `/48`. Blok dělený na `/44` MUST mít pruh o 16 dílcích a řádek pro každý evidovaný `/44` s oblastí a počtem obsazených `/48`. Plán MUST ukázat počty celých, dělených a volných bloků a nejbližší volný `/40`. Stav MUST být čitelný i bez barev.

#### Scenario: Celý a dělený blok

- **WHEN** jedna oblast eviduje `2001:db8:900::/40` a dvě jiné oblasti `2001:db8:c00::/44` a `2001:db8:c10::/44`
- **THEN** plán ukáže blok `2001:db8:900::/40` jako celý s názvem oblasti a blok `2001:db8:c00::/40` jako dělený se dvěma z 16 dílků obsazenými a s řádkem pro každý `/44` s názvem jeho oblasti

#### Scenario: Souhrn a nejbližší volný blok

- **WHEN** uživatel otevře plán a povolený rozsah je `2001:db8::/32`
- **THEN** vidí počet celých, dělených a volných bloků z 256 a nejnižší `/40`, ve kterém není evidovaný žádný prefix oblasti, s tlačítkem pro kopírování

#### Scenario: Prázdná evidence

- **WHEN** žádná oblast prefix neeviduje
- **THEN** plán místo tabulky sdělí, že žádný prefix oblasti evidovaný není, a ukáže nejbližší volný `/40`

### Requirement: Rozdělení bloku /40

Systém MUST každému přihlášenému ukázat rozdělení bloku `/40` z povolených rozsahů na 16 dílků `/44` v mřížce 4 × 4 označených `0` až `f`. Obsazený dílek MUST ukázat oblast, počet obsazených `/48` a odkaz na přehled bloků, volný MUST nabídnout zkopírování prefixu. Stránka MUST ukázat počty dílků a nejbližší volný `/44`. Celý přidělený blok MUST stránka oznámit s odkazem na jeho přehled. Stav MUST být čitelný i bez barev.

#### Scenario: Dělený blok

- **WHEN** uživatel otevře rozdělení `2001:db8:c00::/40`, kde oblasti evidují `2001:db8:c00::/44` a `2001:db8:c10::/44`
- **THEN** vidí 16 dílků, u dvou název oblasti a počet obsazených `/48`, u čtrnácti stav „volný“ a nahoře nejbližší volný `2001:db8:c20::/44`

#### Scenario: Blok přidělený celý

- **WHEN** uživatel otevře rozdělení `2001:db8:900::/40`, který celý eviduje jedna oblast
- **THEN** stránka sdělí, že blok je celý přidělený této oblasti, a odkáže na jeho přehled bloků

#### Scenario: Blok bez evidence

- **WHEN** uživatel otevře rozdělení bloku `/40` z povoleného rozsahu, ve kterém není evidovaný žádný prefix
- **THEN** vidí 16 volných dílků

#### Scenario: Neplatný blok

- **WHEN** uživatel otevře rozdělení pro zápis, který není `/40` z povoleného rozsahu
- **THEN** systém odpoví HTTP 404

### Requirement: Historie změn IPv6

Systém MUST zapsat přidání, změnu a odebrání subnetu AP do historie AP a prefixu člena do historie člena, s původní a novou hodnotou a s tím, kdo změnu provedl. Změny prefixů oblasti MUST zapsat do záznamu změn s oblastí jako cílem.

#### Scenario: Změna poznámky a odebrání prefixu

- **WHEN** správce u člena změní poznámku jednoho prefixu a druhý prefix odebere
- **THEN** historie člena ukáže obě změny s původní hodnotou, novou hodnotou a autorem

#### Scenario: Nový subnet AP

- **WHEN** správce přidá AP subnet
- **THEN** historie AP ukáže přidaný subnet a autora
