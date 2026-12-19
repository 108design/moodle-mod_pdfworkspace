# Servereinrichtung für PDF Workspace

PDF Workspace. Copyright 2026 Andreas Giesen <andreas@108design.com>.
GPL v3 oder neuer.

## Geschützte PDFs einrichten

1. Die Serveradministration installiert Popplers `pdftoppm` auf dem Moodle-Server.
   Unter [Debian](https://packages.debian.org/stable/poppler-utils) und
   [Ubuntu](https://packages.ubuntu.com/noble/poppler-utils) gehört es zum Paket
   `poppler-utils`. Prüfe anschließend den Pfad und die installierte Version.

   ```sh
   sudo apt install poppler-utils
   command -v pdftoppm
   pdftoppm -v
   ```

2. Die Moodle-Website-Administration trägt den absoluten Pfad, meist
   `/usr/bin/pdftoppm`, unter **Website-Administration → Plugins → Aktivitäten →
   PDF Workspace → PDF-Renderer für geschützte Dokumente**
   (`mod_pdfworkspace/restrictedpdftoppm`) ein.
3. Prüfe, ob Moodles Cron das Programm mit `proc_open` starten kann. Wenn
   auf dem Linux-Server `open_basedir` aktiv ist, prüfe in den PHP-Einstellungen
   den Zugriff auf das Programm, Moodles temporäres Verzeichnis und
   `/dev/null` für die Standardstreams des Renderers. Lade in einer Testaktivität
   ein kleines geschütztes PDF hoch und öffne nach Abschluss der Hintergrundaufgabe die Seiten im Browser.

Öffne "Dateien", füge die PDFs hinzu und wähle unter "Schutz für neue PDFs"
die Option "Geschützt". Klicke anschließend auf "Dateien speichern". Die Auswahl
gilt für alle neuen Dateien dieses Uploads. Speichere reguläre und geschützte
PDFs in getrennten Schritten. Pro geschützter Datei gelten
500 Seiten, 64 MiB für das Original und 256 MiB für die Seitenbilder als
Obergrenzen. Die Uploadgrenzen von Moodle und PHP gelten zusätzlich.

Moodles Cron verarbeitet pro Website jeweils ein geschütztes PDF im Hintergrund.
Unter "Dateien" stehen der Status und gegebenenfalls der Fehlergrund.
Fertige JPEG-Seitenbilder werden beim Lesen seitenweise geladen. Ein Schloss im Dokumenttab
kennzeichnet das geschützte PDF. Zeichenwerkzeuge und Diskussionen an den
Markierungen funktionieren im gemeinsamen Viewer. Die Seitenbilder unterstützen
weder Textauswahl noch PDF-Textsuche. Bildschirmaufnahmen bleiben möglich.

Standardmäßig hat nur die Website-Administration die folgenden Rechte. Du kannst
sie bei Bedarf getrennt an weitere Rollen vergeben.

- **Geschützte Dokumente anlegen und entfernen**
  (`mod/pdfworkspace:managerestricteddocuments`)
- **Originale geschützter Dokumente herunterladen**
  (`mod/pdfworkspace:downloadrestricteddocuments`). Dieses Recht gilt unabhängig
  von der regulären Download-Freigabe der Aktivität.

Reguläre Exporte, Kursimporte und portable Moodle-Kurssicherungen lassen
geschützte Dokumente und ihre Anmerkungen aus. Sichere für ein Server-Backup
die Moodle-Datenbank und den Moodle-Dateispeicher gemeinsam.

## Automatische PDF-Prüfung und geschützte Lesefassungen

Die automatische Prüfung ist für neue PDFs standardmäßig eingeschaltet. Richte
den unten beschriebenen Python-Interpreter ein und lasse Moodle-Cron laufen.
Unter "Barrierefreiheit" stehen die Befunde und eine ausdrückliche Prüfaktion für
Bestandsdateien. Die Prüfung umfasst höchstens 64 MiB und 500 Seiten je PDF und
bestätigt keine Barrierefreiheit. Prüfe Quelle, Tags, Lesereihenfolge und passende
Alternativen manuell.

Lesefassungen geschützter PDFs sind standardmäßig ausgeschaltet. Wenn die
Website-Administration sie erlaubt, können Personen mit dem Recht zur
Schutzverwaltung für einen neuen Upload "Geschützt mit Lesefassung" wählen.
Prüfe die Quelle vorher auf verborgenen Text: Wer das Dokument öffnen darf, kann
den ausgelesenen Text kopieren. Die Lesefassung lädt jeweils die angeforderte
Seite. Der Originaldownload behält sein separates Recht. Das Ausschalten der
Website-Option blendet auch vorhandene Lesefassungen aus.

## Kombinierte PDF-Downloads

Die normale PDF-Ansicht, der Original-PDF-Download und der reine Kommentar-Download
benötigen kein Python. Für PDFs mit Markierungen und Kommentaren sowie für den
gemeinsamen Workspace-Download braucht der Zielserver
Python 3.11 oder neuer, das Modul `venv` sowie pypdf, ReportLab und die
AES-Unterstützung durch cryptography. Auf Debian/Ubuntu wird das Venv-Modul
üblicherweise über das Betriebssystempaket `python3-venv` bereitgestellt.

Der Einzeldownload kombiniert ein reguläres PDF mit den sichtbaren Markierungen
und Kommentaren. Für Workspace-Downloads wählst du unter "Dateien" die regulären
PDFs aus und legst ihre Reihenfolge fest. Dieselbe Reihenfolge gilt für die
Dokumenttabs und beide gemeinsamen Downloads. Die Download-Auswahl blendet keine
PDFs im Workspace aus. Beide Downloadvarianten nutzen diese Auswahl;
mit Kommentaren werden ausschließlich die für den herunterladenden Nutzer sichtbaren
Markierungen und Kommentare aufgenommen. PDF-Lesezeichen tragen die Dokumentnamen.
Die Rechte `mod/pdfworkspace:downloadworkspace` und
`mod/pdfworkspace:downloadworkspacecomments` werden unabhängig geprüft. Teilnehmer
brauchen zusätzlich die jeweilige Freigabe in der Aktivität; ein ausdrückliches
Berechtigungsverbot bleibt wirksam. Es sind keine zusätzlichen Python-Bibliotheken nötig.

## Separate Python-Umgebung einrichten

Lege eine eigene Venv **außerhalb aller Webroots** an. Interpreter, Venv und deren
Bibliotheken gehören nicht in das Moodle-Plugin-ZIP. Sie hängen vom Betriebssystem
ab; eine Venv muss auf jedem Zielserver neu erstellt werden.

Mit `--copies` bleibt der Interpreter innerhalb der Venv. Bei PHP `open_basedir`
kann ein Symlink nach `/usr/bin/python` die Datei- und Zugriffsprüfung des Plugins
verhindern. Der Venv-Pfad muss innerhalb der für PHP erlaubten Verzeichnisse liegen;
die Beschränkung sollte dafür nicht global gelockert werden.

Prüfe als Server-Admin zuerst, ob `python3` mindestens Version 3.11 hat.
Passe beide absoluten Pfade an Deine Installation an. Bei Moodle mit separatem
Webverzeichnis führt der Pluginpfad über `public/mod/pdfworkspace`.

```sh
python3 --version
python3 -m venv --copies /srv/pdfworkspace-export/venv
/srv/pdfworkspace-export/venv/bin/python -m pip install -r /absoluter/pfad/zu/moodle/mod/pdfworkspace/export/requirements.txt
/srv/pdfworkspace-export/venv/bin/python -m pip check
```

Führe die Einrichtung mit dem Konto durch, das diese Umgebung verwaltet.

Das Konto, unter dem Moodle-PHP läuft, muss die Verzeichnisse betreten, die
Bibliotheken und das Exportskript lesen und den Interpreter ausführen können.
Außerdem benötigt es Schreibzugriff auf Moodles temporäres Verzeichnis. PHP muss
`proc_open` erlauben und auf den Interpreter-Pfad zugreifen können; beachte dabei
auch `open_basedir`. Das Exportskript hat pro Aufruf ein Zeitlimit von 120 Sekunden.

## Interpreter in Moodle hinterlegen

Trage unter **Website-Administration → Plugins → Aktivitäten → PDF Workspace →
Python für kombinierten PDF-Export** den absoluten Interpreter-Pfad ein, zum Beispiel
`/srv/pdfworkspace-export/venv/bin/python`. Die Einstellung heißt technisch
`mod_pdfworkspace/exportpython`.

Alternativ kannst Du sie über Moodles CLI setzen. Führe den Befehl mit dem
Moodle-Servicekonto im Moodle-Verzeichnis mit `admin/cli` aus:

```sh
php admin/cli/cfg.php --component=mod_pdfworkspace --name=exportpython --set=/srv/pdfworkspace-export/venv/bin/python
```

Prüfe die Bibliotheken ebenfalls **mit dem Moodle-Servicekonto**:

```sh
/srv/pdfworkspace-export/venv/bin/python -c 'import pypdf, reportlab, cryptography; from cryptography.hazmat.primitives.ciphers import Cipher, algorithms; print("PDF-Export-Bibliotheken verfügbar")'
```

Der kombinierte Download wird angeboten, wenn der konfigurierte Interpreter
ausführbar ist, PHP Prozesse starten darf und die bestehenden Download-Berechtigungen
es zulassen.

## Sicherheit und regelmäßige Wartung

Die Serveradministration hält Python, Poppler und alle Pakete der virtuellen Umgebung
aktuell. Dazu gehören auch Pillow, indirekte Abhängigkeiten und Werkzeuge wie pip.
Prüfe die Sicherheitshinweise auch zwischen Moodle- und Plugin-Updates. Bei der
Installation des Plugin-ZIPs bleiben diese Komponenten unverändert.

`requirements.txt` gibt Mindestversionen für Sicherheitskorrekturen und Kompatibilität
vor. Die Obergrenzen schließen die jeweils nächste Hauptversion aus, bis sie getestet
ist. Die [getestete Konfiguration](requirements-tested.txt) hält die genauen Versionen
fest. Um diesen Stand nachzustellen, ergänze im Plugin-Verzeichnis den Installationsbefehl
um `-c export/requirements-tested.txt`. Prüfe vorab, ob es neuere Sicherheitskorrekturen gibt.

1. Notiere den bisherigen Interpreterpfad und bewahre die alte Umgebung auf. Lege
   außerhalb des Webroots mit `--copies` eine zweite Umgebung an. Aktualisiere darin
   pip und installiere die Abhängigkeiten. Prüfe Python und Poppler separat über die
   Paketverwaltung des Betriebssystems.
2. Prüfe mit dem neuen Interpreter und `python -m pip check`, ob die Abhängigkeiten
   zusammenpassen. Mit [pip-audit](https://pypi.org/project/pip-audit/) kannst Du die
   installierten Versionen auf bekannte Lücken prüfen. Starte es aus einer separaten
   Werkzeugumgebung und gib mit `--path` das Verzeichnis `site-packages` der neuen
   Umgebung an. Der Abfragedienst erhält Paketnamen und Versionen. Kläre die Befunde
   vor der Umstellung.
3. Führe im Plugin-Verzeichnis unter dem Moodle-Servicekonto den Test
   `tests/combined_export_test.py` mit dem neuen Interpreter aus. Prüfe einen kombinierten
   Download mit Beispiel-PDFs, einem AES-verschlüsselten PDF ohne Öffnungspasswort und
   Kommentaren.
4. Ändere erst nach erfolgreichen Tests den Interpreterpfad in Moodle. Wiederhole den
   Download. Falls er fehlschlägt, trage den bisherigen Pfad wieder ein.

## Verschlüsselte PDFs

Verschlüsselte PDFs, die sich ohne Öffnungspasswort lesen lassen, werden akzeptiert,
wenn die Entschlüsselung mit einem leeren Passwort gelingt.
Der Server kann PDFs mit Öffnungspasswort nicht in den kombinierten Download
aufnehmen. Er hat keinen Zugriff auf das im Viewer eingegebene Passwort. Für AES ist die oben genannte
cryptography-Bibliothek nötig.

Der Download erzeugt eine neue PDF-Datei; die gespeicherte Originaldatei bleibt
unverändert. Kommentare erscheinen als PDF-Notizen mit Text, Autor und Datum.
Formatierungen und eingebettete Bilder werden in diesen Notizen nicht übernommen.
Für Textfelder nutzt das Skript DejaVu Sans oder Liberation Sans, falls auf dem
Server vorhanden, sonst Helvetica. Unicode-Schriftarten sind daher empfehlenswert.

Für einen funktionalen Exporttest kannst Du `tests/combined_export_test.py` mit der
gleichen Python-Umgebung ausführen und einen kombinierten Download im Browser prüfen.
