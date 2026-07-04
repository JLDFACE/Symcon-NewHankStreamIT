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
| `setDeviceName:<name>` | Gerätename (gilt für BT-Broadcast, AirPlay, 4STREAM) | `OK` |
| `checkUserLogin:admin:<pw>` | Login der Weboberfläche (für API **nicht** nötig) | `OK` |

**Nicht unterstützt** auf FW 4.6: `getPresetInfo` (→ `unknown command`),
`wlanGetConnectState` liefert `FAIL` (Gerät hängt an Ethernet, `eth2`).
Ebenfalls unbekannt: `setbtpair:*`, `getbtname`, `btdisconnect` und alle
camelCase-BT-Varianten — der BT-Befehlssatz ist klein geschrieben (`getbt...`).
Die Bedeutung der Zahlenwerte in `getbtstatus` ist undokumentiert.

## Live-Testergebnisse (2026-07-04, ohne BT-Gegenstelle)

- **`setDeviceName` wirkt sofort:** `DeviceName` und `GroupName` ändern sich
  ohne Neustart (getestet: Umbenennen + Zurücksetzen). Nur die WLAN-AP-`ssid`
  behält den alten Wert bis zum Reboot. Ob der BT-Broadcast-Name sofort oder
  erst nach Reconnect sichtbar wird → mit Handy testen.
- **`MCUKeyBtPair`:** wird mit `OK` quittiert, `getbtstatus` bleibt aber bei
  `{"status":6,"server":8}` (Idle im BT-Modus, kein Client). Vermutlich ist
  das Gerät ohne verbundenen Client ohnehin sichtbar/koppelbar; Wirkung mit
  verbundenem Handy testen (erwartet: trennt Client / öffnet Pairing).
- **`startbtdiscovery:10`:** Scan läuft (`scan_status:1`), fand aber 0 Geräte
  (keine sichtbare BT-Gegenstelle in Reichweite). `scan_status` blieb auch
  18 s nach Start auf 1 — Ende-Kennung unklar. Sender-Rolle (`connectbta:?`)
  damit noch unbestätigt.

## Wichtige Eigenheiten

- **Title/Artist/Album** in `getPlayerStatus` sind **hex-kodiertes UTF-8**
  (`556E6B6E6F776E` = "Unknown") → `DecodeHexString()` in module.php
- **Lautstärke ist pro Quelle getrennt** (Bluetooth und Netzwerk haben eigene Pegel)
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
