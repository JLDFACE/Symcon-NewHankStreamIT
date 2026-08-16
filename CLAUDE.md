# CLAUDE.md — NewHank Stream IT IP-Symcon Modul

## Projektübersicht

IP-Symcon Modul (PHP) zur Steuerung des **NewHank Stream IT** Streaming-Vorverstärkers
über die Linkplay-HTTP-API.

- **Architektur:** Standalone Device (Type 3), direkte HTTP-Kommunikation, kein Parent IO
- **Protokoll:** HTTP GET auf `http://<ip>/httpapi.asp?command=<befehl>`, Port 80
- **Hardware:** Linkplay A31 Modul (Projekt "STREAMIT3")
- **Getestet gegen:** STREAMIT3_D397, Firmware 4.6.415145 (Release 20220427)
- **Produktseite:** https://newhank.com/product/stream-it-3/
- **API-Referenz:** Arylic/Linkplay HTTP API — https://developer.arylic.com/httpapi/

## Verifizierte API-Befehle (am Gerät getestet, 2026-07-04)

| Befehl | Wirkung | Antwort |
|---|---|---|
| `getPlayerStatus` | Player-Status (JSON) | `{"status":"stop","vol":"27","mode":"41",...}` |
| `getStatusEx` | Geräteinfo (JSON) | DeviceName, firmware, MAC, preset_key=10 |
| `setPlayerCmd:pause` / `stop` / `resume` / `prev` / `next` | Transport | `OK` |
| `setPlayerCmd:vol:NN` | Lautstärke 0-100 | `OK` |
| `setPlayerCmd:mute:0/1` | Stummschaltung | `OK` |
| `setPlayerCmd:switchmode:<mode>` | Quelle: wifi, bluetooth, line-in, optical, udisk | `OK` |
| `setPlayerCmd:play:<url>` | Stream-URL abspielen | `OK` |
| `MCUKeyShortClick:1..10` | Preset abspielen (10 Presets lt. `preset_key`) | `OK` |
| `MCUKeyBtPair` | Bluetooth-Pairing auslösen (Software-Pair-Taste) | `OK` |
| `getbtstatus` | BT-Status | `{"status":6,"server":8}` |
| `getbthistory` | Gekoppelte BT-Geräte | `{"num":0,"scan_status":0}` |
| `startbtdiscovery:<sek>` + `getbtdiscoveryresult` | BT-Umgebungsscan (Sender-Rolle) | `OK` / JSON |
| `getbtpairstatus` | Pairing-Ergebnis | `{"result":0}` |
| `setDeviceName:<name>` | Gerätename für UPnP/DLNA, AirPlay, 4STREAM — **nicht** für Bluetooth | `OK` |
| `checkUserLogin:admin:<pw>` | Login der Weboberfläche (für API **nicht** nötig) | `OK` |

**Nicht unterstützt** auf FW 4.6: `getPresetInfo` (→ `unknown command`),
`wlanGetConnectState` liefert `FAIL` (Gerät hängt an Ethernet, `eth2`).
Ebenfalls unbekannt: `setbtpair:*`, `getbtname`, `btdisconnect` und alle
camelCase-BT-Varianten — der BT-Befehlssatz ist klein geschrieben (`getbt...`).
Die Bedeutung der Zahlenwerte in `getbtstatus` ist undokumentiert.

## Der Bluetooth-Name ist "Stream IT 3" und NICHT änderbar

**Gemessen am 2026-08-03 per klassischem BT-Inquiry-Scan** (`blueutil
--inquiry`), nicht hergeleitet. Das Gerät sendet als BT-Name den fest
einprogrammierten Produktnamen **`Stream IT 3`** — weder den `DeviceName`
(`FACEBT`) noch den Werksnamen aus `ssid` (`STREAMIT3_D397`).

Ausgeschlossene Wege, alle am Gerät getestet:

- `setDeviceName` (HTTP) ändert nur `DeviceName`/`GroupName` → BT bleibt
  `Stream IT 3`.
- `NAM:<hex>` über den RAKOIT-UART-Kanal setzt denselben Namen, quittiert mit
  `AXX+NAM+SET…` → BT bleibt `Stream IT 3`.
- **Auch nach Reboot nicht.** Testablauf: `NAM` auf `FACEBTTEST` gesetzt,
  gegengelesen (UART + HTTP), Reboot, Pairing ausgelöst, Scan → weiterhin
  `Stream IT 3`. Damit gilt Arylics Doku-Aussage „the bluetooth device name
  follows the name set on the APP and takes effect when the device next boots"
  für diese NewHank-Firmware **nicht**.
- Kein BT-Namensbefehl vorhanden: `getbtname`, `getBTName`, `getbtdevicename`,
  `getbtlocalname`, `getbtinfo`, `getbtconfig`, `getBtDeviceName` → alle
  `unknown command`. Über RAKOIT ebenfalls nichts (siehe Kommandoliste unten).
