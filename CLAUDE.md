@AGENTS.md

# fluid – Orientierung für Claude Code

- **Einstieg:** `src/FluidAddon.php` (`boot()`: Extension Points, Seiten, Schema), dann `src/BlockModule.php` (Basis jedes
  Elements) und `src/Kit.php` (Kits, Vererbung, Views). Die Editor-API für die Website steht in `src/Api.php` und
  `src/ApiFunction/EditorApi.php`, das Skript des Editors in `assets/editor/`.
- **Doku zuerst lesen:** `docs/entwickler.md` (Referenz: eigener Block, Kits, Extension Points, YForm, Datensätze,
  Konsole, Rechte), `docs/erweiterungs-api.md` (wie andere AddOns andocken), `docs/umbau.md` (Aufteilung fluid /
  fluid_plus, Stand der Phasen). Änderungen für Nutzer stehen in `CHANGELOG.md`.
- **Kern oder fluid_plus?** Kits, Elemente (`Klxm\FluidPlus\Kit\Native\…`), News, Suche, Diagramme, Hotspots, MCP-Server
  gehören in das Repository fluid_plus. Hier bleibt, was jedes Projekt ohne Kit braucht.
- **Beispiele** in `examples/` sind die Vorlagen für die Doku – bei Änderungen an Feldern oder Attributen mitziehen.
- **Lokale Testinstallation:** eine REDAXO-6-Installation, in die fluid als Composer-Pfad-Repository eingebunden ist
  (`install-dev.sh`, siehe README → „Mitentwickeln“; als Kopie, nicht als Symlink). Nach Änderungen dort
  `composer reinstall klxm/fluid && bin/console migrate`, danach `bin/console fluid:selftest` und die Tests mit
  `REDAXO_BOOTSTRAP=…/.tools/bootstrap.php`.
- **Skills** in `.claude/skills/`: `fluid-block` (eigenes Element als Klasse mit Feld-Attributen), `fluid-kit` (eigenes
  Kit mit `fluid:kit:create`).
