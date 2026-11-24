# Auftrags- und Freigabecheckliste

Stand: 24.11.2026. Der Auftrag ist **nicht vollständig abgeschlossen** und die Definition of Done ist nicht erfüllt. Diese Matrix bewahrt auch interne offene Arbeiten; sie erklärt nicht alles pauschal zum externen Blocker. Konkrete Messwerte und finale Laufzustände stehen im [Abschlussbericht](release-report-1.0.0.md).

| Nr. | Bereich | Stand | Nachweis / verbleibende Arbeit |
|---|---|---|---|
| 1 | Projektziel | Teilweise | Lokale Erweiterung implementiert; kein vollständig validierter Bazaraki-Produktivbetrieb. |
| 2 | Hersteller und Projektidentität | Vorbereitet | Eigenständiger Namespace und Hersteller-Metadaten; keine Zertifizierungsbehauptung. |
| 3 | Bestehende Shopware-Integrationen berücksichtigen | Recherchiert | Nachbarprojekte nur gelesen, nicht verändert; gemeinsame Positionierung dokumentiert. |
| 4 | Registrierung bei Bazaraki Pro und Technologiepartnerschaft | Blockiert | Englische Partner-/Entwickleranfrage nach ausdrücklicher Freigabe einmal über das Pro-Formular eingereicht; HTTP 200 und sichtbare Bestätigung. Automatische Eingangsbestätigung liegt laut Hersteller vor; fachliche Betreiberantwort, tatsächliche Registrierung und Partnerschaft fehlen. |
| 5 | Entwicklerzugang und technische Anfrage | Blockiert | Technischer Fragenkatalog eingereicht und automatisch bestätigt; fachliche Antwort ausstehend und kein Entwicklerzugang. |
| 6 | Schnittstellenrecherche | Recherchiert | Offizielle XML-Hinweise bestätigt; kompletter Transport und weitere APIs nicht bestätigt. docs/api/capabilities.md. |
| 7 | Nutzungsbedingungen und Anzeigenregeln | Teilweise getestet | Dokumentierte Regeln lokal geprüft; Besitz, Bildinhalt und individuelle Pro-Verträge bleiben Händler-/Betreiberprüfung. |
| 8 | Wettbewerbsanalyse | Recherchiert | Primärquellenbasierter begrenzter Marktvergleich; keine unbelegte Alleinstellungsbehauptung. |
| 9 | GitHub-Repository | Teilweise / Zugriff fehlt | Eigenständiges lokales Git. Hersteller wählte privates Repository plus App-Zugriff; die verbundene App erhält für das Ziel weiterhin 404. Privates Remote, Branchschutz und Remote-CI fehlen. |
| 10 | Shopware-Kompatibilität | Teilweise getestet | Aktuelles lokales Testziel Shopware 6.7.16.2 / PHP 8.4.19: frische Compose-Einrichtung, native Installation/Aktivierung, Build und genannte Unit-/DAL-/Browserprüfungen bestanden. Frühere 6.7.16.1-Ergebnisse sind historisch; keine größere Kompatibilitätsmatrix. |
| 11 | Shopware-Store-Anforderungen | Teilweise / Fehler offen | Native CLI mit --full --store-compliance tatsächlich ausgeführt: nach Korrekturen noch 14 forbidLocalDiskWrite-Fehler und eine Warnung zur unbekannten Core/PHP-Untergrenze. Keine Baseline/Ausblendungen; Dateisystemkonformität sowie authentifizierte Account-/manuelle QA offen. |
| 12 | Geschäftsmodell: dauerhaft kostenlose Basisversion | Implementiert, extern gesperrt | Basic ohne Produktlimit, notwendige Validierung und Sicherheit gratis. Produktionsfähiger Gratisfeed erst mit vollständigem bestätigtem Transport. |
| 13 | Einzelne In-App Purchase Add-ons | Entwurf | Bezeichner und Abhängigkeiten dokumentiert; Add-ons wegen Tarifüberschneidung und fehlender Freigaben nicht verkaufbar. |
| 14 | Technische In-App Purchase Implementierung | Teilweise getestet | Native signierte Shopware-IAP-Prüfung, Backend-/Job-Sperren und Checkout-Integration. Lokale Fixtures nur in tests; keine offizielle Aktivierung. |
| 15 | Tarife und Erweiterungen in der Administration | Implementiert | Native Tarifansicht, aktive Merkmale, offizielle Checkout-Anbindung; Kaufbutton ohne registrierten Katalog gesperrt. |
| 16 | Shopware Account und IAP-Registrierung | Blockiert | Kein authentifizierter Shopware-Herstelleraccount, keine Gruppenregistrierung, Wildcard oder echten Kaufdialogtests. |
| 17 | Architektur | Implementiert | DAL, Dienste, Queue, Streaming, atomare Artefakte, Controller und native Administration. Architekturdiagramme vorhanden. |
| 18 | Onboarding und Konfiguration | Teilweise getestet | Konten/Standorte/Feeds, Verkaufskanal, Sprache, Produktgruppen und lokale Mehrfachauswahl vorhanden; frische Installation geprüft. Vollständiger Onboarding-Assistent und Fehler-/Premium-Matrix offen. |
| 19 | Vollständiger XML-Anzeigenfeed | Blockiert / Teilgerüst getestet | Kein erfundener XML-Vertrag. Streaming mit synthetischem Testvertrag geprüft; Produktionsfeed explizit 503/gesperrt. |
| 20 | Kategorie- und Taxonomie-Management | Teilweise | Acht geprüfte Kategorieprofile und 549 District-IDs; Mapping-Oberfläche für feste Werte, Custom-Fields, Eigenschaftsgruppen und Wertetabellen implementiert, Backend nativ geprüft. Zusätzlicher Mapping-Browserlauf bestand 18 echte Checks. Volltaxonomie, Updater und Nutzungsrechte offen. |
| 21 | Zielgruppen und Produktkategorien | Teilweise | Laptops, Sofas, Waschmaschinen, Kühlschränke, Werkzeuge, Fahrräder, Herrenschuhe, Fernseher. Keine Zusage für alle gewünschten Branchen. |
| 22 | Produktzustand und Gebrauchtwaren | Lokal getestet | Kategorieabhängiger Zustand, Pflichtfelder und Werte geprüft. Keine unbelegte Zustands-/Herkunftsannahme. |
| 23 | Varianten und Duplikatvermeidung | Teilweise getestet | Familien-ID, repräsentative Variante und Inhaltsduplikate implementiert. Vollständige native Vererbungsmatrix noch offen. |
| 24 | Standort- und Filialverwaltung | Teilweise | Lokale Kontostandorte und Produktzuordnung. Keine automatische Bestandszuweisung zu Filialen oder externe Filialrechte. |
| 25 | Anzeigen-Lifecycle | Teilweise getestet | Lokale Zustände und Ausschluss verkauft/nicht verfügbar getrennt; keine echte Fernstatus-/Löschsemantik. |
| 26 | Lagerbestände und Verfügbarkeit | Teilweise getestet | Physischer nativer Bestand, Mindestmenge und Sicherheitsbestand. Vollständiger End-to-End-Bestands- und Importtest fehlt. |
| 27 | Anzeigenoptimierung und Textvorlagen | Teilweise getestet | Allowlist-Vorlagen, Vorschau und gespeicherte Feed-/Produkteinstellungen. Erweiterte Bulk-/Regelpriorisierung nicht vollständig. |
| 28 | Mehrsprachige Anzeigen | Teilweise | Verkaufskanal und Sprache je Feed; keine bestätigte Mehrsprachen-Anzeigenstruktur oder automatische Übersetzung. |
| 29 | Bildmanagement und Bildoptimierung | Teilweise getestet | Lokale begrenzte Bildkopien, echte Shopware-Medienablage und ACL; manuelle Sichtprüfung/Zuordnung, keine OCR oder vollständige Bulk-Pipeline. |
| 30 | Preismanagement | Teilweise getestet | Exakte Dezimalregeln, Rundung, Grenzen, Marge und native Bruttopreise; keine vollständige Regelhierarchie nach Kategorie und Standort. |
| 31 | Anzeigenkosten und Promotion-Funktionen | Teilweise | Manuelle Kostenberechnung. Keine bezahlten Promotions, Buchungen oder Betreiberpreis-Automation. |
| 32 | Analytics und Reporting | Teilweise | Lokale CSV-Berichte und eigene Kostenszenarien; keine offiziellen Aufruf-, Lead-, Umsatz- oder Conversiondaten. |
| 33 | Anfrage- und Lead-Management | Nicht verfügbar | Keine autorisierte Lead-/Nachrichten-API bestätigt; Laufzeitfunktion immer gesperrt und nicht verkaufbar. |
| 34 | Marktbeobachtung und Wettbewerbsanalyse | Nicht verfügbar | Keine Markt- oder Konkurrenzanzeigen-Erfassung; keine privaten Endpunkte oder Scraping. |
| 35 | Multi-Account und Multi-Feed | Teilweise getestet | Mehrkonten-/Feed-/Standortmodell, IAP-Gates und kontenübergreifende Duplikatsperre; offizielle Mehrkontenberechtigung fehlt. |
| 36 | Professionelle Shopware-Administration | Teilweise getestet | Native Ansichten, Produktdetail, Mapping-Quellen/Wertetabellen und lokale Mehrfachauswahl implementiert. 23 Haupt- und 20 Locale-/Viewer-/Produktdetailchecks auf 6.7.16.2 bestanden; 18 zusätzliche Mapping-/Mehrfachauswahl-Browserchecks bestanden. Vollmatrix offen. |
| 37 | Produktdetail-Integration | Lokal teilweise getestet | Echte Feed-Auswahl und gespeicherte Produkteinstellung über UI und DAL geprüft; vollständige Attribut-/Premium-Matrix offen. |
| 38 | Datenmodell | Lokal getestet | Sechs eigene DAL-Entitäten und Migration; keine unnötigen Buyer-/Lead-Daten. |
| 39 | Automatisierung und Queue | Teilweise getestet | Scheduled Task und Messenger, Batches und Lizenzprüfung vorhanden. Stündliche 30-Tage-Berichtsbereinigung auch für deaktivierte Feeds nativ geprüft; aktives Plugin/Scheduler/Worker erforderlich. Vollständige Worker-/Retry-/Concurrency-Matrix offen. |
| 40 | Sicherheit und Datenschutz | Teilweise getestet | ACL, geschützte DAL-Felder, Schlüsselhashes, CSV-Schutz, Vorlagen-Allowlist, lokale Medien sowie periodische Berichtslöschung geprüft. Händlerprozess bei Ausfall/deaktiviertem Plugin bleibt nötig. Store-Dateisystembefunde und vollständiger Penetrationstest offen. |
| 41 | ACL und Benutzerrechte | Teilweise getestet | Dedizierte Rechte, reale USER_SCOPE-Sperre und eigene API-Routen; vollständige negative HTTP-Matrix noch offen. |
| 42 | Mehrsprachigkeit | Teilweise getestet | 164 identische Snippet-Schlüssel DE/EN/EL; 23 Haupt- und 20 erweiterte Browserchecks inklusive echter DE-/EL-Ansichten bestanden. Neue Mapping-/Mehrfachauswahl-Abläufe mit 18 englischen Browserchecks bestanden; vollständige Locale-Matrix und abschließende Sprachprüfung offen. |
| 43 | Docker-Entwicklungsumgebung | Lokal getestet, begrenzter Umfang | Frische Compose-Einrichtung auf 6.7.16.2/PHP 8.4.19 nach Fehlerkorrekturen erfolgreich; Plugin nativ installiert/aktiviert und Administration gebaut. Kein Nachweis für jede Host-/Produktionsumgebung. |
| 44 | Automatisierte Unit-Tests | Teilweise bestanden | 148 Tests mit 214 Assertions bestanden. Kombinierte Geschäftslogik-Abdeckung 725/932 = 77,79 %; Full Runtime 794/1048 = 75,76 %. 90-%-Geschäftslogik-Gate weiterhin nicht erfüllt. |
| 45 | Integrationstests | Teilweise bestanden | 70 native DAL-Assertions auf 6.7.16.2 bestanden, einschließlich Mapping-/Mehrfachauswahl-/Aufbewahrungsprüfungen. Vollständige Varianten-, Premium-, Queue- und Lastmatrix offen. |
| 46 | Playwright-End-to-End-Tests | Teilweise bestanden | 23 Hauptchecks und 20 zusätzliche Locale-/Viewer-/Produktdetailchecks auf 6.7.16.2 bestanden. 18 zusätzliche Mapping-/Mehrfachauswahl-Checks bestanden. Vollständige Premium-/Remote-Matrix offen. |
| 47 | Offizielle Shopware-IAP-Tests | Blockiert | Shopware-Wildcard und Herstellerrechte fehlen; lokale Fixtures sind ausdrücklich kein Ersatz. |
| 48 | Echte Bazaraki-Integrationstests | Blockiert | Kein offizieller Validator/Import/Update/Löschung durchgeführt, kein Pro-Zugang und kein vollständiger Vertrag. |
| 49 | Fehler- und Sicherheitstests | Teilweise bestanden | Reale lokale Validierungs-, Lock-, Rechte-, Eingabe-, Secret- und Dependency-Prüfungen. Komplette Security-Testmatrix offen. |
| 50 | Performance und Skalierbarkeit | Teilweise gemessen | 100 bis 100.000 synthetische Datensätze durch Policy/Streaming; keine DAL-Großlast-, Queue- oder echte Importmessung. |
| 51 | Plugin-Lifecycle | Lokal teilweise getestet | Aktuelles ZIP auf zusätzlichem frischem Core 6.7.16.2: elf Prüfungen in sechs Phasen und 82 bytegenaue Dateivergleiche bestanden. Versions-Upgrade und vollständige Lifecycle-/Worker-Matrix offen. |
| 52 | Code Quality und GitHub Actions | Teilweise bestanden | PHPStan Level 8, Lint, PSR-12, ESLint und Snippets lokal geprüft; vollständige Store-CLI bleibt mit 14 Dateisystemfehlern / einer Warnung rot. Workflows vorbereitet, Remote-App erneut 404 und keine Remote-CI. |
| 53 | Storefront-Regressionsprüfung | Lokal teilweise bestanden | Auf aktuellem 6.7.16.2-Stand bestanden 27 inaktive +29 aktive Checks für Ansichten, Preis, Canonical, Warenkorb und Checkout-Einstieg ohne Bestellung/Konto/E-Mail. Vollständige Zahlungs-/Proxy-Cache-Matrix offen. |
| 54 | Branding und Store-Grafiken | Teilweise | Eigenes Icon und dreisprachige Konzeptgrafiken; 14 tatsächliche Screenshots aus erfolgreichen Browserläufen. Finale Store-Maße aus Account offen. |
| 55 | Shopware-Store-Texte | Entwürfe | Unveröffentlichte Store-Texte und Metadaten DE/EN/EL; Account-Feldprüfung und Sprachreview offen. |
| 56 | IAP-Produkttexte | Entwürfe | Dreisprachige Tariftexte mit Scope-, Kosten- und Sperrhinweisen; keine kaufbaren Angebote. |
| 57 | Marketing für Stefan Pilz Ltd | Entwürfe | Landingpage und Kommunikationsentwürfe; keine Veröffentlichung und keine behauptete Partnerschaft. |
| 58 | Gemeinsame Strategie für Griechenland und Zypern | Dokumentiert | Eigenständige Produktfamilie für Griechenland/Zypern und Beratungsleistungen; keine bestehende Integration überschrieben. |
| 59 | Händlerdokumentation | Entwürfe aktualisiert | Guides DE/EN/EL beschreiben Mapping-Quellen/Wertetabellen, lokale Mehrfachaktionen, aktuelle 6.7.16.2-Zielversion und 30-Tage-Löschung beim Schreiben/stündlich mit Betriebsvoraussetzungen. Finaler bestätigter Importprozess fehlt. |
| 60 | Entwicklerdokumentation | Dokumentiert | Architektur, Security, Privacy, Support, Releaseprozess und Grenzen dokumentiert; technische Freigaben weiterhin offen. |
| 61 | Monitoring | Teilweise | Neun offizielle Quellen mit Hash-Baseline geprüft; wöchentlicher Issue-Workflow vorbereitet, ohne Remote nicht aktiv. |
| 62 | Release-Erstellung | Teilweise | Aktuelles deterministisches Evaluierungs-ZIP auf frischem 6.7.16.2-Core in elf Lifecycle-Prüfungen und 82 Dateivergleichen geprüft. Kein produktiver Release ohne alle Gates. |
| 63 | Shopware-Store-Einreichung | Blockiert | Unveröffentlichte lokale Store-Entwürfe; kein authentifizierter Store-Draft oder Upload. |
| 64 | Definition of Done | Nicht erfüllt | Offizielle Freigaben, 90-%-Abdeckung, Store-Dateisystemkonformität, vollständige Tests und Upgrade-/Regressionsmatrix fehlen. Neue lokale Ergebnisse ersetzen keine Betreiber-/IAP-Abnahme. |
| 65 | Abschlussbericht | Dokumentiert | docs/release-report-1.0.0.md und Funktionsstatusmatrix enthalten konkrete Befunde und offene Punkte. |
| 66 | Verbindliche Arbeitsweise | Angewendet | Parallel arbeitende Agenten haben aktuelle Backend-, UI-, Test- und Dokumentationsarbeiten beigetragen. Ergebnisse werden tatsächlich ausgeführt und begrenzt dokumentiert; keine erfundenen Freigaben. |

## Freigabereihenfolge

1. Betreiberantwort auf die eingereichte Anfrage mit vollständigem XML-Vertrag, Berechtigungen, Taxonomierechten und Testverfahren erhalten. Keine erneute automatische Sendung.
2. Transport und bestätigte Import-/Update-/Entfernungssemantik implementieren. Externe Schnittstellen erweitern nur bei offizieller Autorisierung.
3. Noch offene lokale Funktionen, UI-Flows, Regelprioritäten und vollständige Integration-/Lifecycle-/Regressionsmatrix abschließen. Abdeckungsziel erreichen.
4. Hersteller-GitHub und Shopware-Account anbinden; privates Remote, Branchschutz, echte CI, registrierte IAP-Tarife und offizielle Wildcard testen.
5. Kontrollierte echte Bazaraki-Tests ohne bezahlte Buchungen oder öffentliche synthetische Anzeigen durchführen.
6. Endgültiges ZIP frisch installieren und Lifecycle/Upgrade/Last-/Security-/Locale-Prüfungen bestehen lassen.
7. Store-Account-Felder, Grafiken, Lizenz und Leistungsumfang prüfen. Erst danach einen unveröffentlichten Store-Entwurf zur finalen Freigabe vorlegen.
