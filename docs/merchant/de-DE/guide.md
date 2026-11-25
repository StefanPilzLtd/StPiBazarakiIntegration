# Händlerhandbuch

**Entwicklungsstand 1.0.0. Keine Produktions- oder Store-Freigabe.** Das Plugin erzeugt XML anhand eines pro Feed hinterlegten und ausdrücklich bestätigten Händlerformats. Ein vollständiges Standardformat und ein kontrollierter Bazaraki-Testimport sind noch nicht bestätigt.

## Voraussetzungen und Händlerkonto

Bazaraki Pro beschreibt den Business-XML-Import. Klären Sie für Ihr eigenes Händlerkonto Berechtigung, unterstützte Waren/Kategorien, XML-Freischaltung, Gebühren, Abrufintervall und Entfernen verkaufter Waren. Ein Entwickler darf keinen Einzelhändler mit erfundenem Bestand vortäuschen. Identitätsprüfung, SMS, Vertragsannahme und Zahlungen erledigt der berechtigte Kontoinhaber. Offizielle Informationen: https://pro.bazaraki.com/, https://www.bazaraki.com/help/, https://www.bazaraki.com/about/rules/.

Lokales Testziel ist Shopware 6.7.16.2 Self-hosted mit PHP 8.4, BCMath, DOM, mbstring, XMLWriter und GD. Andere Versionen sind nicht als kompatibel freigegeben. Shopware-IAP existiert ab 6.6.9.0; daraus folgt keine getestete Plugin-Kompatibilität mit 6.6. Das Plugin ändert weder Checkout noch Shoppreise oder Lagerbestand und lädt keine Storefront-Ressourcen.


Für lokale Validierung und spätere XML-Generierung muss Shopwares Hintergrundverarbeitung eingerichtet sein und zuverlässig laufen. Lassen Sie dies durch den Shopadministrator prüfen. Ohne arbeitenden Hintergrundworker bleibt ein angenommener Auftrag im Status „Wartet“; das ist kein fertiger Prüfbericht. Für die spätere zeitgesteuerte Aktualisierung wird zusätzlich Shopwares Scheduler benötigt.

## Installation, Rollen und Einrichtung

Installieren und aktivieren Sie das exakt geprüfte ZIP zunächst in einer Staging-Installation. Die nativen Rollen trennen Ansicht, Konfiguration, Konten, Standorte, Feeds, Mapping, Produktfreigabe, Generierung, Schlüssel, Preise, Vorlagen, Medien, Analysen, Exporte und Tarife. Kaufrechte erhalten ausschließlich dafür zuständige Mitarbeiter. Wählen Sie die einzelnen Rechte in der Gruppe der zusätzlichen Bazaraki-Berechtigungen. Konto- und Standorteditoren laden den gewählten Datensatz; wählen Sie Neu für einen weiteren Eintrag. Bei Feed-/Produktwechsel werden alte Werte entfernt. Nach einem Ladefehler bleibt Speichern bis zum erfolgreichen Neuladen gesperrt.

Öffnen Sie Kataloge → Bazaraki Anzeigen & Produktintegration → Einrichtung. Der Assistent führt durch 18 Schritte; Sie können Schritte auswählen und mit Zurück/Weiter navigieren. Er unterscheidet gespeicherte lokale Einstellungen, Vorschau und lokale Validierung von ausstehenden Betreiberprüfungen. Er bestätigt weder ein Geschäftskonto noch XML-Freischaltung oder Import. Wählen Sie Neuer Feed, um ein neues Formular zu beginnen; gespeicherte Feeds bleiben erhalten. Legen Sie Händlerbezeichnung und tatsächlichen Standort anhand der dokumentierten Orts-IDs an. Wählen Sie einen Brutto-EUR-Verkaufskanal und eine konfigurierte Anzeigensprache. Speichern Sie einen Basic-Feed. Wählen Sie eine dynamische Produktgruppe oder geben Sie einzelne Produkte im Bazaraki-Bereich des Produktdetails ausdrücklich frei. Ohne Produktgruppe wird niemals stillschweigend das gesamte Sortiment ausgewählt. Es gibt keine künstliche Produktanzahlgrenze.

Öffnen Sie im Feedformular „XML-Format“. Tragen Sie die Elementnamen aus Ihrer Bazaraki-Vorlage ein: Wurzel, Anzeige, sechs Pflichtfelder, Bilder und Attribute. Geben Sie die Quelle und Versionsbezeichnung an und prüfen Sie die Strukturvorschau. Bestätigen Sie ausdrücklich, dass die Namen Ihrer Vorlage entsprechen. Beim Speichern bindet der Server die Bestätigung an dieses genaue Format; Änderungen erfordern eine erneute Bestätigung. Die Quellenangabe wird nicht heruntergeladen und bestätigt keine Betreiberprüfung. Bestätigen Sie außerdem Händler-/Importfreigabe, Verfügungsberechtigung und Bildprüfung. Aktivieren und speichern Sie anschließend den Feed, starten Sie die Generierung und hinterlegen Sie die geschützte HTTPS-URL nur im abgestimmten Bazaraki-Importverfahren.

