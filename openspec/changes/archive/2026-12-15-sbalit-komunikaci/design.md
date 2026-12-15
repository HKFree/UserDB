# Design

## Goals / Non-Goals

- Použít stejné sbalené záhlaví a ovládání jako u Historie změn.
- Zachovat stávající stránkování, ukládání a oprávnění.

## Decisions

- Záhlaví použije nativní `summary` a stávající styly `log-panel`. Tlačítko a dialog budou vedle panelu v pořadí dokumentu, aby je šlo používat i se sbaleným panelem.
- JavaScript při načtení nebo změně fragmentu otevře cílový panel a případně cílový záznam. Potom posune stránku k cíli.
