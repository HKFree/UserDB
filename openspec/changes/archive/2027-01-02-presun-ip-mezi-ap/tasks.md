# Tasks

## 1. Přesun mezi AP

- [x] 1.1 Upravit databázový test služby: přesun k účastníkovi jiného AP projde, AP obou účastníků zůstane. Test musí bez úpravy služby selhat.
- [x] 1.2 Upravit presenter testy: nabídka obsahuje účastníky jiných upravitelných AP ve skupinách, AP původního účastníka je první, cizí AP chybí, odeslaný cíl mimo oprávnění se odmítne, počet dotazů nezávisí na počtu kandidátů.
- [x] 1.3 Zrušit kontrolu stejného AP ve službě a sestavit nabídku dávkovým dotazem.
- [x] 1.4 Upravit texty potvrzovací stránky a přidat položku do Novinek.

## 2. Kontroly

- [x] 2.1 Spustit čtyři kontroly projektu a `openspec validate presun-ip-mezi-ap --strict`.
- [x] 2.2 Prohlédnout potvrzovací stránku při 1280 a 375 px jako správce oblasti a jako VV.
