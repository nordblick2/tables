# Phase 1 – Abnahme berechneter Textspalten

Status: für die kontrollierte Testinstallation abgenommen, 12. Dezember 2026.
Keine Produktionsfreigabe, keine App-Store-Signatur, kein unabhängiges Sicherheitsaudit.

## Reproduzierbare Basis
- Version: 3.0.0-dev.4
- Paketquellcode: 404177fc179cf90265e707f3714fa9a0b77451bf
- Abgenommener Packaging-Stand: f07bd0e3a7aefbe8b78e5a91e853c4da0b38607b
- Artefakt: https://github.com/nordblick2/tables/actions/runs/49031572337/artifacts/16640928901 (zeitlich begrenzte GitHub-Aufbewahrung)
- ZIP SHA256: 65da99cec91c29ba8ef0d8a3e67c9a1b1a26071d9b60bc6399a8d2130bfc20ec
- tables.tar.gz SHA256: 26fea551bc7a20c282ddfcb12038d5d9b173b3eab6fdf192633801cb8d0f5c06
- BUILD-ASSETS.sha256 SHA256: bd0828b4e49d4a9db2e86aebc39788a38f8a5c798959fb70603d69b11a5089bb
- Heruntergeladenes ZIP und Archiv erneut unabhängig geprüft: 551 JS-/Sprachdateien, vollständige Manifestabdeckung, Version, Build-Metadaten und identische Installationsdokumentation bestätigt.
- Installation: [Testinstallation](calculated-text-test-installation.md).

## CI
Alle 11 Jobs des Packaging-Stands erfolgreich:
- Backend und Build (5): https://github.com/nordblick2/tables/actions/runs/49031572350
- Cypress (4): https://github.com/nordblick2/tables/actions/runs/49031572566
- Realer Update-Test (1): https://github.com/nordblick2/tables/actions/runs/49031572328
- Packaging (1): https://github.com/nordblick2/tables/actions/runs/49031572337

## Abnahme auf nextcloud-test
16 manuell bestätigt, 1 automatisierter Nachweis ausdrücklich akzeptiert; 17/17 Kriterien erfüllt, keine offenen oder fehlgeschlagenen Kriterien.

| ID | Prüfung | Ergebnis |
|---|---|---|
| INS-01 | Installierte Version | OK |
| INS-02 | Build-Fingerabdrücke | OK |
| BUG-01a | JavaScript-Cache nach Upgrade | CI-Nachweis akzeptiert |
| BUG-01b | Default ändern | OK |
| BUG-01c | Default entfernen | OK |
| BUG-01d | Default erneut setzen | OK |
| BUG-01e | Explizite Zellwerte schützen | OK |
| BUG-01f | Tabellen- und Ansichtswechsel | OK |
| BUG-02a | Deutsch (de) | OK |
| BUG-02b | Deutsch formal (de_DE) | OK |
| BUG-02c | Englisch | OK, nach Sprachumstellung |
| REG-01 | Quellwert ändern | OK |
| REG-02 | Neue Zeile | OK |
| REG-03 | Vorlage ändern | OK |
| REG-04 | Schreibschutz | OK |
| REG-05 | Löschschutz | OK |
| REG-06 | Persistenz | OK |

BUG-01a: CI weist den Wechsel von ?v=101aad41-0 auf ?v=ec307bcf-0 im selben Browserprofil nach. Lokaler aktueller Schlüssel: 9f3cb22b-0. Alter lokaler Schlüssel nicht dokumentiert; kein manueller Vorher-Nachher-Vergleich behauptet. Webserver-Neustart ist Teil des geprüften Update-Verfahrens, Browsercache bleibt unverändert.

## Übergabe Phase 2
Separater Projektchat und eigener Feature-Branch auf Basis des abgenommenen Stands. Keine Implementierung in diesem Abschlusscommit. Architektur der Textspalten, Berechtigungsprüfungen, stabile ID-Bindungen, Default-Semantik, Transaktionen und Regressionstests erhalten. Numerische Grundrechenarten, Klammern und numerische Spaltenreferenzen gemäß #888 und #3161; Datenbankspeicherung, Nullwerte, Rundung und API-Kompatibilität vor Implementierung spezifizieren. Datums-/Zeitberechnung als Phase 3 konzipieren. Keine Excel-Zellkoordinaten, keine zeilenübergreifenden Formeln im Phase-2-Kernumfang. Kein Merge in main.
