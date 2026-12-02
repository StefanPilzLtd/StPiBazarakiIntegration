# Bazaraki Anzeigen & Produktintegration

Unveröffentlichter Store-Entwurf. Eine produktive Veröffentlichung ist noch nicht freigegeben.

## Kurzbeschreibung

Anzeigendaten für Bazaraki in Shopware vorbereiten, zuordnen und lokal prüfen. Entwicklungsstand ohne bestätigten vollständigen XML-Import.

## Produktbeschreibung

Bazaraki Listing Manager ergänzt Shopware um eine native Verwaltung für ausgewählte Produktdaten. Ordnen Sie Shopkategorien, Zustände und Pflichtattribute zu, prüfen Sie Verfügbarkeit und Verkaufskanalpreise und betrachten Sie Anzeigen vor einem möglichen Export. Die Produktdetail-Karte ermöglicht eine ausdrückliche Auswahl einzelner Produkte und repräsentativer Varianten.

Die lokale Prüfung umfasst acht recherchierte Kategorieprofile: Laptops, Sofas, Waschmaschinen, Kühlschränke, Werkzeuge, Fahrräder, Herrenschuhe und Fernseher. Dazu kommen dokumentierte Standortkennungen. Weitere Branchen oder ein vollständiger Bazaraki-Katalog werden nicht zugesagt. Ein Datensatz mit gültigen lokalen Prüfergebnissen ist kein Beleg für Annahme, Moderation oder Veröffentlichung bei Bazaraki.

## Kostenlose Basis

Basic ist dauerhaft kostenlos vorgesehen, ohne künstliche Produktbegrenzung. Kategorie- und Pflichtfeldzuordnung, Verfügbarkeitsprüfung, Vorschau, Validierung, Diagnoseberichte und notwendige Sicherheitsfunktionen gehören zur Basis. Ein pro Feed konfigurierbares und ausdrücklich bestätigtes Händlerformat ermöglicht XML-Generierung und HTTPS-Abruf. Der Händler benötigt die Bazaraki-Importfreigabe; eine offizielle Importabnahme ist noch nicht erfolgt.

## Vorgesehene Erweiterungen

Professional ist für Textvorlagen, exakte Preisregeln und separate Bildkopien vorgesehen. Advanced ergänzt mehrere lokale Konten, Feeds und Standorte sowie Kostenszenarien aus eigenen Eingaben. Die Bedienflächen und Backend-Prüfungen sind implementiert, aber noch nicht vollständig offiziell getestet. Kein Tarif und kein Add-on ist registriert oder kaufbar. Verbindliche Preise, Laufzeiten und Steuern dürfen später ausschließlich aus dem offiziellen Shopware-Kaufdialog übernommen werden.

## Externe Dienste und Kosten

Bazaraki ist eine Anzeigenplattform. Geschäftskonto, XML-Zulassung, Anzeigengebühren und gegebenenfalls weitere Betreiberleistungen sind unabhängig von der Erweiterung zu klären. Es gibt keinen Bestellimport, keine Zahlungsabwicklung und keine bestätigte Schnittstelle für Anzeigenaufrufe, Nachrichten, Leads, Promotions oder Fernstatus. Die Erweiterung verspricht weder garantierte Platzierung noch Umsatz oder kostenlose Bazaraki-Nutzung.

## Installation und Voraussetzungen

Technischer Zielstand: selbst betriebene Shopware-Installation 6.7.16.2 mit PHP 8.4. Andere Versionen werden nicht als kompatibel ausgewiesen. Das Evaluierungspaket zuerst ausschließlich in einer isolierten Testinstallation mit synthetischen Daten installieren. Verkaufskanal, Sprache und Standort auswählen, Produkte auswählen oder eine dynamische Produktgruppe zuordnen, Kategorien und Attribute prüfen und die lokale Validierung ausführen. Für später freigegebene Feed-Abrufe sind HTTPS, korrekte Storefront-Domain und ein vertraulicher Schlüssel erforderlich.

## Datenschutz und Deinstallation

Kein Herstellertracking und kein Kunden-, Bestell- oder Nachrichtenimport. Feed-Schlüssel sind vertraulich und werden nur als Hash gespeichert. Lokale Prüfberichte werden 30 Tage aufbewahrt. Entitlement-Verlust stoppt abhängige Generierung; bestehende Anzeigen müssen beim Betreiber geprüft werden. Vollständige Deinstallation entfernt eigene Tabellen und private Feed-Dateien; Bildkopien verbleiben im Medienmanager.

## Häufige Fragen

Erstellt das Plugin ein Bazaraki-Konto? Nein. Garantiert eine fehlerfreie Prüfung die Veröffentlichung? Nein. Sind alle Kategorien unterstützt? Nein. Ändern Preisregeln die Shoppreise? Nein. Werden Produktbilder erfunden? Nein; Bildoptimierung verarbeitet vorhandene öffentliche Shopware-Medien und erstellt separate Kopien.

## Support und Einreichung

Händlerhandbuch: docs/merchant/de-DE/guide.md. Datenschutz: docs/security/privacy.md. Änderungsverlauf: CHANGELOG.md. Support: https://stefanpilz.ltd/kontakt. Lizenz: MIT für eigenen Projektcode und eigene Dokumentation; Rechte Dritter bleiben getrennt. Store-Kategorie, Feldlängen, endgültige Bildmaße und Account-Anforderungen müssen im authentifizierten Herstellerkonto geprüft werden. Unabhängiges Produkt ohne behauptete Bazaraki-Partnerschaft oder Zertifizierung.

## Höhepunkte

- Native Shopware-Verwaltung und Produktdetail
- Nachvollziehbare Kategorie- und Pflichtattributprüfung
- Bestands- und Variantenprüfung ohne Shopänderungen
- Geschützte Konfiguration und Feed-Schlüssel
- Kostenlose Basic-Prüfungen, offizielle Shopware-IAP-Architektur