## Kategorien und Pflichtattribute

Ordnen Sie eine Shopware-Kategorie eindeutig einem überprüften Bazaraki-Profil zu. Vorhanden sind Profile für Laptops, Sofas, Waschmaschinen, Kühl-/Gefriergeräte, Werkzeuge, Fahrräder, Herrenschuhe und Fernseher. Ein lokales Profil belegt noch keinen offiziell akzeptierten Import. Pflichtattribute sind mit * gekennzeichnet. Zustände werden nicht geraten; Fahrräder benötigen zusätzlich den Fahrradtyp, Schuhe die Größe.

Wählen Sie in der Mapping-Oberfläche pro Attribut eine feste offizielle Angabe, ein Produkt-Custom-Field oder eine Eigenschaftsgruppe. Bei Custom-Fields und Eigenschaften lässt sich eine Wertetabelle anlegen: Ausgangswert bzw. Eigenschaftsoption auswählen und dem passenden offiziellen Zielwert zuordnen. Vorhandene Zuordnungen können geladen und bearbeitet werden. Die geschützte Administration-API unterstützt dieselben expliziten Quellen. Hersteller, Modell, Farbe oder Zustand werden nicht erfunden. Mehrdeutige Mappings und fremde Attributwerte verhindern die Exportbereitschaft. Taxonomieänderungen müssen versioniert geprüft werden; ein automatisches Sammeln von Kategorien ist nicht aktiviert.

## Produkte, Varianten und Gebrauchtwaren

Wählen Sie im Produktdetail einen Feed, Freigabe/Ausschluss, lokalen Verkauft-Status, Kategorie und Pflichtwerte. Gebrauchtwaren benötigen den tatsächlichen Zustand und passende Originalbilder. Für eine Variantenfamilie ist eine ausdrücklich ausgewählte repräsentative Variante vorgesehen. Eltern-Platzhalter und automatisch vervielfachte Größen-/Farbvarianten sind keine separaten Anzeigen. Es gibt keine automatische Neuveröffentlichung zur Verlängerung oder Platzierungsverbesserung.

Tatsächlicher Bestand, Mindestabnahme und Sicherheitsbestand bestimmen die physische Verfügbarkeit. Inaktive, verkaufte und nicht ausreichend verfügbare Produkte sind lokal ungültig. Ein physischer Artikel darf nicht durch verschiedene Feeds oder Standorte dupliziert werden. Prüfen Sie verkaufte Artikel zusätzlich direkt bei Bazaraki: Eine lokale Kennzeichnung bestätigt keine dortige Deaktivierung.

In „Produkte & Anzeigen“ können Sie mit dem Recht zur Produktfreigabe bis zu 100 Produkte pro Vorgang auswählen und lokal freigeben, ausschließen oder als verkauft markieren. Die Grenze gilt nur für den Vorgang, nicht für die gesamte Produktauswahl. Die Aktion erhält andere Produkteinstellungen und ändert weder Shopware-Bestand noch vorhandene Bazaraki-Anzeigen. Bei einer dynamischen Produktgruppe bestimmen deren Regeln weiterhin die Kandidaten; Einzelaktionen sind lokale Übersteuerungen. Auch nach einem Downgrade bleibt der lokale Ausschluss im weiterhin berechtigten Basic-Feed möglich. Gelöschte Produkte dürfen nicht erneut freigegeben werden.

## Vorschau, Datenqualität und Feed-Sicherheit

Die Produktübersicht lädt Seiten mit Suche. Prüfen Sie Titel, Beschreibung, Preis, Kategorieattribute, lokalen Status und Fehlerhinweise. Alle notwendigen Sicherheits-/Compliance-Prüfungen sind kostenlos. HTML-Beschreibungen werden als Klartext aufbereitet. Links, Kontaktdaten, dokumentierte Titel-Stoppwörter und „Bazaraki“ in Beschreibungen werden zurückgewiesen. Irreführende Bilder und Kontaktdaten im Bild sind unzulässig; Eigentum und Bildinhalt müssen Menschen prüfen.

Ein abgeschlossener lokaler Validierungsbericht zeigt ausgewählte, gültige und fehlerhafte Produkte. Ein lokal gültiger Datensatz bestätigt weder Veröffentlichung noch Moderation oder Zahlung. CSV-Diagnoseberichte sind kostenlos; Formelinjektionen werden abgefangen. Feed-Schlüssel werden nicht exportiert.

