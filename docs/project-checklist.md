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
| 10 | Shopware-Kompatibilität | Teilweise getestet | Nur Shopware 6.7.16.1 / PHP 8.4.19 lokal geprüft; keine größere Kompatibilitätsmatrix behauptet. |
| 11 | Shopware-Store-Anforderungen | Teilweise | Öffentliche Store-Anforderungen geprüft und CLI validiert; authentifizierte Account- und manuelle QA fehlen. |
| 12 | Geschäftsmodell: dauerhaft kostenlose Basisversion | Implementiert, extern gesperrt | Basic ohne Produktlimit, notwendige Validierung und Sicherheit gratis. Produktionsfähiger Gratisfeed erst mit vollständigem bestätigtem Transport. |
| 13 | Einzelne In-App Purchase Add-ons | Entwurf | Bezeichner und Abhängigkeiten dokumentiert; Add-ons wegen Tarifüberschneidung und fehlender Freigaben nicht verkaufbar. |
| 14 | Technische In-App Purchase Implementierung | Teilweise getestet | Native signierte Shopware-IAP-Prüfung, Backend-/Job-Sperren und Checkout-Integration. Lokale Fixtures nur in tests; keine offizielle Aktivierung. |
| 15 | Tarife und Erweiterungen in der Administration | Implementiert | Native Tarifansicht, aktive Merkmale, offizielle Checkout-Anbindung; Kaufbutton ohne registrierten Katalog gesperrt. |
| 16 | Shopware Account und IAP-Registrierung | Blockiert | Kein authentifizierter Shopware-Herstelleraccount, keine Gruppenregistrierung, Wildcard oder echten Kaufdialogtests. |
| 17 | Architektur | Implementiert | DAL, Dienste, Queue, Streaming, atomare Artefakte, Controller und native Administration. Architekturdiagramme vorhanden. |
| 18 | Onboarding und Konfiguration | Teilweise | Konten/Standorte/Feeds, Verkaufskanal, Sprache und Produktgruppen vorhanden; kompletter durchgetesteter Onboarding-Assistent fehlt. |
| 19 | Vollständiger XML-Anzeigenfeed | Blockiert / Teilgerüst getestet | Kein erfundener XML-Vertrag. Streaming mit synthetischem Testvertrag geprüft; Produktionsfeed explizit 503/gesperrt. |
| 20 | Kategorie- und Taxonomie-Management | Teilweise | Acht geprüfte Kategorieprofile und 549 District-IDs; kein vollständiger Taxonomie-Katalog oder automatischer Taxonomie-Updater. Nutzungsrechte offen. |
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
| 36 | Professionelle Shopware-Administration | Teilweise | Native Ansichten und lokale Vorschau implementiert. Alle umfassenden UI-, Fehler-, Bulk- und Locale-Abläufe noch nicht bestanden. |
| 37 | Produktdetail-Integration | Lokal teilweise getestet | Echte Feed-Auswahl und gespeicherte Produkteinstellung über UI und DAL geprüft; vollständige Attribut-/Premium-Matrix offen. |
| 38 | Datenmodell | Lokal getestet | Sechs eigene DAL-Entitäten und Migration; keine unnötigen Buyer-/Lead-Daten. |
| 39 | Automatisierung und Queue | Teilweise | Scheduled Task und Messenger, begrenzte Batches und Lizenzprüfung; kompletter Worker-/Retry-/Concurrency-Systemtest fehlt. |
| 40 | Sicherheit und Datenschutz | Teilweise getestet | ACL, geschützte DAL-Felder, Schlüsselhashes, CSV-Schutz, Vorlagen-Allowlist, lokale Medien, Threat Model und Datenschutzbericht. Kein abgeschlossener Penetrationstest. |
| 41 | ACL und Benutzerrechte | Teilweise getestet | Dedizierte Rechte, reale USER_SCOPE-Sperre und eigene API-Routen; vollständige negative HTTP-Matrix noch offen. |
| 42 | Mehrsprachigkeit | Teilweise | 144 identische Snippet-Schlüssel DE/EN/EL; echte DE-/EL-Ansichten mit Kategoriepflichtfeld/Zustand und IAP-Sperren geprüft. Abschließende Sprachprüfung und weitere Abläufe offen. |
| 43 | Docker-Entwicklungsumgebung | Teilweise getestet | Eigene Docker-Umgebung real genutzt. make-setup/Compose-Reproduktion aus Null noch separat zu verifizieren; Bind-Mounts hier langsam. |
| 44 | Automatisierte Unit-Tests | Teilweise bestanden | Unit-Tests tatsächlich ausgeführt; gemessene Gesamtabdeckung unter Ziel. Kein behauptetes 90-Prozent-Ergebnis. |
| 45 | Integrationstests | Teilweise bestanden | Reale DAL-/Mapping-/Bestands-/Preis-/Token-/Basic-Sperrtests. Vollständige Matrix nicht erledigt. |
| 46 | Playwright-End-to-End-Tests | Teilweise bestanden | 23 Hauptchecks und 20 zusätzliche Locale-/Viewer-/Produktdetail-Checks bestanden. Keine vollständige Bulk-/Premium-/Remote-Matrix. |
| 47 | Offizielle Shopware-IAP-Tests | Blockiert | Shopware-Wildcard und Herstellerrechte fehlen; lokale Fixtures sind ausdrücklich kein Ersatz. |
| 48 | Echte Bazaraki-Integrationstests | Blockiert | Kein offizieller Validator/Import/Update/Löschung durchgeführt, kein Pro-Zugang und kein vollständiger Vertrag. |
| 49 | Fehler- und Sicherheitstests | Teilweise bestanden | Reale lokale Validierungs-, Lock-, Rechte-, Eingabe-, Secret- und Dependency-Prüfungen. Komplette Security-Testmatrix offen. |
| 50 | Performance und Skalierbarkeit | Teilweise gemessen | 100 bis 100.000 synthetische Datensätze durch Policy/Streaming; keine DAL-Großlast-, Queue- oder echte Importmessung. |
| 51 | Plugin-Lifecycle | Lokal teilweise getestet | Elf Prüfungen in sechs nativen Phasen des endgültigen ZIPs bestanden, alle 81 installierten Dateien verglichen. Künftiges Versions-Upgrade und vollständige Regression noch offen. |
| 52 | Code Quality und GitHub Actions | Teilweise bestanden | PHPStan Level 8, PHP-Lint, PSR-12, ESLint und Snippet-Prüfung lokal; Workflows vorbereitet, Remote-CI nicht gelaufen. |
| 53 | Storefront-Regressionsprüfung | Teilweise bestanden | 27 inaktive + 29 aktive Checks: gleiche Start-/Produktansicht, Preis, SEO-Canonical, Warenkorb und Checkout-Einstieg; Login-/Recovery-Formulare ohne Versand. Vollständige Zahlungs-/Konto-/Proxy-Cache-Matrix offen. |
| 54 | Branding und Store-Grafiken | Teilweise | Eigenes Icon und dreisprachige Konzeptgrafiken; 14 tatsächliche Screenshots aus erfolgreichen Browserläufen. Finale Store-Maße aus Account offen. |
| 55 | Shopware-Store-Texte | Entwürfe | Unveröffentlichte Store-Texte und Metadaten DE/EN/EL; Account-Feldprüfung und Sprachreview offen. |
| 56 | IAP-Produkttexte | Entwürfe | Dreisprachige Tariftexte mit Scope-, Kosten- und Sperrhinweisen; keine kaufbaren Angebote. |
| 57 | Marketing für Stefan Pilz Ltd | Entwürfe | Landingpage und Kommunikationsentwürfe; keine Veröffentlichung und keine behauptete Partnerschaft. |
| 58 | Gemeinsame Strategie für Griechenland und Zypern | Dokumentiert | Eigenständige Produktfamilie für Griechenland/Zypern und Beratungsleistungen; keine bestehende Integration überschrieben. |
| 59 | Händlerdokumentation | Entwürfe vorhanden | Händlerhandbücher DE/EN/EL mit Einrichtung, Validierung, IAP und Fehler-/Kostenhinweisen; finaler Importprozess fehlt. |
| 60 | Entwicklerdokumentation | Dokumentiert | Architektur, Security, Privacy, Support, Releaseprozess und Grenzen dokumentiert; technische Freigaben weiterhin offen. |
| 61 | Monitoring | Teilweise | Neun offizielle Quellen mit Hash-Baseline geprüft; wöchentlicher Issue-Workflow vorbereitet, ohne Remote nicht aktiv. |
| 62 | Release-Erstellung | Teilweise | Deterministisches ZIP und Prüfsumme vorhanden, exakter frischer Plugin-Lifecycle bestanden; kein produktiver Release ohne alle Gates. |
| 63 | Shopware-Store-Einreichung | Blockiert | Unveröffentlichte lokale Store-Entwürfe; kein authentifizierter Store-Draft oder Upload. |
| 64 | Definition of Done | Nicht erfüllt | Offizielle Freigaben, vollständige Tests, Abdeckungsziel, UI-Vollständigkeit und Upgrade-Regressionsmatrix fehlen; Entwicklungsversion bleibt gesperrt. |
| 65 | Abschlussbericht | Dokumentiert | docs/release-report-1.0.0.md und Funktionsstatusmatrix enthalten konkrete Befunde und offene Punkte. |
| 66 | Verbindliche Arbeitsweise | Angewendet | Parallele Unterstützung versucht; Agenten hatten keine Werkzeuge und lieferten nur Entwürfe. Tatsächliche Implementierung und Prüfungen lokal, keine erfundenen Ergebnisse. |

## Freigabereihenfolge

1. Betreiberantwort auf die eingereichte Anfrage mit vollständigem XML-Vertrag, Berechtigungen, Taxonomierechten und Testverfahren erhalten. Keine erneute automatische Sendung.
2. Transport und bestätigte Import-/Update-/Entfernungssemantik implementieren. Externe Schnittstellen erweitern nur bei offizieller Autorisierung.
3. Noch offene lokale Funktionen, UI-Flows, Regelprioritäten und vollständige Integration-/Lifecycle-/Regressionsmatrix abschließen. Abdeckungsziel erreichen.
4. Hersteller-GitHub und Shopware-Account anbinden; privates Remote, Branchschutz, echte CI, registrierte IAP-Tarife und offizielle Wildcard testen.
5. Kontrollierte echte Bazaraki-Tests ohne bezahlte Buchungen oder öffentliche synthetische Anzeigen durchführen.
6. Endgültiges ZIP frisch installieren und Lifecycle/Upgrade/Last-/Security-/Locale-Prüfungen bestehen lassen.
7. Store-Account-Felder, Grafiken, Lizenz und Leistungsumfang prüfen. Erst danach einen unveröffentlichten Store-Entwurf zur finalen Freigabe vorlegen.