- Die Weboberfläche des Herstellers kennt selbst nur `setDeviceName:` — im
  gesamten Web-UI-JavaScript taucht kein BT-Namensbefehl auf.

Ungeprüft bleibt nur die 4STREAM-App. Da sie über dieselbe API arbeitet, ist
dort kaum etwas anderes zu erwarten.

## RAKOIT / UART-Passthrough über TCP 8899 (zweiter Steuerkanal)

Neben der HTTP-API spricht das Gerät die Arylic-TCP-API. **Rahmenformat:**

```
18 96 18 20 | len(4, LE) | Prüfsumme(4, LE) | 8× 00 | Payload
```

Prüfsumme = Summe aller Payload-Bytes. Payload:
`MCU+PAS+RAKOIT:<befehl>&` — **über TCP ersetzt `&` das `;` der UART-Doku**
(mit `;` kommt `ERR:INVALID`). Ohne den Binärheader antwortet das Gerät gar
nicht. Auf dem Socket laufen zusätzlich unaufgeforderte Statusmeldungen
(`AXX+VOL+045`, `AXX+PLM+041`, …) — beim Lesen herausfiltern.

Von dieser Firmware unterstützt (abgetastet):

| Befehl | Antwort am Gerät | Bedeutung |
|---|---|---|
| `NAM` / `NAM:<hex>` | `NAM:464143454254` | Gerätename, hex-UTF-8 (= `setDeviceName`) |
| `BTC` / `BTC:0` / `BTC:1` | `BTC:0` | **Als Statusabfrage unbrauchbar** (s. u.); `BTC:0`/`BTC:1` als Befehl ungeprüft |
| `SRC` | `SRC:BT` | aktive Quelle |
| `LST` | `LST:BT,LINE-IN,USB,OPT,NET` | verfügbare Quellen |
| `STA` | `STA:BT,0,100,0,0,1,1,0,0,0` | Sammelstatus |
| `VOL` | `VOL:100` | Lautstärke |
| `VER` | `VER:2-88e9ccca-8` | MCU-Version |
| `COD` / `COE` | `COD:0000` / `COE:0` | BT-PIN und PIN-Schutz (COE rebootet!) |
| `SYS` | `SYS:ON` | Systemzustand (`SYS:REBOOT` etc.) |

Nicht unterstützt: `DEF`, `BTM` (→ `ERR:INVALID`) sowie sämtliche geratenen
BT-Namensbefehle (keine Antwort).

