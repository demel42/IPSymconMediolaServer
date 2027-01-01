# Versions-Historie

- 2.0.3 @ 02.01.2027 14:33
  - Änderung: nach Änderung des Webhook-Pfads wird der bisherige WebHook abgemeldet; bei deaktivierter oder fehlerhaft konfigurierter Instanz ist der WebHook nicht registriert
  - interne Änderungen
    - Prüfung der Objekt-ID über `IsValidID()`
  - update submodule CommonStubs
    - Konstanten `OBJECTID_INVALID`/`OBJECTID_MIN`/`OBJECTID_MAX`, Stand der Umstellung in `Migrate()`
    - Übersetzung: Schaltfläche „Update abschließen“
    - nur noch IPSModuleStrict
    - CommonMaintainHook(): Pflege des WebHooks inkl. Abmelden des vorherigen
    - Fix: Maskierung in Debug-Ausgaben

- 2.0.2 @ 26.12.2026 14:28
  - Neu: Hinweis im Formular, wenn der WebHook nicht registriert oder einer anderen Instanz zugeordnet ist
  - interne Änderungen
    - `curl_close()` entfernt (ohne Wirkung seit PHP 8.0)
    - Übersetzungsdateien: eindeutige Gliederungs-Marker (gültiges JSON)
  - update submodule CommonStubs
    - Zuordnung des WebHooks prüfbar, Listen im Formular (Referenzen, Ressourcenverbrauch) 5 bis 20 Zeilen hoch

- 2.0.1 @ 21.12.2026 13:20
  - Änderung: Konfigurationsformular
    - Accesstoken und Passwort verdeckt, mit Schaltfläche _einblenden_/_ausblenden_ lesbar (bisher im Klartext)
    - „Modul-Informationen“ und „Ressourcenverbrauch“ jetzt im Panel „Protokollierung und Debug“; der Experten-Bereich entfällt
  - update submodule CommonStubs
    - Formular: verdecktes Feld mit _einblenden_/_ausblenden_
    - Formular: Modul-Informationen und Ressourcenverbrauch im Panel „Protokollierung und Debug“
    - Formular: Beschriftung „Geheimnisse wieder ausblenden“

- 2.0 @ 20.12.2026 13:33
  - Änderung: Umstellung auf die Basisklasse `IPSModuleStrict`
    - die Statusvariablen sind schreibgeschützt, `SetValue()` aus eigenen Skripten ist nicht mehr möglich
    - WebHook werden direkt bei Symcon registriert; die bisherigen Einträge in der WebHook-Control werden automatisch entfernt
  - Änderung: Mindestversion Symcon 8.2
  - interne Änderungen
  - update submodule CommonStubs
    - Unterstützung von `IPSModuleStrict`

- 1.27 @ 18.12.2026 15:11
  - Neu: optional Darstellungen statt Variablenprofilen für die Variablen mit Standardprofilen (ab Symcon 9.0; Voreinstellung bei neuen Instanzen)
  - Änderung: Konfigurationsformular: Panel „Protokollierung und Debug“ (Geheimnisse im Debug), Modul-Informationen und Ressourcenverbrauch im Experten-Bereich, Version in der Kopfzeile
  - Änderung: Mindestversion Symcon 8.0
  - update submodule CommonStubs
    - Darstellungen statt Variablenprofilen
    - Formular: Panel „Protokollierung und Debug“, Modul-Informationen als Dialog und auch im Debug
    - bestehende Instanzen behalten beim Update die Variablenprofile (über `Migrate()`)

- 1.26.1 @ 07.12.2026 11:18
  - interne Änderungen
    - GitHub-Action (Style-Check) entfernt
    - Schreibfehler in einer Debug-Ausgabe

- 1.26 @ 04.12.2026 15:20
  - Neu: WebHook abgesichert: nur noch Aufrufe von der Adresse des MediolaServer, nur bei aktiver Instanz und nur Antworten auf einen gestarteten, noch offenen Befehl; Prüfung der Eingaben; Hinweis in der Konfiguration, wenn die Prüfung nicht schützt (lokale Adresse)
  - Fix: Fehler beim Zugriff auf den Semaphor (Timeout); bei leerer Queue wurde der Semaphor nicht freigegeben
  - Fix: Fehlermeldung bei "Konfiguration prüfen" im Fehlerfall des MediolaServer
  - Fix: SetValueFloat() schnitt die Nachkommastellen ab
  - Fix: GetValueInteger()/GetValueFloat() lieferten große Werte (ab ca. 214 Mio. bzw. 2,14 Mio.) als negative Zahl
  - Fix: Fehlertext der Rückmeldung des Mediola-Tasks wurde nicht gespeichert
  - Fix: Absicherung gegen leere Queue und nicht (mehr) vorhandenes Zielobjekt
  - Fix: Accesstoken/Passwort werden nicht mehr im Klartext ins Log und Debug geschrieben; Anzeige im Debug kann im Panel "Information" vorübergehend freigegeben werden
  - Änderung: Versions-Historie aus README.md nach CHANGELOG.md verschoben
  - Änderung: Dokumentation korrigiert (Mindestversion, GetActionStatus(), Beispiel GetState(), Repository-URL, Schreibweise der Variablen-Adresse)
  - interne Änderungen
  - update submodule CommonStubs
    - GetArrayElem() korrigiert
    - GitHub-Action und Submodul .style entfernt
    - MaskSecrets() mit optional unmaskierter Ausgabe
    - GetOAuthState(), CheckOAuthState(), ClearOAuthState(), UnregisterOAuth()
    - Fix UnregisterHook()

- 1.25 @ 11.05.2026 15:02
  - Fix: Änderung von deprecated php code
  - update submodule CommonStubs

