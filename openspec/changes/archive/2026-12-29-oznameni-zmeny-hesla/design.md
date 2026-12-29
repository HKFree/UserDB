# Design

## Context

Historie změn už čte IP adresu požadavku z Nette.

## Goals / Non-Goals

Upravit obsah zprávy bez změny příjemců nebo ukládání hesla.

## Decisions

Presenter předá službě pro odesílání pošty adresu z `getRemoteAddress()`. Pokud není dostupná, zpráva to uvede.

## Risks / Trade-offs

Za proxy závisí adresa na stejném nastavení důvěryhodných proxy jako v historii změn.
