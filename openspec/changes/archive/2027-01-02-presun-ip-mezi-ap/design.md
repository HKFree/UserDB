# Design

## Goals / Non-Goals

- Dovolit přesun IP mezi účastníky různých AP, pokud správce smí upravovat oba.
- Zachovat stávající kontroly při zápisu, zámky, audit a ochranu proti zastaralému formuláři.
- Neměnit IP adresu, AP účastníka ani pravidla pro NAT 1:1 a adresy AP.
- Neměnit pravidla oprávnění: kdo smí upravovat účastníka, určuje dál `smiUpravitUzivatele()`.

## Approaches

- **Jeden seznam seskupený podle AP (zvoleno zadavatelem).** Nejmenší zásah, správci oblasti stačí jedno kliknutí. Role se zápisem ke všem AP dostanou dlouhý seznam.
- Nejdřív AP, potom účastník. Krátké nabídky i pro role se zápisem ke všem AP, ale stránka se po výběru AP překresluje.
- Zadání ID účastníka. Rychlé při znalosti ID, bez nabídky hrozí překlep.

## Decisions

- Služba přestane porovnávat AP původního a nového účastníka. Oprávnění k oběma ověřuje dál callback volaný pod zámkem.
- Nabídku sestaví jeden dávkový dotaz na účastníky, které správce smí upravovat: všechny pro role se zápisem ke všem AP a pro podporu, jinak účastníky AP ve spravovaných oblastech a účastníky s IP adresou v subnetu AP spravované oblasti. Počet dotazů nezávisí na počtu kandidátů ani AP.
- Skupiny nesou popisek „oblast - AP (ID)“; oblast s jediným AP se vypisuje jen názvem AP, stejně jako v ostatních výběrech AP. První je AP původního účastníka, pokud na něm správce smí někoho vybrat, ostatní následují v pořadí popisků. Uvnitř skupiny se řadí podle ID účastníka.
- Po přesunu má nový účastník IP adresu ze subnetu AP původního účastníka. UserDB tento stav už zná a správci původního AP dává právo nového účastníka upravovat. Potvrzovací stránka na to při výběru cíle z jiného AP neupozorňuje zvlášť; text stránky říká, že se IP adresa nemění.
