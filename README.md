# IPSymconMediolaServer

[![IPS-Version](https://img.shields.io/badge/Symcon_Version-8.2+-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
![Code](https://img.shields.io/badge/Code-PHP-blue.svg)
[![License](https://img.shields.io/badge/License-CC%20BY--NC--SA%204.0-green.svg)](https://creativecommons.org/licenses/by-nc-sa/4.0/)

## Dokumentation

**Inhaltsverzeichnis**

1. [Funktionsumfang](#1-funktionsumfang)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Installation](#3-installation)
4. [Funktionsreferenz](#4-funktionsreferenz)
5. [Konfiguration](#5-konfiguration)
6. [Anhang](#6-anhang)
7. [Versions-Historie](#7-versions-historie)

## 1. Funktionsumfang

Diese Modul stellt einige Hilfsfunktionen zum Umgang mit dem Mediola Gateway oder dem NEO Server zur Verfügung (im folgenden _MediolaServer_ genannt).

### CallTask

Aufruf von beliebigen Tasks auf dem _MediolaServer_.

### ExecuteCommand / ExecuteMakro / GetState

Hiermit können alle Geräteaktionen, die auf den _MediolaServer_ verfügbar sind, aufgerufen werden, ebenso die definierten Makros sowie jeder verfügbare Gerätstatus angerufen werden.

Wichtig: das macht überhaupt keinen Sinn für Geräte, die nativ im IPS eingebunden werden können (wie z.B. HomeMatic), für viele Geräte, die am Gateway angelernt sind, gibt es direkte Aufrufe, die in dem Modul [Wolbolar/IPSymconAIOGateway](https://github.com/Wolbolar/IPSymconAIOGateway) angedeckt sind. Es gibt aber Geräte, die werde so noch so zu erreichen sind, aber von Mediola angebunden wurden. z.B. der Warema-Gateway (bei mir mit einer Markise) ist in Mediola angebunden, die API ist nicht öffentlich und zudem verschlüsselt.
Man könnte natürlich für jede Funktion ein eigenen Task machen, aber das ist nicht wirklich umsetzbar bei Aufrufen mit variablem Anteil (Markise auf Postion 50% fahren).

Daher habe ich ein Interface geschaffen, das über einen generellen Task auf dem _MediolaServer_ jede dort verfügbaren Geräte-Aktion aufrufen, jeden Gerätes-Status abrufen und auch jedes Makro auslösen kann.

Der Ablauf ist wie folgt
 - Aufruf des o.g. generellen Task auf dem _MediolaServer_
 - dieser ruft ein WebHook auf dem IPS auf (_query_), als Antwort auf diese Query liefert IPS die Steuerinformationen
 - je mach Funktion wird dann 
   - die Geräteaktion / das Makro aufgerufen und nach Abschluss dann wieder der WebHook mit Status-Information aufgerufen (_status_)
   - der Gerätestatus angefragt und der WebHook mit dem Wert des Gerätestatus aufgerufen (_value_)

Der Ablauf ist leider asynchron, das bedeutet, das nach dem Auslösen des Aufrufs (z.B. _ExecuteCommand_) mit direkt ein Ergebnis bekommt. Braucht man das Ergebinis, kann man mit _GetActionStatus_ darauf warten.
Bei der Abfrage eines Gerätestatus wird bei Eingang der Antwort vom _MediolaServer_ eine Variable gesetzt oder ein Script aufgerufen.

In einer Variable _Queue_ werden die anstehenden bzw. abgelaufenen Aktionen für eine gewisse Zeit aufbewahrt (_max. Alter der Queue_) und dann gelöscht.

Bei den Funktionen gibt es den Parameter _wait4reply_, ist er _true_, wird die nächste Aktion in der Queue erst aufgerufen, wenn es eine Rückmeldung des Status (_status_) oder Wertes (_value_) vom _MediolaServer_ gegeben hat. Meiner Beobachtung nach kann man aber im Regelfall _wait4reply_ = _false_ verwenden.

Ein Aufruf eines Tasks, der nicht innerhalb einer bsetimmten Zeit (_max. Wartezeit_) abgesickelt ist, wird aus _überfällig_ markiert und nicht mehr behandelt.

### SetValue/GetValue

Umgang mit Variablen auf dem Gateway / NEO Server

## 2. Voraussetzungen

 - Symcon ab Version 8.2
 - Mediola Gateway V5/V5+ oder NEO Server (auf beliebiger Plattform)

Hinweis: Die Statusvariablen werden ausschließlich vom Modul beschrieben; ein `SetValue()` aus eigenen Skripten auf diese Variablen ist nicht möglich (ab Version 2.0).

## 3. Installation

Die Konsole von IP-Symcon öffnen. Im Objektbaum unter Kerninstanzen die Instanz __*Modules*__ durch einen doppelten Mausklick öffnen.

In der _Modules_ Instanz rechts oben auf den Button __*Hinzufügen*__ drücken.

In dem sich öffnenden Fenster folgende URL hinzufügen:

`https://github.com/demel42/IPSymconMediolaServer.git`

und mit _OK_ bestätigen.

Anschließend erscheint ein Eintrag für das Modul in der Liste der Instanz _Modules_

### Einrichtung in IPS

In IP-Symcon nun _Instanz hinzufügen_ (_CTRL+1_) auswählen unter der Kategorie, unter der man die Instanz hinzufügen will, und Hersteller _Mediola_ und als Gerät _Gateway V5/V5+/NEO Server_ auswählen.

Nun die Zugangsdaten ausfüllen, wenn der _MediolaServer_ mit einem Passwort geschützt ist entweder der Accesstoken oder das Passwort angegeben werden. Der Accesstoken ist der Parameter, der z.B. im Blockeditor bei _at=_ angezeigt wird (siehe Snap).

Die Portnummer ist _80_ für die Gateways und typischerweise _8088_ für den NEO Server.

Im Mediola Gateway bzw. dem NEO-Server muss ein Script angelegt werden; siehe [docs/ips-callback.js](https://github.com/demel42/IPSymconMediolaServer/blob/master/docs/ips-callback.js), hier nur bitte die Zugangsdaten des IPS-Systems anpassen.

Weiterhin muss ein Task angelegt werden, das als Auslöser _HTTP_ vorsieht und das zuvor angelegte Script aufruft (siehe unten).

Das Script meldet das Ergebnis eines Befehls über den WebHook (Standard: _/hook/MediolaServer_) an IP-Symcon zurück. Der WebHook nimmt nur Aufrufe an, die von der Adresse des _MediolaServer_ kommen (Hostname bzw. die dazu aufgelöste IP), solange die Instanz aktiv ist, und nur Antworten auf einen zuvor gestarteten und noch offenen Befehl. Abgewiesene Aufrufe werden höchstens einmal pro Stunde im Log vermerkt. Ist der WebHook nicht registriert oder einer anderen Instanz zugeordnet, weist ein Hinweis oben im Formular darauf hin.
Aufrufe über die Connect-Adresse kommen bei IP-Symcon als lokale Adresse (_127.0.0.1_) an. Läuft der NEO Server auf demselben Rechner wie IP-Symcon (Hostname _localhost_ bzw. _127.0.0.1_), schützt diese Prüfung daher nicht; darauf weist ein Hinweis in der Konfiguration hin.

## 4. Funktionsreferenz

`bool function MediolaServer_CallTask(int $InstanzID, string $args)`<br>
Aufruf eines Tasks auf dem _MediolaServer_. _args_ ist die json-kodierte Liste des (bzw. der) Schlüssel mit dem Wert aus dem Blockeditor - Format so:
```
$args = ['test' => '1'];

```
Rückgabewert ist _false_, wenn dieser Task nicht existiert bzw. nicht aufgerufen werden konnte.

`int MediolaServer_ExecuteCommand(int $InstanzID, string $room, string $device, string $action, string $value, bool $wait4reply)`<br>
Aufrufe einer beliebigen Geräteaktion über den o.g. Task.
Rückgabewert ist die ID der Aktion.

`int MediolaServer_ExecuteMakro(int $InstanzID, string $group, string $macro, bool $wait4reply)`<br>
Aufrufe eines Makros über den o.g. Task.
Rückgabewert ist die ID der Aktion.

`int MediolaServer_GetState(int $InstanzID, string $room, string $device, string $variable, int $objID, bool $wait4reply)`<br>
Abfrage eines Gerätestats über den o.g. Task. _objID_ ist entweder die ID einer Variablen (mit zum Mediola-Gerätestatus passenden Typ) oder ein Script, dem das Ergebnis übergeben wird.

```
<?php

$status = $_IPS['status'];
$value = $_IPS['value'];

IPS_LogMessage(IPS_GetName($_IPS['SELF']) . '(' . $_IPS['SELF'] . ')', '_IPS=' . print_r($_IPS, true));
```
Rückgabewert ist die ID der Aktion.

`string MediolaServer_GetActionStatus(int $InstanzID, int $id, int $max_wait)`<br>
Ergebnis eines vorherigen Task-Aufrufs. Die Funktion wartet maximal bis _max_wait_ Sekunden; ist das Ergebnis ein leerer String, ist die Funktion noch nicht abgewickelt.

`bool MediolaServer_SetValueString(int $InstanzID, string $adr, string $sval)`<br>
`bool MediolaServer_SetValueBoolean(int $InstanzID, string $adr, bool $bval)`<br>
`bool MediolaServer_SetValueInteger(int $InstanzID, string $adr, int $ival)`<br>
`bool MediolaServer_SetValueFloat(int $InstanzID, string $adr, float $fval)`<br>
Setzen von Variablenwerten auf dem _MediolaServer_, die _adr_ ist die im Gerätemanager angegebene Adresse der Variablen.

`string MediolaServer_GetValueString(int $InstanzID, string $adr)`<br>
`bool MediolaServer_GetValueBoolean(int $InstanzID, string $adr)`<br>
`int MediolaServer_GetValueInteger(int $InstanzID, string $adr)`<br>
`float MediolaServer_GetValueFloat(int $InstanzID, string $adr)`<br>
Abfrage von Variablenwerten des _MediolaServer_, die _adr_ ist die im Gerätemanager angegebene Adresse der Variablen.

Die Adresse muss genau so angegeben werden, wie sie im Gerätemanager steht, also zweistellig hexadezimal (z.B. _0A_, nicht _A_). Mit einer abweichenden Schreibweise meldet das Setzen zwar Erfolg, die Abfrage findet die Variable aber nicht.

## 5. Konfiguration:

### Variablen

| Eigenschaft                 | Typ     | Standardwert   | Beschreibung |
| :-------------------------- | :------ | :------------- | :----------- |
| Instanz deaktivieren        | boolean | false          | Instanz temporär deaktivieren |
|                             |         |                | |
| Hostname                    | string  |                | Namen oder IP des Gateway / NEO-Server |
| Port                        | integer | 80             | Http-Port, für den Gateway ist das 80, für den NEO Server typischerweise 8088 |
| Accesstoken                 | string  |                | Accesstoken des Gateway; verdeckt, mit _einblenden_ lesbar |
| Passwort                    | string  |                | alternativ zum _Accesstoken_; verdeckt, mit _einblenden_ lesbar |
|                             |         |                | |
| Schlüssel des Mediola-Tasks | string  | ips-callback=1 | Schlüssel der HTTP-Aufrufs des Tasks im Blockeditor |
| max. Alter der Queue        | integer | 3600           | maximales Alter eines Queue-Eintrags (in Sekunden) |
| max. Wartezeit              | integer | 10             | maximal Wartezeit nach Aufruf des Tasks vom IPS bis zur Antwort vom Mediola-Server (in Sekunden) |
|                             |         |                | |
| Update-Intervall            | integer | 5              | Abfrage des Status alle X Minuten |

_Darstellungen statt Variablenprofilen_ (ab Symcon 9.0): die Variablen mit Standardprofilen (`~Alert.Reversed`, `~UnixTimestamp`) erhalten statt des Variablenprofils eine passende Darstellung.
Voreinstellung: bei einer neu angelegten Instanz Darstellungen, bei bestehenden Instanzen weiterhin Variablenprofile. Eine eigene Darstellung bzw. ein eigenes Profil an einer Variable hat Vorrang. Unter Symcon < 9.0 ist die Einstellung nicht sichtbar.

#### Schaltflächen

| Bezeichnung          | Beschreibung |
| :------------------- | :----------- |
| Prüfen Konfiguration | Zugriff prüfen und Informationen vom _MediolaServer_ holen |
| Queue anzeigen       | Status der Queue der Aktionen anzeigen |
| Panel _Protokollierung und Debug_ | Modul-Informationen, Ressourcenverbrauch |

## 6. Anhang

### GUIDs

- Modul: `{C0BD3A9B-D600-4B78-B9CC-173AC2819CE5}`
- Instanzen:
  - MediolaServer: `{3525077B-2902-459F-BFA9-E9F4F18B4C0B}`

### Beispiele

#### Callback-Task

![Mediola-Task](docs/ips-callback-task.png?raw=true "Task im Blockeditor")

#### Geräteaktion

![Mediola-Task](docs/Geraeteaktion_1a.png?raw=true "Geräteaktion 1a") ![Mediola-Task](docs/Geraeteaktion_1b.png?raw=true "Geräteaktion 1b")

`MediolaServer_ExecuteCommand(4711, 'Gerät', 'Terrasse', 'up', '', false);`

#### Geräteaktion mit variablem Parameter

![Mediola-Task](docs/Geraeteaktion_2a.png?raw=true "Geräteaktion 2a") ![Mediola-Task](docs/Geraeteaktion_2b.png?raw=true "Geräteaktion 2b")

`MediolaServer_ExecuteCommand(4711, 'Gerät', 'Terrasse', 'moveTo', '50', false);`

#### Gerätestatus

![Mediola-Task](docs/Geraetestatus_1a.png?raw=true "Gerätestatus 1a") ![Mediola-Task](docs/Geraetestatus_1b.png?raw=true "Gerätestatus 1b")

`MediolaServer_GetState(4711, 'Gerät', 'Terrasse', 'position', 12345, false);`

_12345_ ist die ID der Variablen bzw. des Scripts, das den Wert erhält.

##### Makro

![Mediola-Task](docs/Makro_1a.png?raw=true "Makro 1a") ![Mediola-Task](docs/Makro_1b.png?raw=true "Makro 1b")

`MediolaServer_ExecuteMakro(4711, 'Aussenleuchten', 'Ausschalten', false);`

## 7. Versions-Historie

Siehe [CHANGELOG.md](CHANGELOG.md).