**KORREKTUR 2026-08-16: `BTC` taugt NICHT als Verbindungsindikator.** Die
frühere Aussage („der einzige belastbare BT-Verbindungsstatus") war eine
Vermutung — sie wurde nie mit einem verbundenen Client gegengeprüft, `BTC`
antwortete in allen Messungen der 03.08.-Reihe schlicht `0`, weil nie ein
Client dran hing.

Gegenprobe am 16.08. **mit verbundenem, hörbar spielendem Handy** (verifiziert
per `setPlayerCmd:mute:1` — der Ton verstummte, es ist also nachweislich
dieses Gerät): sämtliche Indikatoren sind bitgleich mit dem getrennten
Zustand.

| Abfrage | ohne Client | mit spielendem Client |
|---|---|---|
| RAKOIT `BTC` | `BTC:0` | `BTC:0` |
| RAKOIT `STA` | `STA:BT,0,100,0,0,1,1,0,0,0` | identisch |
| `getbtstatus` | `{"status":6,"server":8}` | identisch |
| `getbthistory` | `num: 0` | identisch |
| `getPlayerStatus` | `status=play/stop`, `curpos=0` | identisch, `curpos` wächst nie |

**Über HTTP und RAKOIT ist eine BT-Verbindung nicht erkennbar.** Der
A2DP-Sink-Pfad läuft komplett am Player-Status vorbei. Die Variable
`BTConnected` aus build 3 zeigt damit dauerhaft „nicht verbunden" und ist
irreführend. Brauchbar ist stattdessen **UPnP** (siehe nächster Abschnitt).
`DisconnectBT()`/`ReconnectBT()` bleiben ungeprüft — die Befehlsrichtung von
`BTC` wurde nie mit einem echten Client getestet.

## Pairing anstoßen — teilweise geklärt, NICHT zuverlässig reproduzierbar

Messreihe vom 2026-08-03 per `blueutil --inquiry`. Der BT-Name `Stream IT 3`
wurde **zweimal** im Scan gesehen, beide Male direkt nach `MCUKeyBtPair` —
und danach in **acht** weiteren Versuchen kein einziges Mal mehr:

| Situation | `MCUKeyBtPair` | Ergebnis |
|---|---|---|
| Handy verbunden, spielt (mode 41) | nein | unsichtbar |
| Handy verbunden, spielt | ja | **sichtbar** |
| nach Reboot, Handy noch gekoppelt | ja | **sichtbar** |
| kein Client (`BTC:0`) | ja | unsichtbar |
| kein Client, Quellenwechsel line-in→BT | nein | unsichtbar |
| kein Client, Quellenwechsel + Pairing | ja | unsichtbar |
| direkt nach Reboot, kein Client | nein | unsichtbar |
| direkt nach Reboot, kein Client | ja | unsichtbar |

**Arbeitshypothese:** `MCUKeyBtPair` verhält sich wie die Pairing-Taste am
Gerät — sie trennt einen verbundenen Client und öffnet dabei ein
Sichtbarkeitsfenster. Ohne verbundenen Client passiert offenbar nichts, und
das Gerät wirbt dann von sich aus nicht. Das erklärt alle acht Messungen,
ist aber **nicht bewiesen** — die Gegenprobe mit einem echten Handy fehlt.

`getbtstatus` bleibt über alle Zustände hinweg `{"status":6,"server":8}` und
hilft hier nicht; `BTC` unterscheidet nur verbunden/getrennt, nicht
sichtbar/unsichtbar.

`StartBTPairing()` im Modul setzt genau diese Reihenfolge um (Quelle auf BT →
Client trennen → `MCUKeyBtPair`). **Offener Punkt:** mit einem Handy in
Reichweite gegenprüfen, ob der Button dann verlässlich koppelbar macht.

## UPnP/AVTransport auf Port 49152 — der ehrliche Kanal (2026-08-16)

Das Gerät bietet neben HTTP und RAKOIT einen **dritten Kanal**, der als
einziger den echten Wiedergabezustand kennt. `description.xml` unter
`http://<ip>:49152/description.xml`:

| Service | controlURL |
|---|---|
| `AVTransport:1` | `/upnp/control/rendertransport1` |
| `ConnectionManager:1` | `/upnp/control/renderconnmgr1` |
| `RenderingControl:1` | `/upnp/control/rendercontrol1` |
| `wiimu PlayQueue:1` | `/upnp/control/PlayQueue1` |
| `tencent QPlay:1` | `/upnp/control/QPlay1` |

SOAP-POST auf die controlURL, Header
`SOAPACTION: "urn:schemas-upnp-org:service:AVTransport:1#<Action>"`,
`<InstanceID>0</InstanceID>` im Body.

Gemessen bei spielendem BT-Client, **während `getPlayerStatus` gleichzeitig
`status=stop` meldete**:

| Action | Feld | Wert |
|---|---|---|
| `GetTransportInfo` | `CurrentTransportState` | **`PLAYING`** ✔ echter Zustand |
| `GetMediaInfo` | `CurrentURI` | **`BLUETOOTH`** ✔ aktive Quelle |
| `GetPositionInfo` | `RelTime` / `TrackDuration` | `00:00:00` (bei BT ohne Wert) |
| `GetPositionInfo` | `TrackMetaData` | DIDL-Lite-**Gerüst ohne Inhalt** |

**Tracknamen gibt es über Bluetooth nicht** — auch hier nicht. Das
DIDL-Lite kommt zwar wohlgeformt zurück, enthält aber weder `dc:title` noch
`upnp:artist`/`upnp:album`, nur leere `song:*`-Felder. Damit sagen **zwei
unabhängige Kanäle** dasselbe: die Firmware wertet kein AVRCP-Metadatenpaket
aus. Für Netzwerkquellen (AirPlay/DLNA/Spotify) ist der DIDL-Inhalt noch
ungetestet — dort füllt schon `getPlayerStatus` Title/Artist.

**Offen:** Ob `CurrentURI=BLUETOOTH` nur die gewählte Quelle spiegelt (wie
`SRC:BT`) oder tatsächlich einen aktiven Stream, ist ungeprüft — es fehlt die
Messung mit getrenntem Client. `CurrentTransportState` zusammen mit
`CurrentURI` ist der aussichtsreichste Ersatz für `BTConnected`.

## Netzwerk: mDNS statt fester IP

Das Gerät hängt an DHCP (`eth_dhcp=1`) und hat die IP bereits mehrfach
gewechselt (.108 → .104 → .108). Als `Host` gehört deshalb der mDNS-Name
`STREAMIT3_D397.local` in die Konfiguration — die HTTP-API antwortet darüber
verifiziert. Zusätzlich eine DHCP-Reservierung am Router setzen.

## Live-Testergebnisse (2026-07-04, ohne BT-Gegenstelle)
- **`MCUKeyBtPair`:** wird mit `OK` quittiert, `getbtstatus` bleibt aber bei
  `{"status":6,"server":8}`. Die frühere Deutung „Idle, kein Client" ist
  **falsch** (korrigiert 2026-08-03): der Wert ist identisch, während BT-Audio
  aktiv abgespielt wird (`mode=41`) und während AirPlay läuft (`mode=1`).
  `getbtstatus` taugt damit nicht als Verbindungsindikator; ebenso liefert
  `getbthistory` konstant `num: 0`, auch bei verbundenem Client. Die aktive
  Quelle ist zuverlässig nur über `mode` aus `getPlayerStatus` zu erkennen.
- **`startbtdiscovery:10`:** Scan läuft (`scan_status:1`), fand aber 0 Geräte
  (keine sichtbare BT-Gegenstelle in Reichweite). `scan_status` blieb auch
  18 s nach Start auf 1 — Ende-Kennung unklar. Sender-Rolle (`connectbta:?`)
  damit noch unbestätigt.

## Wichtige Eigenheiten

- **Title/Artist/Album** in `getPlayerStatus` sind **hex-kodiertes UTF-8**
  (`556E6B6E6F776E` = "Unknown") → `DecodeHexString()` in module.php.
  **Über Bluetooth bleiben sie immer `Unknown`**, auch bei spielendem Client
  (16.08. gegengeprüft, ebenso über UPnP) — das Modul macht daraus einen
  Leerstring, die Variablen sind im BT-Betrieb also grundsätzlich leer.
- **Lautstärke ist pro Quelle getrennt** (Bluetooth und Netzwerk haben eigene Pegel)
- **`status: "play"` ist im BT-Modus ein Phantomwert** (2026-08-04 gemessen):
  ohne verbundenen Client meldet `getPlayerStatus` trotzdem `status=play`,
  `mode=41` — aber `curpos=0`, `totlen=0`, `Title=Unknown`. Die Variable
  „Status" zeigt dann fälschlich „Wiedergabe". **Umgekehrt genauso:** nach
  einem `setPlayerCmd:pause` steht dort `stop`, während ein BT-Client hörbar
  weiterspielt. Der HTTP-Status ist im BT-Modus in **beide** Richtungen
  wertlos; `curpos` wächst nie. Belastbar ist allein
  `GetTransportInfo` über UPnP (s. o.) — der frühere Verweis auf `BTC` war
  falsch.
- **mode-Werte:** 1=AirPlay, 2=DLNA, 10=Netzwerk, 11=USB, 31=Spotify,
  40=Line-In, 41=Bluetooth, 43=Optical, 99=Multiroom-Slave
- `curpos`/`totlen` in Millisekunden
- Die Weboberfläche (`/index.html`) ist passwortgeschützt; die HTTP-API auf
  Port 80 benötigt **keine** Authentifizierung. Passwörter niemals in Dateien ablegen!

## FACE GmbH Modul-Patterns (PFLICHT)

Identisch zu Symcon-NewHankBT — siehe dortiges CLAUDE.md:
- `SetValueIfChanged()` statt direktem `SetValue()` in Poll/Parse
- Instanz-Profiles `NHSIT.<InstanceID>.<Suffix>`, Cleanup in `Destroy()`
- Timer-Callbacks über Prefix-Funktion (`NHSIT_Poll($_IPS["TARGET"]);`)
- `RequestAction()` als zentraler UI-Handler
- Burst-Polling nach User-Aktion (500 ms × 6, Bose SourceSelector Pattern)
- **`TestCenter` in `form.json` ist KEIN Container.** Es kennt nur `type`,
  `name`, `caption`, `enabled`, `visible` und rendert automatisch alle
  schaltbaren Statusvariablen. `items` und `onClick` werden ignoriert.
  Eingabefeld + Button gehören in ein `RowLayout`; der Feldwert steht im
  `onClick` als `$Feldname` zur Verfügung.
- PHP 7 Syntax (SymBox-kompatibel), explizite Casts, `KR_READY`-Check

## Dateistruktur

```
Symcon-NewHankStreamIT/
├── library.json                 ← Library-Definition (Root)
├── README.md
├── CLAUDE.md                    ← Diese Datei
└── NewhankStreamIT/
    ├── module.json              ← Modul-Definition (Type 3, Prefix NHSIT)
    ├── module.php               ← Hauptklasse
    └── form.json                ← Konfigurationsoberfläche
```

## Weiterer Ausbau (Ideen)

1. Multiroom-Gruppierung (`multiroom:getSlaveList`, `ConnectMasterAp:JoinGroupMaster`)
2. Preset-Namen pflegbar machen (Property mit Liste, Profil dynamisch beschriften)
3. Equalizer-Steuerung (`getEqualizer` liefert `0` — Befehlssatz prüfen)
4. Shairport/Spotify-Status detaillierter auswerten
