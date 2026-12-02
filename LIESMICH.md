# Update Sentinel

**Aufgaben-Plugin für Joomla 5 / 6, das an offene Updates erinnert – für Joomla selbst *und* jede installierte Erweiterung – so lange, bis sie installiert sind.**

Update Sentinel läuft als ganz normale *Geplante Aufgabe* in Joomla. Bei jedem Lauf werden alle aktiven Update-Server frisch abgefragt, alle offenen Updates gesammelt (Joomla, Komponenten, Plugins, Module, Templates, Sprachen, Pakete, Bibliotheken, Dateien) und als übersichtliche E-Mail mit direkten Links zu den Update-Seiten verschickt. Ist nichts offen, bleibt es still (außer ein „Lebenszeichen“ ist gewünscht).

English documentation: [README.md](README.md)

---

## Funktionen

- Prüft **Joomla selbst und alle Erweiterungen** in einem Lauf – kein Einloggen mehr nötig, um veraltete Erweiterungen zu entdecken.
- **Frische Daten bei jedem Lauf**: Jeder aktive Update-Server wird ohne Cache abgefragt. Die in Joomla eingestellte Mindest-Stabilität wird beachtet (Optionen von *Joomla-Aktualisierung* für Joomla selbst, von *Erweiterungen: Installieren* für Erweiterungen).
- **Robust**: Ein nicht erreichbarer oder defekter Update-Server bricht den Lauf nicht ab, sondern erscheint als Warnung in der E-Mail („dort kann ein Update fehlen“).
- **Erinnert, bis es erledigt ist**: Die E-Mail kommt bei jedem Lauf wieder, solange Updates offen sind.
- **Ausschlüsse**
  - *Ausgeschlossene Erweiterungen*: eine Erweiterung (oder Joomla selbst) nie melden.
  - *Ausgeschlossene Versionen*: genau eine Version überspringen (`Kennung:Version`); sobald eine noch neuere Version erscheint, beginnen die Erinnerungen wieder.
  - Ausschlüsse verwenden eine stabile Kennung (`Typ:Element:Ordner:Client`) statt Datenbank-IDs – die Einstellungen überstehen also Neuinstallationen und lassen sich zwischen Test- und Live-Seite übertragen.
- **E-Mail in HTML und Text** mit Tabelle der Updates (installiert → neu), der Kennung jedes Updates und direkten Links zu *System → Aktualisieren → Erweiterungen* und *System → Aktualisieren → Joomla*. Admin-Schutz-Plugins können ihre geheimen URL-Parameter an die Links anhängen (`onBuildAdministratorLoginURL`), genau wie im Joomla-Kern.
- **Sprache der E-Mail** je Aufgabe wählbar (Standard: Standardsprache der Website, Rückfall auf en-GB). Mitgeliefert: **Englisch (en-GB)** und **Deutsch (de-DE)**.
- Optional **Signatur**, optional Kennzeichnung **„dringend“**, einstellbarer **Betreff-Vorsatz**, mehrere **Empfänger**.
- Bei der Erstinstallation wird die geplante Aufgabe **automatisch angelegt** (täglich, 07:00 Uhr Ortszeit der Website) – sonst wird an der Website nichts verändert.
- Saubere Deinstallation: entfernt das Plugin und **nur die eigenen** geplanten Aufgaben.

## Voraussetzungen

