---
name: Kontroly OpenSpec v UserDB
description: Co lze vyčíst ze stavu změny a návratového kódu validace.
metadata:
  type: reference
---

Ověřeno 14. 12. 2026 s OpenSpec 2.3.0 ve Floxu.

- U změny `pridat-openspec` hlásil `openspec status --change pridat-openspec --json`
  hodnotu `isComplete: true` už při 0 ze 4 splněných úkolů. Stav se týká souborů
  návrhu. Počet zbývajících úkolů vrací `openspec instructions apply --change
  pridat-openspec --json` v `progress.remaining` (před archivací).
- V prázdném projektu skončil `openspec validate --specs --strict` s kódem 0
  a zprávou `No items found to validate.` Při kontrole po archivaci ověř
  ve výstupu i název očekávané specifikace.
- Při archivaci nové oblasti bez vlastní sekce `## Purpose` vytvořil příkaz
  `openspec archive zmena-vlastniho-hesla --yes` v platné specifikaci zástupný
  text. **Why:** Před archivací prošel návrh přísnou validací, po archivaci
  `openspec validate --all --strict` zástupný text odmítl. **How to apply:**
  Při zakládání specifikace zkontroluj účel a doplň ho přímo do platné
  specifikace. Ověřeno 29. 12. 2026 ve Floxu, po doplnění prošly všechny tři oblasti.
