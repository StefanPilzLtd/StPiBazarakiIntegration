# Abschlussbericht – Zielversion 1.0.0

Stand: 24. November 2026. **Evaluierungsversion; Auftrag und Definition of Done nicht vollständig erfüllt. Nicht produktiv freigegeben und nicht zur Store-Einreichung freigegeben.** Das vorliegende Ergebnis ist eine eigenständige Implementierung mit ausführbaren lokalen Prüfungen und vollständiger Statusdokumentation. Ein vollständiger, offiziell getesteter Bazaraki-Import wird nicht behauptet.

## Identität, Repository und Artefakt

- Technischer Name: `StPiBazarakiIntegration`; Hersteller: Stefan Pilz Ltd, Zypern. Produktentwurf: Bazaraki Listing Manager.
- Lokaler Quellstand: `46bd6350d1d133c099c464d1488826d4e2394856` auf `main`. Spätere Test-/Bericht-/Nachweis-Commits sind über `git log` nachvollziehbar; dies ist die Referenz des implementierten Quellstands.
- Vorgesehene Repository-URL: `https://github.com/StefanPilzLtd/StPiBazarakiIntegration`. **Remote nicht erstellt, kein Push.** Der verbundene GitHub-Zugang erkennt den Eigentümer, bietet aber keine Repository-Erstellung; die lokale CLI ist nicht angemeldet. Private Erstellung, Schutzkonfiguration und Workflows liegen konkret vor: [GitHub-Einrichtung](developer/github-setup.md).
- Zielversion: `1.0.0`, ausschließlich Evaluierung. Kein produktiver `v1.0.0`-Tag, kein veröffentlichter GitHub Release und kein Store-Upload. [Release-Hinweise](release-notes-1.0.0-evaluation.md) sind vorbereitet.
- Evaluierungspaket: `artifacts/StPiBazarakiIntegration-1.0.0.zip`, SHA-256 `f2233d800aca15b1c9be6c8d9885b2cd118ea9ab3fb5d2e1e2e8e1ccf523af36`. CRC und Paketinhalt geprüft; Quellcode, kompilierte eigene Administration, Original-Icon, Lizenzhinweise und Händlerhandbücher enthalten. Keine Tests, Entwicklerabhängigkeiten, privaten Umgebungsdateien oder Testzugänge im ZIP. Das Paket enthält ausdrücklich einen Evaluierungshinweis.

## Bazaraki: tatsächlicher Zugangs- und Partnerschaftsstatus

Keine Partnerschaft, Zertifizierung, Pro-Registrierung, Entwicklerkennung, XML-Freischaltung oder öffentliche Integrationslistung ist bestätigt. Die technische Anfrage liegt vollständig in [Englisch](partner/bazaraki/request.en.md) und [Griechisch](partner/bazaraki/request.el.md) vor. Sie beschreibt Stefan Pilz Ltd als Software-/Integrationspartner, nicht als erfundenen Händler, und fragt nach Vertrag, Testzugang, vollständiger XML-Struktur, Taxonomie-/Markenrechten, Aktualisierung, Entfernen, Kosten und weiteren offiziellen APIs.

Der öffentliche Pro-Kontaktweg wurde im Browser geprüft. **Nichts wurde abgesendet.** Die automatische Freigabeprüfung lehnte die Übermittlung des konkreten Firmenkontakt-Payloads an `https://pro.bazaraki.com/` ab und verlangte eine ausdrückliche Zustimmung zu diesen Daten und diesem Ziel. Die dazu gestellte Freigabefrage ist offen. Eine andere Versandmethode wurde nicht zur Umgehung verwendet. Nicht delegierbare Verifikation oder rechtsverbindliche Bedingungen wären anschließend Herstelleraufgaben; es werden keine Bestätigungscodes oder privaten Links gespeichert.