Generierung und Ablage verwenden Batches, XML-Streaming, eine Datenbanksperre und einen transaktionalen Verweis auf unveränderliche Objekte im privaten Shopware-Dateisystem. Normale Downloads prüfen die gesamte Datei vor der Ausgabe eines Schnappschusses. Leere, fehlerhafte, doppelte oder ungewöhnlich stark verkleinerte Ergebnisse ersetzen keinen gültigen Feed. Fehlerhafte Produkte führen zum Anhalten statt zum ungeprüften Entfernen vorhandener Anzeigen. Die produktive Transportsemantik ist noch nicht bestätigt.

## Validierung und Generierung im Hintergrund

Starten Sie die lokale Validierung in der Übersicht ausdrücklich. Der Auftrag wird zunächst angenommen und zur Hintergrundverarbeitung vorgemerkt. **Angenommen bedeutet nicht abgeschlossen oder erfolgreich.** Sie können währenddessen andere Bereiche öffnen; die Oberfläche bleibt bedienbar. XML-Generierung verwendet denselben Ablauf für aktivierte Feeds mit bestätigtem XML-Format und vollständig bestätigten Händlerprüfungen.

Die Karte „Hintergrundverarbeitung“ zeigt „Wartet“, „Wird verarbeitet“, „Lokal abgeschlossen“, „Mit Fehler gestoppt“ oder „Abgebrochen“. Während der Verarbeitung erscheinen die tatsächlich geprüften, gültigen, ungültigen und ausgeschlossenen Produkte, sobald diese Zahlen vorliegen. Es werden weder ein erfundener Fertigstellungsgrad noch eine geschätzte Restzeit angezeigt. Ein dauerhaft wartender Auftrag erfordert eine Prüfung der Shopware-Hintergrundverarbeitung durch den Administrator; wiederholtes Klicken ersetzt keinen laufenden Worker.

Der Status wird während eines aktiven Auftrags ungefähr alle zwei Sekunden abgefragt. Mit „Verarbeitungsstatus aktualisieren“ können Sie erneut abrufen, insbesondere nach einem Verbindungsfehler. Bei einem Abruffehler wird kein Erfolg angenommen. Nach Neuladen oder Rückkehr zum Feed nimmt die Oberfläche einen noch aktiven Auftrag wieder auf. Ein früher abgeschlossener Auftrag wird nach Neuladen nicht als frische Validierung übernommen. Ein Wechsel des Feeds oder das Verlassen der Seite bricht den Hintergrundauftrag nicht automatisch ab.

„Verarbeitung abbrechen“ fordert den Abbruch ausdrücklich an. Ein laufender Auftrag stoppt am nächsten sicheren Prüfpunkt zwischen Produktbatches; bis zur bestätigten Beendigung kann „Abbruch angefordert“ erscheinen. Ein vor Abschluss abgebrochener oder fehlgeschlagener Neubau ersetzt den letzten gültigen Feed nicht. Änderungen an gespeicherter Plugin-Konfiguration oder Produktauswahl machen die zugehörige alte Prüfung ungültig; starten Sie danach eine neue lokale Validierung.

Erst das abgeschlossene Ergebnis des aktuellen Auftrags für den ausgewählten Feed kann den lokalen Validierungsschritt des Assistenten aktualisieren. Prüfen Sie auch dann die gemeldeten Fehler und eine nicht leere Produktauswahl. Ein abgebrochener, fehlgeschlagener oder noch wartender Auftrag bestätigt keine gültigen aktuellen Daten. Auch ein erfolgreicher lokaler Abschluss bestätigt weder Bazaraki-Import noch Freigabe, Veröffentlichung oder Kostenfreiheit.

## Feed-URL und Automatisierung

Die Schlüsselrotation benötigt ein eigenes Recht. Die URL ist vertraulich und wird einmal angezeigt; der alte Schlüssel wird sofort ungültig. Verwahren Sie die URL sicher und unterdrücken Sie deren Aufzeichnung in Proxy-, Webserver- und APM-Protokollen. Produktion erfordert HTTPS. Ein Abruf liest nur die vorhandene Datei und erzeugt weder den Feed neu noch externe Anfragen. Bei Deaktivierung wird kein erfolgreicher leerer Feed geliefert.

Die lokale stündliche Aufgabe stellt Aufträge für aktivierte Feeds in die Shopware-Queue. Richten Sie Shopwares Worker und Scheduler ein. Die gemeinsame Datenbanksperre und aktuelle IAP-Prüfungen gelten auch bei der Ausführung. Ein erfolgreicher lokaler Lauf belegt keinen Bazaraki-Abruf.

## Tarife und Optimierung

