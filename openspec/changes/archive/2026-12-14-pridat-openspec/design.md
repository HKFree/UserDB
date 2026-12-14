# Zpřístupnění OpenSpec

## Decisions

- Balíček `openspec` z katalogu Floxu má vlastní skupinu, aby jeho přidání
  nevyžadovalo změnu verzí PHP ani Node pro testy v prohlížeči. Verze pro oba
  podporované systémy drží `manifest.lock`.
- Společný `openspec/config.yaml` doplní schéma `spec-driven` o pravidla pro
  UserDB. Vývojářům stačí CLI bez souborů pro jednotlivé editory nebo agenty.
- Test načte konfiguraci v dočasném projektu, aby do seznamu skutečných změn
  nepřidával zkušební návrh.