- 1.24 @ 27.03.2026 14:31
  - Fix: Anpassung für IPS 9
  - interne Änderung
  - update submodule CommonStubs

- 1.23 @ 02.01.2025 14:28
  - interne Änderung
  - update submodule CommonStubs

- 1.22 @ 06.02.2024 09:46
  - Verbesserung: Angleichung interner Bibliotheken anlässlich IPS 7
  - update submodule CommonStubs

- 1.21 @ 03.11.2023 11:06
  - Neu: Ermittlung von Speicherbedarf und Laufzeit (aktuell und für 31 Tage) und Anzeige im Panel "Information"
  - update submodule CommonStubs

- 1.20 @ 04.07.2023 14:44
  - Vorbereitung auf IPS 7 / PHP 8.2
  - update submodule CommonStubs
    - Absicherung bei Zugriff auf Objekte und Inhalte

- 1.19.1 @ 07.10.2022 13:59
  - update submodule CommonStubs
    Fix: Update-Prüfung wieder funktionsfähig

- 1.19 @ 08.07.2022 09:36
  - einige Funktionen (GetFormElements, GetFormActions) waren fehlerhafterweise "protected" und nicht "private"
  - interne Funktionen sind nun private und ggfs nur noch via IPS_RequestAction() erreichbar
  - Fix: Angabe der Kompatibilität auf 6.2 korrigiert
  - Verbesserung: IPS-Status wird nur noch gesetzt, wenn er sich ändert
  - update submodule CommonStubs

- 1.18.5 @ 17.05.2022 15:38
  - update submodule CommonStubs
    Fix: Absicherung gegen fehlende Objekte

- 1.18.4 @ 10.05.2022 15:06
  - update submodule CommonStubs

- 1.18.3 @ 01.05.2022 12:32
  - Webhook besser prüfen

- 1.18.2 @ 29.04.2022 17:45 
  - Überlagerung von Translate und Aufteilung von locale.json in 3 translation.json (Modul, libs und CommonStubs)

- 1.18.1 @ 26.04.2022 12:23
  - Korrektur: self::$IS_DEACTIVATED wieder IS_INACTIVE
  - IPS-Version ist nun minimal 6.0
  - interne Änderungen

- 1.18 @ 25.04.2022 16:33
  - Übersetzung vervollständigt
  - Implememtierung einer Update-Logik
  - diverse interne Änderungen

- 1.17.2 @ 16.04.2022 12:00
  - potentieller Namenskonflikt behoben (trait CommonStubs)
  - Aktualisierung von submodule CommonStubs

- 1.17.1 @ 04.04.2022 16:44 
  - nach HTTP-Error zyklisch neu versuchen

- 1.17 @ 23.03.2022 10:14 
  - libs/common.php -> CommonStubs
  - Anzeige der Modul/Bibliotheks-Informationen
  - Möglichkeit der Anzeige der Instanz-Referenzen

- 1.16 @ 13.08.2021 18:00
  - Anpassungen für IPS 6
    - IPS_LogMessage(...) ersetzt durch $this->LogMessage(..., KL_MESSAGE);

- 1.15 @ 14.07.2021 18:44
  - PHP_CS_FIXER_IGNORE_ENV=1 in github/workflows/style.yml eingefügt
  - Schalter "Instanz ist deaktiviert" umbenannt in "Instanz deaktivieren"

- 1.14 @ 23.07.2020 15:21
  - LICENSE.md hinzugefügt
  - define's durch statische Klassen-Variablen ersetzt
  - library.php in local.php umbenannt
  - lokale Funktionen aus common.php in locale.php verlagert

- 1.13 @ 18.01.2020 10:46
  - Anpassungen an IPS 5.3
    - auch in der Dokumentation das 'PHP Long Tag' verwenden

- 1.12 @ 01.01.2020 18:52
  - Anpassungen an IPS 5.3
    - Formular-Elemente: 'label' in 'caption' geändert
  - Fix in CreateVarProfile()
  - Schreibfehler korrigiert

- 1.11 @ 13.10.2019 13:18
  - Anpassungen an IPS 5.2
    - IPS_SetVariableProfileValues(), IPS_SetVariableProfileDigits() nur bei INTEGER, FLOAT
    - Dokumentation-URL in module.json
  - Umstellung auf strict_types=1
  - Umstellung von StyleCI auf php-cs-fixer

- 1.10 @ 19.08.2019 21:02
  - Fehler in ips-callback.js korrgiert

- 1.9 @ 09.08.2019 14:32
  - Schreibfehler korrigiert

- 1.8 @ 26.04.2019 16:50
  - Übersetzung ergänzt
  - locale.json korrigiert

- 1.7 @ 17.04.2019 08:18
  - Anpassung IPS 5.1: neue Standard-Funktion GetStatus(), daher lokale Funktion GetStatus() umbenannt in GetState()

- 1.6 @ 29.03.2019 16:19
  - SetValue() abgesichert

- 1.5 @ 21.03.2019 17:04
  - Schalter, um eine Instanz (temporär) zu deaktivieren
  - Anpassung IPS 5

- 1.4 @ 23.01.2019 18:18
  - curl_errno() abfragen

- 1.3 @ 21.12.2018 13:10
  - Standard-Konstanten verwenden

- 1.2 @ 18.11.2018 11:40
  - Implementierung negativer _INT_ und _FLOAT_-Werte war fehlerhaft
  - Prüfung auf Verletzung von Wertegrenzen (INT: -2147483648..2147483647, FLOAT: -21474836.48..21474836.47)

- 1.1 @ 15.10.2018 12:08
  - Schreibfehler korrigiert
  - zyklische Status-Abfrage

- 1.0 @ 17.09.2018 16:58
  - Initiale Version
