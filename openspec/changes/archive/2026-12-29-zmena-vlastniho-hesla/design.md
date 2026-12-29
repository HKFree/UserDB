# Design

## Context

Web přihlašuje přes Shibboleth. Jeho údaje mohou po změně zaostávat. Mobilní aplikace ověřuje silný hash v UserDB.

## Goals / Non-Goals

Změna se týká přihlášeného uživatele se znalostí hesla. Obnova, změna cizího hesla, TOTP, změny registrace a spouštění synchronizace jsou mimo rozsah.

## Decisions

- Samostatný presenter pod BasePresenter převezme UID z identity. Formulář využije kontrolu původu požadavku v Nette UI a POST.
- Délku počítá server ve znacích bez atributu maxlength, který by při vložení mohl heslo zkrátit.
- Transakce zamkne řádek uživatele před kontrolou aktuálního silného hashe. Použije stávající funkce pro oba hashe a odstranění tokenů. Do logu zapíše jen událost.
- MailService odešle oznámení až po uložení. Neplatnou adresu nenahradí sekundární.

## Risks / Trade-offs

- Starší formáty ukládání zůstávají kvůli kompatibilitě. Znaky mimo rozsah databázového sloupce je potřeba odmítnout s vysvětlením.
- Pošta není součástí transakce. Při chybě odeslání je nové heslo už platné.
