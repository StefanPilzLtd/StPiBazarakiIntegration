# Funktionsstatus und Nachweisgrenzen

Stand: 24.11.2026. „Lokal getestet“ bezeichnet nur den in der letzten Spalte genannten Umfang. Synthetische XML-Verträge und Test-Entitlements werden ausdrücklich als solche genannt. Kein Feature ist offiziell importvalidiert, offiziell im Bazaraki-/Wildcard-Konto getestet, produktiv getestet oder produktiv freigegeben.

Vollständiges Statusvokabular: `nicht verfügbar`, `recherchiert`, `implementiert`, `lokal getestet`, `gegen Mock getestet`, `offiziell validiert`, `offiziell getestet`, `produktiv getestet`, `produktiv freigegeben`, `aufgrund fehlender Berechtigungen blockiert`.

| Funktion | Tatsächliche Stände | Nachweis | Grenze |
|---|---|---|---|
| Offizielle Bazaraki-XML-Freigabe | recherchiert, aufgrund fehlender Berechtigungen blockiert | [docs/api/capabilities.md](../docs/api/capabilities.md) | Vollständiger Vertrag und Händlerfreigabe fehlen. |
| XML-Transportgenerator | implementiert, lokal getestet, gegen Mock getestet | [tests/Unit/FeedTest.php](../tests/Unit/FeedTest.php) | Ausschließlich synthetischer Transportvertrag geprüft. Bundled-Vertrag absichtlich unvollständig. |
| Öffentlicher Feed-Abruf | implementiert, lokal getestet | [tests/e2e/run.cjs](../tests/e2e/run.cjs) | Schlüsselwiderruf/disabled-503 über HTTP; kein offiziell valides Feed-Artefakt geliefert. |
| Kategorie-/Attributprüfung | recherchiert, implementiert, lokal getestet | [src/Resources/taxonomy/reviewed.json](../src/Resources/taxonomy/reviewed.json) | Acht Profile, keine Volltaxonomie und keine offizielle Importabnahme. |
| Native Produktzuordnung und Bruttopreis | implementiert, lokal getestet | [tests/Integration/smoke.php](../tests/Integration/smoke.php) | 34 Assertions im realen Core; vollständige Varianten-/Vererbungsmatrix offen. |
| Bestand / verkauft / deaktiviert / fehlend | implementiert, lokal getestet | [tests/Integration/smoke.php](../tests/Integration/smoke.php) | Lokale Zustände und Ausschluss. Keine bestätigte Fernlöschung. |
| Atomare Speicherung und Duplikatsperren | implementiert, lokal getestet | [tests/Unit/FeedTest.php](../tests/Unit/FeedTest.php) | Letztes Artefakt, lokale und globale Sperre, Leerschutz; kein echter Bazaraki-Abruf. |
| Standorte und Konten | implementiert, lokal getestet, gegen Mock getestet | [src/Configuration/ConfigurationService.php](../src/Configuration/ConfigurationService.php) | Basic-Grenzen und kontobezogene lokale Zuordnung; keine bestätigten Betreiberrechte oder Filialbestände. |
| Textvorlagen / Preisregeln | implementiert, lokal getestet, gegen Mock getestet | [tests/Unit/DomainTest.php](../tests/Unit/DomainTest.php) | Reale Basic-Sperre geprüft; Premium nur Test-Provider. Umfangreiche Regelhierarchie nicht vollständig. |
| Bildoptimierung | implementiert, lokal getestet, gegen Mock getestet | [tests/Unit/MediaTest.php](../tests/Unit/MediaTest.php) | Original bleibt erhalten. Native Ablage/Medienauswahl und offizielle IAP noch umfassend zu testen. |
| Lokale Kosten-/CSV-Berichte | implementiert, lokal getestet, gegen Mock getestet | [tests/Unit/AnalyticsTest.php](../tests/Unit/AnalyticsTest.php) | Manuell eingegebene Kosten, keine Plattform-Analysedaten. |
| Offizielle Anzeigen-/Lead-/Analytics-/Promotion-API | nicht verfügbar, recherchiert | [docs/api/capabilities.md](../docs/api/capabilities.md) | Keine bestätigte autorisierte öffentliche Schnittstelle; kein Scraping und kein privater API-Ersatz. |
| Native Administration / Produktdetail | implementiert, lokal getestet | [Browser-Nachweis](testing/evidence/browser-extended.json) | 23 Hauptchecks und 20 zusätzliche Locale-/Viewer-/Produktdetail-Checks bestanden; umfassende Bulk-/Fehler-/Premium-Matrix offen. |
| Signierte Core-IAP-Prüfung | implementiert, lokal getestet | [src/Entitlements/ShopwareInAppPurchaseAdapter.php](../src/Entitlements/ShopwareInAppPurchaseAdapter.php) | Echte Basic-Verweigerung; kein aktives offizielles Premium-Entitlement. |
| IAP-Tarife und Add-on-Entscheidungen | recherchiert, implementiert, gegen Mock getestet, aufgrund fehlender Berechtigungen blockiert | [docs/monetization/iap-catalog.md](../docs/monetization/iap-catalog.md) | Katalog unregistriert. Offizielle Wildcard/Kauf/Upgrade/Downgrade nicht erfolgt. Leads immer gesperrt. |
| Partner-/Pro-/Entwicklerzugang | recherchiert, aufgrund fehlender Berechtigungen blockiert | [docs/partner/bazaraki/status.md](../docs/partner/bazaraki/status.md) | Englische Anfrage einmal am 24.11.2026 um 20:32 UTC eingereicht; HTTP 200 und sichtbare Erfolgsbestätigung. Automatische Eingangsbestätigung vom Hersteller übermittelt; fachliche Antwort ausstehend. Keine Registrierung, XML-Freigabe oder Zertifizierung. |
| Privates GitHub / Remote-CI | implementiert, aufgrund fehlender Berechtigungen blockiert | [.github/workflows/quality.yml](../.github/workflows/quality.yml) | Lokales Git und Workflows vorhanden; kein erstelltes Remote, kein CI-Lauf. |
| Store-/Marketing-/IAP-Texte | implementiert | [store](../store) | Unveröffentlichte DE/EN/EL-Entwürfe; keine Account-Prüfung oder Veröffentlichung. |
| Monitoring | recherchiert, implementiert, lokal getestet | [docs/api/monitor-baseline.json](../docs/api/monitor-baseline.json) | Neun offizielle Quellen mit erfolgreichem Abruf/Hash. Geplanter Workflow ohne Remote nicht aktiv. |
| Storefront-Vergleich | implementiert, lokal getestet | [Aktiver Vergleich](testing/evidence/storefront-active.json) | 27 inaktive + 29 aktive Checks bestanden; keine Bestellung/Kontoanlage/E-Mail. Vollständige Zahlungs-/Proxy-Cache-Matrix offen. |
| Produktiver Gesamtbetrieb | nicht verfügbar | [docs/developer/release-gates.json](../docs/developer/release-gates.json) | Kein Eintrag ist produktiv freigegeben. Definition of Done nicht erfüllt. |