[Partnerstatus](partner/bazaraki/status.md) und [Backlink-Liste](partner/bazaraki/integration-listings.md) unterscheiden öffentliche Nachweise, eingereichte Einträge und ausstehende Freischaltungen. Alle drei Kategorien sind leer. Zentrale Kopien wurden entsprechend der globalen Präferenz unter `/home/work/Daten/Code/nixxim/.daten/codex_backlinks/StPiBazarakiIntegration/docs/partner/bazaraki/` angelegt und verglichen; andere Projekte wurden nicht verändert.

## Bestätigte Schnittstellen und Kategorien

Die [offizielle Pro-Seite](https://pro.bazaraki.com/) dokumentiert XML-Massenupload und Moderation. Der [öffentliche XML-Leitfaden](https://www.bazaraki.com/business-xml-guide/) enthält Attribute, Titel-Stoppwörter und `district`-Kennungen. Die vollständige Hülle mit Root-/Item-/ID-/Preis-/Bildstruktur, XSD und Lösch-/Aktualisierungssemantik wurde dort nicht nachgewiesen. Der offizielle Validator unter `https://www.bazaraki.com/checklink/` verlangt Anmeldung; es fand kein Validatorlauf statt. [Detaillierte Recherche und Quellen](api/capabilities.md).

Acht lokal geprüfte Profile sind enthalten: **263 Laptops, 101 Sofas, 94 Waschmaschinen, 91 Kühl-/Gefrierschränke, 309 Werkzeuge, 163 Fahrräder, 2282 Herrenschuhe, 81 Fernseher.** Dazu 549 dokumentierte District-IDs. Zustand ist je Profil verpflichtend; bei Fahrrädern ist zusätzlich der Fahrradtyp und bei Herrenschuhen die Größe erforderlich. Werte sind kategorieabhängig. Das ist keine Volltaxonomie, keine Zusage für alle im Auftrag genannten Branchen und keine offizielle Importabnahme. Rechte zur dauerhaften Redistribution/aktualisierten Bereitstellung der Taxonomie sind noch zu bestätigen. Die Beispielkennungen 1854/2364 wurden als Fahrzeugkategorien erkannt und nicht blind für allgemeine Waren verwendet.

Es gibt keinen verifizierten autorisierten Vertrag für externe Anzeigenstatus-, Lead-, Nachrichten-, Marktbeobachtungs-, Analytics-, Promotion- oder Webhook-APIs. Diese Funktionen werden weder über private Endpunkte noch über Scraping ersetzt. Leads sind unabhängig von einem hypothetischen Entitlement stets deaktiviert. Bazaraki bleibt eine Anzeigenplattform, keine hier implementierte Bestell-/Zahlungsquelle.

## Implementierter lokaler Umfang

Die [Architektur](developer/architecture.md) beschreibt sechs eigene DAL-Entitäten mit Migration: Konto, Standort, Feed, Kategorie-/Attributzuordnung, Produktübersteuerung und Build-Bericht. Ein eigener nativer Admin-Bereich und eine Produktdetail-Route bieten Einrichtung, Kanal-/Sprachauswahl, explizite Produktauswahl oder dynamische Produktgruppen, statische Attribute, lokale Produktansicht, Vorschau, Validierung, CSV und Schlüsselrotation. Benutzerdefinierte Felder und Eigenschaften werden backendseitig als kontrollierte Attributquellen unterstützt; ihre vollständige grafische Regelverwaltung ist noch nicht fertig.

Native Verkaufskanalpreise werden ausschließlich als EUR-Bruttopreise übernommen. Physischer Bestand, Mindestmenge, Sicherheitsbestand, verkaufte Artikel und repräsentative Varianten werden berücksichtigt. Familien-IDs bleiben stabil; Inhaltsfingerprints unterstützen Duplikatkontrollen. Fehlende explizite Produktauswahl wird diagnostisch erhalten. Verkaufte, ausgeschlossene und nicht verfügbare Artikel sind von fehlerhaften verfügbaren Produkten getrennt. **Das ist keine Bestätigung einer Fernlöschung.** Leere Sortimente ersetzen keinen gültigen Feed; beim letzten verkauften Artikel muss eine Entfernung mit dem Betreiber manuell geklärt werden.

Premium-Dienste bieten kontrollierte Textvariablen ohne Codeausführung, exakte Dezimalpreise, feste/prozentuale Regeln, Mindestmarge, Rundung und Grenzen. Medienoptimierung liest ausschließlich öffentliche lokale Shopware-Medien, begrenzt Größe/Pixel und erzeugt separate JPEG-Medien; Originale werden erhalten. Sichtprüfung und Zuordnung der Kopie erfolgen bewusst durch den Händler. Kostenszenarien verwenden ausschließlich eigene Waren-/Anzeigen-/Promotionkosten; keine erfundenen Plattformkennzahlen.

Für einen später bestätigten Transport sind Streaming, Queue, stündliche Scheduled Tasks, aktuelle Entitlement-Prüfung, private Dateien, atomare Manifeste, letzter gültiger Stand, globale/per-Feed-Sperren sowie Leer-/Duplikat-/Massenentfernungsschutz implementiert. Die öffentliche Route liest nur vorhandene Artefakte, akzeptiert nach Freigabe HTTPS und verwirft alte Schlüssel. **`FeedContract::bundled()` ist absichtlich unvollständig; Aktivierung und reale XML-Erzeugung bleiben gesperrt.** Ein synthetischer Unit-Vertrag ist kein Bazaraki-Format.

## Umfang, der noch nicht vollständig implementiert oder geprüft ist

Neben den externen Freigaben bleiben interne Arbeiten offen: vollständiger bestätigter XML-Transport; Import-/Update-/Entfernungsmatrix; sämtliche gewünschten Kategorien und Taxonomie-Updater; vollständiger Einrichtungsassistent und Bulk-Arbeitsabläufe; grafische Regeln für Custom Fields/Eigenschaften; umfassende Kategorie-/Standort-/Sprachprioritäten für Preis und Text; automatische Filialbestandszuweisung; vollständige Varianten-/Vererbungsmatrix; ausgereifte Mehrsprachen-Anzeigenlogik; gesamte Medien-Bulk-Pipeline; umfangreiche Historien-/Queue-/Retry-/Parallelitätsprüfungen; vollständige Fehler-/Bulk-/Premium-Browserabläufe und finale UX-/Sprachprüfung; vollständige Storefront-/Checkout-/Konto-/SEO-/Cache-Regression über den bestandenen lokalen Vergleich hinaus. Nicht jedes offene Thema wird pauschal als externer Blocker behandelt.

Die [Funktionsstatusmatrix](feature-status.md), [maschinenlesbare Matrix](feature-status.json) und [Checkliste aller 66 Auftragsbereiche](project-checklist.md) weisen den jeweiligen Nachweisumfang aus. Kein Eintrag ist offiziell Bazaraki-validiert, offiziell im Wildcard-Konto getestet, produktiv getestet oder produktiv freigegeben.

## Tarife, Add-ons und Shopware Account

Basic soll dauerhaft kostenlos bleiben und alle Voraussetzungen für einen gültigen Feed ohne künstliche Produktgrenze enthalten. Lokale Vorschau, notwendige Validierung und Schutzmechanismen sind kostenlos. Derzeit ist auch Basic wegen des fehlenden vollständigen Transports keine produktionsfähige Bazaraki-Veröffentlichung.

Vorgeschlagene alternative Tarifgruppe: `bazaraki-plans`; Identifier `professional` und `advanced`. Preisvorschlag Professional EUR 19,90/Monat bzw. EUR 238,80/Jahr, Advanced EUR 39,90/Monat bzw. EUR 478,80/Jahr. **Nicht registriert, nicht aktiviert, nicht verbindlich; keine Kaufmöglichkeit.** Verbindliche Preise, Steuern und Laufzeiten müssen aus Shopware kommen. Herstellerentscheidung und belastbarer Leistungsumfang sind erforderlich; vor bestätigtem Basisfeed und offiziellen Tests sollte kein bezahltes Angebot aktiviert werden.

Einzelne Add-on-Ideen: `listing-optimizer` EUR 9,90, `advanced-pricing` EUR 9,90, `multi-account` EUR 14,90, `analytics` EUR 9,90, `lead-management` EUR 14,90 monatlich. Sie bleiben nicht verkaufbare Entwürfe. Überlappung mit Tarifen und Migration sind ungeklärt; eine ausgeblendete Schaltfläche verhindert keine doppelte Abrechnung im externen Account. Empfehlung: zunächst nur alternative Tarifstufen nach offizieller Prüfung; keine Leads oder Fern-Analytics verkaufen. `image-optimization` ist ein interner Feature-Identifier ohne separat registriertes Angebot.

Die Laufzeit benutzt ausschließlich Core `InAppPurchase::isActive` mit erneuter Prüfung; es gibt keinen Entwickler-Lizenzschalter im Paket. Native Checkout-Anbindung ist vorhanden, `checkoutCatalogRegistered=false` verhindert unregistrierte Käufe. Konfiguration bleibt bei Downgrade erhalten, zusätzliche Konten/Feeds/Standorte und abhängige Generierung werden erneut geprüft. Ein gehaltener Feed kann veralten; vorhandene Anzeigen sind beim Betreiber zu prüfen. Hersteller-Account, Extension-/IAP-Registrierung, Subscription Group, Wildcard-Zuweisung und nötige Eigentümerrechte fehlen. **Keine offiziellen Aktivierungs-, Kauf-, Upgrade-, Downgrade-, Abbruch- oder Ablauf-Testergebnisse.** Test-Provider stehen nur unter `tests/`. [IAP-Katalog mit offiziellen Quellen](monetization/iap-catalog.md).

Lizenzempfehlung: proprietäre Herstellerlizenz ohne verschleierte PHP-Ausführung, mit offen beschriebenem freien Basisumfang und nativer Shopware-IAP-Lizenzierung. Die enthaltene Lizenz ist ein Evaluierungsentwurf, keine ungefragt verbindlich akzeptierte Rechtsvereinbarung. Eigene PHP-Serverbetreiber können Quellcode ändern; absolute Umgehungssicherheit wird nicht zugesagt.

## Tatsächliche lokale Prüfungen

| Prüfung | Tatsächliches Ergebnis | Nachweis / Grenze |
|---|---|---|
| Unit | 126 Tests, 154 Assertions bestanden, PHP 8.4.19 / PHPUnit 11.5.58 | [Zusammenfassung](testing/evidence/unit-summary.json); Test-Entitlements und synthetisches XML, keine offiziellen Käufe/Imports |
| Reale Shopware-Integration | 34 Assertions bestanden, Core v6.7.16.1 / PHP 8.4.19 | DAL, Mapping, nativer Preis, Bestand, verkauft/deaktiviert/fehlend, Token, Basic-Sperren, USER_SCOPE; auf dem gesicherten endgültigen Quellstand wiederholt |
| HTTP/Playwright | 23 Hauptchecks und 20 zusätzliche Checks bestanden | [Hauptlauf](testing/evidence/browser.json), [Erweiterter Lauf](testing/evidence/browser-extended.json): echte native Logins, DE/EL-Ansichten, Viewer und Produktdetail-Roundtrip; umfassende Bulk-/Premium-/Fehlermatrix offen |
| Storefront-Vergleich | 27 Checks inaktiv + 29 aktiv bestanden | [Baseline](testing/evidence/storefront-inactive.json), [aktiv](testing/evidence/storefront-active.json): Startseite, Produkt, Preis, SEO-Canonical, Warenkorb, Checkout-Einstieg, Login-/Recovery-Formular. Keine Bestellung/Kontoanlage/E-Mail; keine vollständige Zahlungs-/Proxy-Cache-Matrix |
| PHPStan | Level 8, gesamtes `src`, 0 Fehler, keine Baseline-/Serviceausschlüsse | [JSON](testing/evidence/phpstan.json), 512 MiB Speicher |
| Formatierung / JS / Snippets | PSR-12-/ESLint-Prüfung bestanden; 144 Schlüssel in DE/EN/EL identisch | Native Build erfolgreich; keine daraus abgeleitete UX-Garantie |
| Native Administration | Shopware CLI 0.14.3 / Ziel 6.7.16.1 erfolgreich; letzter Erweiterungsbuild 12,50 s | [Build-Nachweis](testing/evidence/build.json); fremde Core-Build-Metadaten entfernt |
| Composer-Metadaten | gültig, Warnungen zu Version und exakten Shopware-Abhängigkeiten | Absichtlich enge, tatsächlich lokal verwendete Zielversion; keine breite Kompatibilitätsbehauptung |
| Shopware CLI Store-Compliance | lokal erfolgreich, leere Ergebnisliste | [JSON](testing/evidence/shopware-cli.json); weder vollständiges `--full` noch manuelle Store-Freigabe |
| Dependency Audit | Composer-Tools: keine Advisories/abandoned; npm: 0 bekannte Lücken | [Composer](testing/evidence/composer-audit.json), [npm](testing/evidence/npm-audit.json); zeitbezogene Momentaufnahme |
| Secret-Scan | Gitleaks für genau Git-sichtbare Projektdateien und lokale Commit-Historie: keine Treffer | [Arbeitsstand](testing/evidence/gitleaks.json), [Historie](testing/evidence/gitleaks-history.json); erster ungefilterter Scan meldete nur heruntergeladene PHPStan-PHAR-Strings, die weder eingecheckt noch paketiert werden |
| Paket | deterministisches ZIP, CRC, SHA-256 und begrenzte Runtime-/Inhaltsprüfung bestanden | [Archivstatus](testing/evidence/archive.json); frischer ZIP-Lifecycle bestanden, keine produktive Transportfreigabe |
| Remote GitHub Actions | nicht ausgeführt | Workflows vorbereitet, Remote/Authentifizierung fehlen; Abdeckungsgate wäre derzeit rot |
| Offizielle Bazaraki-/Wildcard-/Produktivtests | nicht ausgeführt | Keine Zugänge/Freigaben; keine synthetischen Anzeigen publiziert oder kostenpflichtigen Buchungen ausgelöst |

Die echten Browserläufe deckten konkrete Fehler auf, die behoben und erneut geprüft wurden: Die frühere Header-Methode existierte in diesem Core nicht; Plugin-API-Aufrufe verwenden jetzt den tatsächlichen nativen Bearer-Token. Tab-Wechsel funktionieren mit den nativen Komponenten, Listenzeilen besitzen eine stabile Produkt-ID und Viewer erhalten keine Konfigurations-/Kauf-/Exportaktionen. Kategoriepflichtfelder, Zustandswerte und lokale Status werden übersetzt. Das Produktdetail speichert eine bestehende Produktauswahl über den echten Controller und die DAL. Ein Login-Test wartet auf den tatsächlichen Core-Neuladevorgang; er ersetzt ihn nicht durch ein künstliches Erfolgsresultat. Native Core-Updatehinweise wurden geschlossen, ohne Core zu aktualisieren.

Die Verfügbarkeit des nativen Store-Refreshs ist in dieser Evaluierung ausdrücklich unbestätigt und geschlossen (`nativeRefreshAvailable=false`). Das ist kein zur Laufzeit ermittelter Router-Nachweis. Sowohl Refresh als auch Checkout bleiben deaktiviert, bis die tatsächliche Hersteller-/Store-Einrichtung offiziell geprüft wurde. Die Tarifansicht ist dadurch lokal testbar, ohne einen unregistrierten Kauf auszulösen.

Die kombinierte PHP-Abdeckung wurde auf dem endgültigen Quellstand mit echtem Xdebug 3.5.0, **126 Unit-Tests / 154 Assertions** und der tatsächlichen nativen DAL-Integration gemessen: **64,74 % (650/1.004 ausführbare Zeilen)** für die gesamte Laufzeit. Für sämtliche Geschäftsservices/Controller/Queues und Plugin-Lifecycle ohne DAL-Boilerplate/Migration beträgt sie **66,22 % (588/888)**. Quell-SHA-256-Werte der Integration werden beim Zusammenführen geprüft; abweichende Dateien lassen die Zusammenführung scheitern. Die Zahlen enthalten weder Browser-/HTTP-Coverage noch eine offizielle Import- oder Kaufabdeckung. **Das Ziel von 90 % ist nicht erreicht.** [Coverage](testing/evidence/coverage.txt), [Geschäftslogik-Gate](testing/evidence/business-coverage.json). Kein Ausschluss zentraler Dienste und kein vorgetäuschtes grünes Coverage-Ergebnis.

Frische Archivprüfung: Eine zusätzliche Core-Installation mit eigener Datenbank `bazaraki_archive` wurde tatsächlich frisch eingerichtet und erfolgreich konfiguriert. Das endgültige ZIP wurde nativ importiert und aktiviert. **Elf Prüfungen in sechs Phasen bestanden**: installierte Tabellen und tatsächlicher extrahierter Quellpfad, Deaktivierung, Keep-data-Deinstallation, Wiederinstallation mit erhaltenen Daten, vollständige Entfernung aller sechs eigenen Tabellen und des privaten Feed-Ordners sowie erneute saubere Installation. Anschließend wurden **alle 81 installierten Dateien bytegenau gegen das endgültige ZIP verglichen**, ohne unerwartete Restdateien. [Lifecycle-Nachweis](testing/evidence/archive-lifecycle.json). Ein künftiges Versions-Upgrade ist damit noch nicht geprüft.

Zwischendurch führten mehrminütig blockierte Docker-Aufrufe und alte Testprozesse zu Timeouts. Nur eigene Browser-/Runtime-Container wurden zur Bereinigung neu gestartet; kein globaler Docker-Neustart und keine Eingriffe in andere Projekte. Der zunächst fehlerhafte Testzugriff auf einen privaten DI-Service wurde auf den öffentlichen nativen Controller korrigiert, danach der gesamte Lifecycle tatsächlich wiederholt. Das ist ein Testhelper-Fix und kein öffentlich gemachter Konfigurationsservice.

## Performance – gemessener Teilumfang

[Messdaten](testing/evidence/performance.json): tatsächliche lokale Validierung und Streaming mit synthetischem Transport, PHP 8.4.19.

| Datensätze | Sekunden | XML-Bytes | Peak-Speicher |
|---:|---:|---:|---:|
| 100 | 0,0059 | 42.845 | 14 MiB |
| 1.000 | 0,0246 | 429.845 | 14 MiB |
| 10.000 | 0,2458 | 4.317.845 | 14 MiB |
| 50.000 | 1,5254 | 21.677.845 | 14 MiB |
| 100.000 | 2,5788 | 43.377.845 | 14 MiB |

Das ist **kein vollständiger Shopware-DAL-Export**, kein Datenbank-/Worker-/Multi-Feed-Lasttest und kein Bazaraki-Importbenchmark. Queryzahl wurde nicht gemessen; keine End-to-End-Laufzeit oder maximale Händlerkataloggröße wird zugesagt. Batches, vorab geladene skalare Auswahl-IDs und seitenweise Standorte vermeiden offensichtliches vollständiges Produktladen/N+1; der Nachweis unter realer Großlast fehlt.

## Kompatibilität, Sicherheit und Datenschutz

Nur **Shopware 6.7.16.1 / PHP 8.4.19** wurde lokal installiert und teilweise integriert getestet. Die Composer-Grenzen sind absichtlich exakt. Andere 6.7-Patches, Shopware 6.6, weitere PHP-Versionen, Cluster-/Proxy-/Storage-Varianten und Shopware SaaS wurden nicht geprüft und werden nicht freigegeben. Dass Core IAP ab 6.6.9.0 anbietet, ist keine Kompatibilitätszusage dieser Erweiterung.

Dedizierte ACL pro Aktion, geschützte DAL-Felder, kontrollierte JSON-Felder/-Größen, sichere Fehlercodes, Feed-Key-Hash/Rotation, CSV-Formelschutz, Vorlagen-Allowlist und lokale Medienbegrenzung sind implementiert und teilweise negativ getestet. Keine beliebigen URL-Downloads, kein XML-Importparser, keine privaten Plattformendpunkte und keine Käufer-/Bestell-/Nachrichtensynchronisierung. Keine Herstellertelemetrie. Berichte enthalten Zähler/Fehlercodes; beim nächsten Bericht je Feed werden mehr als 30 Tage alte Einträge gelöscht. Ohne weitere Schreibvorgänge können ältere Berichte verbleiben; ein unabhängiger periodischer Löschlauf fehlt. Die private Feed-Ablage behält aktuelle/letzte gültige Dateien. Native IAP verarbeitet Shopware selbst. Reverse-Proxy-, APM- und Webserverlogs müssen Feed-Schlüssel vollständig redigieren; Debug darf nicht öffentlich laufen.

[Threat Model](security/threat-model.md), [Datenschutz-/Retention-Prüfung](security/privacy.md), [SBOM mit 149 Komponenten](security/sbom.cdx.json) und SECURITY.md dokumentieren Grenzen. Dies ist kein abgeschlossener Penetrationstest oder rechtsverbindliches Datenschutzgutachten. Vollständige negative HTTP-/Queue-/Lifecycle-/Multi-Node-Sicherheitsmatrix und die Behandlung eigener produktiver Deployment-Bedingungen bleiben offen. Gemeinsame Dateisperren setzen gemeinsamen Storage voraus.

Die [Bazaraki-Regeln](https://www.bazaraki.com/about/rules/) wurden für lokale Richtlinien umgesetzt: keine Duplikate, korrekte vorhandene Ware, zutreffender Zustand, keine verbotenen Links/Kontaktdaten, Titel-Stoppwörter und Bildrichtlinien. Besitz, Einwilligung, Bildinhalt und irreführende Aussagen erfordern menschliche Prüfung. Keine unbelegte Pro-Ausnahme. [Compliance-Matrix](compliance/bazaraki-listing-policy.md). [Shopware-Checkliste](compliance/shopware-store-checklist.md) unterscheidet CLI, Accountprüfung, Verträge, QA, Freigabe und Veröffentlichung.

## Store, Dokumentation, Marketing und Monitoring

Eigene SVG-/PNG-Icons, DE/EN/EL-Konzeptgrafiken und **14 tatsächliche UI-Screenshots** sind vorhanden; es wird kein fremdes Bazaraki-Logo benutzt. Die Konzeptgrafiken sind **keine Screenshots**. Die [Screenshots](../store/assets/screenshots/) zeigen Übersicht, Mapping, Produktliste und Tarife in EN/DE/EL sowie Viewer und Produktdetail auf 1.440 × 1.000 Pixeln. Sie entstanden über echte native Logins mit synthetischen Daten. Entwicklungs- und IAP-Sperrhinweise bleiben sichtbar. Griechisch wurde als tatsächliche Shopware-Sprache im isolierten Test eingerichtet; Core-Fallbacktexte bleiben teilweise Englisch. Eine vollständige griechische Core-Sprachpaketprüfung wird nicht behauptet. Finale Store-Dimensionen, Account-Feldgrenzen und griechische Store-Sprachverfügbarkeit müssen angemeldet geprüft werden.

Unveröffentlichte Store-Beschreibungen, Metadaten, IAP-Texte, Händlerhandbücher, Landingpages, Kommunikationsentwürfe und Produktfamilienstrategie liegen in DE/EN/EL vor. Die abschließende sprachliche und funktionale Freigabe steht aus. Kein Versand, Website-Publishing oder Partnerannouncement wurde vorgenommen. Der [Store-Einreichungsplan](../store/submission-manifest.json) ist eine lokale vorbereitete Unterlage, kein im Shopware Account gespeicherter Entwurf.

Die SBOM erfasst deklarierte Shopware-Abhängigkeiten sowie die gesperrten Composer- und npm-Entwicklungsabhängigkeiten. Sie ersetzt nicht die vollständige transitive SBOM der Händler-Shopware-Installation oder des Container-Betriebssystems. Die Compose-Datei wurde mit dem offiziellen, per Digest geprüften Werkzeug validiert; die komplette frische Compose-/Remote-CI-Pipeline ist damit noch nicht ausgeführt.

Neun offizielle Quellen wurden erfolgreich abgerufen und als Hash-Baseline gespeichert: Bazaraki XML/Pro/Regeln, Shopware IAP/Qualitätsrichtlinien/Releases, PHP und Symfony. Der wöchentliche Issue-Workflow ist vorbereitet, aber ohne Remote noch nicht aktiv. Er beobachtet Dokumentation/Releases, keine fremden Anzeigen. Keine automatisch ungeprüfte Produktionsänderung.

## Konkrete nächste Schritte und Herstellerentscheidungen

1. Den vorbereiteten konkreten Kontakt-Payload für das Pro-Formular ausdrücklich freigeben oder den manuellen Versand wählen. Betreiberantwort mit XML-Vertrag, Nutzungsrechten, Berechtigungen, Testverfahren und Kosten abwarten; erforderliche Identitäts-/Telefonbestätigung selbst durchführen.
2. Eigene GitHub-CLI anmelden bzw. das gewünschte private Repository bereitstellen; danach können privater Push, Schutz-Readback und echte CI erfolgen. Shopware-Herstelleraccount/Wildcard mit notwendigen Rechten bereitstellen. Keine Tokens oder Passwörter in Chat/Issues senden.
3. Vollständigen bestätigten Transport und alle noch offenen lokalen Funktions-/Testbereiche abschließen; die Compose-Installation zusätzlich vollständig aus Null reproduzieren. 90-%-Geschäftslogikziel, gesamte E2E-/Locale-/Lifecycle-/Regressionsmatrix und Großlasttests tatsächlich bestehen lassen.
4. Offizielle kontrollierte Bazaraki-Imports/Updates/Entfernungen und native Wildcard-Käufe/Upgrades/Downgrades ohne echte kostenpflichtige Buchungen testen. Erst dann Leistungsumfang, Lizenz, Support und verbindliche Tarif-/Add-on-Struktur entscheiden.
5. Finales ZIP frisch prüfen, Store-Unterlagen in den authentifizierten Account übertragen, unveröffentlichten Entwurf zur konkreten Herstellerfreigabe vorlegen. Kein produktiver Tag, öffentlicher Release oder aktivierter Preis vor bestandenen Gates.

Die [maschinenlesbaren Release-Gates](developer/release-gates.json) bleiben rot. Der weitere Auftrag ist anhand der [66-Punkte-Checkliste](project-checklist.md) fortzusetzen; diese Lieferung ersetzt nicht die verlangte vollständige Produktfreigabe.