- Joomla **5.x** oder **6.x**
- PHP **8.1** oder neuer
- Funktionierender Mailversand (*System → Konfiguration → Server → Mail*)
- Ein Auslöser für den Joomla-Scheduler (siehe [Scheduler zuverlässig ausführen](#scheduler-zuverlässig-ausführen-wichtig))

## Installation

1. `pkg_updatesentinel-1.0.1.zip` von https://ssk-extensions.de/extensions/update-sentinel herunterladen.
2. Im Administrator unter *System → Installieren → Erweiterungen* das Paket hochladen.
3. Die Installation
   - schaltet das Plugin *Aufgabe – Update Sentinel* ein,
   - legt die geplante Aufgabe **„Update Sentinel“** an (täglich um 07:00 Uhr Ortszeit der Website, gespeichert in UTC wie in Joomla üblich; Empfänger = Absender-Adresse der Website),
   - zeigt einen Hinweis, wie der Scheduler zuverlässig ausgeführt wird.
4. *System → Geplante Aufgaben → Update Sentinel* öffnen, die Optionen prüfen und die Aufgabe einmal mit **Testlauf** starten.

Ein Update des Pakets verändert eine vorhandene Aufgabe und ihre Einstellungen nie.

## Einstellungen

Alle Optionen stehen in der Aufgabe: *System → Geplante Aufgaben → Update Sentinel* → Reiter *Aufgabenparameter* (Zeit und Abstand unter *Ausführungsregel*; Achtung: Die Ausführungszeit ist UTC).

| Option | Standard | Beschreibung |
|---|---|---|
| **E-Mail-Empfänger** | Absender-Adresse der Website | Eine oder mehrere Adressen, mit Komma getrennt. Ungültige Adressen werden übersprungen und protokolliert. Leer = Absender-Adresse aus der Konfiguration. |
| **Ausgeschlossene Erweiterungen** | keine | Mehrfachauswahl der installierten Erweiterungen (plus „Joomla selbst (Core)“). Diese werden nie gemeldet; ausgeschlossene Updates werden in der E-Mail nur gezählt. Kern-Erweiterungen erscheinen nur, solange für sie ein Update eingetragen ist. |
| **Ausgeschlossene Versionen** | leer | Je Zeile `Kennung:Version`, z. B. `com_example:2.5.1` oder `joomla:6.2.1`. Die Kennung steht in der E-Mail neben jedem Update. Zeilen mit `#` am Anfang sind Notizen. Eine neuere Version als die ausgeschlossene wird wieder gemeldet. |
| **Auch E-Mail senden, wenn alles aktuell ist** | Nein | Ja = bei jedem Lauf eine E-Mail („Lebenszeichen“), auch wenn nichts offen ist. |
| **Betreff-Vorsatz** | `[Name der Website]` | Text vor dem Betreff, z. B. `[Produktion]`. |
| **Adresse der Website (für Links)** | automatisch | Startadresse, aus der die Links in der E-Mail gebaut werden. Beim Start über die Kommandozeile (CLI) eintragen, denn dort kennt Joomla die Adresse nicht. |
| **Sprache der E-Mail** | Standardsprache der Website | Jede installierte Administrator-Sprache. Fehlt dafür eine Übersetzung des Plugins, wird auf Englisch (en-GB) verschickt. |
| **Als dringend kennzeichnen** | Nein | Ja = solange Updates offen sind, trägt die E-Mail `X-Priority: 1` und `Importance: High`. E-Mails „Alles aktuell“ werden nie markiert. |
| **Signatur** | leer | Optionaler reiner Text am Ende jeder E-Mail (im Textteil nach `-- `, im HTML-Teil mit Zeilenumbrüchen). HTML wird als Text angezeigt, nicht ausgeführt. |

Die *Benachrichtigungen* der Aufgabe selbst (E-Mail bei Fehlern usw.) sind normale Funktionen des Joomla-Schedulers und funktionieren wie gewohnt.

## Scheduler zuverlässig ausführen (wichtig)

Joomla führt geplante Aufgaben nur aus, wenn der Scheduler **angestoßen** wird. Update Sentinel verändert die Scheduler-Einstellungen bewusst **nicht**. Eine der folgenden Möglichkeiten wählen:

1. **Lazy Scheduler** (Joomla-Standard): Fällige Aufgaben laufen bei normalen Seitenaufrufen. Gut für gut besuchte Websites, unzuverlässig bei wenig Besuch.
2. **Cronjob über die Kommandozeile** (empfohlen), z. B. alle 15 Minuten:
   ```
   */15 * * * *  php /pfad/zu/joomla/cli/joomla.php scheduler:run
   ```
   Einzelne Aufgabe von Hand starten: `php cli/joomla.php scheduler:run --id=<Aufgaben-ID>`.
   Bei CLI-Betrieb die Option *Adresse der Website (für Links)* ausfüllen.
3. **Web-Cron**: unter *System → Geplante Aufgaben → Optionen → Web-Cron* einschalten und die dort angezeigte Adresse (enthält einen geheimen Schlüssel) vom Cron-Dienst des Hosters oder einem externen Dienst aufrufen lassen.

## Beispiel-E-Mail

```
Betreff: [Meine Website] 2 Updates warten auf Installation

Hallo,

auf der Website Meine Website (https://www.example.org/) warten folgende Updates auf die Installation:

- Joomla CMS (Joomla selbst): 6.2.0 -> 6.2.1   [Kennung: joomla:6.2.1]
- Beispiel-Komponente (Komponente): 2.5.0 -> 2.5.1   [Kennung: com_example:2.5.1]

So werden sie installiert (vorher ein Backup anlegen!):
  Erweiterungen aktualisieren (System → Aktualisieren → Erweiterungen): https://www.example.org/administrator/index.php?option=com_installer&view=update
  Joomla aktualisieren (System → Aktualisieren → Joomla): https://www.example.org/administrator/index.php?option=com_joomlaupdate

Diese E-Mail kommt bei jedem Lauf wieder, bis die Updates installiert sind.

Ein Update soll nicht gemeldet werden? Unter System → Geplante Aufgaben → „Update Sentinel“ die Erweiterung bei „Ausgeschlossene Erweiterungen“ auswählen oder nur diese Version bei „Ausgeschlossene Versionen“ eintragen (die Kennung steht oben beim Update).
  https://www.example.org/administrator/index.php?option=com_scheduler&view=tasks

Diese E-Mail wurde automatisch von der Website Meine Website verschickt (Plugin „Update Sentinel“).
```

Der HTML-Teil zeigt denselben Inhalt als Tabelle mit anklickbaren Links.

## Häufige Fragen

**Es kommt keine E-Mail.**
Prüfen, ob (a) wirklich Updates offen sind (*System → Aktualisieren → Erweiterungen*, „Nach Updates suchen“), (b) die Aufgabe veröffentlicht ist und der Scheduler angestoßen wird (siehe oben), (c) der Mailversand in der Konfiguration eingeschaltet ist. Das Protokoll (*Geplante Aufgaben → Protokolle* bzw. `administrator/logs/joomla_scheduler.php`) zeigt Zeilen wie `Check finished: 2 pending update(s), 0 excluded, 2 reported.` Mit *Testlauf* startet die Aufgabe sofort.

**Die Links in der E-Mail zeigen auf den falschen Host oder nur auf `/`.**
*Adresse der Website (für Links)* ausfüllen. Bei CLI-Betrieb ist das nötig.

**Ein Update-Server wird als nicht erreichbar gemeldet.**
Dieser Server hat nicht geantwortet oder ungültiges XML geliefert. Die übrigen Server werden trotzdem geprüft. Bleibt er dauerhaft defekt, unter *System → Update-Server* reparieren oder abschalten.

**Eine Erweiterung soll gerade nicht aktualisiert werden.**
Nur diese Version ausschließen (`Kennung:Version`) – bei der nächsten Version kommt wieder eine Erinnerung. Die ganze Erweiterung ausschließen, wenn nie erinnert werden soll.

**Sind mehrere Aufgaben möglich (z. B. andere Empfänger oder Ausschlüsse)?**
Ja. Weitere Aufgaben vom Typ *Update Sentinel: auf Updates prüfen* anlegen. Die Deinstallation entfernt alle.

**Werden Updates automatisch installiert?**
Nein. Es wird nur gemeldet. Die Installation bleibt eine bewusste Entscheidung (vorher Backup anlegen).

**Werden Daten irgendwohin geschickt?**
Nein. Abgefragt werden nur die Update-Server, die Joomla selbst verwendet; die E-Mail geht über den Mailversand der eigenen Website.

## Verhältnis zum Joomla-Kern

Joomla bringt das Aufgaben-Plugin *Update-Benachrichtigung* (`plg_task_updatenotification`) mit. Es informiert Super-Benutzer über neue **Joomla-Versionen**, nicht aber über Erweiterungen.

Update Sentinel ergänzt das: Joomla selbst **und** alle Erweiterungen, mit Ausschlüssen, wiederholten Erinnerungen und frei wählbaren Empfängern. Der Pull Request [joomla/joomla-cms#48188 „Extensions Update Notification“](https://github.com/joomla/joomla-cms/pull/48188) befasst sich damit, Benachrichtigungen über Erweiterungs-Updates in den Kern zu bringen. Update Sentinel wird als funktionierendes Beispiel und als Anregung dafür angeboten; bekommt der Kern gleichwertige Funktionen, lässt sich das Plugin einfach deinstallieren. Die Kern-Benachrichtigung kann eingeschaltet bleiben oder abgeschaltet werden (Update Sentinel meldet Joomla-Updates ebenfalls).

## Änderungen

Siehe [CHANGELOG.md](CHANGELOG.md).

### 1.0.1 – 02.12.2026
- Update-Server: Joomla bietet neue Versionen automatisch an.

### 1.0.0 – 02.12.2026
- Erste öffentliche Community-Ausgabe.

## Entwicklung

- `php ../ssk-extensions/baukasten/bauen.php .` baut das Paket und die Update-Server-Dateien (`dist/updates/`); `php ../ssk-extensions/baukasten/pruefen.php .` führt die Freigabeprüfung aus. Das ältere `php build.php` baut weiterhin `dist/pkg_updatesentinel-<Version>.zip` (Paket-Manifest, Installationsskript, LICENSE.txt und das innere Plugin-Zip).
- `tests/run-tests.php` enthält Integrationstests gegen eine **lokale** Joomla-Testseite mit Schein-Update-Server (`tests/fake-updates/make.php`) und einem sendmail-Ersatz, der E-Mails als `.eml`-Dateien ablegt (`tests/mail-capture.php`). Benötigte Einrichtung und Umgebungsvariablen stehen im Kopf von `run-tests.php`. Nie gegen eine Live-Seite laufen lassen.

## Lizenz

Copyright (C) 2026 SSK-Extensions (Schule für mittelalterlichen Schwertschaukampf UG).

Dieses Programm ist freie Software; es darf unter den Bedingungen der GNU General Public License, wie von der Free Software Foundation veröffentlicht, weitergegeben und/oder verändert werden, entweder gemäß Version 2 der Lizenz oder (nach eigener Wahl) jeder späteren Version. Siehe [LICENSE.txt](LICENSE.txt).

Die Veröffentlichung erfolgt in der Hoffnung, dass es nützlich ist, aber OHNE JEDE GEWÄHRLEISTUNG – sogar ohne die implizite Gewährleistung der MARKTREIFE oder der EIGNUNG FÜR EINEN BESTIMMTEN ZWECK.

## Dank

Entwickelt von **SSK-Extensions** – https://ssk-extensions.de

Joomla!® ist eine Marke von Open Source Matters, Inc. Dieses Projekt steht in keiner Verbindung zum Joomla!-Projekt oder zu Open Source Matters und wird von diesen nicht unterstützt.