Basic bleibt dauerhaft kostenlos und enthält alle Voraussetzungen für gültige Feeds. Professional ist für Textvorlagen, exakte Preisregeln und Bildderivate vorgesehen; Advanced zusätzlich für mehrere lokale Konten/Filialen und Händlerszenarien zu Kosten, jeweils vorbehaltlich Bazaraki-Erlaubnis. Angebote sind noch nicht registriert oder kaufbar. Tatsächliche Preise, Steuern und Bedingungen erscheinen ausschließlich im offiziellen Shopware-Kaufdialog.

Vorlagen nutzen vorhandene Variablen und führen keinen Code aus. Preisregeln unterstützen feste/prozentuale Änderungen, Kosten/Mindestmarge, Rundung und Grenzen; Shoppreise bleiben unberührt. Bildoptimierung erstellt Kopien aus öffentlichen Shopware-Medien und verändert keine Originale, entfernt keine Wasserzeichen und erzeugt keine Produktabbildungen. Private Medien oder beliebige Download-URLs werden nicht verarbeitet.

Kostenanalysen sind ausdrücklich Händlereingaben. Anzeigenaufrufe, Nachrichten, Anfragen, Gebühren und Promotions werden nicht automatisch von Bazaraki abgerufen. Anfrageverwaltung ist ohne offizielle Schnittstelle nicht verfügbar und darf nicht gekauft werden.

## Upgrade, Downgrade, Fehler und Deinstallation

Verwenden Sie Shopwares Lizenzaktualisierung und Kontoverwaltung. Offizielle Wildcard-Tests stehen noch aus. Bei Entitlement-Verlust stoppt die betroffene Automatisierung, Konfiguration bleibt erhalten. Ein davon abhängiger Feed wird auf dem letzten gültigen Stand gehalten und aktualisiert dann auch seine Bestände nicht weiter. Prüfen Sie vorhandene Anzeigen bei Bazaraki. Unbetroffene Basic-Feeds sind nach Transportfreigabe unabhängig von Premium.

Korrigieren Sie gemeldete Kategorie-, Zustands-, Orts-, Text-, Preis- oder Bildfehler und prüfen Sie erneut. Bei überschrittener Entfernungsgrenze vergleichen Sie Sortiment und letzten Stand, bevor Sie Grenzen ändern. Ersetzen Sie eine ausgefallene Datenquelle niemals durch einen leeren Feed. Offene externe Voraussetzungen stehen im Releasebericht.

Es gibt kein Herstellertracking, keinen Kunden-/Bestellimport und keine Nachrichtensynchronisation. Beim Speichern eines Berichts werden Berichte desselben Feeds gelöscht, die älter als 30 Tage sind. Die planmäßige stündliche Aufgabe bereinigt außerdem alle konfigurierten Feeds, auch deaktivierte. Dazu müssen das Plugin aktiv sein und Shopwares Scheduler sowie Queue-Worker erfolgreich laufen. Bei Betriebsunterbrechung, deaktiviertem Plugin oder Deinstallation mit Datenbeibehaltung muss der Händler die Aufbewahrung und Löschung selbst sicherstellen. Deaktivierung und Deinstallation stoppen Jobs und Feed-Abruf, bestätigen aber keine Entfernung bereits veröffentlichter Anzeigen. Die planmäßige Dateibereinigung erhält die aktuelle und vorherige gültige Version; andere nicht mehr referenzierte Objekte werden nach 24 Stunden entfernt, auch bei gelöschten Feeds. Ein unlesbares Manifest hält die Bereinigung dieses Feeds an. Bei Datenbeibehaltung bleiben Einstellungen erhalten; vollständige Deinstallation entfernt nur Plugin-Tabellen und private Feed-Dateien. Optimierte Medienkopien verbleiben in der Händler-Medienverwaltung.

Support: https://stefanpilz.ltd/kontakt. Teilen Sie Versionen und anonymisierte Fehlercodes, keine Passwörter, Feed-URLs, privaten Kontaktdaten oder signierten Lizenzdaten.


Verkaufte, explizit ausgeschlossene und nicht verfügbare Produkte werden lokal als Ausschluss geführt; fehlerhafte verfügbare Produkte halten einen Neubau an. Jede mögliche Bestandsverkleinerung bleibt zusätzlich durch die Entfernungsgrenze geschützt. Ein vollständig leeres Sortiment ersetzt niemals den letzten gültigen Feed. Deshalb muss insbesondere beim letzten verkauften Artikel die Entfernung beim Betreiber manuell geklärt werden. Diese lokalen Zustände bestätigen keine Fernlöschung.

Ein Abbruch ist bis zum Beginn der abschließenden Speicherung möglich. Läuft dieser Abschluss bereits, wird der Abbruch abgelehnt und der Status bis zum Ergebnis weiter aktualisiert.
